<?php

declare(strict_types=1);

namespace Drupal\hrflow_reports;

use Dompdf\Dompdf;
use Dompdf\Options;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\Render\RendererInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\hrflow_workflow\Application;
use Drupal\hrflow_workflow\ApplicationRenderer;
use Drupal\hrflow_workflow\ApplicationRepository;
use Drupal\hrflow_workflow\WorkflowManager;

/**
 * Renders a field-filtered application summary to PDF.
 */
class PdfGenerator {

  public function __construct(
    private readonly ApplicationRenderer $applicationRenderer,
    private readonly ApplicationRepository $repository,
    private readonly WorkflowManager $workflow,
    private readonly RendererInterface $renderer,
    private readonly FileSystemInterface $fileSystem,
    private readonly DateFormatterInterface $dateFormatter,
    private readonly TimeInterface $time,
  ) {}

  /**
   * Returns the PDF binary for an application as seen by the account.
   */
  public function generate(Application $application, AccountInterface $account): string {
    $decisions = [];
    foreach ($this->repository->decisions($application->sid) as $decision) {
      $decisions[] = [
        'when' => $this->dateFormatter->format((int) $decision->created, 'short'),
        'stage' => $this->workflow->stageLabel($decision->stage),
        'decision' => $decision->decision,
        'reviewer' => $decision->reviewer,
        'comment' => $decision->comment,
      ];
    }
    $build = [
      '#theme' => 'hrflow_application_pdf',
      '#summary' => $this->applicationRenderer->summary($application, $account),
      '#progress' => $this->applicationRenderer->progress($application),
      '#decisions' => $decisions,
      '#details' => $this->applicationRenderer->details($application, $account),
      '#generated' => $this->dateFormatter->format($this->time->getCurrentTime(), 'long'),
      '#generated_by' => $account->getAccountName(),
    ];
    $html = (string) $this->renderer->renderInIsolation($build);

    $options = new Options();
    // Never fetch remote or local files referenced in the HTML.
    $options->setIsRemoteEnabled(FALSE);
    $options->setIsPhpEnabled(FALSE);
    $options->setIsJavascriptEnabled(FALSE);
    $options->setChroot([$this->fileSystem->getTempDirectory()]);
    $options->setTempDir($this->fileSystem->getTempDirectory());
    $options->setDefaultFont('DejaVu Sans');
    $dompdf = new Dompdf($options);
    $dompdf->loadHtml($html, 'UTF-8');
    $dompdf->setPaper('letter');
    $dompdf->addInfo('Title', 'Onboarding application ' . $application->trackingNumber);
    $dompdf->addInfo('Subject', 'HRFlow onboarding application summary');
    $dompdf->addInfo('Creator', 'HRFlow Enterprise eForms');
    $dompdf->render();
    return (string) $dompdf->output();
  }

}
