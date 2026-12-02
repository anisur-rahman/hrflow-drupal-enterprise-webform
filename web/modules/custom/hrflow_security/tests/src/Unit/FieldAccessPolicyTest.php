<?php

declare(strict_types=1);

namespace Drupal\Tests\hrflow_security\Unit;

use Drupal\Component\Serialization\Yaml;
use Drupal\Core\Session\AccountInterface;
use Drupal\hrflow_security\FieldAccessPolicy;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the field-level access matrix shipped in configuration.
 */
#[CoversClass(FieldAccessPolicy::class)]
#[Group('hrflow')]
final class FieldAccessPolicyTest extends UnitTestCase {

  /**
   * The policy under test.
   */
  private FieldAccessPolicy $policy;

  /**
   * Set up.
   */
  protected function setUp(): void {
    parent::setUp();
    $settings = Yaml::decode(file_get_contents(dirname(__DIR__, 3) . '/config/install/hrflow_security.settings.yml'));
    $this->policy = new FieldAccessPolicy($this->getConfigFactoryStub(['hrflow_security.settings' => $settings]));
  }

  /**
   * Account.
   */
  private function account(array $roles, bool $bypass = FALSE): AccountInterface {
    $account = $this->createMock(AccountInterface::class);
    $account->method('getRoles')->willReturn($roles);
    $account->method('hasPermission')->willReturnCallback(fn($p) => $bypass && $p === FieldAccessPolicy::BYPASS_PERMISSION);
    return $account;
  }

  /**
   * Tests matrix.
   */
  public function testMatrix(): void {
    $data = ['date_of_birth' => 'x', 'annual_salary' => 1, 'dependents' => [], 'equipment_items' => [], 'job_title' => 'Engineer', 'mailing_address' => []];
    $visible = fn(array $roles) => array_keys($this->policy->filterData($data, $this->account($roles)));

    $this->assertSame(array_keys($data), $visible(['hrflow_hr']));
    $this->assertSame(['annual_salary', 'equipment_items', 'job_title'], $visible(['hrflow_finance']));
    $this->assertSame(['equipment_items', 'job_title', 'mailing_address'], $visible(['hrflow_it']));
    $this->assertSame(['equipment_items', 'job_title'], $visible(['hrflow_manager']));
  }

  /**
   * Tests owner and bypass see everything.
   */
  public function testOwnerAndBypassSeeEverything(): void {
    $this->assertTrue($this->policy->canViewField('date_of_birth', $this->account(['hrflow_employee']), TRUE));
    $this->assertFalse($this->policy->canViewField('date_of_birth', $this->account(['hrflow_employee']), FALSE));
    $this->assertTrue($this->policy->canViewField('date_of_birth', $this->account([], TRUE)));
  }

  /**
   * Tests unlisted fields are visible.
   */
  public function testUnlistedFieldsAreVisible(): void {
    $this->assertTrue($this->policy->canViewField('job_title', $this->account(['hrflow_it'])));
  }

}
