<?php

declare(strict_types=1);

namespace Drupal\hrflow_notify\EventSubscriber;

use Drupal\hrflow_notify\Notifier;
use Drupal\hrflow_workflow\Event\ApplicationEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Sends notifications for workflow events.
 */
final class NotificationSubscriber implements EventSubscriberInterface {

  public function __construct(
    private readonly Notifier $notifier,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [
      ApplicationEvent::SUBMITTED => ['onSubmitted'],
      ApplicationEvent::TRANSITIONED => ['onTransitioned'],
    ];
  }

  /**
   * Reacts to the "submitted" event.
   */
  public function onSubmitted(ApplicationEvent $event): void {
    $this->notifier->notifyApplicant($event->application, 'applicant_submitted');
    $this->notifier->notifyReviewers($event->application);
  }

  /**
   * Reacts to the "transitioned" event.
   */
  public function onTransitioned(ApplicationEvent $event): void {
    $this->notifier->notifyApplicant($event->application, 'applicant_status', [
      'decision' => $event->decision,
      'comment' => $event->decision === 'reject' ? $event->comment : '',
    ]);
    $this->notifier->notifyReviewers($event->application);
  }

}
