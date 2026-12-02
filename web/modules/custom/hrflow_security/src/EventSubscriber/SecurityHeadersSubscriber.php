<?php

declare(strict_types=1);

namespace Drupal\hrflow_security\EventSubscriber;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Routing\AdminContext;
use Drupal\Core\Routing\RouteMatchInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Adds defense-in-depth security headers.
 */
final class SecurityHeadersSubscriber implements EventSubscriberInterface {

  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
    private readonly RouteMatchInterface $routeMatch,
    private readonly AdminContext $adminContext,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [KernelEvents::RESPONSE => ['onResponse', -10]];
  }

  /**
   * Sets headers on main responses.
   */
  public function onResponse(ResponseEvent $event): void {
    if (!$event->isMainRequest()) {
      return;
    }
    $headers = $event->getResponse()->headers;
    $headers->set('X-Content-Type-Options', 'nosniff');
    $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
    $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()');
    if (!$headers->has('X-Frame-Options')) {
      $headers->set('X-Frame-Options', 'SAMEORIGIN');
    }

    $route_name = (string) $this->routeMatch->getRouteName();
    $route = $this->routeMatch->getRouteObject();
    // Pages that display application data must never be stored by browsers
    // or shared proxies.
    if (str_starts_with($route_name, 'hrflow_') || str_starts_with($route_name, 'entity.webform_submission') || str_starts_with($route_name, 'rest.hrflow_')) {
      $headers->set('Cache-Control', 'no-store, private');
    }
    // Strict CSP on the front-end theme; the admin UI (Claro, CKEditor) is
    // left on Drupal defaults.
    $csp = (string) $this->configFactory->get('hrflow_security.settings')->get('content_security_policy');
    $content_type = (string) $headers->get('Content-Type');
    if ($csp !== '' && str_contains($content_type, 'text/html') && !($route && $this->adminContext->isAdminRoute($route))) {
      $headers->set('Content-Security-Policy', $csp);
    }
  }

}
