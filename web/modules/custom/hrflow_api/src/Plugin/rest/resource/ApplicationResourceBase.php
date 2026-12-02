<?php

declare(strict_types=1);

namespace Drupal\hrflow_api\Plugin\rest\resource;

use Drupal\Core\Session\AccountProxyInterface;
use Drupal\hrflow_api\ApplicationNormalizer;
use Drupal\hrflow_api\RateLimiter;
use Drupal\hrflow_audit\AuditLogger;
use Drupal\hrflow_core\TrackingNumberGenerator;
use Drupal\hrflow_workflow\Application;
use Drupal\hrflow_workflow\ApplicationAccess;
use Drupal\hrflow_workflow\ApplicationRepository;
use Drupal\hrflow_workflow\WorkflowManager;
use Drupal\rest\Plugin\ResourceBase;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Shared plumbing for HRFlow REST resources.
 */
abstract class ApplicationResourceBase extends ResourceBase {

  public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition,
    array $serializer_formats,
    LoggerInterface $logger,
    protected AccountProxyInterface $currentUser,
    protected ApplicationRepository $repository,
    protected ApplicationAccess $access,
    protected WorkflowManager $workflow,
    protected ApplicationNormalizer $normalizer,
    protected RateLimiter $rateLimiter,
    protected AuditLogger $auditLogger,
    protected RequestStack $requestStack,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition, $serializer_formats, $logger);
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->getParameter('serializer.formats'),
      $container->get('logger.factory')->get('hrflow_api'),
      $container->get('current_user'),
      $container->get('hrflow_workflow.repository'),
      $container->get('hrflow_workflow.access'),
      $container->get('hrflow_workflow.manager'),
      $container->get('hrflow_api.serializer'),
      $container->get('hrflow_api.rate_limiter'),
      $container->get('hrflow_audit.logger'),
      $container->get('request_stack'),
    );
  }

  /**
   * Loads an application the current user may view, or 404s.
   *
   * Unauthorized and nonexistent applications both return 404 so the API
   * cannot be used to discover which tracking numbers exist.
   */
  protected function loadViewable(string $tracking_number): Application {
    $number = TrackingNumberGenerator::normalize($tracking_number);
    $application = TrackingNumberGenerator::isValid($number) ? $this->repository->loadByTrackingNumber($number) : NULL;
    if (!$application || !$this->access->canView($application, $this->currentUser)) {
      throw new NotFoundHttpException('Application not found.');
    }
    return $application;
  }

  /**
   * Audits an API call.
   */
  protected function audit(string $action, string $message, ?Application $application = NULL, array $context = []): void {
    $target = $application ? ['type' => 'hrflow_application', 'id' => $application->sid, 'tracking_number' => $application->trackingNumber] : ['type' => 'api'];
    $this->auditLogger->log($action, $message, $target, $context);
  }

}
