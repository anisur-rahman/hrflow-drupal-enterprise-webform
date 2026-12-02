<?php

declare(strict_types=1);

namespace Drupal\hrflow_notify;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Mail\MailManagerInterface;
use Drupal\Core\Url;
use Drupal\hrflow_audit\AuditLogger;
use Drupal\hrflow_core\DepartmentCatalog;
use Drupal\hrflow_workflow\Application;
use Drupal\hrflow_workflow\WorkflowManager;

/**
 * Sends workflow notifications.
 *
 * Messages contain only the tracking number, stage and a link: the reader
 * must sign in to see any personal data, so a misdirected email leaks
 * nothing sensitive.
 */
class Notifier {

  public function __construct(
    private readonly MailManagerInterface $mailManager,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly DepartmentCatalog $departments,
    private readonly WorkflowManager $workflow,
    private readonly AuditLogger $auditLogger,
  ) {}

  /**
   * Tells the applicant their application was received or changed stage.
   */
  public function notifyApplicant(Application $application, string $key, array $params = []): int {
    $user = $this->entityTypeManager->getStorage('user')->load($application->uid);
    if (!$user || !$user->getEmail()) {
      return 0;
    }
    return $this->send($key, [$user], $application, $params);
  }

  /**
   * Tells the reviewers of the application's current stage there is work.
   */
  public function notifyReviewers(Application $application): int {
    if (!$application->isOpen()) {
      return 0;
    }
    $storage = $this->entityTypeManager->getStorage('user');
    if ($application->stage === 'manager_review') {
      $uids = $this->departments->managerIds($application->department);
    }
    else {
      $role = $this->configFactory->get('hrflow_notify.settings')->get('stage_roles.' . $application->stage);
      $uids = $role ? $storage->getQuery()->accessCheck(FALSE)->condition('status', 1)->condition('roles', $role)->execute() : [];
    }
    // Never ask applicants to review themselves.
    $uids = array_diff($uids, [$application->uid]);
    return $uids ? $this->send('reviewer_task', $storage->loadMultiple($uids), $application) : 0;
  }

  /**
   * Sends one message per recipient and audits the count (not addresses).
   *
   * @param string $key
   *   The hook_mail() message key.
   * @param \Drupal\user\UserInterface[] $recipients
   *   Recipients.
   * @param \Drupal\hrflow_workflow\Application $application
   *   The application the message is about.
   * @param array $params
   *   Extra message parameters.
   *
   * @return int
   *   Number of messages accepted by the mail system.
   */
  private function send(string $key, array $recipients, Application $application, array $params = []): int {
    if (!$this->configFactory->get('hrflow_notify.settings')->get('enabled')) {
      return 0;
    }
    $params += [
      'tracking_number' => $application->trackingNumber,
      'stage_label' => $this->workflow->stageLabel($application->stage),
      'url' => Url::fromRoute('hrflow_workflow.application', ['application' => $application->trackingNumber], ['absolute' => TRUE])->toString(),
    ];
    $sent = 0;
    foreach ($recipients as $recipient) {
      if (!$recipient->getEmail()) {
        continue;
      }
      $params['name'] = $recipient->getDisplayName();
      $result = $this->mailManager->mail('hrflow_notify', $key, $recipient->getEmail(), $recipient->getPreferredLangcode(), $params);
      if (!empty($result['result'])) {
        $sent++;
      }
    }
    $this->auditLogger->log('notification.sent', sprintf('Sent %d "%s" notification(s).', $sent, $key), [
      'type' => 'hrflow_application',
      'id' => $application->sid,
      'tracking_number' => $application->trackingNumber,
    ], ['key' => $key, 'recipients' => count($recipients), 'sent' => $sent]);
    return $sent;
  }

}
