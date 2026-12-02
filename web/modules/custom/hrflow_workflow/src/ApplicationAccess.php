<?php

declare(strict_types=1);

namespace Drupal\hrflow_workflow;

use Drupal\Core\Database\Query\SelectInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Session\AccountInterface;

/**
 * Record-level access rules for onboarding applications.
 */
class ApplicationAccess {

  /**
   * Department per user ID, cached for the request.
   */
  private array $departmentCache = [];

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * Whether the account may open the application.
   */
  public function canView(Application $application, AccountInterface $account): bool {
    if ($account->hasPermission('view any hrflow application')) {
      return TRUE;
    }
    if ($account->isAuthenticated() && (int) $account->id() === $application->uid && $account->hasPermission('view own hrflow applications')) {
      return TRUE;
    }
    return $account->hasPermission('view department hrflow applications')
      && $application->department > 0
      && $this->departmentOf($account) === $application->department;
  }

  /**
   * Whether the account may record a decision at the current stage.
   */
  public function canDecide(Application $application, AccountInterface $account): bool {
    $permission = WorkflowManager::STAGE_PERMISSIONS[$application->stage] ?? NULL;
    if (!$permission || !$account->hasPermission($permission)) {
      return FALSE;
    }
    // Segregation of duties: nobody approves their own onboarding.
    if ((int) $account->id() === $application->uid) {
      return FALSE;
    }
    if ($application->stage === 'manager_review' && !$account->hasPermission('administer hrflow')) {
      return $this->departmentOf($account) === $application->department;
    }
    return $this->canView($application, $account);
  }

  /**
   * Whether the account is the applicant.
   */
  public function isOwner(Application $application, AccountInterface $account): bool {
    return $account->isAuthenticated() && (int) $account->id() === $application->uid;
  }

  /**
   * Restricts a query on {hrflow_application} to rows the account may view.
   *
   * Used by hook_query_hrflow_application_access_alter() so Views
   * dashboards, CSV exports, counters and the REST collection all share
   * exactly the same row-level security as canView().
   */
  public function alterQuery(SelectInterface $query, AccountInterface $account): void {
    if ($account->hasPermission('view any hrflow application')) {
      return;
    }
    $alias = NULL;
    foreach ($query->getTables() as $table_alias => $info) {
      if (($info['table'] ?? NULL) === 'hrflow_application') {
        $alias = $table_alias;
        break;
      }
    }
    if ($alias === NULL) {
      return;
    }
    $or = $query->orConditionGroup();
    $granted = FALSE;
    if ($account->isAuthenticated() && $account->hasPermission('view own hrflow applications')) {
      $or->condition("$alias.uid", (int) $account->id());
      $granted = TRUE;
    }
    $department = $this->departmentOf($account);
    if ($department && $account->hasPermission('view department hrflow applications')) {
      $or->condition("$alias.department", $department);
      $granted = TRUE;
    }
    if (!$granted) {
      $query->alwaysFalse();
      return;
    }
    $query->condition($or);
  }

  /**
   * The department term ID on a user account, or 0.
   */
  public function departmentOf(AccountInterface $account): int {
    $uid = (int) $account->id();
    if (!$uid) {
      return 0;
    }
    if (!isset($this->departmentCache[$uid])) {
      $user = $this->entityTypeManager->getStorage('user')->load($uid);
      $this->departmentCache[$uid] = ($user && $user->hasField('field_hrflow_department')) ? (int) $user->get('field_hrflow_department')->target_id : 0;
    }
    return $this->departmentCache[$uid];
  }

}
