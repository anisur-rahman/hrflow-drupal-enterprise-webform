<?php

declare(strict_types=1);

namespace Drupal\hrflow_workflow\Plugin\views\field;

use Drupal\views\Attribute\ViewsField;
use Drupal\views\Plugin\views\field\FieldPluginBase;
use Drupal\views\ResultRow;

/**
 * Renders a workflow stage as an accessible status tag.
 */
#[ViewsField('hrflow_stage')]
final class Stage extends FieldPluginBase {

  /**
   * {@inheritdoc}
   */
  public function render(ResultRow $values) {
    $stage = (string) $this->getValue($values);
    $build = [
      '#theme' => 'hrflow_status_tag',
      '#stage' => $stage,
      '#label' => \Drupal::service('hrflow_workflow.manager')->stageLabel($stage),
    ];
    return $this->getRenderer()->render($build);
  }

}
