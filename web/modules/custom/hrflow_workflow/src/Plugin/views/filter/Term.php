<?php

declare(strict_types=1);

namespace Drupal\hrflow_workflow\Plugin\views\filter;

use Drupal\views\Attribute\ViewsFilter;
use Drupal\views\Plugin\views\filter\InOperator;

/**
 * Filters a term ID column by department or division.
 */
#[ViewsFilter('hrflow_term')]
final class Term extends InOperator {

  /**
   * {@inheritdoc}
   */
  public function getValueOptions() {
    if (!isset($this->valueOptions)) {
      $catalog = \Drupal::service('hrflow_core.department_catalog');
      $this->valueOptions = (int) ($this->definition['depth'] ?? 0) === 0 ? $catalog->departments() : $catalog->divisions();
    }
    return $this->valueOptions;
  }

}
