<?php

declare(strict_types=1);

namespace Drupal\hrflow_demo\Drush\Commands;

use Drupal\hrflow_demo\DemoSeeder;
use Drush\Attributes as CLI;
use Drush\Commands\AutowireTrait;
use Drush\Commands\DrushCommands;

/**
 * Seeds synthetic demonstration data.
 */
final class DemoCommands extends DrushCommands {

  use AutowireTrait;

  public function __construct(
    private readonly DemoSeeder $seeder,
  ) {
    parent::__construct();
  }

  /**
   * Creates departments, demo users, resource pages and applications.
   *
   * All people, addresses and documents are synthetic. Passwords are random
   * and never printed; sign in with `drush uli --name=demo_hr`.
   */
  #[CLI\Command(name: 'hrflow:seed', aliases: ['hseed'])]
  #[CLI\Option(name: 'applications', description: 'Number of synthetic applications to create when none exist yet.')]
  #[CLI\Usage(name: 'drush hrflow:seed', description: 'Seed a fresh site.')]
  public function seed(array $options = ['applications' => 24]): int {
    $report = $this->seeder->seed((int) $options['applications']);
    foreach ($report as $line) {
      $this->logger()->success($line);
    }
    $this->io()->table(['User', 'Roles', 'Department'], $this->seeder->userTable());
    $this->io()->note('Passwords are random and not stored anywhere. Use: ddev drush uli --name=<user>');
    return self::EXIT_SUCCESS;
  }

  /**
   * Creates one synthetic application at HR review and prints its number.
   */
  #[CLI\Command(name: 'hrflow:demo-application')]
  #[CLI\Option(name: 'user', description: 'Applicant user name (created if missing).')]
  #[CLI\Option(name: 'department', description: 'Department name.')]
  #[CLI\Option(name: 'finance', description: 'Request equipment above the finance threshold.')]
  #[CLI\Usage(name: 'drush hrflow:demo-application --user=demo_employee --department="Information Technology" --finance', description: 'Create a finance-path application.')]
  public function application(array $options = ['user' => 'demo_employee', 'department' => 'Information Technology', 'finance' => FALSE]): int {
    $this->output()->writeln($this->seeder->createApplication((string) $options['user'], (string) $options['department'], (bool) $options['finance']));
    return self::EXIT_SUCCESS;
  }

}
