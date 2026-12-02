<?php

declare(strict_types=1);

namespace Drupal\hrflow_dashboard\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\DependencyInjection\AutowireTrait;
use Drupal\hrflow_core\DepartmentCatalog;
use Drupal\hrflow_core\OnboardingCalculator;

/**
 * Departments directory and the equipment/benefits catalog.
 */
final class DirectoryController extends ControllerBase {

  use AutowireTrait;

  public function __construct(
    private readonly DepartmentCatalog $departments,
    private readonly OnboardingCalculator $calculator,
  ) {}

  /**
   * Departments, their divisions and managers.
   */
  public function departments(): array {
    $user_storage = $this->entityTypeManager()->getStorage('user');
    $items = [];
    foreach ($this->departments->departments() as $tid => $name) {
      $managers = array_map(static fn($u) => $u->getDisplayName(), $user_storage->loadMultiple($this->departments->managerIds($tid)));
      $items[] = [
        'name' => $name,
        'divisions' => array_values($this->departments->divisions($tid)),
        'managers' => array_values($managers),
      ];
    }
    return [
      '#theme' => 'hrflow_departments',
      '#departments' => $items,
      '#cache' => ['tags' => ['taxonomy_term_list:hrflow_department', 'user_list']],
    ];
  }

  /**
   * Prices used by the calculator, rendered from configuration.
   */
  public function catalog(): array {
    $settings = $this->calculator->settings();
    $equipment = [];
    foreach ($settings['equipment']['items'] ?? [] as $item) {
      $equipment[] = ['label' => $item['label'], 'price' => OnboardingCalculator::money((int) $item['price'])];
    }
    $equipment[] = ['label' => $this->t('External monitor (each, up to @max)', ['@max' => $settings['equipment']['monitor_max'] ?? 0]), 'price' => OnboardingCalculator::money((int) ($settings['equipment']['monitor_price'] ?? 0))];
    $equipment[] = ['label' => $this->t('Home office kit (remote employees)'), 'price' => OnboardingCalculator::money((int) ($settings['equipment']['home_office_kit_price'] ?? 0))];
    $benefits = [];
    foreach ($this->calculator->medicalOptions() as $key => $label) {
      $benefits[] = ['label' => $label, 'price' => OnboardingCalculator::money((int) ($settings['benefits']['medical'][$key] ?? 0))];
    }
    foreach (['dental' => $this->t('Dental'), 'vision' => $this->t('Vision'), 'supplemental_life' => $this->t('Supplemental life insurance')] as $key => $label) {
      $benefits[] = ['label' => $label, 'price' => OnboardingCalculator::money((int) ($settings['benefits'][$key] ?? 0))];
    }
    return [
      '#theme' => 'hrflow_catalog',
      '#equipment' => $equipment,
      '#benefits' => $benefits,
      '#threshold' => OnboardingCalculator::money((int) ($settings['equipment']['justification_threshold'] ?? 0)),
      '#fsa_max' => OnboardingCalculator::money((int) ($settings['benefits']['fsa_annual_max'] ?? 0)),
      '#cache' => ['tags' => ['config:hrflow_core.settings']],
    ];
  }

}
