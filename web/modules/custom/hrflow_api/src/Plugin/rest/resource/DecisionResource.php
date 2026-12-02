<?php

declare(strict_types=1);

namespace Drupal\hrflow_api\Plugin\rest\resource;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\hrflow_workflow\WorkflowException;
use Drupal\rest\Attribute\RestResource;
use Drupal\rest\ModifiedResourceResponse;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * POST /api/hrflow/v1/applications/{tracking_number}/decisions.
 *
 * Body: {"decision": "approve"|"reject", "comment": "..."}.
 */
#[RestResource(
  id: 'hrflow_application_decision',
  label: new TranslatableMarkup('HRFlow application decision'),
  uri_paths: [
    'create' => '/api/hrflow/v1/applications/{tracking_number}/decisions',
  ],
)]
final class DecisionResource extends ApplicationResourceBase {

  /**
   * Records a workflow decision.
   */
  public function post(string $tracking_number, mixed $data = NULL): ModifiedResourceResponse {
    $this->rateLimiter->hit();
    $application = $this->loadViewable($tracking_number);
    if (!is_array($data) || !in_array($data['decision'] ?? NULL, ['approve', 'reject'], TRUE)) {
      throw new BadRequestHttpException('Body must be JSON: {"decision": "approve"|"reject", "comment": "..."}.');
    }
    if (!$this->access->canDecide($application, $this->currentUser)) {
      $this->audit('api.decision_denied', 'API decision denied.', $application);
      throw new AccessDeniedHttpException('You may not decide on this application at its current stage.');
    }
    try {
      $updated = $this->workflow->decide($application, $data['decision'], $this->currentUser, (string) ($data['comment'] ?? ''));
    }
    catch (WorkflowException $e) {
      $status = str_contains($e->getMessage(), 'updated by someone else') ? ConflictHttpException::class : BadRequestHttpException::class;
      throw new $status($e->getMessage());
    }
    return new ModifiedResourceResponse($this->normalizer->full($updated, $this->currentUser), 200);
  }

}
