<?php

declare(strict_types=1);

namespace Drupal\hrflow_dashboard\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\DependencyInjection\AutowireTrait;
use Drupal\Core\Url;
use Drupal\hrflow_core\DepartmentCatalog;
use Drupal\hrflow_core\OnboardingCalculator;
use Drupal\hrflow_workflow\ApplicationAccess;
use Drupal\hrflow_workflow\ApplicationRepository;
use Drupal\hrflow_workflow\WorkflowManager;

/**
 * Landing page and role dashboards.
 */
final class DashboardController extends ControllerBase {

  use AutowireTrait;

  /**
   * Dashboard definitions: queue stage and Views display per role.
   */
  private const DASHBOARDS = [
    'hr' => ['stage' => 'hr_review', 'queue' => 'block_hr_queue'],
    'manager' => ['stage' => 'manager_review', 'queue' => 'block_manager_queue'],
    'finance' => ['stage' => 'finance_review', 'queue' => 'block_finance_queue'],
    'it' => ['stage' => 'it_provisioning', 'queue' => 'block_it_queue'],
  ];

  public function __construct(
    private readonly ApplicationRepository $repository,
    private readonly WorkflowManager $workflow,
    private readonly ApplicationAccess $access,
    private readonly DepartmentCatalog $departments,
  ) {}

  /**
   * Front page: role-aware task links.
   */
  public function home(): array {
    $account = $this->currentUser();
    $links = [
      ['route' => 'entity.webform.canonical', 'params' => ['webform' => 'employee_onboarding'], 'title' => $this->t('Start or continue onboarding'), 'text' => $this->t('Complete the 10-step onboarding eForm. Drafts are saved automatically.')],
      ['route' => 'hrflow_workflow.my_applications', 'title' => $this->t('My applications'), 'text' => $this->t('See the status and approval history of your onboarding application.')],
      ['route' => 'hrflow_workflow.track', 'title' => $this->t('Track an application'), 'text' => $this->t('Look up an application by its tracking number.')],
      ['route' => 'hrflow_dashboard.hr', 'title' => $this->t('HR dashboard'), 'text' => $this->t('Review new applications and monitor every stage.')],
      ['route' => 'hrflow_dashboard.manager', 'title' => $this->t('Manager dashboard'), 'text' => $this->t('Approve new hires joining your department.')],
      ['route' => 'hrflow_dashboard.finance', 'title' => $this->t('Finance dashboard'), 'text' => $this->t('Approve equipment requests above the finance threshold.')],
      ['route' => 'hrflow_dashboard.it', 'title' => $this->t('IT dashboard'), 'text' => $this->t('Provision equipment, accounts and accommodations.')],
      ['route' => 'hrflow_reports.page', 'title' => $this->t('Reports'), 'text' => $this->t('Filter applications and export CSV.')],
      ['route' => 'view.hrflow_audit_log.page_audit', 'title' => $this->t('Audit log'), 'text' => $this->t('Tamper-evident record of security events.')],
      ['route' => 'hrflow_dashboard.departments', 'title' => $this->t('Departments'), 'text' => $this->t('Departments, divisions and their managers.')],
      ['route' => 'hrflow_dashboard.catalog', 'title' => $this->t('Equipment and benefits catalog'), 'text' => $this->t('Current prices used by the onboarding calculations.')],
      ['route' => 'hrflow_api.docs', 'title' => $this->t('API documentation'), 'text' => $this->t('REST endpoints for system integrations.')],
    ];
    $cards = [];
    foreach ($links as $link) {
      try {
        $url = Url::fromRoute($link['route'], $link['params'] ?? []);
      }
      catch (\Exception) {
        continue;
      }
      if ($url->access($account)) {
        $cards[] = ['title' => $link['title'], 'text' => $link['text'], 'url' => $url];
      }
    }
    return [
      '#theme' => 'hrflow_home',
      '#cards' => $cards,
      '#authenticated' => $account->isAuthenticated(),
      '#login_url' => Url::fromRoute('user.login'),
      '#cache' => ['contexts' => ['user.permissions', 'user.roles:authenticated']],
    ];
  }

  /**
   * Role dashboard: stat cards, the role's work queue and all visible items.
   */
  public function dashboard(string $role): array {
    $definition = self::DASHBOARDS[$role];
    $account = $this->currentUser();
    $counts = $this->repository->countsByStage($account);
    $open = array_sum(array_diff_key($counts, array_flip(WorkflowManager::TERMINAL_STAGES)));

    $stats = [
      ['label' => $this->t('Awaiting your stage'), 'value' => $counts[$definition['stage']] ?? 0, 'emphasis' => TRUE],
      ['label' => $this->t('Open applications'), 'value' => $open],
      ['label' => $this->t('Completed'), 'value' => $counts['completed'] ?? 0],
      ['label' => $this->t('Rejected'), 'value' => $counts['rejected'] ?? 0],
    ];
    if ($role === 'finance') {
      $stats[] = ['label' => $this->t('Equipment awaiting finance'), 'value' => OnboardingCalculator::money($this->repository->openTotal($account, 'equipment_total', 'finance_review'))];
    }
    if ($role === 'it') {
      $stats[] = ['label' => $this->t('Equipment to provision'), 'value' => OnboardingCalculator::money($this->repository->openTotal($account, 'equipment_total', 'it_provisioning'))];
    }
    if ($role === 'hr') {
      $stats[] = ['label' => $this->t('Monthly premiums (open)'), 'value' => OnboardingCalculator::money($this->repository->openTotal($account, 'benefits_monthly_total'))];
    }

    $scope = NULL;
    if ($role === 'manager') {
      $department = $this->access->departmentOf($account);
      $scope = $department
        ? $this->t('Showing applications for the @department department.', ['@department' => $this->departments->label($department)])
        : $this->t('No department is assigned to your account, so no applications are shown. Ask an administrator to set your HRFlow department.');
    }

    $stage_breakdown = [];
    foreach ($this->workflow->stages() as $stage => $label) {
      $stage_breakdown[] = ['stage' => $stage, 'label' => $label, 'count' => $counts[$stage] ?? 0];
    }

    return [
      '#theme' => 'hrflow_dashboard',
      '#role' => $role,
      '#scope' => $scope,
      '#stats' => $stats,
      '#stages' => $stage_breakdown,
      '#queue_title' => $this->t('Work queue: @stage', ['@stage' => $this->workflow->stageLabel($definition['stage'])]),
      '#queue' => ['#type' => 'view', '#name' => 'hrflow_applications', '#display_id' => $definition['queue'], '#embed' => TRUE],
      '#all' => ['#type' => 'view', '#name' => 'hrflow_applications', '#display_id' => 'block_all', '#embed' => TRUE],
      '#cache' => [
        'contexts' => ['user', 'url.query_args'],
        'tags' => [ApplicationRepository::LIST_CACHE_TAG],
        'max-age' => 0,
      ],
    ];
  }

}
