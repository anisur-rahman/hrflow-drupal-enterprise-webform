<?php

declare(strict_types=1);

namespace Drupal\hrflow_workflow\Form;

use Drupal\Core\DependencyInjection\AutowireTrait;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\hrflow_workflow\Application;
use Drupal\hrflow_workflow\ApplicationRenderer;
use Drupal\hrflow_workflow\WorkflowException;
use Drupal\hrflow_workflow\WorkflowManager;

/**
 * Approve / reject form for the reviewer of the current stage.
 */
final class DecisionForm extends FormBase {

  use AutowireTrait;

  public function __construct(
    protected WorkflowManager $workflow,
    protected ApplicationRenderer $renderer,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'hrflow_workflow_decision';
  }

  /**
   * Title callback.
   */
  public function title(Application $application): string {
    return (string) $this->t('Decision: @number', ['@number' => $application->trackingNumber]);
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?Application $application = NULL): array {
    $form_state->set('application', $application);
    $summary = $this->renderer->summary($application, $this->currentUser());
    $next = $this->workflow->stageLabel($this->workflow->nextStage($application));

    $form['summary'] = [
      '#theme' => 'hrflow_decision_summary',
      '#summary' => $summary,
      '#next_stage' => $next,
    ];
    $is_it = $application->stage === 'it_provisioning';
    $form['decision'] = [
      '#type' => 'radios',
      '#title' => $this->t('Decision'),
      '#required' => TRUE,
      '#options' => [
        'approve' => $is_it
          ? $this->t('Equipment and accounts provisioned – complete onboarding')
          : $this->t('Approve and send to @next', ['@next' => $next]),
        'reject' => $this->t('Reject application'),
      ],
    ];
    $form['comment'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Comment'),
      '#description' => $this->t('Required when rejecting (at least 10 characters). Visible to the applicant and later reviewers. Do not include sensitive personal information.'),
      '#rows' => 4,
      '#maxlength' => 2000,
      '#states' => [
        'required' => [':input[name="decision"]' => ['value' => 'reject']],
      ],
    ];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Record decision'),
      '#button_type' => 'primary',
    ];
    $form['actions']['cancel'] = [
      '#type' => 'link',
      '#title' => $this->t('Cancel'),
      '#url' => $application ? Url::fromRoute('hrflow_workflow.application', ['application' => $application->trackingNumber]) : NULL,
      '#attributes' => ['class' => ['usa-button', 'usa-button--outline']],
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    if ($form_state->getValue('decision') === 'reject' && mb_strlen(trim((string) $form_state->getValue('comment'))) < 10) {
      $form_state->setErrorByName('comment', $this->t('Enter a rejection reason of at least 10 characters.'));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    /** @var \Drupal\hrflow_workflow\Application $application */
    $application = $form_state->get('application');
    try {
      $updated = $this->workflow->decide($application, (string) $form_state->getValue('decision'), $this->currentUser(), (string) $form_state->getValue('comment'));
      $this->messenger()->addStatus($this->t('Decision recorded. Application @number is now in %stage.', [
        '@number' => $updated->trackingNumber,
        '%stage' => $this->workflow->stageLabel($updated->stage),
      ]));
    }
    catch (WorkflowException $e) {
      $this->messenger()->addError($e->getMessage());
    }
    $form_state->setRedirect('hrflow_workflow.application', ['application' => $application->trackingNumber]);
  }

}
