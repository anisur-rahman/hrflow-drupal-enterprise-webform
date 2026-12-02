<?php

declare(strict_types=1);

namespace Drupal\hrflow_core;

use Drupal\Core\Config\ConfigFactoryInterface;

/**
 * Calculates benefit premiums and equipment costs for onboarding submissions.
 *
 * This is the single source of truth for all money values: the live
 * computed Webform elements, the submission presave handler, the approval
 * routing threshold, PDFs, CSV reports and the REST API all call it.
 */
final class OnboardingCalculator {

  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
  ) {}

  /**
   * Returns the configured rates.
   */
  public function settings(): array {
    return $this->configFactory->get('hrflow_core.settings')->get() ?: [];
  }

  /**
   * Itemized monthly employee benefit premiums.
   *
   * @return array<string, float>
   *   Line item key => monthly cost in USD.
   */
  public function benefitsBreakdown(array $data): array {
    $rates = $this->settings()['benefits'] ?? [];
    $plan = (string) ($data['medical_plan'] ?? 'waive');
    $lines = ['medical' => (float) ($rates['medical'][$plan] ?? 0)];
    if (!empty($data['dental_plan'])) {
      $lines['dental'] = (float) ($rates['dental'] ?? 0);
    }
    if (!empty($data['vision_plan'])) {
      $lines['vision'] = (float) ($rates['vision'] ?? 0);
    }
    if (($data['life_insurance'] ?? '') === 'supplemental') {
      $lines['supplemental_life'] = (float) ($rates['supplemental_life'] ?? 0);
    }
    $fsa = min((float) ($data['fsa_annual_contribution'] ?? 0), (float) ($rates['fsa_annual_max'] ?? 0));
    if ($fsa > 0) {
      $lines['fsa'] = round($fsa / 12, 2);
    }
    return $lines;
  }

  /**
   * Total monthly employee benefit premium in USD.
   */
  public function benefitsMonthlyTotal(array $data): float {
    return round(array_sum($this->benefitsBreakdown($data)), 2);
  }

  /**
   * Itemized one-time equipment cost.
   *
   * @return array<string, int>
   *   Line item key => cost in USD.
   */
  public function equipmentBreakdown(array $data): array {
    $equipment = $this->settings()['equipment'] ?? [];
    $catalog = $equipment['items'] ?? [];
    $lines = [];
    foreach (array_filter((array) ($data['equipment_items'] ?? [])) as $item) {
      if (isset($catalog[$item])) {
        $lines[$item] = (int) $catalog[$item]['price'];
      }
    }
    $monitors = max(0, min((int) ($data['monitor_count'] ?? 0), (int) ($equipment['monitor_max'] ?? 0)));
    if ($monitors > 0) {
      $lines['monitors'] = $monitors * (int) ($equipment['monitor_price'] ?? 0);
    }
    if (!empty($data['home_office_kit']) && ($data['work_location'] ?? '') === 'remote') {
      $lines['home_office_kit'] = (int) ($equipment['home_office_kit_price'] ?? 0);
    }
    return $lines;
  }

  /**
   * Total one-time equipment cost in USD.
   */
  public function equipmentTotal(array $data): int {
    return array_sum($this->equipmentBreakdown($data));
  }

  /**
   * Whether the equipment request needs a written business justification.
   */
  public function requiresJustification(array $data): bool {
    return $this->equipmentTotal($data) > (int) ($this->settings()['equipment']['justification_threshold'] ?? PHP_INT_MAX);
  }

  /**
   * Equipment checkbox options with prices, for the Webform element.
   *
   * @return array<string, string>
   *   Item key => label including price.
   */
  public function equipmentOptions(): array {
    $options = [];
    foreach ($this->settings()['equipment']['items'] ?? [] as $key => $item) {
      $options[$key] = sprintf('%s ($%s)', $item['label'], number_format((int) $item['price']));
    }
    return $options;
  }

  /**
   * Medical plan radio options with monthly premiums.
   *
   * @return array<string, string>
   *   Plan key => label including price.
   */
  public function medicalOptions(): array {
    $labels = [
      'employee_only' => 'Employee only',
      'employee_spouse' => 'Employee + spouse or domestic partner',
      'family' => 'Family',
      'waive' => 'Waive medical coverage',
    ];
    $rates = $this->settings()['benefits']['medical'] ?? [];
    $options = [];
    foreach ($labels as $key => $label) {
      $options[$key] = $key === 'waive' ? $label : sprintf('%s (%s/month)', $label, self::money((int) ($rates[$key] ?? 0)));
    }
    return $options;
  }

  /**
   * Formats a USD amount.
   */
  public static function money(float|int $amount): string {
    return '$' . number_format((float) $amount, 2);
  }

}
