<?php

declare(strict_types=1);

namespace Drupal\hrflow_workflow;

/**
 * Thrown when a workflow transition is not allowed or cannot be applied.
 */
final class WorkflowException extends \RuntimeException {}
