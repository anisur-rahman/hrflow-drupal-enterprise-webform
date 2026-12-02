/**
 * @file
 * Progressive enhancements for the onboarding eForm.
 *
 * All rules here are also enforced server-side by OnboardingValidator; this
 * script only gives earlier, accessible feedback.
 */
((Drupal, drupalSettings, once) => {
  const settings = drupalSettings.hrflow || {};

  /**
   * Creates (once) a polite live region after an element.
   */
  function liveRegion(anchor, id) {
    let region = document.getElementById(id);
    if (!region) {
      region = document.createElement('p');
      region.id = id;
      region.className = 'usa-hint hrflow-live-hint';
      region.setAttribute('aria-live', 'polite');
      anchor.insertAdjacentElement('afterend', region);
    }
    return region;
  }

  /**
   * Client-side equipment total, used only to flag the justification field.
   */
  function equipmentTotal(form) {
    const equipment = settings.equipment || {};
    const items = equipment.items || {};
    let total = 0;
    form.querySelectorAll('input[name^="equipment_items["]:checked').forEach((input) => {
      total += items[input.value] ? Number(items[input.value].price) : 0;
    });
    const monitors = form.querySelector('[name="monitor_count"]');
    if (monitors) {
      const count = Math.max(0, Math.min(Number(monitors.value) || 0, Number(equipment.monitor_max) || 0));
      total += count * (Number(equipment.monitor_price) || 0);
    }
    const kit = form.querySelector('[name="home_office_kit"]');
    if (kit && kit.checked && form.dataset.hrflowRemote === 'true') {
      total += Number(equipment.home_office_kit_price) || 0;
    }
    return total;
  }

  Drupal.behaviors.hrflowEquipmentJustification = {
    attach(context) {
      once('hrflow-equipment', 'form.webform-submission-employee-onboarding-form', context).forEach((form) => {
        const justification = form.querySelector('[name="equipment_justification"]');
        if (!justification) {
          return;
        }
        const hint = liveRegion(justification, 'hrflow-justification-hint');
        const update = () => {
          const required = equipmentTotal(form) > (Number((settings.equipment || {}).justification_threshold) || Infinity);
          justification.toggleAttribute('required', required);
          justification.setAttribute('aria-required', required ? 'true' : 'false');
          hint.textContent = required ? settings.messages.justification : '';
        };
        form.addEventListener('change', update);
        update();
      });
    },
  };

  Drupal.behaviors.hrflowSignatureMatch = {
    attach(context) {
      once('hrflow-signature', '[name="electronic_signature"]', context).forEach((input) => {
        const expected = (input.dataset.hrflowLegalName || '').trim().toLowerCase().replace(/\s+/g, ' ');
        if (!expected) {
          return;
        }
        const hint = liveRegion(input, 'hrflow-signature-hint');
        input.setAttribute('aria-describedby', `${input.getAttribute('aria-describedby') || ''} hrflow-signature-hint`.trim());
        input.addEventListener('blur', () => {
          const value = input.value.trim().toLowerCase().replace(/\s+/g, ' ');
          if (!value) {
            hint.textContent = '';
            return;
          }
          hint.textContent = value === expected ? settings.messages.signatureMatch : settings.messages.signatureMismatch;
        });
      });
    },
  };
})(Drupal, drupalSettings, once);
