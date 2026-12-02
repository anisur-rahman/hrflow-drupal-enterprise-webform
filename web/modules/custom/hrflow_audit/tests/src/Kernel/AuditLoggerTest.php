<?php

declare(strict_types=1);

namespace Drupal\Tests\hrflow_audit\Kernel;

use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the hash-chained audit log against a real database.
 */
#[Group('hrflow')]
#[RunTestsInSeparateProcesses]
final class AuditLoggerTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'views', 'hrflow_audit'];

  /**
   * Set up.
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installSchema('hrflow_audit', ['hrflow_audit_log']);
  }

  /**
   * Tests chain detects tampering.
   */
  public function testChainDetectsTampering(): void {
    $logger = $this->container->get('hrflow_audit.logger');
    $logger->log('application.submitted', 'Submitted.', ['type' => 'hrflow_application', 'id' => 1, 'tracking_number' => 'HRF-2026-AAAAAA-0']);
    $second = $logger->log('application.decision', 'Approved.', ['type' => 'hrflow_application', 'id' => 1], ['decision' => 'approve']);
    $logger->log('report.csv_exported', 'Exported.');
    $this->assertSame(['ok' => TRUE, 'checked' => 3, 'first_bad_id' => NULL], $logger->verify());

    $database = $this->container->get('database');

    // Editing history is detected...
    $database->update('hrflow_audit_log')->fields(['message' => 'Rejected.'])->condition('id', $second)->execute();
    $this->assertSame($second, $logger->verify()['first_bad_id']);

    // ...and so is deleting a row.
    $database->update('hrflow_audit_log')->fields(['message' => 'Approved.'])->condition('id', $second)->execute();
    $this->assertNull($logger->verify()['first_bad_id']);
    $database->delete('hrflow_audit_log')->condition('id', $second)->execute();
    $this->assertFalse($logger->verify()['ok']);
  }

}
