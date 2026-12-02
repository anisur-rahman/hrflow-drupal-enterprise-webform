<?php

declare(strict_types=1);

namespace Drupal\Tests\hrflow_reports\Unit;

use Drupal\hrflow_reports\CsvExporter;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests spreadsheet formula injection protection.
 */
#[CoversClass(CsvExporter::class)]
#[Group('hrflow')]
final class CsvExporterTest extends UnitTestCase {

  /**
   * Cell provider.
   */
  public static function cellProvider(): array {
    return [
      ['=HYPERLINK("http://evil.example","x")', "'=HYPERLINK(\"http://evil.example\",\"x\")"],
      ['+cmd|calc', "'+cmd|calc"],
      ['@SUM(A1)', "'@SUM(A1)"],
      ["\t=1", "'\t=1"],
      ['-12.50', '-12.50'],
      ['Avery Sample', 'Avery Sample'],
      ['', ''],
      [1700, '1700'],
    ];
  }

  /**
   * Tests sanitize cell.
   */
  #[DataProvider('cellProvider')]
  public function testSanitizeCell(mixed $input, string $expected): void {
    $this->assertSame($expected, CsvExporter::sanitizeCell($input));
  }

}
