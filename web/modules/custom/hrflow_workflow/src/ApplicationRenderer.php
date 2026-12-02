<?php

declare(strict_types=1);

namespace Drupal\hrflow_workflow;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Url;
use Drupal\hrflow_core\DepartmentCatalog;
use Drupal\hrflow_core\OnboardingCalculator;
use Drupal\hrflow_security\FieldAccessPolicy;
use Drupal\webform\Plugin\WebformElement\WebformManagedFileBase;
use Drupal\webform\Plugin\WebformElementManagerInterface;
use Drupal\webform\WebformSubmissionInterface;

/**
 * Builds field-filtered views of an application for pages, PDFs and APIs.
 */
class ApplicationRenderer {

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly WebformElementManagerInterface $elementManager,
    private readonly FieldAccessPolicy $fieldPolicy,
    private readonly ApplicationAccess $access,
    private readonly WorkflowManager $workflow,
    private readonly ApplicationRepository $repository,
    private readonly DepartmentCatalog $departments,
  ) {}

  /**
   * Submission.
   */
  public function submission(Application $application): ?WebformSubmissionInterface {
    return $this->entityTypeManager->getStorage('webform_submission')->load($application->sid);
  }

  /**
   * Element keys of file upload elements.
   *
   * @return array<string, string>
   *   Key => title.
   */
  public function fileElements(WebformSubmissionInterface $submission): array {
    $keys = [];
    foreach ($submission->getWebform()->getElementsInitializedFlattenedAndHasValue() as $key => $element) {
      if ($this->elementManager->getElementInstance($element) instanceof WebformManagedFileBase) {
        $keys[$key] = (string) ($element['#title'] ?? $key);
      }
    }
    return $keys;
  }

  /**
   * Element keys the account may not see on this application.
   */
  public function hiddenKeys(Application $application, AccountInterface $account): array {
    return $this->fieldPolicy->hiddenKeys($account, $this->access->isOwner($application, $account));
  }

  /**
   * Webform-formatted submission details with restricted fields removed.
   */
  public function details(Application $application, AccountInterface $account, string $format = 'html'): array {
    $submission = $this->submission($application);
    if (!$submission) {
      return [];
    }
    $excluded = $this->hiddenKeys($application, $account) + $this->fileElements($submission);
    /** @var \Drupal\webform\WebformSubmissionViewBuilderInterface $view_builder */
    $view_builder = $this->entityTypeManager->getViewBuilder('webform_submission');
    return $view_builder->buildElements($submission->getWebform()->getElementsInitialized(), $submission, [
      'excluded_elements' => array_combine(array_keys($excluded), array_keys($excluded)),
      // HRFlow's FieldAccessPolicy is the authority on field visibility.
      'ignore_access' => TRUE,
      'exclude_empty' => TRUE,
    ], $format);
  }

  /**
   * Uploaded documents the account may download.
   *
   * @return array<int, array{key: string, label: string, filename: string, size: int, url: \Drupal\Core\Url}>
   *   Document descriptors.
   */
  public function documents(Application $application, AccountInterface $account): array {
    $submission = $this->submission($application);
    if (!$submission) {
      return [];
    }
    $hidden = $this->hiddenKeys($application, $account);
    $documents = [];
    $file_storage = $this->entityTypeManager->getStorage('file');
    foreach ($this->fileElements($submission) as $key => $label) {
      if (isset($hidden[$key])) {
        continue;
      }
      foreach ((array) $submission->getElementData($key) as $fid) {
        if ($fid && ($file = $file_storage->load($fid))) {
          $documents[] = [
            'key' => $key,
            'label' => $label,
            'filename' => $file->getFilename(),
            'size' => (int) $file->getSize(),
            'url' => Url::fromRoute('hrflow_workflow.document', ['application' => $application->trackingNumber, 'file' => $file->id()]),
          ];
        }
      }
    }
    return $documents;
  }

  /**
   * Element key that a file belongs to on this application, or NULL.
   */
  public function fileElementKey(Application $application, int $fid): ?string {
    $submission = $this->submission($application);
    if (!$submission) {
      return NULL;
    }
    foreach (array_keys($this->fileElements($submission)) as $key) {
      if (in_array($fid, array_map('intval', (array) $submission->getElementData($key)), TRUE)) {
        return $key;
      }
    }
    return NULL;
  }

  /**
   * Field-filtered raw data for machine output (CSV, REST).
   */
  public function data(Application $application, AccountInterface $account): array {
    $submission = $this->submission($application);
    if (!$submission) {
      return [];
    }
    return $this->fieldPolicy->filterData($submission->getData(), $account, $this->access->isOwner($application, $account));
  }

  /**
   * Summary values shown on every view of an application.
   */
  public function summary(Application $application, AccountInterface $account): array {
    $hidden = $this->hiddenKeys($application, $account);
    return [
      'tracking_number' => $application->trackingNumber,
      'applicant_name' => $application->applicantName,
      'job_title' => $application->jobTitle,
      'department' => $this->departments->label($application->department),
      'division' => $this->departments->label($application->division),
      'start_date' => $application->startDate,
      'stage' => $application->stage,
      'stage_label' => $this->workflow->stageLabel($application->stage),
      'equipment_total' => isset($hidden['equipment_total']) ? NULL : OnboardingCalculator::money($application->equipmentTotal),
      'benefits_monthly_total' => isset($hidden['benefits_monthly_total']) ? NULL : OnboardingCalculator::money($application->benefitsMonthlyTotal),
      'requires_finance' => $this->workflow->requiresFinance($application),
      'submitted' => $application->submitted,
    ];
  }

  /**
   * Workflow progress steps for the step indicator.
   *
   * @return array<int, array{label: string, status: string}>
   *   Steps with status complete|current|incomplete|rejected.
   */
  public function progress(Application $application): array {
    $route = $this->workflow->route($application);
    $decided = array_column($this->repository->decisions($application->sid), 'stage');
    $steps = [];
    foreach ($route as $stage) {
      if ($stage === 'completed') {
        $status = $application->stage === 'completed' ? 'complete' : 'incomplete';
      }
      elseif ($stage === $application->stage) {
        $status = 'current';
      }
      elseif ($application->stage === 'rejected' && $stage === end($decided)) {
        $status = 'rejected';
      }
      else {
        $status = in_array($stage, $decided, TRUE) ? 'complete' : 'incomplete';
      }
      $steps[] = ['label' => $this->workflow->stageLabel($stage), 'status' => $status];
    }
    return $steps;
  }

}
