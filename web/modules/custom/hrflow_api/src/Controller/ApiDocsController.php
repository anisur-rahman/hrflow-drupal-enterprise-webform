<?php

declare(strict_types=1);

namespace Drupal\hrflow_api\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\DependencyInjection\AutowireTrait;
use Drupal\Component\Serialization\Yaml;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Human-readable API documentation and the OpenAPI document.
 */
final class ApiDocsController extends ControllerBase {

  use AutowireTrait;

  public function __construct(
    private readonly RequestStack $requestStack,
  ) {}

  /**
   * Parsed OpenAPI specification.
   */
  private function spec(): array {
    return Yaml::decode(file_get_contents(dirname(__DIR__, 2) . '/openapi.yml'));
  }

  /**
   * Documentation page.
   */
  public function page(): array {
    $endpoints = [];
    foreach ($this->spec()['paths'] as $path => $methods) {
      foreach ($methods as $method => $operation) {
        $endpoints[] = [
          'method' => strtoupper($method),
          'path' => $path,
          'summary' => $operation['summary'] ?? '',
          'description' => $operation['description'] ?? '',
          'responses' => array_map(static fn($code, $r) => ['code' => $code, 'description' => $r['description'] ?? ''], array_keys($operation['responses']), $operation['responses']),
        ];
      }
    }
    return [
      '#theme' => 'hrflow_api_docs',
      '#endpoints' => $endpoints,
      '#description' => $this->spec()['info']['description'] ?? '',
      '#base_url' => $this->requestStack->getCurrentRequest()->getSchemeAndHttpHost(),
    ];
  }

  /**
   * OpenAPI 3 document as JSON.
   */
  public function openapi(): JsonResponse {
    return new JsonResponse($this->spec());
  }

}
