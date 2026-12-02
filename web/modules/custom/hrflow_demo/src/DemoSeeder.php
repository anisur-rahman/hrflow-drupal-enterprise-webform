<?php

declare(strict_types=1);

namespace Drupal\hrflow_demo;

use Dompdf\Dompdf;
use Dompdf\Options;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\File\FileExists;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\Session\AccountSwitcherInterface;
use Drupal\hrflow_core\DepartmentCatalog;
use Drupal\hrflow_workflow\ApplicationRepository;
use Drupal\hrflow_workflow\WorkflowManager;
use Drupal\user\UserInterface;

/**
 * Seeds synthetic demonstration data.
 *
 * Every name is an obviously fictional combination, every email uses the
 * reserved .invalid TLD, phone numbers use the 555-01xx fictional range and
 * uploaded "documents" are generated PDFs stamped SYNTHETIC SAMPLE.
 */
class DemoSeeder {

  public const DEPARTMENTS = [
    'Information Technology' => ['Software Engineering', 'Infrastructure and Cloud', 'Service Desk'],
    'Human Resources' => ['Talent Acquisition', 'Benefits and Payroll'],
    'Finance' => ['Accounting', 'Financial Planning and Analysis', 'Procurement'],
    'Operations' => ['Facilities', 'Logistics'],
    'Legal and Compliance' => ['Contracts', 'Privacy and Compliance'],
  ];

  public const STAFF = [
    'demo_employee' => [['hrflow_employee'], NULL],
    'demo_hr' => [['hrflow_hr'], 'Human Resources'],
    'demo_manager' => [['hrflow_manager'], 'Information Technology'],
    'demo_manager_finance' => [['hrflow_manager'], 'Finance'],
    'demo_manager_hr' => [['hrflow_manager'], 'Human Resources'],
    'demo_manager_ops' => [['hrflow_manager'], 'Operations'],
    'demo_manager_legal' => [['hrflow_manager'], 'Legal and Compliance'],
    'demo_finance' => [['hrflow_finance'], 'Finance'],
    'demo_it' => [['hrflow_it'], 'Information Technology'],
    'demo_auditor' => [['hrflow_auditor'], NULL],
    'demo_admin' => [['hrflow_admin'], NULL],
  ];

  private const FIRST = ['Avery', 'Jordan', 'Riley', 'Casey', 'Morgan', 'Quinn', 'Rowan', 'Skyler', 'Emerson', 'Harper', 'Reese', 'Dakota', 'Finley', 'Sage', 'Parker', 'Kendall', 'Logan', 'Hayden', 'Elliot', 'Blair', 'Cameron', 'Drew', 'Jamie', 'Taylor'];
  private const LAST = ['Sample', 'Testwell', 'Demoson', 'Placeholder', 'Mockley', 'Exampleton', 'Prototype', 'Sandbox', 'Trialson', 'Fictive', 'Synthetic', 'Notreal'];
  private const TITLES = [
    'Information Technology' => ['Software Engineer', 'Cloud Engineer', 'Service Desk Analyst'],
    'Human Resources' => ['Recruiter', 'Payroll Specialist'],
    'Finance' => ['Staff Accountant', 'Financial Analyst', 'Buyer'],
    'Operations' => ['Facilities Coordinator', 'Logistics Analyst'],
    'Legal and Compliance' => ['Contracts Specialist', 'Privacy Analyst'],
  ];

