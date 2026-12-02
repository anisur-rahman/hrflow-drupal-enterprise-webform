<?php

declare(strict_types=1);

namespace Drupal\Tests\hrflow_core\Unit;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Database\Query\SelectInterface;
use Drupal\Core\Database\StatementInterface;
use Drupal\hrflow_core\TrackingNumberGenerator;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests tracking number format, check character and uniqueness retries.
 */
#[CoversClass(TrackingNumberGenerator::class)]
#[Group('hrflow')]
final class TrackingNumberGeneratorTest extends UnitTestCase {

  /**
   * Builds a generator whose "exists" query returns the given results in turn.
   */
  private function generator(array $exists): TrackingNumberGenerator {
    $statement = $this->createMock(StatementInterface::class);
    $statement->method('fetchField')->willReturnOnConsecutiveCalls(...array_values($exists));
    $select = $this->createMock(SelectInterface::class);
    $select->method('condition')->willReturnSelf();
    $select->method('countQuery')->willReturnSelf();
    $select->method('execute')->willReturn($statement);
    $database = $this->createMock(Connection::class);
    $database->method('select')->willReturn($select);
    $time = $this->createMock(TimeInterface::class);
    $time->method('getRequestTime')->willReturn(mktime(12, 0, 0, 6, 1, 2026));
    return new TrackingNumberGenerator($database, $this->getConfigFactoryStub(['hrflow_core.settings' => ['tracking_prefix' => 'HRF']]), $time);
  }

  /**
   * Tests generated numbers are valid and unique.
   */
  public function testGeneratedNumbersAreValidAndUnique(): void {
    $generator = $this->generator(array_fill(0, 200, 0));
    $numbers = [];
    for ($i = 0; $i < 200; $i++) {
      $number = $generator->generate();
      $this->assertMatchesRegularExpression('/^HRF-2026-[0-9A-HJKMNP-TV-Z]{6}-[0-9A-HJKMNP-TV-Z]$/', $number);
      $this->assertTrue(TrackingNumberGenerator::isValid($number));
      $numbers[$number] = TRUE;
    }
    $this->assertCount(200, $numbers);
  }

  /**
   * Tests retries on collision.
   */
  public function testRetriesOnCollision(): void {
    $number = $this->generator([1, 1, 0])->generate();
    $this->assertTrue(TrackingNumberGenerator::isValid($number));
  }

  /**
   * Tests gives up after repeated collisions.
   */
  public function testGivesUpAfterRepeatedCollisions(): void {
    $this->expectException(\RuntimeException::class);
    $this->generator(array_fill(0, 20, 1))->generate();
  }

  /**
   * Tests check character catches typos.
   */
  public function testCheckCharacterCatchesTypos(): void {
    $valid = '2026ABCDEF';
    $number = 'HRF-2026-ABCDEF-' . TrackingNumberGenerator::checkCharacter($valid);
    $this->assertTrue(TrackingNumberGenerator::isValid($number));
    // Every single-character substitution in the random part is detected.
    $alphabet = str_split(TrackingNumberGenerator::ALPHABET);
    foreach (range(9, 14) as $position) {
      foreach ($alphabet as $char) {
        if ($char !== $number[$position]) {
          $typo = substr_replace($number, $char, $position, 1);
          $this->assertFalse(TrackingNumberGenerator::isValid($typo), $typo);
        }
      }
    }
  }

  /**
   * Tests normalize.
   */
  public function testNormalize(): void {
    $this->assertSame('HRF-2026-0A1B1C-X', TrackingNumberGenerator::normalize(' hrf-2026-oaibLc-x '));
    $this->assertFalse(TrackingNumberGenerator::isValid('HRF-2026-ABCDEF'));
    $this->assertFalse(TrackingNumberGenerator::isValid("HRF-2026-ABCDEF-1' OR 1=1"));
  }

}
