<?php

declare(strict_types=1);

namespace Drupal\Tests\hrflow_core\Unit;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Component\Serialization\Yaml;
use Drupal\hrflow_core\DepartmentCatalog;
use Drupal\hrflow_core\OnboardingCalculator;
use Drupal\hrflow_core\OnboardingValidator;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the server-side business rules.
 */
#[CoversClass(OnboardingValidator::class)]
#[Group('hrflow')]
final class OnboardingValidatorTest extends UnitTestCase {

  /**
   * The validator under test.
   */
  private OnboardingValidator $validator;

  /**
   * Set up.
   */
  protected function setUp(): void {
    parent::setUp();
    $settings = Yaml::decode(file_get_contents(dirname(__DIR__, 3) . '/config/install/hrflow_core.settings.yml'));
    $calculator = new OnboardingCalculator($this->getConfigFactoryStub(['hrflow_core.settings' => $settings]));
    $departments = $this->createMock(DepartmentCatalog::class);
    // Department 1 has divisions 10 and 11; department 2 has division 20.
    $departments->method('isDivisionOf')->willReturnCallback(fn(int $division, int $department) => in_array($division, [1 => [10, 11], 2 => [20]][$department] ?? [], TRUE));
    $time = $this->createMock(TimeInterface::class);
    $time->method('getRequestTime')->willReturn(strtotime('2026-06-01 12:00:00'));
    $this->validator = new OnboardingValidator($calculator, $departments, $time);
    $this->validator->setStringTranslation($this->getStringTranslationStub());
  }

  /**
   * Invalid provider.
   */
  public static function invalidProvider(): array {
    return [
      'too young' => ['personal', ['date_of_birth' => '2015-01-01'], 'date_of_birth'],
      'name with digits' => ['personal', ['legal_first_name' => 'R2D2'], 'legal_first_name'],
      'contractor without company' => ['personal', ['employment_category' => 'contractor'], 'contract_company'],
      'not authorized to work' => ['personal', ['work_authorization' => 'no'], 'work_authorization'],
      'short phone' => ['contact', ['phone' => '555-01'], 'phone'],
      'bad ZIP' => ['contact', ['mailing_address' => ['postal_code' => '1234']], 'mailing_address][postal_code'],
      'division from another department' => ['employment', ['department' => 1, 'division' => 20, 'employment_category' => 'contractor'], 'division'],
      'start date in the past' => ['employment', ['start_date' => '2026-05-01', 'employment_category' => 'contractor'], 'start_date'],
      'salary missing for employee' => ['employment', ['employment_category' => 'employee'], 'annual_salary'],
      'salary out of range' => ['employment', ['employment_category' => 'employee', 'annual_salary' => '9000000'], 'annual_salary'],
      'end year before start year' => ['history', ['employment_records' => [['start_year' => 2020, 'end_year' => 2019]]], 'employment_records][items][0][end_year'],
      'dependents yes but none listed' => ['dependents', ['has_dependents' => 'yes', 'dependents' => []], 'dependents'],
      'two spouses' => ['dependents', ['has_dependents' => 'yes', 'dependents' => [['first_name' => 'A', 'relationship' => 'spouse'], ['first_name' => 'B', 'relationship' => 'domestic_partner']]], 'dependents'],
      'family plan without dependents' => ['benefits', ['medical_plan' => 'family', 'has_dependents' => 'no'], 'medical_plan'],
      'spouse plan with only a child' => ['benefits', ['medical_plan' => 'employee_spouse', 'has_dependents' => 'yes', 'dependents' => [['first_name' => 'K', 'relationship' => 'child']]], 'medical_plan'],
      'waiver without reason' => ['benefits', ['medical_plan' => 'waive'], 'medical_waiver_reason'],
      'FSA above maximum' => ['benefits', ['medical_plan' => 'employee_only', 'fsa_annual_contribution' => '5000'], 'fsa_annual_contribution'],
      'expensive request without justification' => ['equipment', ['equipment_items' => ['laptop_developer']], 'equipment_justification'],
      'home office kit while on-site' => ['equipment', ['home_office_kit' => 1, 'work_location' => 'onsite'], 'home_office_kit'],
      'accommodation without details' => ['equipment', ['accommodation_needed' => 'yes'], 'accommodation_details'],
      'contractor without agreement' => ['documents', ['employment_category' => 'contractor'], 'contractor_agreement'],
      'signature mismatch' => ['certification', ['legal_first_name' => 'Avery', 'legal_last_name' => 'Sample', 'electronic_signature' => 'Avery Smith'], 'electronic_signature'],
    ];
  }

  /**
   * Tests rejects invalid data.
   */
  #[DataProvider('invalidProvider')]
  public function testRejectsInvalidData(string $page, array $data, string $field): void {
    $this->assertArrayHasKey($field, $this->validator->validate($data, $page));
  }

  /**
   * Tests accepts valid application.
   */
  public function testAcceptsValidApplication(): void {
    $data = [
      'legal_first_name' => 'Avery',
      'legal_last_name' => "O'Sample-Smith",
      'date_of_birth' => '1990-02-03',
      'employment_category' => 'employee',
      'work_authorization' => 'yes',
      'phone' => '(202) 555-0123',
      'mailing_address' => ['postal_code' => '62701-1234'],
      'emergency_contact_phone' => '202 555 0100',
      'department' => 1,
      'division' => 11,
      'start_date' => '2026-07-01',
      'annual_salary' => '85000',
      'education_records' => [['graduation_year' => '2012']],
      'employment_records' => [['start_year' => 2015, 'end_year' => 2020]],
      'has_dependents' => 'yes',
      'dependents' => [['first_name' => 'Kit', 'relationship' => 'spouse', 'date_of_birth' => '1991-01-01']],
      'medical_plan' => 'employee_spouse',
      'fsa_annual_contribution' => '1200',
      'retirement_contribution' => '6',
      'equipment_items' => ['laptop_developer'],
      'equipment_justification' => 'Needs to run local container builds daily.',
      'monitor_count' => 1,
      'accommodation_needed' => 'no',
      'electronic_signature' => "  avery  o'sample-smith ",
    ];
    $this->assertSame([], $this->validator->validate($data));
  }

  /**
   * Tests scopes to one page.
   */
  public function testScopesToOnePage(): void {
    $errors = $this->validator->validate(['phone' => '1', 'date_of_birth' => '2020-01-01'], 'contact');
    $this->assertSame(['phone'], array_keys($errors));
  }

}