  /**
   * Target stage for each seeded application, cycled in order.
   */
  private const STAGE_PLAN = ['hr_review', 'manager_review', 'finance_review', 'it_provisioning', 'completed', 'hr_review', 'manager_review', 'completed', 'rejected', 'it_provisioning', 'finance_review', 'hr_review'];

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly DepartmentCatalog $departments,
    private readonly WorkflowManager $workflow,
    private readonly ApplicationRepository $repository,
    private readonly AccountSwitcherInterface $accountSwitcher,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly FileSystemInterface $fileSystem,
    private readonly Connection $database,
  ) {}

  /**
   * Runs all seed steps; safe to run more than once.
   *
   * @return string[]
   *   Report lines.
   */
  public function seed(int $applications): array {
    mt_srand(2026);
    $report = [];
    $report[] = sprintf('Departments: %d created.', $this->seedDepartments());
    $report[] = sprintf('Users: %d created.', $this->seedStaff());
    $report[] = sprintf('Resource pages: %d created.', $this->seedPages());
    $existing = (int) $this->database->query('SELECT COUNT(*) FROM {hrflow_application}')->fetchField();
    if ($existing > 0) {
      $report[] = sprintf('Applications: %d already exist, none created.', $existing);
    }
    else {
      // Do not spam reviewers' (fake) inboxes while seeding.
      $notify = $this->configFactory->getEditable('hrflow_notify.settings');
      $enabled = $notify->get('enabled');
      $notify->set('enabled', FALSE)->save();
      try {
        $report[] = sprintf('Applications: %d created.', $this->seedApplications($applications));
      }
      finally {
        $notify->set('enabled', $enabled)->save();
      }
    }
    return $report;
  }

  /**
   * Rows for the drush summary table.
   */
  public function userTable(): array {
    $rows = [];
    foreach (array_keys(self::STAFF) as $name) {
      $user = $this->loadUser($name);
      if ($user) {
        $tid = (int) $user->get('field_hrflow_department')->target_id;
        $rows[] = [$name, implode(', ', $user->getRoles(TRUE)), $tid ? $this->departments->label($tid) : '-'];
      }
    }
    return $rows;
  }

  /**
   * Seeds departments.
   */
  private function seedDepartments(): int {
    $storage = $this->entityTypeManager->getStorage('taxonomy_term');
    $created = 0;
    $weight = 0;
    foreach (self::DEPARTMENTS as $department => $divisions) {
      $parent = $this->term($department, 0);
      if (!$parent) {
        $parent = $storage->create(['vid' => DepartmentCatalog::VOCABULARY, 'name' => $department, 'weight' => $weight]);
        $parent->save();
        $created++;
      }
      foreach ($divisions as $i => $division) {
        if (!$this->term($division, (int) $parent->id())) {
          $storage->create(['vid' => DepartmentCatalog::VOCABULARY, 'name' => $division, 'parent' => $parent->id(), 'weight' => $i])->save();
          $created++;
        }
      }
      $weight++;
    }
    return $created;
  }

  /**
   * Term.
   */
  private function term(string $name, int $parent): ?object {
    $storage = $this->entityTypeManager->getStorage('taxonomy_term');
    $ids = $storage->getQuery()->accessCheck(FALSE)
      ->condition('vid', DepartmentCatalog::VOCABULARY)
      ->condition('name', $name)
      ->condition('parent', $parent)
      ->execute();
    return $ids ? $storage->load(reset($ids)) : NULL;
  }

  /**
   * Seeds staff.
   */
  private function seedStaff(): int {
    $created = 0;
    foreach (self::STAFF as $name => [$roles, $department]) {
      if ($this->loadUser($name)) {
        continue;
      }
      $this->createUser($name, $roles, $department ? (int) $this->term($department, 0)->id() : 0);
      $created++;
    }
    return $created;
  }

  /**
   * Creates user.
   */
  private function createUser(string $name, array $roles, int $department): UserInterface {
    $user = $this->entityTypeManager->getStorage('user')->create([
      'name' => $name,
      'mail' => str_replace('_', '.', $name) . '@example.invalid',
      'status' => 1,
      'roles' => $roles,
      'field_hrflow_department' => $department ?: NULL,
    ]);
    // Random, unrecoverable password: demo sign-in is via one-time links.
    $user->setPassword(bin2hex(random_bytes(24)));
    $user->save();
    return $user;
  }

  /**
   * Loads user.
   */
  private function loadUser(string $name): ?UserInterface {
    $users = $this->entityTypeManager->getStorage('user')->loadByProperties(['name' => $name]);
    return $users ? reset($users) : NULL;
  }

  /**
   * Creates resource pages and their footer / Help menu links.
   */
  private function seedPages(): int {
    // Slug => [title, also listed under the main menu's "Help" dropdown].
    $pages = [
      'help' => ['Help and frequently asked questions', TRUE],
      'benefits-guide' => ['Benefits guide', TRUE],
      'accessibility' => ['Accessibility statement', TRUE],
      'privacy' => ['Privacy and security notice', TRUE],
      'code-of-conduct' => ['Code of conduct', FALSE],
      'it-acceptable-use' => ['IT acceptable use and security policy', FALSE],
    ];
    $node_storage = $this->entityTypeManager->getStorage('node');
    $alias_storage = $this->entityTypeManager->getStorage('path_alias');
    $created = 0;
    $weight = 0;
    foreach ($pages as $slug => [$title, $in_main_menu]) {
      $aliases = $alias_storage->loadByProperties(['alias' => '/' . $slug]);
      if ($aliases) {
        $node = $node_storage->load((int) substr(reset($aliases)->getPath(), strlen('/node/')));
      }
      else {
        $node = $node_storage->create([
          'type' => 'hrflow_resource',
          'title' => $title,
          'field_hrflow_body' => ['value' => file_get_contents(dirname(__DIR__) . "/content/$slug.html"), 'format' => 'basic_html'],
          'path' => ['alias' => '/' . $slug],
          'status' => 1,
          'uid' => 1,
        ]);
        $node->save();
        $created++;
      }
      if (!$node) {
        continue;
      }
      $this->ensureMenuLink($node->id(), $title, 'footer', '', $weight);
      if ($in_main_menu) {
        $this->ensureMenuLink($node->id(), $title, 'main', 'hrflow_site.help_group', $weight);
      }
      $weight++;
    }
    return $created;
  }

  /**
   * Creates a menu link to a node unless the menu already has one.
   */
  private function ensureMenuLink(int|string $nid, string $title, string $menu, string $parent, int $weight): void {
    $storage = $this->entityTypeManager->getStorage('menu_link_content');
    $uri = 'entity:node/' . $nid;
    if ($storage->loadByProperties(['menu_name' => $menu, 'link.uri' => $uri])) {
      return;
    }
    $storage->create([
      'title' => $title,
      'link' => ['uri' => $uri],
      'menu_name' => $menu,
      'parent' => $parent,
      'weight' => $weight,
    ])->save();
  }

  /**
   * Creates synthetic applications and walks them through the workflow.
   */
  private function seedApplications(int $count): int {
    $hr = $this->loadUser('demo_hr');
    $finance = $this->loadUser('demo_finance');
    $it = $this->loadUser('demo_it');
    $managers = [];
    foreach (self::STAFF as $name => [$roles, $department]) {
      if (in_array('hrflow_manager', $roles, TRUE)) {
        $managers[$department] = $this->loadUser($name);
      }
    }
    $department_names = array_keys(self::DEPARTMENTS);
    for ($i = 0; $i < $count; $i++) {
      $first = self::FIRST[$i % count(self::FIRST)];
      $last = self::LAST[($i * 5) % count(self::LAST)];
      $department_name = $department_names[$i % count($department_names)];
      $department = $this->term($department_name, 0);
      $divisions = $this->departments->divisions((int) $department->id());
      $division = array_keys($divisions)[$i % count($divisions)];
      $target = self::STAGE_PLAN[$i % count(self::STAGE_PLAN)];
      // Finance-path applications need equipment above the threshold.
      $needs_finance = in_array($target, ['finance_review'], TRUE) || ($target === 'completed' && $i % 2 === 0) || ($target === 'it_provisioning' && $i % 3 === 0);

      $username = sprintf('employee%02d', $i + 1);
      $applicant = $this->loadUser($username) ?? $this->createUser($username, ['hrflow_employee'], (int) $department->id());

      $this->accountSwitcher->switchTo($applicant);
      try {
        $submission = $this->entityTypeManager->getStorage('webform_submission')->create([
          'webform_id' => 'employee_onboarding',
          'uid' => $applicant->id(),
          'in_draft' => FALSE,
          'data' => $this->applicationData($i, $first, $last, (int) $department->id(), (int) $division, $department_name, $needs_finance),
        ]);
        $submission->save();
        $this->attachDocuments($submission, "$first $last");
      }
      finally {
        $this->accountSwitcher->switchBack();
      }

      // Walk the application through the real workflow as each reviewer.
      $application = $this->repository->load((int) $submission->id());
      $guard = 0;
      while ($application && $application->stage !== $target && $application->isOpen() && $guard++ < 6) {
        $reviewer = match ($application->stage) {
          'hr_review' => $hr,
          'manager_review' => $managers[$department_name],
          'finance_review' => $finance,
          'it_provisioning' => $it,
          default => throw new \LogicException('Unexpected stage ' . $application->stage),
        };
        $reject = $target === 'rejected' && $application->stage === 'manager_review';
        $this->accountSwitcher->switchTo($reviewer);
        try {
          $application = $this->workflow->decide(
            $application,
            $reject ? 'reject' : 'approve',
            $reviewer,
            $reject ? 'Position was filled internally; requisition closed (synthetic demo comment).' : ($application->stage === 'it_provisioning' ? 'Laptop imaged, accounts created (synthetic demo comment).' : ''),
          );
        }
        finally {
          $this->accountSwitcher->switchBack();
        }
        if ($reject) {
          break;
        }
      }
    }
    return $count;
  }

  /**
   * Creates one submitted application at HR review for an applicant.
   *
   * @return string
   *   The tracking number.
   */
  public function createApplication(string $username, string $department_name, bool $finance_path): string {
    $department = $this->term($department_name, 0);
    if (!$department) {
      throw new \InvalidArgumentException("Unknown department $department_name.");
    }
    $divisions = $this->departments->divisions((int) $department->id());
    $applicant = $this->loadUser($username) ?? $this->createUser($username, ['hrflow_employee'], 0);
    $i = random_int(0, 50) * 12;
    $this->accountSwitcher->switchTo($applicant);
    try {
      $data = $this->applicationData($i, 'Robin', 'Fixture', (int) $department->id(), (int) array_key_first($divisions), $department_name, $finance_path);
      $submission = $this->entityTypeManager->getStorage('webform_submission')->create([
        'webform_id' => 'employee_onboarding',
        'uid' => $applicant->id(),
        'in_draft' => FALSE,
        'data' => $data,
      ]);
      $submission->save();
      $this->attachDocuments($submission, 'Robin Fixture');
    }
    finally {
      $this->accountSwitcher->switchBack();
    }
    return (string) $submission->getElementData('tracking_number');
  }

  /**
   * Application data.
   */
  private function applicationData(int $i, string $first, string $last, int $department, int $division, string $department_name, bool $needs_finance): array {
    $titles = self::TITLES[$department_name];
    $category = $i % 7 === 6 ? 'contractor' : ($i % 9 === 4 ? 'intern' : 'employee');
    $has_dependents = $i % 3 === 0;
    $location = ['onsite', 'hybrid', 'remote'][$i % 3];
    $dependents = $has_dependents ? [
      ['first_name' => 'Jessie', 'last_name' => $last, 'relationship' => 'spouse', 'date_of_birth' => sprintf('%d-04-12', 1985 + $i % 10)],
      ['first_name' => 'Kit', 'last_name' => $last, 'relationship' => 'child', 'date_of_birth' => sprintf('%d-09-03', 2015 + $i % 6)],
    ] : [];
    $equipment = $needs_finance ? ['laptop_developer', 'docking_station', 'headset'] : ['laptop_standard', 'headset'];
    return [
      'legal_first_name' => $first,
      'legal_last_name' => $last,
      'preferred_name' => '',
      'date_of_birth' => sprintf('%d-%02d-%02d', 1975 + ($i * 3) % 27, 1 + $i % 12, 1 + ($i * 7) % 28),
      'employment_category' => $category,
      'contract_company' => $category === 'contractor' ? 'Example Staffing Partners LLC' : '',
      'work_authorization' => 'yes',
      'veteran_status' => ['not_veteran', 'decline', 'protected_veteran'][$i % 3],
      'personal_email' => strtolower("$first.$last.$i") . '@example.invalid',
      'phone' => sprintf('202-555-01%02d', $i % 100),
      'preferred_contact_method' => 'email',
      'mailing_address' => [
        'address' => sprintf('%d Example Avenue', 100 + $i * 7),
        'address_2' => '',
        'city' => 'Springfield',
        'state_province' => 'Illinois',
        'postal_code' => '62701',
        'country' => 'United States',
      ],
      'emergency_contact_name' => "Alex $last",
      'emergency_contact_relationship' => 'Sibling',
      'emergency_contact_phone' => sprintf('202-555-01%02d', ($i + 50) % 100),
      'department' => $department,
      'division' => $division,
      'job_title' => $titles[$i % count($titles)],
      'employment_status' => $i % 5 === 0 ? 'part_time' : 'full_time',
      'work_location' => $location,
      'start_date' => date('Y-m-d', strtotime(sprintf('+%d days', 14 + $i * 3))),
      'annual_salary' => $category === 'contractor' ? '' : (string) (52000 + $i * 2750),
      'highest_education' => ['bachelor', 'master', 'associate', 'high_school'][$i % 4],
      'education_records' => [['institution' => 'Example State University', 'credential' => 'B.S.', 'field_of_study' => 'Business Administration', 'graduation_year' => (string) (2005 + $i % 15)]],
      'employment_records' => [['employer' => 'Sample Corporation', 'job_title' => 'Associate', 'start_year' => '2018', 'end_year' => '2024']],
      'has_dependents' => $has_dependents ? 'yes' : 'no',
      'dependents' => $dependents,
      'medical_plan' => $has_dependents ? 'family' : ($i % 4 === 1 ? 'waive' : 'employee_only'),
      'medical_waiver_reason' => (!$has_dependents && $i % 4 === 1) ? 'Covered under a family member\'s plan.' : '',
      'dental_plan' => $i % 2 ? 1 : 0,
      'vision_plan' => $i % 3 ? 1 : 0,
      'life_insurance' => $i % 4 === 0 ? 'supplemental' : 'basic',
      'fsa_annual_contribution' => (string) (($i % 4) * 600),
      'retirement_contribution' => (string) (3 + $i % 8),
      'equipment_items' => $equipment,
      'monitor_count' => (string) ($needs_finance ? 2 : 1),
      'home_office_kit' => $location === 'remote' ? 1 : 0,
      'software_access' => ['email_calendar', 'vpn'],
      'equipment_justification' => $needs_finance ? 'Role requires local container builds and a dual-monitor development setup (synthetic).' : '',
      'accommodation_needed' => $i % 8 === 2 ? 'yes' : 'no',
      'accommodation_details' => $i % 8 === 2 ? 'Screen reader licence and a sit-stand desk (synthetic).' : '',
      'ack_code_of_conduct' => 1,
      'ack_it_security' => 1,
      'ack_privacy' => 1,
      'certify_accurate' => 1,
      'electronic_signature' => "$first $last",
    ];
  }

  /**
   * Generates synthetic PDF documents and attaches them to the submission.
   */
  private function attachDocuments($submission, string $name): void {
    $directory = 'private://webform/employee_onboarding/' . $submission->id();
    $this->fileSystem->prepareDirectory($directory, FileSystemInterface::CREATE_DIRECTORY | FileSystemInterface::MODIFY_PERMISSIONS);
    $data = $submission->getData();
    $documents = ['resume' => 'Résumé', 'identity_document' => 'Identity document'];
    if (($data['employment_category'] ?? '') === 'contractor') {
      $documents['contractor_agreement'] = 'Contractor agreement';
    }
    $file_storage = $this->entityTypeManager->getStorage('file');
    $usage = \Drupal::service('file.usage');
    foreach ($documents as $key => $label) {
      $uri = $this->fileSystem->saveData($this->pdf($label, $name), "$directory/$key-sample.pdf", FileExists::Replace);
      $file = $file_storage->create([
        'uri' => $uri,
        'filename' => "$key-sample.pdf",
        'filemime' => 'application/pdf',
        'uid' => $submission->getOwnerId(),
        'status' => 1,
      ]);
      $file->save();
      $usage->add($file, 'webform', 'webform_submission', $submission->id());
      $data[$key] = (string) $file->id();
    }
    // Store file IDs without re-running handlers (tracking number is set).
    $submission->setData($data);
    $submission->resave();
  }

  /**
   * Pdf.
   */
  private function pdf(string $label, string $name): string {
    $options = new Options();
    $options->setIsRemoteEnabled(FALSE);
    $dompdf = new Dompdf($options);
    $dompdf->loadHtml(sprintf('<html><body style="font-family: sans-serif"><h1>SYNTHETIC SAMPLE</h1><h2>%s</h2><p>Applicant: %s</p><p>This file was generated by the HRFlow demo seeder. It is not a real document and contains no real personal information.</p></body></html>', htmlspecialchars($label), htmlspecialchars($name)));
    $dompdf->render();
    return (string) $dompdf->output();
  }

}
