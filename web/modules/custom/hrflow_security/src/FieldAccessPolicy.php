<?php

declare(strict_types=1);

namespace Drupal\hrflow_security;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Session\AccountInterface;

/**
 * Field-level (element-level) access policy for onboarding submissions.
 *
 * Record-level access (may this person open this application at all?) is
 * decided by the workflow module; this policy then decides which fields of
 * that record they may see. Every output channel - detail page, PDF, CSV and
 * REST API - filters through here, so a field hidden on screen can never
 * leak through an export.
 */
class FieldAccessPolicy {

  public const BYPASS_PERMISSION = 'bypass hrflow field restrictions';

  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
  ) {}

  /**
   * Restricted element key => allowed roles.
   */
  public function rules(): array {
    return $this->configFactory->get('hrflow_security.settings')->get('restricted_fields') ?? [];
  }

  /**
   * Whether the account may see one element.
   */
  public function canViewField(string $key, AccountInterface $account, bool $is_owner = FALSE): bool {
    if ($is_owner || $account->hasPermission(self::BYPASS_PERMISSION)) {
      return TRUE;
    }
    $rules = $this->rules();
    if (!isset($rules[$key])) {
      return TRUE;
    }
    return (bool) array_intersect($rules[$key], $account->getRoles(TRUE));
  }

  /**
   * Element keys the account may NOT see.
   *
   * @return array<string, string>
   *   Keyed by element key, suitable for Webform 'excluded_elements'.
   */
  public function hiddenKeys(AccountInterface $account, bool $is_owner = FALSE): array {
    $hidden = [];
    foreach (array_keys($this->rules()) as $key) {
      if (!$this->canViewField((string) $key, $account, $is_owner)) {
        $hidden[$key] = $key;
      }
    }
    return $hidden;
  }

  /**
   * Removes restricted keys from raw submission data.
   */
  public function filterData(array $data, AccountInterface $account, bool $is_owner = FALSE): array {
    return array_diff_key($data, $this->hiddenKeys($account, $is_owner));
  }

}
