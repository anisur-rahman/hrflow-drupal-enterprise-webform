<?php

declare(strict_types=1);

namespace Drupal\hrflow_core\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;

/**
 * Configures benefit rates, equipment pricing and the tracking prefix.
 */
final class SettingsForm extends ConfigFormBase {

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'hrflow_core_settings';
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames(): array {
    return ['hrflow_core.settings'];
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form['tracking_prefix'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Tracking number prefix'),
      '#description' => $this->t('2–5 uppercase letters. Changing it affects new applications only.'),
      '#pattern' => '[A-Z]{2,5}',
      '#required' => TRUE,
      '#config_target' => 'hrflow_core.settings:tracking_prefix',
    ];
    $form['benefits'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Monthly benefit premiums (USD)'),
    ];
    $plans = [
      'waive' => $this->t('Waive medical'),
      'employee_only' => $this->t('Medical: employee only'),
      'employee_spouse' => $this->t('Medical: employee + spouse/partner'),
      'family' => $this->t('Medical: family'),
    ];
    foreach ($plans as $plan => $label) {
      $form['benefits']["medical_$plan"] = $this->money($label, "benefits.medical.$plan");
    }
    $form['benefits']['dental'] = $this->money($this->t('Dental'), 'benefits.dental');
    $form['benefits']['vision'] = $this->money($this->t('Vision'), 'benefits.vision');
    $form['benefits']['supplemental_life'] = $this->money($this->t('Supplemental life insurance'), 'benefits.supplemental_life');
    $form['benefits']['fsa_annual_max'] = $this->money($this->t('FSA annual maximum'), 'benefits.fsa_annual_max');

    $form['equipment'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Equipment pricing (USD)'),
    ];
    $form['equipment']['monitor_price'] = $this->money($this->t('Monitor (each)'), 'equipment.monitor_price');
    $form['equipment']['home_office_kit_price'] = $this->money($this->t('Home office kit'), 'equipment.home_office_kit_price');
    $form['equipment']['justification_threshold'] = $this->money($this->t('Business justification required above'), 'equipment.justification_threshold');
    return parent::buildForm($form, $form_state);
  }

  /**
   * Builds a whole-dollar number field bound to a config key.
   */
  private function money($label, string $key): array {
    return [
      '#type' => 'number',
      '#title' => $label,
      '#min' => 0,
      '#step' => 1,
      '#required' => TRUE,
      '#field_prefix' => '$',
      '#config_target' => "hrflow_core.settings:$key",
    ];
  }

}
