<?php

declare(strict_types=1);

namespace Drupal\Tests\hrflow_workflow\Unit;

use Drupal\Core\Session\AccountInterface;
use Drupal\hrflow_workflow\Application;
use Drupal\hrflow_workflow\ApplicationAccess;
use Drupal\hrflow_workflow\ApplicationRepository;
use Drupal\hrflow_workflow\Event\ApplicationEvent;
use Drupal\hrflow_workflow\WorkflowException;
use Drupal\hrflow_workflow\WorkflowManager;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Tests the approval state machine rules.
 */
#[CoversClass(WorkflowManager::class)]
#[Group('hrflow')]
final class WorkflowManagerTest extends UnitTestCase {

  /**
   * Application.
   */
  private function application(string $stage, int $equipment): Application {
    return new Application(1, 'HRF-2026-AAAAAA-0', 5, 'A Sample', 'Engineer', 3, 4, 'employee', '2026-07-01', $equipment, 150.0, $stage, 0, 0);
  }

  /**
   * Manager.
   */
  private function manager(?ApplicationRepository $repository = NULL, bool $can_decide = TRUE, ?EventDispatcherInterface $dispatcher = NULL): WorkflowManager {
    $access = $this->createMock(ApplicationAccess::class);
    $access->method('canDecide')->willReturn($can_decide);
    $manager = new WorkflowManager(
      $repository ?? $this->createMock(ApplicationRepository::class),
      $access,
      $this->getConfigFactoryStub(['hrflow_workflow.settings' => ['finance_threshold' => 2000, 'rejection_comment_min_length' => 10]]),
      $dispatcher ?? $this->createMock(EventDispatcherInterface::class),
    );
    $manager->setStringTranslation($this->getStringTranslationStub());
    return $manager;
  }

  /**
   * Next stage provider.
   */
  public static function nextStageProvider(): array {
    return [
      'HR goes to manager' => ['hr_review', 5000, 'manager_review'],
      'manager, cheap equipment skips finance' => ['manager_review', 2000, 'it_provisioning'],
      'manager, expensive equipment needs finance' => ['manager_review', 2001, 'finance_review'],
      'finance goes to IT' => ['finance_review', 9000, 'it_provisioning'],
      'IT completes' => ['it_provisioning', 0, 'completed'],
    ];
  }

  /**
   * Tests next stage.
   */
  #[DataProvider('nextStageProvider')]
  public function testNextStage(string $from, int $equipment, string $expected): void {
    $this->assertSame($expected, $this->manager()->nextStage($this->application($from, $equipment)));
  }

  /**
   * Tests closed stages have no next stage.
   */
  public function testClosedStagesHaveNoNextStage(): void {
    $this->expectException(WorkflowException::class);
    $this->manager()->nextStage($this->application('completed', 0));
  }

  /**
   * Tests route includes finance only above threshold.
   */
  public function testRouteIncludesFinanceOnlyAboveThreshold(): void {
    $this->assertSame(['hr_review', 'manager_review', 'it_provisioning', 'completed'], $this->manager()->route($this->application('hr_review', 1700)));
    $this->assertSame(['hr_review', 'manager_review', 'finance_review', 'it_provisioning', 'completed'], $this->manager()->route($this->application('hr_review', 3650)));
  }

  /**
   * Tests decide requires permission.
   */
  public function testDecideRequiresPermission(): void {
    $this->expectException(WorkflowException::class);
    $this->manager(NULL, FALSE)->decide($this->application('hr_review', 0), 'approve', $this->createMock(AccountInterface::class));
  }

  /**
   * Tests rejection requires reason.
   */
  public function testRejectionRequiresReason(): void {
    $this->expectException(WorkflowException::class);
    $this->expectExceptionMessage('rejection reason');
    $this->manager()->decide($this->application('hr_review', 0), 'reject', $this->createMock(AccountInterface::class), ' short ');
  }

  /**
   * Tests unknown decision is rejected.
   */
  public function testUnknownDecisionIsRejected(): void {
    $this->expectException(WorkflowException::class);
    $this->manager()->decide($this->application('hr_review', 0), 'escalate', $this->createMock(AccountInterface::class));
  }

  /**
   * Tests approval persists and dispatches.
   */
  public function testApprovalPersistsAndDispatches(): void {
    $application = $this->application('manager_review', 3000);
    $updated = $this->application('finance_review', 3000);
    $actor = $this->createMock(AccountInterface::class);
    $actor->method('id')->willReturn(9);
    $repository = $this->createMock(ApplicationRepository::class);
    $repository->expects($this->once())->method('recordDecision')->with($application, 'approve', 'finance_review', 9, '')->willReturn($updated);
    $dispatcher = $this->createMock(EventDispatcherInterface::class);
    $dispatcher->expects($this->once())->method('dispatch')->with(
      $this->callback(fn(ApplicationEvent $e) => $e->fromStage === 'manager_review' && $e->application->stage === 'finance_review'),
      ApplicationEvent::TRANSITIONED,
    );
    $this->assertSame($updated, $this->manager($repository, TRUE, $dispatcher)->decide($application, 'approve', $actor));
  }

}
