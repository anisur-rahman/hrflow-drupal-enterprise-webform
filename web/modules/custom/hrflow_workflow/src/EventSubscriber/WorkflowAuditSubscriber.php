<?php

declare(strict_types=1);

namespace Drupal\hrflow_workflow\EventSubscriber;

use Drupal\hrflow_audit\AuditLogger;
use Drupal\hrflow_workflow\Event\ApplicationEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Writes workflow events to the audit trail.
 */
final class WorkflowAuditSubscriber implements EventSubscriberInterface {

  public function __construct(
    private readonly AuditLogger $auditLogger,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [
      ApplicationEvent::SUBMITTED => ['onSubmitted', 100],
      ApplicationEvent::TRANSITIONED => ['onTransitioned', 100],
    ];
  }

  /**
   * Reacts to the "submitted" event.
   */
  public function onSubmitted(ApplicationEvent $event): void {
    $this->auditLogger->log('application.submitted', 'Onboarding application submitted; workflow started at HR review.', $this->target($event), [
      'stage' => $event->application->stage,
    ]);
  }

  /**
   * Reacts to the "transitioned" event.
   */
  public function onTransitioned(ApplicationEvent $event): void {
    $this->auditLogger->log('application.decision', sprintf('Decision "%s" at %s; moved to %s.', $event->decision, $event->fromStage, $event->application->stage), $this->target($event), [
      'decision' => $event->decision,
      'from' => $event->fromStage,
      'to' => $event->application->stage,
      // Reviewer comments can contain personal details; record only length.
      'comment_length' => mb_strlen($event->comment),
    ]);
  }

  /**
   * Target.
   */
  private function target(ApplicationEvent $event): array {
    return [
      'type' => 'hrflow_application',
      'id' => $event->application->sid,
      'tracking_number' => $event->application->trackingNumber,
    ];
  }

}
