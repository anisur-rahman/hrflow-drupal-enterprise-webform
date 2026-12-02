<?php

declare(strict_types=1);

namespace Drupal\hrflow_api\Plugin\rest\resource;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\rest\Attribute\RestResource;
use Drupal\rest\ModifiedResourceResponse;

/**
 * GET /api/hrflow/v1/applications/{tracking_number}.
 */
#[RestResource(
  id: 'hrflow_application',
  label: new TranslatableMarkup('HRFlow application'),
  uri_paths: [
    'canonical' => '/api/hrflow/v1/applications/{tracking_number}',
  ],
)]
final class ApplicationResource extends ApplicationResourceBase {

  /**
   * Returns one application with field-level restrictions applied.
   */
  public function get(string $tracking_number): ModifiedResourceResponse {
    $this->rateLimiter->hit();
    $application = $this->loadViewable($tracking_number);
    $this->audit('api.application_read', 'Application read via API.', $application);
    return new ModifiedResourceResponse($this->normalizer->full($application, $this->currentUser), 200, ['Cache-Control' => 'no-store, private']);
  }

}
