<?php

declare(strict_types=1);

namespace Drupal\hrflow_workflow\Form;

use Drupal\Core\DependencyInjection\AutowireTrait;
use Drupal\Core\Flood\FloodInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\hrflow_core\TrackingNumberGenerator;
use Drupal\hrflow_workflow\ApplicationAccess;
use Drupal\hrflow_workflow\ApplicationRepository;

/**
 * Look up an application by tracking number.
 *
 * The response never reveals whether a number exists unless the user may
 * view it, and lookups are flood-limited to prevent enumeration.
 */
final class TrackLookupForm extends FormBase {

  use AutowireTrait;

  private const FLOOD_EVENT = 'hrflow_tracking_lookup';
  private const FLOOD_LIMIT = 20;
  private const FLOOD_WINDOW = 3600;

  public function __construct(
    protected ApplicationRepository $repository,
    protected ApplicationAccess $access,
    protected FloodInterface $flood,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'hrflow_workflow_track_lookup';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form['intro'] = [
      '#markup' => '<p class="usa-intro">' . $this->t('Enter the tracking number from your confirmation email or page to see the status of an onboarding application.') . '</p>',
    ];
    $form['tracking_number'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Tracking number'),
      '#description' => $this->t('Format: HRF-YYYY-XXXXXX-X, for example HRF-2026-7KQ2MX-4.'),
      '#required' => TRUE,
      '#maxlength' => 32,
      '#size' => 24,
      '#attributes' => ['autocomplete' => 'off', 'spellcheck' => 'false', 'autocapitalize' => 'characters'],
    ];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = ['#type' => 'submit', '#value' => $this->t('Find application'), '#button_type' => 'primary'];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $identifier = 'uid:' . $this->currentUser()->id();
    if (!$this->flood->isAllowed(self::FLOOD_EVENT, self::FLOOD_LIMIT, self::FLOOD_WINDOW, $identifier)) {
      $form_state->setErrorByName('tracking_number', $this->t('Too many lookups. Try again later.'));
      return;
    }
    $this->flood->register(self::FLOOD_EVENT, self::FLOOD_WINDOW, $identifier);

    $number = TrackingNumberGenerator::normalize((string) $form_state->getValue('tracking_number'));
    if (!TrackingNumberGenerator::isValid($number)) {
      $form_state->setErrorByName('tracking_number', $this->t('That is not a valid tracking number. Check the format and each character.'));
      return;
    }
    $application = $this->repository->loadByTrackingNumber($number);
    if (!$application || !$this->access->canView($application, $this->currentUser())) {
      $form_state->setErrorByName('tracking_number', $this->t('No application you have access to matches that tracking number.'));
      return;
    }
    $form_state->set('tracking_number', $number);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $form_state->setRedirect('hrflow_workflow.application', ['application' => $form_state->get('tracking_number')]);
  }

}
