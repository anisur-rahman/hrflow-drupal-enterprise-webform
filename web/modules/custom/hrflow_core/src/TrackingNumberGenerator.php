<?php

declare(strict_types=1);

namespace Drupal\hrflow_core;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Database\Connection;

/**
 * Generates unique, non-sequential application tracking numbers.
 *
 * Format: PREFIX-YYYY-XXXXXX-C, e.g. HRF-2026-7KQ2MX-4, where X is a random
 * Crockford base32 character (no I, L, O or U to avoid transcription errors)
 * and C is a mod-32 check character that catches every single-character
 * typo and most adjacent transpositions when people type the number into
 * the lookup page. Random rather than sequential numbers do not leak
 * submission volume and cannot be enumerated.
 */
final class TrackingNumberGenerator {

  public const ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

  public function __construct(
    private readonly Connection $database,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly TimeInterface $time,
  ) {}

  /**
   * Generates a tracking number not yet used by any submission.
   */
  public function generate(): string {
    $prefix = $this->configFactory->get('hrflow_core.settings')->get('tracking_prefix') ?: 'HRF';
    $year = date('Y', $this->time->getRequestTime());
    for ($attempt = 0; $attempt < 20; $attempt++) {
      $body = '';
      for ($i = 0; $i < 6; $i++) {
        $body .= self::ALPHABET[random_int(0, 31)];
      }
      $number = sprintf('%s-%s-%s-%s', $prefix, $year, $body, self::checkCharacter($year . $body));
      if (!$this->exists($number)) {
        return $number;
      }
    }
    throw new \RuntimeException('Unable to allocate a unique tracking number.');
  }

  /**
   * Whether a tracking number is already stored on a submission.
   */
  public function exists(string $number): bool {
    return (bool) $this->database->select('webform_submission_data', 'd')
      ->condition('d.name', 'tracking_number')
      ->condition('d.value', $number)
      ->countQuery()
      ->execute()
      ->fetchField();
  }

  /**
   * Normalizes user input (case, whitespace, ambiguous characters).
   */
  public static function normalize(string $input): string {
    $value = strtoupper(preg_replace('/\s+/', '', $input));
    return strtr($value, ['O' => '0', 'I' => '1', 'L' => '1']);
  }

  /**
   * Validates the format and check character of a tracking number.
   */
  public static function isValid(string $number): bool {
    if (!preg_match('/^([A-Z]{2,5})-(\d{4})-([0-9A-HJKMNP-TV-Z]{6})-([0-9A-HJKMNP-TV-Z])$/', $number, $m)) {
      return FALSE;
    }
    return self::checkCharacter($m[2] . $m[3]) === $m[4];
  }

  /**
   * Computes a weighted mod-32 check character.
   *
   * Weights are odd (2i + 1) and therefore coprime with 32, so every
   * single-character substitution changes the check character.
   */
  public static function checkCharacter(string $payload): string {
    $sum = 0;
    foreach (str_split($payload) as $position => $char) {
      $sum += (strpos(self::ALPHABET, $char) ?: 0) * (2 * $position + 1);
    }
    return self::ALPHABET[$sum % 32];
  }

}
