<?php

declare(strict_types=1);

namespace Drupal\hrflow_reports\Form;

use Drupal\Core\DependencyInjection\AutowireTrait;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\hrflow_core\DepartmentCatalog;
use Drupal\hrflow_core\OnboardingCalculator;
use Drupal\hrflow_reports\CsvExporter;
use Drupal\hrflow_workflow\WorkflowManager;

/**
 * Report filters, an on-screen summary and the CSV download.
 */
final class ReportsForm extends FormBase {

  use AutowireTrait;

  public function __construct(
    protected CsvExporter $csvExporter,
    protected WorkflowManager $workflow,
    protected DepartmentCatalog $departments,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'hrflow_reports_filters';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $query = $this->getRequest()->query;
    $filters = [
      'stage' => (string) $query->get('stage', ''),
      'department' => (string) $query->get('department', ''),
      'from' => (string) $query->get('from', ''),
      'to' => (string) $query->get('to', ''),
    ];
    $form['#method'] = 'get';
    $form['#token'] = FALSE;
    $form['#after_build'][] = [self::class, 'removeFormBuildFields'];
    $form['filters'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Filter applications'),
      '#attributes' => ['class' => ['hrflow-report-filters']],
    ];
    $form['filters']['stage'] = [
      '#type' => 'select',
      '#title' => $this->t('Stage'),
      '#options' => ['' => $this->t('- Any -')] + array_map('strval', $this->workflow->stages()),
      '#default_value' => $filters['stage'],
    ];
    $form['filters']['department'] = [
      '#type' => 'select',
      '#title' => $this->t('Department'),
      '#options' => ['' => $this->t('- Any -')] + $this->departments->departments(),
      '#default_value' => $filters['department'],
    ];
    $form['filters']['from'] = [
      '#type' => 'date',
      '#title' => $this->t('Submitted from'),
      '#default_value' => $filters['from'],
    ];
    $form['filters']['to'] = [
      '#type' => 'date',
      '#title' => $this->t('Submitted to'),
      '#default_value' => $filters['to'],
    ];
    $form['filters']['actions'] = ['#type' => 'actions'];
    $form['filters']['actions']['submit'] = ['#type' => 'submit', '#value' => $this->t('Apply filters'), '#name' => ''];

    $applications = $this->csvExporter->applications($this->currentUser(), $filters);
    $form['download'] = [
      '#type' => 'link',
      '#title' => $this->t('Download CSV (@count rows)', ['@count' => count($applications)]),
      '#url' => Url::fromRoute('hrflow_reports.csv', [], ['query' => array_filter($filters)]),
      '#attributes' => ['class' => ['usa-button', 'usa-button--outline'], 'download' => ''],
      '#prefix' => '<p>',
      '#suffix' => '</p>',
    ];

    // Summary: count and equipment total by department and stage.
    $summary = [];
    foreach ($applications as $application) {
      $department = $this->departments->label($application->department) ?: (string) $this->t('Unassigned');
      $summary[$department][$application->stage] = ($summary[$department][$application->stage] ?? 0) + 1;
      $summary[$department]['_equipment'] = ($summary[$department]['_equipment'] ?? 0) + $application->equipmentTotal;
    }
    ksort($summary);
    $stages = $this->workflow->stages();
    $header = [$this->t('Department')];
    foreach ($stages as $label) {
      $header[] = $label;
    }
    $header[] = $this->t('Equipment requested');
    $rows = [];
    foreach ($summary as $department => $counts) {
      $row = [['data' => $department, 'header' => TRUE, 'scope' => 'row']];
      foreach (array_keys($stages) as $stage) {
        $row[] = $counts[$stage] ?? 0;
      }
      $row[] = OnboardingCalculator::money($counts['_equipment']);
      $rows[] = $row;
    }
    $form['summary'] = [
      '#type' => 'table',
      '#caption' => $this->t('Applications by department and stage (@count total, filters applied)', ['@count' => count($applications)]),
      '#header' => $header,
      '#rows' => $rows,
      '#empty' => $this->t('No applications match these filters.'),
      '#attributes' => ['class' => ['usa-table', 'usa-table--borderless', 'usa-table--striped']],
    ];
    $form['#cache'] = ['max-age' => 0];
    return $form;
  }

  /**
   * Removes form_build_id/form_id from the GET query string.
   */
  public static function removeFormBuildFields(array $form): array {
    unset($form['form_build_id'], $form['form_id'], $form['form_token']);
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {}

}
