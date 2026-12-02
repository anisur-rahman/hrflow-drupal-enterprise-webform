<?php

declare(strict_types=1);

namespace Drupal\hrflow_core\Twig;

use Drupal\hrflow_core\OnboardingCalculator;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Exposes the onboarding calculator to Twig (computed Webform elements).
 */
final class HrflowTwigExtension extends AbstractExtension {

  public function __construct(
    private readonly OnboardingCalculator $calculator,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function getFunctions(): array {
    return [
      new TwigFunction('hrflow_benefits_total', fn(array $data) => $this->calculator->benefitsMonthlyTotal($data)),
      new TwigFunction('hrflow_equipment_total', fn(array $data) => $this->calculator->equipmentTotal($data)),
      new TwigFunction('hrflow_money', [OnboardingCalculator::class, 'money']),
    ];
  }

}
