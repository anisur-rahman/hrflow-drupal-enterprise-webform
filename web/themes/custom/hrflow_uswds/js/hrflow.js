/**
 * @file
 * Theme behaviors.
 */
((Drupal, once) => {
  /**
   * Moves focus to the error summary after a failed submission so screen
   * reader and keyboard users learn about errors immediately (WCAG 3.3.1).
   */
  Drupal.behaviors.hrflowErrorFocus = {
    attach(context) {
      once('hrflow-error-focus', '.hrflow-alert.usa-alert--error', context).forEach((alert) => {
        alert.setAttribute('tabindex', '-1');
        alert.focus({ preventScroll: false });
      });
    },
  };

  /**
   * After moving between wizard pages, put focus on the step heading.
   */
  Drupal.behaviors.hrflowWizardFocus = {
    attach(context) {
      once('hrflow-wizard-focus', '.hrflow-wizard-progress .usa-step-indicator__heading', context).forEach((heading) => {
        if (document.querySelector('.hrflow-alert.usa-alert--error')) {
          return;
        }
        if (window.location.search.includes('page=')) {
          heading.setAttribute('tabindex', '-1');
          heading.focus({ preventScroll: true });
        }
      });
    },
  };
})(Drupal, once);
