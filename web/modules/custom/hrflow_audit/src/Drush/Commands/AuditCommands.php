<?php

declare(strict_types=1);

namespace Drupal\hrflow_audit\Drush\Commands;

use Drupal\hrflow_audit\AuditLogger;
use Drush\Attributes as CLI;
use Drush\Commands\AutowireTrait;
use Drush\Commands\DrushCommands;

/**
 * Drush commands for the audit trail.
 */
final class AuditCommands extends DrushCommands {

  use AutowireTrait;

  public function __construct(
    private readonly AuditLogger $auditLogger,
  ) {
    parent::__construct();
  }

  /**
   * Verifies the integrity of the hash-chained audit log.
   */
  #[CLI\Command(name: 'hrflow:audit-verify', aliases: ['hav'])]
  #[CLI\Usage(name: 'drush hrflow:audit-verify', description: 'Exit code 1 if any audit row was altered, removed or reordered.')]
  public function verify(): int {
    $result = $this->auditLogger->verify();
    if ($result['ok']) {
      $this->logger()->success(sprintf('Audit chain intact: %d events verified.', $result['checked']));
      return self::EXIT_SUCCESS;
    }
    $this->logger()->error(sprintf('Audit chain broken at event %d.', $result['first_bad_id']));
    return self::EXIT_FAILURE;
  }

}
