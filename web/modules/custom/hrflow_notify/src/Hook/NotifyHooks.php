<?php

declare(strict_types=1);

namespace Drupal\hrflow_notify\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * Hook implementations for HRFlow Notifications.
 */
final class NotifyHooks {

  use StringTranslationTrait;

  /**
   * Implements hook_mail().
   */
  #[Hook('mail')]
  public function mail(string $key, array &$message, array $params): void {
    $options = ['langcode' => $message['langcode']];
    $args = [
      '@name' => $params['name'] ?? '',
      '@number' => $params['tracking_number'] ?? '',
      '@stage' => $params['stage_label'] ?? '',
      '@url' => $params['url'] ?? '',
    ];
    switch ($key) {
      case 'applicant_submitted':
        $message['subject'] = $this->t('[HRFlow] Onboarding application @number received', $args, $options);
        $message['body'][] = $this->t("Hello @name,\n\nWe received your onboarding application. Your tracking number is @number.\n\nIt is now in @stage. You will receive an email each time it moves to the next stage.\n\nView status: @url", $args, $options);
        break;

      case 'applicant_status':
        $message['subject'] = ($params['decision'] ?? '') === 'reject'
          ? $this->t('[HRFlow] Onboarding application @number was not approved', $args, $options)
          : $this->t('[HRFlow] Onboarding application @number: now @stage', $args, $options);
        $message['body'][] = $this->t("Hello @name,\n\nYour onboarding application @number is now in: @stage.", $args, $options);
        if (!empty($params['comment'])) {
          $message['body'][] = $this->t('Reviewer comment: @comment', ['@comment' => $params['comment']], $options);
        }
        $message['body'][] = $this->t('View details: @url', $args, $options);
        break;

      case 'reviewer_task':
        $message['subject'] = $this->t('[HRFlow] Action needed: @number awaits @stage', $args, $options);
        $message['body'][] = $this->t("Hello @name,\n\nOnboarding application @number is waiting for your decision (@stage).\n\nReview it here (sign-in required): @url", $args, $options);
        break;
    }
    $message['body'][] = $this->t("\n--\nHRFlow Enterprise eForms. This message contains no personal data; sign in to view the application.", [], $options);
  }

}
