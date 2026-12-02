<?php

declare(strict_types=1);

namespace Drupal\hrflow_workflow;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Cache\CacheTagsInvalidatorInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Database\Query\SelectInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\webform\WebformSubmissionInterface;

/**
 * Persistence for applications and their decision history.
 */
class ApplicationRepository {

  public const LIST_CACHE_TAG = 'hrflow_application_list';

  public function __construct(
    private readonly Connection $database,
    private readonly TimeInterface $time,
    private readonly CacheTagsInvalidatorInterface $cacheTagsInvalidator,
  ) {}

  /**
   * Loads it.
   */
  public function load(int $sid): ?Application {
    $record = $this->database->select('hrflow_application', 'a')->fields('a')->condition('sid', $sid)->execute()->fetchObject();
    return $record ? Application::fromRecord($record) : NULL;
  }

  /**
   * Loads by tracking number.
   */
  public function loadByTrackingNumber(string $tracking_number): ?Application {
    $record = $this->database->select('hrflow_application', 'a')->fields('a')->condition('tracking_number', $tracking_number)->execute()->fetchObject();
    return $record ? Application::fromRecord($record) : NULL;
  }

  /**
   * Creates the application row for a completed submission (idempotent).
   */
  public function createFromSubmission(WebformSubmissionInterface $submission, string $stage): Application {
    if ($existing = $this->load((int) $submission->id())) {
      return $existing;
    }
    $data = $submission->getData();
    $now = $this->time->getCurrentTime();
    $this->database->insert('hrflow_application')->fields([
      'sid' => (int) $submission->id(),
      'tracking_number' => (string) $data['tracking_number'],
      'webform_id' => $submission->getWebform()->id(),
      'uid' => (int) $submission->getOwnerId(),
      'applicant_name' => mb_substr(trim((($data['preferred_name'] ?? '') ?: ($data['legal_first_name'] ?? '')) . ' ' . ($data['legal_last_name'] ?? '')), 0, 128),
      'job_title' => mb_substr((string) ($data['job_title'] ?? ''), 0, 128),
      'department' => (int) ($data['department'] ?? 0),
      'division' => (int) ($data['division'] ?? 0),
      'employment_category' => (string) ($data['employment_category'] ?? ''),
      'start_date' => (string) ($data['start_date'] ?? ''),
      'equipment_total' => (int) ($data['equipment_total'] ?? 0),
      'benefits_monthly_total' => (float) ($data['benefits_monthly_total'] ?? 0),
      'stage' => $stage,
      'submitted' => (int) ($submission->getCompletedTime() ?: $now),
      'changed' => $now,
    ])->execute();
    $this->cacheTagsInvalidator->invalidateTags([self::LIST_CACHE_TAG]);
    return $this->load((int) $submission->id());
  }

  /**
   * Records a decision and moves the application to a new stage atomically.
   *
   * @throws \Drupal\hrflow_workflow\WorkflowException
   *   When the application was changed concurrently by another reviewer.
   */
  public function recordDecision(Application $application, string $decision, string $to_stage, int $uid, string $comment): Application {
    $now = $this->time->getCurrentTime();
    $transaction = $this->database->startTransaction();
    try {
      // Optimistic concurrency: only move from the stage we validated.
      $updated = $this->database->update('hrflow_application')
        ->fields([
          'stage' => $to_stage,
          'changed' => $now,
          'closed' => in_array($to_stage, WorkflowManager::TERMINAL_STAGES, TRUE) ? $now : NULL,
        ])
        ->condition('sid', $application->sid)
        ->condition('stage', $application->stage)
        ->execute();
      if ($updated !== 1) {
        throw new WorkflowException('This application was updated by someone else. Reload the page and try again.');
      }
      $this->database->insert('hrflow_application_decision')->fields([
        'sid' => $application->sid,
        'stage' => $application->stage,
        'decision' => $decision,
        'to_stage' => $to_stage,
        'uid' => $uid,
        'comment' => $comment,
        'created' => $now,
      ])->execute();
    }
    catch (\Throwable $e) {
      $transaction->rollBack();
      throw $e;
    }
    unset($transaction);
    $this->cacheTagsInvalidator->invalidateTags([$application->cacheTag(), self::LIST_CACHE_TAG]);
    return $this->load($application->sid);
  }

  /**
   * Decision history, oldest first.
   *
   * @return object[]
   *   Decision records with the reviewer's display name.
   */
  public function decisions(int $sid): array {
    $query = $this->database->select('hrflow_application_decision', 'd')->fields('d');
    $query->leftJoin('users_field_data', 'u', '[u].[uid] = [d].[uid]');
    $query->addField('u', 'name', 'reviewer');
    return $query->condition('d.sid', $sid)->orderBy('d.id')->execute()->fetchAll();
  }

  /**
   * Application counts per stage, limited to what the account may see.
   *
   * @return array<string, int>
   *   Stage => count.
   */
  public function countsByStage(AccountInterface $account): array {
    $query = $this->accessibleQuery($account);
    $query->addField('a', 'stage');
    $query->addExpression('COUNT(*)', 'total');
    $query->groupBy('a.stage');
    return array_map('intval', $query->execute()->fetchAllKeyed());
  }

  /**
   * Sum of a money column over open applications the account can see.
   */
  public function openTotal(AccountInterface $account, string $column, ?string $stage = NULL): float {
    $query = $this->accessibleQuery($account);
    $query->condition('a.stage', WorkflowManager::TERMINAL_STAGES, 'NOT IN');
    if ($stage) {
      $query->condition('a.stage', $stage);
    }
    $query->addExpression("COALESCE(SUM([a].[$column]), 0)", 'total');
    return (float) $query->execute()->fetchField();
  }

  /**
   * Base query with the record-level access tag applied.
   */
  public function accessibleQuery(AccountInterface $account): SelectInterface {
    return $this->database->select('hrflow_application', 'a')
      ->addTag('hrflow_application_access')
      ->addMetaData('account', $account);
  }

}
