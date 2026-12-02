<?php

declare(strict_types=1);

namespace Drupal\hrflow_dashboard\Hook;

use Drupal\Core\Hook\Attribute\Hook;

/**
 * Hook implementations for HRFlow Dashboards.
 */
final class DashboardHooks {

  /**
   * Implements hook_theme().
   */
  #[Hook('theme')]
  public function theme(): array {
    return [
      'hrflow_home' => ['variables' => ['cards' => [], 'authenticated' => FALSE, 'login_url' => NULL]],
      'hrflow_dashboard' => ['variables' => ['role' => NULL, 'scope' => NULL, 'stats' => [], 'stages' => [], 'queue_title' => NULL, 'queue' => [], 'all' => []]],
      'hrflow_stat_cards' => ['variables' => ['stats' => []]],
      'hrflow_departments' => ['variables' => ['departments' => []]],
      'hrflow_catalog' => ['variables' => ['equipment' => [], 'benefits' => [], 'threshold' => NULL, 'fsa_max' => NULL]],
    ];
  }

}
