<?php

declare(strict_types=1);

namespace Drupal\hrflow_workflow\Plugin\views\filter;

use Drupal\views\Attribute\ViewsFilter;
use Drupal\views\Plugin\views\filter\InOperator;

/**
 * Filters by workflow stage.
 */
#[ViewsFilter('hrflow_stage')]
final class Stage extends InOperator {

  /**
   * {@inheritdoc}
   */
  public function getValueOptions() {
    if (!isset($this->valueOptions)) {
      $this->valueOptions = array_map('strval', \Drupal::service('hrflow_workflow.manager')->stages());
    }
    return $this->valueOptions;
  }

}
