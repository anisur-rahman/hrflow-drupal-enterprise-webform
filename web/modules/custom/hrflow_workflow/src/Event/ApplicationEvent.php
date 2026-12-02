<?php

declare(strict_types=1);

namespace Drupal\hrflow_workflow\Event;

use Drupal\Core\Session\AccountInterface;
use Drupal\hrflow_workflow\Application;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Dispatched when an application is submitted or changes stage.
 */
final class ApplicationEvent extends Event {

  public const SUBMITTED = 'hrflow.application.submitted';
  public const TRANSITIONED = 'hrflow.application.transitioned';

  public function __construct(
    public readonly Application $application,
    public readonly AccountInterface $actor,
    public readonly ?string $fromStage = NULL,
    public readonly ?string $decision = NULL,
    public readonly string $comment = '',
  ) {}

}
