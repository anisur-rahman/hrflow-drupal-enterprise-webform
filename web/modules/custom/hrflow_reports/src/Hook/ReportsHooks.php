<?php

declare(strict_types=1);

namespace Drupal\hrflow_reports\Hook;

use Drupal\Core\Hook\Attribute\Hook;

/**
 * Hook implementations for HRFlow Reports.
 */
final class ReportsHooks {

  /**
   * Implements hook_theme().
   */
  #[Hook('theme')]
  public function theme(): array {
    return [
      'hrflow_application_pdf' => [
        'variables' => [
          'summary' => [],
          'progress' => [],
          'decisions' => [],
          'details' => [],
          'generated' => NULL,
          'generated_by' => NULL,
        ],
      ],
    ];
  }

}
