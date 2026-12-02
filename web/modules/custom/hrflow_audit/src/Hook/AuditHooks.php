<?php

declare(strict_types=1);

namespace Drupal\hrflow_audit\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Session\AccountInterface;
use Drupal\hrflow_audit\AuditLogger;
use Drupal\user\UserInterface;

/**
 * Hook implementations for HRFlow Audit.
 */
final class AuditHooks {

  public function __construct(
    private readonly AuditLogger $logger,
  ) {}

  /**
   * Implements hook_user_login().
   */
  #[Hook('user_login')]
  public function userLogin(UserInterface $account): void {
    $this->logger->log('user.login', 'User signed in.', ['type' => 'user', 'id' => $account->id()]);
  }

  /**
   * Implements hook_user_logout().
   */
  #[Hook('user_logout')]
  public function userLogout(AccountInterface $account): void {
    $this->logger->log('user.logout', 'User signed out.', ['type' => 'user', 'id' => $account->id()]);
  }

  /**
   * Implements hook_user_update() to record role changes.
   */
  #[Hook('user_update')]
  public function userUpdate(UserInterface $account): void {
    $original = $account->original ?? NULL;
    if ($original instanceof UserInterface && $original->getRoles() !== $account->getRoles()) {
      $this->logger->log('user.roles_changed', 'User roles changed.', ['type' => 'user', 'id' => $account->id()], [
        'from' => array_values($original->getRoles(TRUE)),
        'to' => array_values($account->getRoles(TRUE)),
      ]);
    }
  }

  /**
   * Implements hook_views_data().
   */
  #[Hook('views_data')]
  public function viewsData(): array {
    $data['hrflow_audit_log']['table'] = [
      'group' => t('HRFlow audit'),
      'base' => [
        'field' => 'id',
        'title' => t('HRFlow audit log'),
        'help' => t('Hash-chained security audit events.'),
      ],
    ];
    $data['hrflow_audit_log']['id'] = [
      'title' => t('Event ID'),
      'field' => ['id' => 'numeric'],
      'sort' => ['id' => 'standard'],
      'filter' => ['id' => 'numeric'],
    ];
    $data['hrflow_audit_log']['created'] = [
      'title' => t('Time'),
      'field' => ['id' => 'date'],
      'sort' => ['id' => 'date'],
      'filter' => ['id' => 'date'],
    ];
    $data['hrflow_audit_log']['uid'] = [
      'title' => t('User'),
      'field' => ['id' => 'numeric'],
      'filter' => ['id' => 'numeric'],
      'relationship' => [
        'base' => 'users_field_data',
        'base field' => 'uid',
        'id' => 'standard',
        'label' => t('Audit user'),
      ],
    ];
    foreach ([
      'username' => t('User name (snapshot)'),
      'ip' => t('IP address'),
      'action' => t('Action'),
      'target_type' => t('Target type'),
      'target_id' => t('Target ID'),
      'tracking_number' => t('Tracking number'),
      'message' => t('Message'),
      'hash' => t('Hash'),
    ] as $column => $title) {
      $data['hrflow_audit_log'][$column] = [
        'title' => $title,
        'field' => ['id' => 'standard'],
        'sort' => ['id' => 'standard'],
        'filter' => ['id' => 'string'],
        'argument' => ['id' => 'string'],
      ];
    }
    return $data;
  }

}
