<?php

declare(strict_types=1);

namespace Drupal\hrflow_reports;

use Drupal\Core\Session\AccountInterface;
use Drupal\hrflow_core\DepartmentCatalog;
use Drupal\hrflow_security\FieldAccessPolicy;
use Drupal\hrflow_workflow\Application;
use Drupal\hrflow_workflow\ApplicationAccess;
use Drupal\hrflow_workflow\ApplicationRepository;
use Drupal\hrflow_workflow\WorkflowManager;

/**
 * Builds CSV rows for applications the account may see.
 */
class CsvExporter {

  public const RESTRICTED = '[restricted]';

  public function __construct(
    private readonly ApplicationRepository $repository,
    private readonly ApplicationAccess $access,
    private readonly FieldAccessPolicy $fieldPolicy,
    private readonly WorkflowManager $workflow,
    private readonly DepartmentCatalog $departments,
  ) {}

  /**
   * Column key => header label.
   */
  public function columns(): array {
    return [
      'tracking_number' => 'Tracking number',
      'applicant_name' => 'Applicant',
      'job_title' => 'Job title',
      'department' => 'Department',
      'division' => 'Division',
      'employment_category' => 'Category',
      'start_date' => 'Start date',
      'stage' => 'Stage',
      'submitted' => 'Submitted (UTC)',
      'equipment_total' => 'Equipment total (USD)',
      'benefits_monthly_total' => 'Monthly benefits (USD)',
    ];
  }

  /**
   * Applications matching the filters, with row-level access applied.
   *
   * @return \Drupal\hrflow_workflow\Application[]
   *   Applications.
   */
  public function applications(AccountInterface $account, array $filters): array {
    $query = $this->repository->accessibleQuery($account)->fields('a');
    if (!empty($filters['stage']) && isset($this->workflow->stages()[$filters['stage']])) {
      $query->condition('a.stage', $filters['stage']);
    }
    if (!empty($filters['department'])) {
      $query->condition('a.department', (int) $filters['department']);
    }
    if (!empty($filters['from']) && ($from = strtotime($filters['from'] . ' 00:00:00 UTC'))) {
      $query->condition('a.submitted', $from, '>=');
    }
    if (!empty($filters['to']) && ($to = strtotime($filters['to'] . ' 23:59:59 UTC'))) {
      $query->condition('a.submitted', $to, '<=');
    }
    $query->orderBy('a.submitted', 'DESC');
    return array_map([Application::class, 'fromRecord'], $query->execute()->fetchAll());
  }

  /**
   * One CSV row, with field-level restrictions applied per row.
   */
  public function row(Application $application, AccountInterface $account): array {
    $is_owner = $this->access->isOwner($application, $account);
    $money = fn(string $key, float|int $value) => $this->fieldPolicy->canViewField($key, $account, $is_owner) ? number_format((float) $value, 2, '.', '') : self::RESTRICTED;
    $row = [
      $application->trackingNumber,
      $application->applicantName,
      $application->jobTitle,
      $this->departments->label($application->department),
      $this->departments->label($application->division),
      $application->employmentCategory,
      $application->startDate,
      $this->workflow->stageLabel($application->stage),
      gmdate('Y-m-d H:i', $application->submitted),
      $money('equipment_total', $application->equipmentTotal),
      $money('benefits_monthly_total', $application->benefitsMonthlyTotal),
    ];
    return array_map([self::class, 'sanitizeCell'], $row);
  }

  /**
   * Neutralizes spreadsheet formula injection (CWE-1236).
   */
  public static function sanitizeCell(mixed $value): string {
    $value = (string) $value;
    if ($value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], TRUE) && !is_numeric($value)) {
      return "'" . $value;
    }
    return $value;
  }

}
