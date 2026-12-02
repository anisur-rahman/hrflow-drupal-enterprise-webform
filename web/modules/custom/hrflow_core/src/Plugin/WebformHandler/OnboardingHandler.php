<?php

declare(strict_types=1);

namespace Drupal\hrflow_core\Plugin\WebformHandler;

use Drupal\Core\Form\FormStateInterface;
use Drupal\hrflow_core\OnboardingValidator;
use Drupal\webform\Plugin\WebformHandlerBase;
use Drupal\webform\WebformSubmissionInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Enforces onboarding business rules and stamps system-calculated values.
 *
 * @WebformHandler(
 *   id = "hrflow_onboarding",
 *   label = @Translation("HRFlow onboarding rules"),
 *   category = @Translation("HRFlow"),
 *   description = @Translation("Server-side validation, benefit/equipment calculations and tracking numbers."),
 *   cardinality = \Drupal\webform\Plugin\WebformHandlerInterface::CARDINALITY_SINGLE,
 *   results = \Drupal\webform\Plugin\WebformHandlerInterface::RESULTS_PROCESSED,
 *   submission = \Drupal\webform\Plugin\WebformHandlerInterface::SUBMISSION_REQUIRED,
 * )
 */
class OnboardingHandler extends WebformHandlerBase {

  /**
   * The calculator.
   *
   * @var \Drupal\hrflow_core\OnboardingCalculator
   */
  protected $calculator;

  /**
   * The validator.
   *
   * @var \Drupal\hrflow_core\OnboardingValidator
   */
  protected $validator;

  /**
   * The tracking number generator.
   *
   * @var \Drupal\hrflow_core\TrackingNumberGenerator
   */
  protected $trackingNumbers;

  /**
   * The time service.
   *
   * @var \Drupal\Component\Datetime\TimeInterface
   */
  protected $time;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $instance->calculator = $container->get('hrflow_core.calculator');
    $instance->validator = $container->get('hrflow_core.onboarding_validator');
    $instance->trackingNumbers = $container->get('hrflow_core.tracking_number');
    $instance->time = $container->get('datetime.time');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state, WebformSubmissionInterface $webform_submission) {
    // Draft saves are allowed to be incomplete.
    $trigger = $form_state->getTriggeringElement();
    if (!empty($trigger['#attributes']['class']) && in_array('webform-button--draft', $trigger['#attributes']['class'], TRUE)) {
      return;
    }
    $page = $form_state->get('current_page');
    // On the review page and on final submit, re-check every page because
    // earlier answers (e.g. dependents) can invalidate later ones (benefits).
    $scope = is_string($page) && isset(OnboardingValidator::PAGES[$page]) ? $page : NULL;
    foreach ($this->validator->validate($webform_submission->getData(), $scope) as $name => $message) {
      $form_state->setErrorByName($name, $message);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function preSave(WebformSubmissionInterface $webform_submission) {
    $data = $webform_submission->getData();
    // Calculated values are always recomputed server-side so that tampered
    // client input can never change what is stored or routed.
    $data['benefits_monthly_total'] = $this->calculator->benefitsMonthlyTotal($data);
    $data['equipment_total'] = $this->calculator->equipmentTotal($data);
    if (!$webform_submission->isDraft()) {
      if (empty($data['tracking_number'])) {
        $data['tracking_number'] = $this->trackingNumbers->generate();
      }
      if (empty($data['signed_at'])) {
        $data['signed_at'] = date('c', $this->time->getRequestTime());
      }
    }
    $webform_submission->setData($data);
  }

}
