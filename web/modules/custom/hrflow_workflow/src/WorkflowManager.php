<?php

declare(strict_types=1);

namespace Drupal\hrflow_workflow;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\hrflow_workflow\Event\ApplicationEvent;
use Drupal\webform\WebformSubmissionInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * The onboarding approval state machine.
 *
 * Hr_review -> manager_review -> [finance_review if equipment total exceeds
 * the finance threshold] -> it_provisioning -> completed. Any open stage can
 * be rejected (with a reason). Each stage is guarded by its own permission,
 * managers are limited to their department, and nobody may decide on their
 * own application (segregation of duties).
 */
class WorkflowManager {

  use StringTranslationTrait;

  public const INITIAL_STAGE = 'hr_review';
  public const TERMINAL_STAGES = ['completed', 'rejected'];
  public const STAGE_PERMISSIONS = [
    'hr_review' => 'decide hrflow hr review',
    'manager_review' => 'decide hrflow manager review',
    'finance_review' => 'decide hrflow finance review',
    'it_provisioning' => 'decide hrflow it provisioning',
  ];
  public const DECISIONS = ['approve', 'reject'];

  public function __construct(
    private readonly ApplicationRepository $repository,
    private readonly ApplicationAccess $access,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly EventDispatcherInterface $eventDispatcher,
  ) {}

  /**
   * Stage labels in workflow order.
   *
   * @return array<string, \Drupal\Core\StringTranslation\TranslatableMarkup>
   *   Stage => label.
   */
  public function stages(): array {
    return [
      'hr_review' => $this->t('HR review'),
      'manager_review' => $this->t('Manager review'),
      'finance_review' => $this->t('Finance review'),
      'it_provisioning' => $this->t('IT provisioning'),
      'completed' => $this->t('Completed'),
      'rejected' => $this->t('Rejected'),
    ];
  }

  /**
   * Stage label.
   */
  public function stageLabel(string $stage): string {
    return (string) ($this->stages()[$stage] ?? $stage);
  }

  /**
   * Whether the application's equipment total requires Finance approval.
   */
  public function requiresFinance(Application $application): bool {
    return $application->equipmentTotal > (int) $this->configFactory->get('hrflow_workflow.settings')->get('finance_threshold');
  }

  /**
   * The stage an approval moves the application to.
   */
  public function nextStage(Application $application): string {
    return match ($application->stage) {
      'hr_review' => 'manager_review',
      'manager_review' => $this->requiresFinance($application) ? 'finance_review' : 'it_provisioning',
      'finance_review' => 'it_provisioning',
      'it_provisioning' => 'completed',
      default => throw new WorkflowException(sprintf('Stage "%s" is closed.', $application->stage)),
    };
  }

  /**
   * The ordered stages this particular application passes through.
   *
   * @return string[]
   *   Stage keys, excluding "rejected".
   */
  public function route(Application $application): array {
    $route = ['hr_review', 'manager_review'];
    if ($this->requiresFinance($application)) {
      $route[] = 'finance_review';
    }
    return array_merge($route, ['it_provisioning', 'completed']);
  }

  /**
   * Starts the workflow for a newly completed submission.
   */
  public function start(WebformSubmissionInterface $submission, AccountInterface $actor): Application {
    $is_new = !$this->repository->load((int) $submission->id());
    $application = $this->repository->createFromSubmission($submission, self::INITIAL_STAGE);
    if ($is_new) {
      $this->eventDispatcher->dispatch(new ApplicationEvent($application, $actor), ApplicationEvent::SUBMITTED);
    }
    return $application;
  }

  /**
   * Applies a reviewer decision.
   *
   * @throws \Drupal\hrflow_workflow\WorkflowException
   */
  public function decide(Application $application, string $decision, AccountInterface $actor, string $comment = ''): Application {
    if (!in_array($decision, self::DECISIONS, TRUE)) {
      throw new WorkflowException('Unknown decision.');
    }
    if (!$this->access->canDecide($application, $actor)) {
      throw new WorkflowException('You are not allowed to decide on this application at its current stage.');
    }
    $comment = trim($comment);
    $min = (int) $this->configFactory->get('hrflow_workflow.settings')->get('rejection_comment_min_length');
    if ($decision === 'reject' && mb_strlen($comment) < $min) {
      throw new WorkflowException(sprintf('A rejection reason of at least %d characters is required.', $min));
    }
    $from = $application->stage;
    $to = $decision === 'approve' ? $this->nextStage($application) : 'rejected';
    $updated = $this->repository->recordDecision($application, $decision, $to, (int) $actor->id(), $comment);
    $this->eventDispatcher->dispatch(new ApplicationEvent($updated, $actor, $from, $decision, $comment), ApplicationEvent::TRANSITIONED);
    return $updated;
  }

}
