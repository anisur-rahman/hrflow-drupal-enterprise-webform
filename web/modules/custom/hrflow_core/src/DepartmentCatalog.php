<?php

declare(strict_types=1);

namespace Drupal\hrflow_core;

use Drupal\Core\Entity\EntityTypeManagerInterface;

/**
 * Reads departments (top-level terms) and divisions (child terms).
 */
class DepartmentCatalog {

  public const VOCABULARY = 'hrflow_department';

  /**
   * Static cache of the vocabulary tree for this request.
   */
  private ?array $tree = NULL;

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * Top-level departments.
   *
   * @return array<int, string>
   *   Term ID => name.
   */
  public function departments(): array {
    $options = [];
    foreach ($this->tree() as $term) {
      if ((int) $term->depth === 0) {
        $options[(int) $term->tid] = $term->name;
      }
    }
    return $options;
  }

  /**
   * Divisions, optionally limited to one department.
   *
   * @return array<int, string>
   *   Term ID => name.
   */
  public function divisions(?int $department = NULL): array {
    $options = [];
    foreach ($this->tree() as $term) {
      if ((int) $term->depth === 1 && ($department === NULL || in_array($department, array_map('intval', $term->parents), TRUE))) {
        $options[(int) $term->tid] = $term->name;
      }
    }
    return $options;
  }

  /**
   * Whether a division belongs to a department.
   */
  public function isDivisionOf(int $division, int $department): bool {
    return array_key_exists($division, $this->divisions($department));
  }

  /**
   * Human-readable label for a department or division term ID.
   */
  public function label(int|string|null $tid): string {
    foreach ($this->tree() as $term) {
      if ((int) $term->tid === (int) $tid) {
        return $term->name;
      }
    }
    return '';
  }

  /**
   * Active users holding the manager role for a department.
   *
   * @return int[]
   *   User IDs.
   */
  public function managerIds(int $department): array {
    return array_map('intval', array_values($this->entityTypeManager->getStorage('user')->getQuery()
      ->accessCheck(FALSE)
      ->condition('status', 1)
      ->condition('roles', 'hrflow_manager')
      ->condition('field_hrflow_department', $department)
      ->execute()));
  }

  /**
   * Loads the vocabulary tree once per request.
   */
  private function tree(): array {
    if ($this->tree === NULL) {
      $this->tree = $this->entityTypeManager->getStorage('taxonomy_term')->loadTree(self::VOCABULARY, 0, 2);
    }
    return $this->tree;
  }

}
