<?php

declare(strict_types=1);

namespace Drupal\hrflow_workflow\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\DependencyInjection\AutowireTrait;
use Drupal\Core\Url;
use Drupal\file\FileInterface;
use Drupal\hrflow_audit\AuditLogger;
use Drupal\hrflow_workflow\Application;
use Drupal\hrflow_workflow\ApplicationAccess;
use Drupal\hrflow_workflow\ApplicationRenderer;
use Drupal\hrflow_workflow\ApplicationRepository;
use Drupal\hrflow_workflow\WorkflowManager;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Application detail, applicant dashboard and secure document download.
 */
final class ApplicationController extends ControllerBase {

  use AutowireTrait;

  public function __construct(
    private readonly ApplicationRenderer $renderer,
    private readonly ApplicationRepository $repository,
    private readonly ApplicationAccess $access,
    private readonly WorkflowManager $workflow,
    private readonly AuditLogger $auditLogger,
  ) {}

  /**
   * Title callback.
   */
  public function title(Application $application): string {
    return (string) $this->t('Application @number', ['@number' => $application->trackingNumber]);
  }

  /**
   * Application detail page.
   */
  public function view(Application $application): array {
    $account = $this->currentUser();
    $this->auditLogger->log('application.viewed', 'Application viewed.', [
      'type' => 'hrflow_application',
      'id' => $application->sid,
      'tracking_number' => $application->trackingNumber,
    ]);

    $decisions = [];
    foreach ($this->repository->decisions($application->sid) as $decision) {
      $decisions[] = [
        'stage' => $this->workflow->stageLabel($decision->stage),
        'decision' => $decision->decision,
        'to_stage' => $this->workflow->stageLabel($decision->to_stage),
        'reviewer' => $decision->reviewer ?? $this->t('Unknown'),
        'comment' => $decision->comment,
        'created' => (int) $decision->created,
      ];
    }

    $actions = [];
    if ($this->access->canDecide($application, $account)) {
      $actions['decide'] = [
        'title' => $application->stage === 'it_provisioning' ? $this->t('Record provisioning') : $this->t('Approve or reject'),
        'url' => Url::fromRoute('hrflow_workflow.decision', ['application' => $application->trackingNumber]),
        'primary' => TRUE,
      ];
    }
    // The PDF route belongs to the optional hrflow_reports module.
    if ($this->moduleHandler()->moduleExists('hrflow_reports')) {
      $pdf = Url::fromRoute('hrflow_reports.application_pdf', ['application' => $application->trackingNumber]);
      if ($pdf->access($account)) {
        $actions['pdf'] = ['title' => $this->t('Download PDF summary'), 'url' => $pdf, 'primary' => FALSE];
      }
    }

    return [
      '#theme' => 'hrflow_application',
      '#summary' => $this->renderer->summary($application, $account),
      '#progress' => $this->renderer->progress($application),
      '#decisions' => $decisions,
      '#actions' => $actions,
      '#documents' => $this->renderer->documents($application, $account),
      '#details' => $this->renderer->details($application, $account),
      '#is_owner' => $this->access->isOwner($application, $account),
      '#cache' => [
        'contexts' => ['user'],
        'tags' => [$application->cacheTag(), 'webform_submission:' . $application->sid],
        'max-age' => 0,
      ],
    ];
  }

  /**
   * Shows the applicant their own applications ("My applications").
   */
  public function mine(): array {
    $account = $this->currentUser();
    $build = [];
    $draft = $this->entityTypeManager()->getStorage('webform_submission')->getQuery()
      ->accessCheck(FALSE)
      ->condition('webform_id', 'employee_onboarding')
      ->condition('uid', $account->id())
      ->condition('in_draft', 1)
      ->range(0, 1)
      ->execute();
    $build['intro'] = [
      '#theme' => 'hrflow_my_applications_intro',
      '#has_draft' => (bool) $draft,
      '#form_url' => Url::fromRoute('entity.webform.canonical', ['webform' => 'employee_onboarding']),
    ];
    $build['list'] = ['#type' => 'view', '#name' => 'hrflow_applications', '#display_id' => 'block_mine', '#embed' => TRUE];
    $build['#cache'] = ['contexts' => ['user'], 'tags' => [ApplicationRepository::LIST_CACHE_TAG, 'webform_submission_list']];
    return $build;
  }

  /**
   * Streams an uploaded document after record- and field-level checks.
   */
  public function document(Application $application, FileInterface $file): BinaryFileResponse {
    $key = $this->renderer->fileElementKey($application, (int) $file->id());
    if ($key === NULL) {
      throw new NotFoundHttpException();
    }
    if (isset($this->renderer->hiddenKeys($application, $this->currentUser())[$key])) {
      $this->auditLogger->log('document.access_denied', sprintf('Denied download of "%s" document.', $key), [
        'type' => 'file',
        'id' => $file->id(),
        'tracking_number' => $application->trackingNumber,
      ]);
      throw new AccessDeniedHttpException();
    }
    $this->auditLogger->log('document.downloaded', sprintf('Downloaded "%s" document.', $key), [
      'type' => 'file',
      'id' => $file->id(),
      'tracking_number' => $application->trackingNumber,
    ]);
    $response = new BinaryFileResponse($file->getFileUri(), 200, [
      'Content-Type' => $file->getMimeType(),
      'Cache-Control' => 'no-store, private',
      'X-Content-Type-Options' => 'nosniff',
    ], FALSE);
    $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $file->getFilename(), 'document');
    return $response;
  }

}
