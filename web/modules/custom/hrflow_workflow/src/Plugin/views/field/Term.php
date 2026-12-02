<?php

declare(strict_types=1);

namespace Drupal\hrflow_workflow\Plugin\views\field;

use Drupal\views\Attribute\ViewsField;
use Drupal\views\Plugin\views\field\FieldPluginBase;
use Drupal\views\ResultRow;

/**
 * Renders a department/division term ID as its name (no extra joins).
 */
#[ViewsField('hrflow_term')]
final class Term extends FieldPluginBase {

  /**
   * {@inheritdoc}
   */
  public function render(ResultRow $values) {
    return $this->sanitizeValue(\Drupal::service('hrflow_core.department_catalog')->label($this->getValue($values)));
  }

}
