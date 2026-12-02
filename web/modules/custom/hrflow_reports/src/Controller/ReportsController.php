<?php

declare(strict_types=1);

namespace Drupal\hrflow_reports\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\DependencyInjection\AutowireTrait;
use Drupal\hrflow_audit\AuditLogger;
use Drupal\hrflow_reports\CsvExporter;
use Drupal\hrflow_reports\PdfGenerator;
use Drupal\hrflow_workflow\Application;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * PDF and CSV downloads.
 */
final class ReportsController extends ControllerBase {

  use AutowireTrait;

  public function __construct(
    private readonly PdfGenerator $pdfGenerator,
    private readonly CsvExporter $csvExporter,
    private readonly AuditLogger $auditLogger,
  ) {}

  /**
   * Downloads a PDF summary of one application.
   */
  public function pdf(Application $application): Response {
    $pdf = $this->pdfGenerator->generate($application, $this->currentUser());
    $this->auditLogger->log('report.pdf_generated', 'Application PDF generated.', [
      'type' => 'hrflow_application',
      'id' => $application->sid,
      'tracking_number' => $application->trackingNumber,
    ], ['bytes' => strlen($pdf)]);
    return new Response($pdf, 200, [
      'Content-Type' => 'application/pdf',
      'Content-Disposition' => sprintf('attachment; filename="%s.pdf"', $application->trackingNumber),
      'Cache-Control' => 'no-store, private',
      'X-Content-Type-Options' => 'nosniff',
    ]);
  }

  /**
   * Streams a CSV of applications matching the query-string filters.
   */
  public function csv(Request $request): StreamedResponse {
    $account = $this->currentUser();
    $filters = array_intersect_key($request->query->all(), array_flip(['stage', 'department', 'from', 'to']));
    $filters = array_map(static fn($v) => is_scalar($v) ? (string) $v : '', $filters);
    $applications = $this->csvExporter->applications($account, $filters);
    $this->auditLogger->log('report.csv_exported', sprintf('CSV export of %d application(s).', count($applications)), [
      'type' => 'report',
      'id' => 'applications',
    ], ['filters' => $filters, 'rows' => count($applications)]);

    $exporter = $this->csvExporter;
    $response = new StreamedResponse(static function () use ($applications, $account, $exporter) {
      $out = fopen('php://output', 'w');
      // UTF-8 BOM so spreadsheet applications detect the encoding.
      fwrite($out, "\xEF\xBB\xBF");
      fputcsv($out, array_values($exporter->columns()), ',', '"', '');
      foreach ($applications as $application) {
        fputcsv($out, $exporter->row($application, $account), ',', '"', '');
      }
      fclose($out);
    });
    $response->headers->set('Content-Type', 'text/csv; charset=utf-8');
    $response->headers->set('Content-Disposition', sprintf('attachment; filename="hrflow-applications-%s.csv"', gmdate('Ymd-His')));
    $response->headers->set('Cache-Control', 'no-store, private');
    return $response;
  }

}
