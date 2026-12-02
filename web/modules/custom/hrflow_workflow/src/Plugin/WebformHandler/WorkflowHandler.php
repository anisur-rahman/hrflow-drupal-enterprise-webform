<?php

declare(strict_types=1);

namespace Drupal\hrflow_workflow\Plugin\WebformHandler;

use Drupal\webform\Plugin\WebformHandlerBase;
use Drupal\webform\WebformSubmissionInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Starts the approval workflow when an onboarding submission is completed.
 *
 * @WebformHandler(
 *   id = "hrflow_workflow",
 *   label = @Translation("HRFlow approval workflow"),
 *   category = @Translation("HRFlow"),
 *   description = @Translation("Creates the application record and starts multilevel approval."),
 *   cardinality = \Drupal\webform\Plugin\WebformHandlerInterface::CARDINALITY_SINGLE,
 *   results = \Drupal\webform\Plugin\WebformHandlerInterface::RESULTS_PROCESSED,
 *   submission = \Drupal\webform\Plugin\WebformHandlerInterface::SUBMISSION_REQUIRED,
 * )
 */
class WorkflowHandler extends WebformHandlerBase {

  /**
   * The workflow manager.
   *
   * @var \Drupal\hrflow_workflow\WorkflowManager
   */
  protected $workflowManager;

  /**
   * The current user.
   *
   * @var \Drupal\Core\Session\AccountProxyInterface
   */
  protected $currentUser;

  /**
   * The audit logger.
   *
   * @var \Drupal\hrflow_audit\AuditLogger
   */
  protected $auditLogger;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $instance->workflowManager = $container->get('hrflow_workflow.manager');
    $instance->auditLogger = $container->get('hrflow_audit.logger');
    $instance->currentUser = $container->get('current_user');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public function postSave(WebformSubmissionInterface $webform_submission, $update = TRUE) {
    if ($webform_submission->isDraft()) {
      $this->auditLogger->log('submission.draft_saved', 'Onboarding draft saved.', [
        'type' => 'webform_submission',
        'id' => $webform_submission->id(),
      ], ['page' => $webform_submission->getCurrentPage()]);
      return;
    }
    $this->workflowManager->start($webform_submission, $this->currentUser);
  }

}
