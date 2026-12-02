<?php

declare(strict_types=1);

namespace Drupal\hrflow_workflow\ParamConverter;

use Drupal\Core\ParamConverter\ParamConverterInterface;
use Drupal\hrflow_core\TrackingNumberGenerator;
use Drupal\hrflow_workflow\ApplicationRepository;
use Symfony\Component\Routing\Route;

/**
 * Converts a tracking number route parameter into an Application.
 */
final class ApplicationConverter implements ParamConverterInterface {

  public function __construct(
    private readonly ApplicationRepository $repository,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function convert($value, $definition, $name, array $defaults) {
    $value = TrackingNumberGenerator::normalize((string) $value);
    return TrackingNumberGenerator::isValid($value) ? $this->repository->loadByTrackingNumber($value) : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function applies($definition, $name, Route $route) {
    return ($definition['type'] ?? NULL) === 'hrflow_application';
  }

}
