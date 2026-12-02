<?php

declare(strict_types=1);

namespace Drupal\hrflow_workflow;

/**
 * Immutable snapshot of one row of {hrflow_application}.
 */
final class Application {

  public function __construct(
    public readonly int $sid,
    public readonly string $trackingNumber,
    public readonly int $uid,
    public readonly string $applicantName,
    public readonly string $jobTitle,
    public readonly int $department,
    public readonly int $division,
    public readonly string $employmentCategory,
    public readonly string $startDate,
    public readonly int $equipmentTotal,
    public readonly float $benefitsMonthlyTotal,
    public readonly string $stage,
    public readonly int $submitted,
    public readonly int $changed,
    public readonly ?int $closed = NULL,
  ) {}

  /**
   * Builds an instance from a database record.
   */
  public static function fromRecord(object|array $record): self {
    $r = (array) $record;
    return new self(
      (int) $r['sid'],
      (string) $r['tracking_number'],
      (int) $r['uid'],
      (string) $r['applicant_name'],
      (string) $r['job_title'],
      (int) $r['department'],
      (int) $r['division'],
      (string) $r['employment_category'],
      (string) $r['start_date'],
      (int) $r['equipment_total'],
      (float) $r['benefits_monthly_total'],
      (string) $r['stage'],
      (int) $r['submitted'],
      (int) $r['changed'],
      isset($r['closed']) ? (int) $r['closed'] : NULL,
    );
  }

  /**
   * Whether the application still awaits a decision.
   */
  public function isOpen(): bool {
    return !in_array($this->stage, WorkflowManager::TERMINAL_STAGES, TRUE);
  }

  /**
   * Cache tag for this application.
   */
  public function cacheTag(): string {
    return 'hrflow_application:' . $this->sid;
  }

}
