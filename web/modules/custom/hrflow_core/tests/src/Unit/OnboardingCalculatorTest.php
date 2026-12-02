<?php

declare(strict_types=1);

namespace Drupal\Tests\hrflow_core\Unit;

use Drupal\Component\Serialization\Yaml;
use Drupal\hrflow_core\OnboardingCalculator;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests benefit and equipment calculations against the shipped config.
 */
#[CoversClass(OnboardingCalculator::class)]
#[Group('hrflow')]
final class OnboardingCalculatorTest extends UnitTestCase {

  /**
   * The calculator under test.
   */
  private OnboardingCalculator $calculator;

  /**
   * Set up.
   */
  protected function setUp(): void {
    parent::setUp();
    $settings = Yaml::decode(file_get_contents(dirname(__DIR__, 3) . '/config/install/hrflow_core.settings.yml'));
    $this->calculator = new OnboardingCalculator($this->getConfigFactoryStub(['hrflow_core.settings' => $settings]));
  }

  /**
   * Benefits provider.
   */
  public static function benefitsProvider(): array {
    return [
      'nothing elected' => [[], 0.0],
      'waived' => [['medical_plan' => 'waive'], 0.0],
      'employee only' => [['medical_plan' => 'employee_only'], 150.0],
      'family, dental, vision, FSA' => [['medical_plan' => 'family', 'dental_plan' => 1, 'vision_plan' => 1, 'fsa_annual_contribution' => '1200'], 590.0],
      'spouse + supplemental life' => [['medical_plan' => 'employee_spouse', 'life_insurance' => 'supplemental'], 337.0],
      'FSA is capped at the annual maximum' => [['fsa_annual_contribution' => '99999'], 275.0],
      'unknown plan costs nothing' => [['medical_plan' => 'platinum'], 0.0],
    ];
  }

  /**
   * Tests benefits monthly total.
   */
  #[DataProvider('benefitsProvider')]
  public function testBenefitsMonthlyTotal(array $data, float $expected): void {
    $this->assertSame($expected, $this->calculator->benefitsMonthlyTotal($data));
  }

  /**
   * Equipment provider.
   */
  public static function equipmentProvider(): array {
    return [
      'none' => [[], 0],
      'standard laptop + headset + monitor' => [['equipment_items' => ['laptop_standard', 'headset'], 'monitor_count' => '1'], 1700],
      'developer kit, remote' => [['equipment_items' => ['laptop_developer', 'docking_station'], 'monitor_count' => 2, 'home_office_kit' => 1, 'work_location' => 'remote'], 3650],
      'home office kit ignored when not remote' => [['home_office_kit' => 1, 'work_location' => 'onsite'], 0],
      'monitors capped at maximum' => [['monitor_count' => 9], 700],
      'unknown items ignored (tampered input)' => [['equipment_items' => ['gold_laptop', 0, '']], 0],
    ];
  }

  /**
   * Tests equipment total.
   */
  #[DataProvider('equipmentProvider')]
  public function testEquipmentTotal(array $data, int $expected): void {
    $this->assertSame($expected, $this->calculator->equipmentTotal($data));
  }

  /**
   * Tests justification threshold.
   */
  public function testJustificationThreshold(): void {
    $this->assertFalse($this->calculator->requiresJustification(['equipment_items' => ['laptop_standard', 'ergonomic_chair'], 'monitor_count' => 1]));
    $this->assertTrue($this->calculator->requiresJustification(['equipment_items' => ['laptop_developer']]));
  }

  /**
   * Tests options include prices.
   */
  public function testOptionsIncludePrices(): void {
    $this->assertSame('Standard laptop ($1,200)', $this->calculator->equipmentOptions()['laptop_standard']);
    $this->assertSame('Family ($450.00/month)', $this->calculator->medicalOptions()['family']);
    $this->assertSame('$1,234.50', OnboardingCalculator::money(1234.5));
  }

}
