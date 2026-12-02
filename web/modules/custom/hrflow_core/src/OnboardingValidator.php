<?php

declare(strict_types=1);

namespace Drupal\hrflow_core;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * Server-side business rules for the employee onboarding eForm.
 *
 * Client-side checks (HTML5 attributes, #states, JavaScript hints) are
 * conveniences only; every rule that matters is enforced here and runs on
 * each wizard step and again on final submission.
 */
class OnboardingValidator {

  use StringTranslationTrait;

  /**
   * Wizard page key => validation method.
   */
  public const PAGES = [
    'personal' => 'validatePersonal',
    'contact' => 'validateContact',
    'employment' => 'validateEmployment',
    'history' => 'validateHistory',
    'dependents' => 'validateDependents',
    'benefits' => 'validateBenefits',
    'equipment' => 'validateEquipment',
    'documents' => 'validateDocuments',
    'certification' => 'validateCertification',
  ];

  public function __construct(
    private readonly OnboardingCalculator $calculator,
    private readonly DepartmentCatalog $departments,
    private readonly TimeInterface $time,
  ) {}

  /**
   * Validates one wizard page, or every page when $page is NULL.
   *
   * @return array<string, string|\Stringable>
   *   Element key => error message.
   */
  public function validate(array $data, ?string $page = NULL): array {
    $errors = [];
    foreach (self::PAGES as $key => $method) {
      if ($page === NULL || $page === $key) {
        $errors += $this->{$method}($data);
      }
    }
    return $errors;
  }

  /**
   * Validates personal.
   */
  protected function validatePersonal(array $data): array {
    $errors = [];
    foreach (['legal_first_name', 'legal_last_name', 'middle_name', 'preferred_name'] as $key) {
      $value = trim((string) ($data[$key] ?? ''));
      if ($value !== '' && !preg_match("/^[\p{L}][\p{L}\p{M} .'\-]{0,49}$/u", $value)) {
        $errors[$key] = $this->t('Use letters, spaces, apostrophes, periods or hyphens only (maximum 50 characters).');
      }
    }
    if (!empty($data['date_of_birth'])) {
      $age = $this->yearsSince((string) $data['date_of_birth']);
      if ($age === NULL || $age < 16 || $age > 100) {
        $errors['date_of_birth'] = $this->t('Enter a valid date of birth. New hires must be at least 16 years old.');
      }
    }
    if (($data['employment_category'] ?? '') === 'contractor' && trim((string) ($data['contract_company'] ?? '')) === '') {
      $errors['contract_company'] = $this->t('Contract company is required for contractors.');
    }
    if (($data['work_authorization'] ?? '') === 'no') {
      $errors['work_authorization'] = $this->t('Employment authorization is required. Contact HR at hr-onboarding@example.invalid before continuing.');
    }
    return $errors;
  }

  /**
   * Validates contact.
   */
  protected function validateContact(array $data): array {
    $errors = [];
    if (!empty($data['phone']) && strlen(preg_replace('/\D/', '', (string) $data['phone'])) !== 10) {
      $errors['phone'] = $this->t('Enter a 10-digit phone number, for example 202-555-0123.');
    }
    $postal = (string) ($data['mailing_address']['postal_code'] ?? '');
    if ($postal !== '' && !preg_match('/^\d{5}(-\d{4})?$/', $postal)) {
      $errors['mailing_address][postal_code'] = $this->t('Enter a 5-digit ZIP code or ZIP+4.');
    }
    $emergency_phone = (string) ($data['emergency_contact_phone'] ?? '');
    if ($emergency_phone !== '' && strlen(preg_replace('/\D/', '', $emergency_phone)) !== 10) {
      $errors['emergency_contact_phone'] = $this->t('Enter a 10-digit phone number for your emergency contact.');
    }
    return $errors;
  }

  /**
   * Validates employment.
   */
  protected function validateEmployment(array $data): array {
    $errors = [];
    $department = (int) ($data['department'] ?? 0);
    $division = (int) ($data['division'] ?? 0);
    if ($department && $division && !$this->departments->isDivisionOf($division, $department)) {
      $errors['division'] = $this->t('Select a division that belongs to the selected department.');
    }
    if (!empty($data['start_date'])) {
      $days = $this->daysUntil((string) $data['start_date']);
      if ($days === NULL || $days < 0 || $days > 365) {
        $errors['start_date'] = $this->t('Start date must be today or within the next 12 months.');
      }
    }
    if (($data['employment_category'] ?? '') !== 'contractor') {
      $salary = $data['annual_salary'] ?? '';
      if ($salary === '') {
        $errors['annual_salary'] = $this->t('Annual salary is required for employees and interns.');
      }
      elseif (!is_numeric($salary) || $salary < 15000 || $salary > 500000) {
        $errors['annual_salary'] = $this->t('Annual salary must be between $15,000 and $500,000.');
      }
    }
    return $errors;
  }

  /**
   * Validates history.
   */
  protected function validateHistory(array $data): array {
    $errors = [];
    $current_year = (int) date('Y', $this->time->getRequestTime());
    foreach (array_values((array) ($data['education_records'] ?? [])) as $delta => $record) {
      $year = $record['graduation_year'] ?? '';
      if ($year !== '' && ((int) $year < 1950 || (int) $year > $current_year + 6)) {
        $errors["education_records][items][$delta][graduation_year"] = $this->t('Graduation year must be between 1950 and @max.', ['@max' => $current_year + 6]);
      }
    }
    foreach (array_values((array) ($data['employment_records'] ?? [])) as $delta => $record) {
      $start = (int) ($record['start_year'] ?? 0);
      $end = (int) ($record['end_year'] ?? 0);
      if ($start && $end && $end < $start) {
        $errors["employment_records][items][$delta][end_year"] = $this->t('End year cannot be before start year.');
      }
    }
    return $errors;
  }

  /**
   * Validates dependents.
   */
  protected function validateDependents(array $data): array {
    $errors = [];
    if (($data['has_dependents'] ?? '') !== 'yes') {
      return $errors;
    }
    $dependents = $this->dependents($data);
    if (!$dependents) {
      $errors['dependents'] = $this->t('Add at least one dependent, or answer "No" to the dependents question.');
    }
    $partners = 0;
    foreach ($dependents as $delta => $dependent) {
      if (trim((string) ($dependent['first_name'] ?? '')) === '' || empty($dependent['relationship'])) {
        $errors["dependents][items][$delta][first_name"] = $this->t('Each dependent needs a first name and relationship.');
      }
      if (in_array($dependent['relationship'] ?? '', ['spouse', 'domestic_partner'], TRUE)) {
        $partners++;
      }
      if (!empty($dependent['date_of_birth']) && ($this->yearsSince((string) $dependent['date_of_birth']) ?? -1) < 0) {
        $errors["dependents][items][$delta][date_of_birth"] = $this->t('Dependent date of birth cannot be in the future.');
      }
    }
    if ($partners > 1) {
      $errors['dependents'] = $this->t('Only one spouse or domestic partner can be listed.');
    }
    return $errors;
  }

  /**
   * Validates benefits.
   */
  protected function validateBenefits(array $data): array {
    $errors = [];
    $plan = $data['medical_plan'] ?? '';
    $dependents = ($data['has_dependents'] ?? '') === 'yes' ? $this->dependents($data) : [];
    $relationships = array_column($dependents, 'relationship');
    if ($plan === 'family' && count($dependents) === 0) {
      $errors['medical_plan'] = $this->t('Family coverage requires at least one dependent on the Dependents step.');
    }
    if ($plan === 'employee_spouse' && !array_intersect($relationships, ['spouse', 'domestic_partner'])) {
      $errors['medical_plan'] = $this->t('Employee + spouse coverage requires a spouse or domestic partner on the Dependents step.');
    }
    if ($plan === 'waive' && trim((string) ($data['medical_waiver_reason'] ?? '')) === '') {
      $errors['medical_waiver_reason'] = $this->t('Tell us why you are waiving medical coverage.');
    }
    $max = (float) ($this->calculator->settings()['benefits']['fsa_annual_max'] ?? 0);
    $fsa = $data['fsa_annual_contribution'] ?? '';
    if ($fsa !== '' && (!is_numeric($fsa) || $fsa < 0 || $fsa > $max)) {
      $errors['fsa_annual_contribution'] = $this->t('FSA contribution must be between $0 and @max per year.', ['@max' => OnboardingCalculator::money($max)]);
    }
    $retirement = $data['retirement_contribution'] ?? '';
    if ($retirement !== '' && (!is_numeric($retirement) || $retirement < 0 || $retirement > 15)) {
      $errors['retirement_contribution'] = $this->t('Retirement contribution must be between 0% and 15%.');
    }
    return $errors;
  }

  /**
   * Validates equipment.
   */
  protected function validateEquipment(array $data): array {
    $errors = [];
    $settings = $this->calculator->settings()['equipment'] ?? [];
    $monitors = $data['monitor_count'] ?? 0;
    if (!is_numeric($monitors ?: 0) || (int) $monitors < 0 || (int) $monitors > (int) ($settings['monitor_max'] ?? 0)) {
      $errors['monitor_count'] = $this->t('You can request between 0 and @max monitors.', ['@max' => (int) ($settings['monitor_max'] ?? 0)]);
    }
    if (!empty($data['home_office_kit']) && ($data['work_location'] ?? '') !== 'remote') {
      $errors['home_office_kit'] = $this->t('The home office kit is only available to remote employees.');
    }
    if ($this->calculator->requiresJustification($data) && mb_strlen(trim((string) ($data['equipment_justification'] ?? ''))) < 20) {
      $errors['equipment_justification'] = $this->t('Requests over @limit need a business justification of at least 20 characters.', [
        '@limit' => OnboardingCalculator::money((int) ($settings['justification_threshold'] ?? 0)),
      ]);
    }
    if (($data['accommodation_needed'] ?? '') === 'yes' && trim((string) ($data['accommodation_details'] ?? '')) === '') {
      $errors['accommodation_details'] = $this->t('Describe the accommodation so IT can prepare it.');
    }
    return $errors;
  }

  /**
   * Validates documents.
   */
  protected function validateDocuments(array $data): array {
    $errors = [];
    if (($data['employment_category'] ?? '') === 'contractor' && empty($data['contractor_agreement'])) {
      $errors['contractor_agreement'] = $this->t('Contractors must upload their signed contractor agreement.');
    }
    return $errors;
  }

  /**
   * Validates certification.
   */
  protected function validateCertification(array $data): array {
    $errors = [];
    $signature = $this->normalizeName((string) ($data['electronic_signature'] ?? ''));
    $expected = $this->normalizeName(($data['legal_first_name'] ?? '') . ' ' . ($data['legal_last_name'] ?? ''));
    if ($signature !== '' && $signature !== $expected) {
      $errors['electronic_signature'] = $this->t('Your electronic signature must match your legal first and last name exactly as entered on the Personal information step.');
    }
    return $errors;
  }

  /**
   * Non-empty dependent rows.
   */
  private function dependents(array $data): array {
    return array_values(array_filter((array) ($data['dependents'] ?? []), static fn($row) => is_array($row) && array_filter($row)));
  }

  /**
   * Today's date at midnight in the site's default timezone.
   */
  private function today(): \DateTimeImmutable {
    return \DateTimeImmutable::createFromFormat('!Y-m-d', date('Y-m-d', $this->time->getRequestTime()));
  }

  /**
   * Normalize name.
   */
  private function normalizeName(string $name): string {
    return mb_strtolower(trim(preg_replace('/\s+/', ' ', $name)));
  }

  /**
   * Whole years between a Y-m-d date and today, or NULL if unparseable.
   */
  private function yearsSince(string $date): ?int {
    $then = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    if (!$then) {
      return NULL;
    }
    $today = $this->today();
    return $then > $today ? -1 : $then->diff($today)->y;
  }

  /**
   * Days from today until a Y-m-d date (negative if past), or NULL.
   */
  private function daysUntil(string $date): ?int {
    $then = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    if (!$then) {
      return NULL;
    }
    $today = $this->today();
    return (int) $today->diff($then)->format('%r%a');
  }

}
