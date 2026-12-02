<?php

declare(strict_types=1);

namespace Drupal\hrflow_api\Hook;

use Drupal\Core\Hook\Attribute\Hook;

/**
 * Hook implementations for HRFlow API.
 */
final class ApiHooks {

  /**
   * Implements hook_theme().
   */
  #[Hook('theme')]
  public function theme(): array {
    return [
      'hrflow_api_docs' => [
        'variables' => ['endpoints' => [], 'description' => '', 'base_url' => ''],
      ],
    ];
  }

}
