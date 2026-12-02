<?php

declare(strict_types=1);

namespace Drupal\Tests\hrflow_workflow\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\user\Traits\UserCreationTrait;
use Drupal\hrflow_workflow\Application;
use Drupal\hrflow_workflow\WorkflowException;
use Drupal\taxonomy\Entity\Term;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests decisions, concurrency and row-level access against a database.
 */
#[Group('hrflow')]
#[RunTestsInSeparateProcesses]
final class WorkflowPersistenceTest extends KernelTestBase {

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system', 'user', 'field', 'text', 'filter', 'file', 'path', 'path_alias', 'taxonomy', 'views',
    'webform', 'hrflow_core', 'hrflow_audit', 'hrflow_security', 'hrflow_workflow',
  ];

  /**
   * Set up.
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('taxonomy_term');
    $this->installSchema('hrflow_audit', ['hrflow_audit_log']);
    $this->installSchema('hrflow_workflow', ['hrflow_application', 'hrflow_application_decision']);
    $this->installConfig(['hrflow_core', 'hrflow_security']);
    $this->config('hrflow_workflow.settings')->setData(['finance_threshold' => 2000, 'rejection_comment_min_length' => 10])->save();
    // Reserve uid 1 so test users are not super users.
    $this->createUser();
  }

  /**
   * Inserts application.
   */
  private function insertApplication(int $sid, int $uid, int $department, string $stage = 'hr_review', int $equipment = 1000): Application {
    $this->container->get('database')->insert('hrflow_application')->fields([
      'sid' => $sid,
      'tracking_number' => sprintf('HRF-2026-AAAA%02d-0', $sid),
      'webform_id' => 'employee_onboarding',
      'uid' => $uid,
      'applicant_name' => 'Test Person',
      'department' => $department,
      'equipment_total' => $equipment,
      'stage' => $stage,
      'submitted' => 1,
      'changed' => 1,
    ])->execute();
    return $this->container->get('hrflow_workflow.repository')->load($sid);
  }

  /**
   * Tests decision flow and concurrency.
   */
  public function testDecisionFlowAndConcurrency(): void {
    $applicant = $this->createUser(['view own hrflow applications']);
    $hr = $this->createUser(['decide hrflow hr review', 'view any hrflow application']);
    $application = $this->insertApplication(1, (int) $applicant->id(), 7, 'hr_review', 3000);
    $workflow = $this->container->get('hrflow_workflow.manager');

    $updated = $workflow->decide($application, 'approve', $hr);
    $this->assertSame('manager_review', $updated->stage);
    $this->assertCount(1, $this->container->get('hrflow_workflow.repository')->decisions(1));
    $this->assertSame('1', (string) $this->container->get('database')->query("SELECT COUNT(*) FROM {hrflow_audit_log} WHERE action = 'application.decision'")->fetchField());

    // A second reviewer acting on the stale snapshot loses the race.
    $hr2 = $this->createUser(['decide hrflow hr review', 'decide hrflow manager review', 'view any hrflow application', 'administer hrflow']);
    $this->expectException(WorkflowException::class);
    $this->container->get('hrflow_workflow.repository')->recordDecision($application, 'approve', 'manager_review', (int) $hr2->id(), '');
  }

  /**
   * Tests segregation of duties.
   */
  public function testSegregationOfDuties(): void {
    $self_reviewer = $this->createUser(['decide hrflow hr review', 'view any hrflow application', 'view own hrflow applications']);
    $application = $this->insertApplication(2, (int) $self_reviewer->id(), 7);
    $this->assertFalse($this->container->get('hrflow_workflow.access')->canDecide($application, $self_reviewer));
  }

  /**
   * Tests row level access for managers.
   */
  public function testRowLevelAccessForManagers(): void {
    // The vocabulary and user department field come from hrflow_core config.
    $it = Term::create(['vid' => 'hrflow_department', 'name' => 'IT']);
    $it->save();
    $finance = Term::create(['vid' => 'hrflow_department', 'name' => 'Finance']);
    $finance->save();

    $employee = $this->createUser(['view own hrflow applications']);
    $this->insertApplication(10, (int) $employee->id(), (int) $it->id());
    $this->insertApplication(11, 999, (int) $it->id());
    $this->insertApplication(12, 999, (int) $finance->id());

    $manager = $this->createUser(['view department hrflow applications']);
    $manager->set('field_hrflow_department', $it->id())->save();
    $nobody = $this->createUser([]);
    $hr = $this->createUser(['view any hrflow application']);

    $visible = function ($account): array {
      return array_map('intval', $this->container->get('hrflow_workflow.repository')->accessibleQuery($account)->fields('a', ['sid'])->orderBy('sid')->execute()->fetchCol());
    };
    $this->assertSame([10], $visible($employee));
    $this->assertSame([10, 11], $visible($manager));
    $this->assertSame([], $visible($nobody));
    $this->assertSame([10, 11, 12], $visible($hr));
  }

}
