<?php

declare(strict_types=1);

namespace Drupal\hrflow_api;

use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Url;
use Drupal\hrflow_workflow\Application;
use Drupal\hrflow_workflow\ApplicationAccess;
use Drupal\hrflow_workflow\ApplicationRenderer;
use Drupal\hrflow_workflow\ApplicationRepository;
use Drupal\hrflow_workflow\WorkflowManager;

/**
 * Converts applications to API arrays (field-level policy applied).
 */
class ApplicationNormalizer {

  public function __construct(
    private readonly ApplicationRenderer $renderer,
    private readonly ApplicationRepository $repository,
    private readonly ApplicationAccess $access,
    private readonly WorkflowManager $workflow,
  ) {}

  /**
   * Summary representation used in collections.
   */
  public function summary(Application $application, AccountInterface $account): array {
    $summary = $this->renderer->summary($application, $account);
    $hidden = $this->renderer->hiddenKeys($application, $account);
    return [
      'tracking_number' => $application->trackingNumber,
      'stage' => $application->stage,
      'stage_label' => $summary['stage_label'],
      'applicant_name' => $application->applicantName,
      'job_title' => $application->jobTitle,
      'department' => ['id' => $application->department, 'name' => $summary['department']],
      'division' => ['id' => $application->division, 'name' => $summary['division']],
      'employment_category' => $application->employmentCategory,
      'start_date' => $application->startDate,
      'submitted' => gmdate('c', $application->submitted),
      'updated' => gmdate('c', $application->changed),
      'equipment_total' => isset($hidden['equipment_total']) ? NULL : $application->equipmentTotal,
      'benefits_monthly_total' => isset($hidden['benefits_monthly_total']) ? NULL : $application->benefitsMonthlyTotal,
      'requires_finance_approval' => $summary['requires_finance'],
      'can_decide' => $this->access->canDecide($application, $account),
      '_links' => [
        'self' => Url::fromRoute('rest.hrflow_application.GET', ['tracking_number' => $application->trackingNumber], ['absolute' => TRUE])->toString(),
        'html' => Url::fromRoute('hrflow_workflow.application', ['application' => $application->trackingNumber], ['absolute' => TRUE])->toString(),
      ],
    ];
  }

  /**
   * Full representation: summary, route, decisions and filtered data.
   */
  public function full(Application $application, AccountInterface $account): array {
    $result = $this->summary($application, $account);
    $result['route'] = $this->workflow->route($application);
    $result['decisions'] = array_map(fn($d) => [
      'stage' => $d->stage,
      'decision' => $d->decision,
      'to_stage' => $d->to_stage,
      'reviewer' => $d->reviewer,
      'comment' => $d->comment,
      'created' => gmdate('c', (int) $d->created),
    ], $this->repository->decisions($application->sid));

    $data = $this->renderer->data($application, $account);
    // Replace file IDs with access-checked download links.
    $submission = $this->renderer->submission($application);
    foreach (array_keys($submission ? $this->renderer->fileElements($submission) : []) as $key) {
      unset($data[$key]);
    }
    $result['documents'] = array_map(static fn($doc) => [
      'field' => $doc['key'],
      'filename' => $doc['filename'],
      'size' => $doc['size'],
      'href' => $doc['url']->setAbsolute()->toString(),
    ], $this->renderer->documents($application, $account));
    $result['data'] = $data;
    return $result;
  }

}
