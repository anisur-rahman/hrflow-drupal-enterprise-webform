<?php

declare(strict_types=1);

namespace Drupal\hrflow_workflow\Hook;

use Drupal\Core\Database\Query\AlterableInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\hrflow_workflow\ApplicationAccess;

/**
 * Hook implementations for HRFlow Workflow.
 */
final class WorkflowHooks {

  use StringTranslationTrait;

  public function __construct(
    private readonly ApplicationAccess $access,
    private readonly AccountProxyInterface $currentUser,
  ) {}

  /**
   * Implements hook_query_TAG_alter() for row-level application security.
   */
  #[Hook('query_hrflow_application_access_alter')]
  public function queryAccessAlter(AlterableInterface $query): void {
    $account = $query->getMetaData('account') ?? $this->currentUser;
    /** @var \Drupal\Core\Database\Query\SelectInterface $query */
    $this->access->alterQuery($query, $account);
  }

  /**
   * Implements hook_theme().
   */
  #[Hook('theme')]
  public function theme(): array {
    return [
      'hrflow_application' => [
        'variables' => [
          'summary' => [],
          'progress' => [],
          'decisions' => [],
          'actions' => [],
          'documents' => [],
          'details' => [],
          'is_owner' => FALSE,
        ],
      ],
      'hrflow_workflow_progress' => [
        'variables' => ['steps' => [], 'label' => NULL],
      ],
      'hrflow_status_tag' => [
        'variables' => ['stage' => NULL, 'label' => NULL],
      ],
      'hrflow_decision_summary' => [
        'variables' => ['summary' => [], 'next_stage' => NULL],
      ],
      'hrflow_my_applications_intro' => [
        'variables' => ['has_draft' => FALSE, 'form_url' => NULL],
      ],
    ];
  }

  /**
   * Implements hook_views_data().
   */
  #[Hook('views_data')]
  public function viewsData(): array {
    $t = 'hrflow_application';
    $data[$t]['table'] = [
      'group' => $this->t('HRFlow application'),
      'base' => [
        'field' => 'sid',
        'title' => $this->t('HRFlow applications'),
        'help' => $this->t('Onboarding applications and their approval stage (row-level access enforced).'),
        'access query tag' => 'hrflow_application_access',
      ],
    ];
    $data[$t]['sid'] = [
      'title' => $this->t('Submission ID'),
      'field' => ['id' => 'numeric'],
      'sort' => ['id' => 'standard'],
      'filter' => ['id' => 'numeric'],
      'relationship' => [
        'base' => 'webform_submission',
        'base field' => 'sid',
        'id' => 'standard',
        'label' => $this->t('Webform submission'),
      ],
    ];
    $data[$t]['uid'] = [
      'title' => $this->t('Applicant'),
      'field' => ['id' => 'numeric'],
      'filter' => ['id' => 'numeric'],
      'argument' => ['id' => 'numeric'],
      'relationship' => [
        'base' => 'users_field_data',
        'base field' => 'uid',
        'id' => 'standard',
        'label' => $this->t('Applicant user'),
      ],
    ];
    foreach (['department' => $this->t('Department'), 'division' => $this->t('Division')] as $column => $title) {
      $data[$t][$column] = [
        'title' => $title,
        'field' => ['id' => 'hrflow_term'],
        'sort' => ['id' => 'standard'],
        'filter' => ['id' => 'hrflow_term', 'vocabulary' => 'hrflow_department', 'depth' => $column === 'department' ? 0 : 1],
        'argument' => ['id' => 'numeric'],
        'relationship' => [
          'base' => 'taxonomy_term_field_data',
          'base field' => 'tid',
          'id' => 'standard',
          'label' => $title,
        ],
      ];
    }
    foreach ([
      'tracking_number' => $this->t('Tracking number'),
      'applicant_name' => $this->t('Applicant name'),
      'job_title' => $this->t('Job title'),
      'employment_category' => $this->t('Employment category'),
      'start_date' => $this->t('Start date'),
    ] as $column => $title) {
      $data[$t][$column] = [
        'title' => $title,
        'field' => ['id' => 'standard'],
        'sort' => ['id' => 'standard'],
        'filter' => ['id' => 'string'],
        'argument' => ['id' => 'string'],
      ];
    }
    $data[$t]['stage'] = [
      'title' => $this->t('Workflow stage'),
      'field' => ['id' => 'hrflow_stage'],
      'sort' => ['id' => 'standard'],
      'filter' => ['id' => 'hrflow_stage'],
      'argument' => ['id' => 'string'],
    ];
    foreach (['equipment_total' => $this->t('Equipment total (USD)'), 'benefits_monthly_total' => $this->t('Monthly benefits (USD)')] as $column => $title) {
      $data[$t][$column] = [
        'title' => $title,
        'field' => ['id' => 'numeric', 'float' => $column === 'benefits_monthly_total'],
        'sort' => ['id' => 'standard'],
        'filter' => ['id' => 'numeric'],
      ];
    }
    foreach (['submitted' => $this->t('Submitted'), 'changed' => $this->t('Last updated'), 'closed' => $this->t('Closed')] as $column => $title) {
      $data[$t][$column] = [
        'title' => $title,
        'field' => ['id' => 'date'],
        'sort' => ['id' => 'date'],
        'filter' => ['id' => 'date'],
      ];
    }
    return $data;
  }

}
