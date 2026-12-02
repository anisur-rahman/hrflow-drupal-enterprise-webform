<?php

declare(strict_types=1);

namespace Drupal\hrflow_workflow\Access;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Routing\Access\AccessInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\hrflow_audit\AuditLogger;
use Drupal\hrflow_workflow\Application;
use Drupal\hrflow_workflow\ApplicationAccess;
use Symfony\Component\Routing\Route;

/**
 * Route access check: _hrflow_application_access: 'view' | 'decide'.
 */
final class ApplicationAccessCheck implements AccessInterface {

  public function __construct(
    private readonly ApplicationAccess $access,
    private readonly AuditLogger $auditLogger,
  ) {}

  /**
   * Checks access to an application route.
   */
  public function access(Route $route, RouteMatchInterface $route_match, AccountInterface $account): AccessResultInterface {
    $application = $route_match->getParameter('application');
    if (!$application instanceof Application) {
      return AccessResult::neutral();
    }
    $operation = $route->getRequirement('_hrflow_application_access');
    $allowed = $operation === 'decide'
      ? $this->access->canDecide($application, $account)
      : $this->access->canView($application, $account);
    if (!$allowed && $account->isAuthenticated()) {
      $this->auditLogger->log('application.access_denied', sprintf('Denied %s access.', $operation), [
        'type' => 'hrflow_application',
        'id' => $application->sid,
        'tracking_number' => $application->trackingNumber,
      ]);
    }
    return AccessResult::allowedIf($allowed)
      ->cachePerUser()
      ->addCacheTags([$application->cacheTag()])
      ->setCacheMaxAge(0);
  }

}
