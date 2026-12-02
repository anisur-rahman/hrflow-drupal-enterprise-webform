<?php

declare(strict_types=1);

namespace Drupal\hrflow_api\Plugin\rest\resource;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\hrflow_workflow\Application;
use Drupal\rest\Attribute\RestResource;
use Drupal\rest\ModifiedResourceResponse;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * GET /api/hrflow/v1/applications?stage=&department=&page=&per_page=.
 */
#[RestResource(
  id: 'hrflow_application_collection',
  label: new TranslatableMarkup('HRFlow application collection'),
  uri_paths: [
    'canonical' => '/api/hrflow/v1/applications',
  ],
)]
final class ApplicationCollectionResource extends ApplicationResourceBase {

  /**
   * Lists applications the user may view, newest first.
   */
  public function get(): ModifiedResourceResponse {
    $this->rateLimiter->hit();
    $query_params = $this->requestStack->getCurrentRequest()->query;
    $page = max(0, (int) $query_params->get('page', 0));
    $per_page = (int) $query_params->get('per_page', 25);
    if ($per_page < 1 || $per_page > 100) {
      throw new BadRequestHttpException('per_page must be between 1 and 100.');
    }
    $query = $this->repository->accessibleQuery($this->currentUser)->fields('a');
    if ($stage = (string) $query_params->get('stage', '')) {
      if (!isset($this->workflow->stages()[$stage])) {
        throw new BadRequestHttpException('Unknown stage.');
      }
      $query->condition('a.stage', $stage);
    }
    if ($department = (int) $query_params->get('department', 0)) {
      $query->condition('a.department', $department);
    }
    $total = (int) (clone $query)->countQuery()->execute()->fetchField();
    $records = $query->orderBy('a.submitted', 'DESC')->orderBy('a.sid', 'DESC')->range($page * $per_page, $per_page)->execute()->fetchAll();
    $items = array_map(fn($r) => $this->normalizer->summary(Application::fromRecord($r), $this->currentUser), $records);
    $this->audit('api.application_list', sprintf('Listed %d application(s) via API.', count($items)), NULL, ['page' => $page, 'stage' => $stage]);
    return new ModifiedResourceResponse([
      'total' => $total,
      'page' => $page,
      'per_page' => $per_page,
      'items' => $items,
    ], 200, ['Cache-Control' => 'no-store, private']);
  }

}
