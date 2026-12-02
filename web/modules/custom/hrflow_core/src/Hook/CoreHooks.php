<?php

declare(strict_types=1);

namespace Drupal\hrflow_core\Hook;

use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\hrflow_core\DepartmentCatalog;
use Drupal\hrflow_core\OnboardingCalculator;
use Drupal\webform\Utility\WebformFormHelper;
use Drupal\webform\WebformSubmissionForm;
use Drupal\webform\WebformSubmissionInterface;

/**
 * Hook implementations for HRFlow Core.
 */
final class CoreHooks {

  use StringTranslationTrait;

  public const WEBFORM_ID = 'employee_onboarding';

  public function __construct(
    private readonly DepartmentCatalog $departments,
    private readonly OnboardingCalculator $calculator,
  ) {}

  /**
   * Implements hook_webform_options_alter().
   *
   * Department, division and equipment options are not hard-coded in the
   * Webform: they come from the Departments taxonomy and the configurable
   * equipment catalog, so submission displays, PDFs and CSVs always show the
   * same labels as the form.
   */
  #[Hook('webform_options_alter')]
  public function webformOptionsAlter(array &$options, array &$element, $options_id = NULL): void {
    match ($options_id) {
      'hrflow_departments' => $options = $this->departments->departments(),
      'hrflow_divisions' => $options = $this->departments->divisions(),
      'hrflow_equipment' => $options = $this->calculator->equipmentOptions(),
      'hrflow_medical_plans' => $options = $this->calculator->medicalOptions(),
      default => NULL,
    };
    if (in_array($options_id, ['hrflow_departments', 'hrflow_divisions'], TRUE)) {
      $element['#cache']['tags'][] = 'taxonomy_term_list:' . DepartmentCatalog::VOCABULARY;
    }
    elseif (in_array($options_id, ['hrflow_equipment', 'hrflow_medical_plans'], TRUE)) {
      $element['#cache']['tags'][] = 'config:hrflow_core.settings';
    }
  }

  /**
   * Implements hook_form_FORM_ID_alter() for the onboarding submission form.
   */
  #[Hook('form_webform_submission_employee_onboarding_add_form_alter')]
  #[Hook('form_webform_submission_employee_onboarding_edit_form_alter')]
  public function onboardingFormAlter(array &$form, FormStateInterface $form_state): void {
    $form['#attached']['library'][] = 'hrflow_core/onboarding';
    $settings = $this->calculator->settings();
    $form['#attached']['drupalSettings']['hrflow'] = [
      'equipment' => $settings['equipment'] ?? [],
      'messages' => [
        'justification' => (string) $this->t('Your request exceeds @limit, so a business justification is required.', [
          '@limit' => OnboardingCalculator::money((int) ($settings['equipment']['justification_threshold'] ?? 0)),
        ]),
        'signatureMismatch' => (string) $this->t('Signature does not yet match your legal name.'),
        'signatureMatch' => (string) $this->t('Signature matches your legal name.'),
      ],
    ];

    if (!isset($form['elements'])) {
      return;
    }
    $elements = WebformFormHelper::flattenElements($form['elements']);
    $form_object = $form_state->getFormObject();
    $submission = $form_object instanceof WebformSubmissionForm ? $form_object->getEntity() : NULL;
    $data = $submission instanceof WebformSubmissionInterface ? $submission->getData() : [];
    // Context for client-side hints on later pages.
    $form['#attributes']['data-hrflow-remote'] = ($data['work_location'] ?? '') === 'remote' ? 'true' : 'false';
    if (isset($elements['electronic_signature'])) {
      $elements['electronic_signature']['#attributes']['data-hrflow-legal-name'] = trim(($data['legal_first_name'] ?? '') . ' ' . ($data['legal_last_name'] ?? ''));
    }
    $rates = $settings['benefits'] ?? [];
    $priced_titles = [
      'dental_plan' => [$this->t('Enroll in dental coverage'), $rates['dental'] ?? 0],
      'vision_plan' => [$this->t('Enroll in vision coverage'), $rates['vision'] ?? 0],
    ];
    foreach ($priced_titles as $key => [$title, $price]) {
      if (isset($elements[$key])) {
        $elements[$key]['#title'] = $this->t('@title (@price/month)', ['@title' => $title, '@price' => OnboardingCalculator::money((int) $price)]);
      }
    }
    if (isset($elements['life_insurance']['#options']['supplemental'])) {
      $elements['life_insurance']['#options']['supplemental'] = $this->t('Supplemental life insurance (@price/month)', ['@price' => OnboardingCalculator::money((int) ($rates['supplemental_life'] ?? 0))]);
    }
    if (!isset($elements['department'], $elements['division'])) {
      return;
    }

    // Server-side AJAX dependent dropdown: changing the department rebuilds
    // the division list from the taxonomy. Without JavaScript the full list
    // is shown and OnboardingValidator rejects mismatched pairs.
    $elements['department']['#ajax'] = [
      'callback' => [self::class, 'divisionAjaxCallback'],
      'wrapper' => 'hrflow-division-wrapper',
      'event' => 'change',
      'progress' => ['type' => 'throbber', 'message' => $this->t('Loading divisions…')],
    ];
    $elements['division']['#prefix'] = '<div id="hrflow-division-wrapper" aria-live="polite">';
    $elements['division']['#suffix'] = '</div>';

    $department = $form_state->getValue('department') ?? ($data['department'] ?? NULL);
    if ($department) {
      $elements['division']['#options'] = $this->departments->divisions((int) $department);
      $elements['division']['#description'] = $this->t('Showing divisions in @department.', ['@department' => $this->departments->label((int) $department)]);
    }
    else {
      $elements['division']['#description'] = $this->t('Select a department first to filter this list.');
    }
  }

  /**
   * AJAX callback returning the rebuilt division element.
   */
  public static function divisionAjaxCallback(array &$form, FormStateInterface $form_state): array {
    $elements = WebformFormHelper::flattenElements($form['elements']);
    return $elements['division'];
  }

}
