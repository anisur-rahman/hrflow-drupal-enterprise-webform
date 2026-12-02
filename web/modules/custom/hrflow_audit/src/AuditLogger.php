<?php

declare(strict_types=1);

namespace Drupal\hrflow_audit;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Lock\LockBackendInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Writes and verifies the hash-chained audit trail.
 *
 * Each row's hash covers its own fields plus the previous row's hash, so any
 * edit, deletion or reordering of historic rows breaks verification
 * (`drush hrflow:audit-verify`). Callers must never put submission field
 * values (PII) into the message or context; use IDs and tracking numbers.
 */
class AuditLogger {

  public function __construct(
    private readonly Connection $database,
    private readonly AccountProxyInterface $currentUser,
    private readonly RequestStack $requestStack,
    private readonly TimeInterface $time,
    private readonly LockBackendInterface $lock,
  ) {}

  /**
   * Records an audit event and returns its ID.
   */
  public function log(string $action, string $message, array $target = [], array $context = []): int {
    $request = $this->requestStack->getCurrentRequest();
    $row = [
      'created' => $this->time->getCurrentTime(),
      'uid' => (int) $this->currentUser->id(),
      'username' => mb_substr((string) $this->currentUser->getAccountName(), 0, 60),
      'ip' => (string) ($request?->getClientIp() ?? 'cli'),
      'action' => mb_substr($action, 0, 64),
      'target_type' => (string) ($target['type'] ?? ''),
      'target_id' => (string) ($target['id'] ?? ''),
      'tracking_number' => (string) ($target['tracking_number'] ?? ''),
      'message' => mb_substr($message, 0, 512),
      'context' => $context ? json_encode($context, JSON_UNESCAPED_SLASHES) : NULL,
    ];

    // Serialize writers so the chain cannot fork under concurrency.
    $acquired = $this->lock->acquire('hrflow_audit_chain', 5);
    if (!$acquired) {
      $this->lock->wait('hrflow_audit_chain', 5);
      $acquired = $this->lock->acquire('hrflow_audit_chain', 5);
    }
    try {
      $row['prev_hash'] = (string) $this->database->query('SELECT [hash] FROM {hrflow_audit_log} ORDER BY [id] DESC LIMIT 1')->fetchField();
      $row['hash'] = self::hashRow($row);
      return (int) $this->database->insert('hrflow_audit_log')->fields($row)->execute();
    }
    finally {
      if ($acquired) {
        $this->lock->release('hrflow_audit_chain');
      }
    }
  }

  /**
   * Verifies the whole chain.
   *
   * @return array{ok: bool, checked: int, first_bad_id: int|null}
   *   Verification result.
   *
   * @phpstan-impure
   */
  public function verify(): array {
    $previous = '';
    $checked = 0;
    $result = $this->database->query('SELECT * FROM {hrflow_audit_log} ORDER BY [id] ASC');
    foreach ($result as $record) {
      $row = (array) $record;
      $checked++;
      if ($row['prev_hash'] !== $previous || !hash_equals($row['hash'], self::hashRow($row))) {
        return ['ok' => FALSE, 'checked' => $checked, 'first_bad_id' => (int) $row['id']];
      }
      $previous = $row['hash'];
    }
    return ['ok' => TRUE, 'checked' => $checked, 'first_bad_id' => NULL];
  }

  /**
   * Hash of the canonical row content.
   */
  public static function hashRow(array $row): string {
    $fields = ['created', 'uid', 'username', 'ip', 'action', 'target_type', 'target_id', 'tracking_number', 'message', 'context', 'prev_hash'];
    $canonical = [];
    foreach ($fields as $field) {
      $canonical[$field] = (string) ($row[$field] ?? '');
    }
    return hash('sha256', json_encode($canonical, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
  }

}
