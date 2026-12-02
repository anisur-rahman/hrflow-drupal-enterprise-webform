# Accessibility (WCAG 2.2 AA / Section 508)

## Design decisions

- **USWDS components** for forms, alerts, tables, step indicator, cards and navigation; **black-and-white palette**: body text #1b1b1b on #fff (17.4:1). Status is never conveyed by color alone — stage tags differ by text and border style, the step indicator includes visually-hidden "completed / not completed" text.
- **Forms**: every control has a visible `<label>`; groups use `<fieldset>`/`<legend>`; label → hint → error → control order; required fields marked with text (`*` in an `<abbr title="required">`) and the `required` attribute; `autocomplete` tokens on personal fields (WCAG 1.3.5).
- **Errors**: Inline Form Errors produces an error summary with links to each field ("There is a problem"), each field shows its message prefixed "Error:", inputs get `aria-invalid`, and focus moves to the summary (3.3.1, 3.3.3).
- **Wizard**: USWDS step indicator with "Step X of 10" heading; focus moves to the step heading on page change; drafts save automatically so there is no time limit (2.2.1); Back never loses data.
- **Dynamic updates**: department→division and computed totals update via AJAX into `aria-live` regions; Webform announces recalculated totals.
- **No layout shift on blur**: live hint regions reserve their space so controls don't move under the pointer (found and fixed by the e2e suite).
- **Electronic signature** is typed, not drawn, so it works with keyboards, switch devices and speech input.
- **Navigation**: USWDS header; dropdown parents are `<button aria-expanded aria-controls>` (Enter/Space to open, Escape to close), the current page has `aria-current="page"` and its section is marked; on small screens the menu becomes a slide-out with expandable sections.
- **Keyboard**: skip link is the first focusable element; focus indicator is a 4px solid outline with offset (2.4.7, 2.4.11).
- **Reflow** at 320 CSS px without horizontal scrolling (1.4.10); step labels collapse on narrow screens while counters remain.
- `prefers-reduced-motion` and Windows forced-colors mode are respected.

## Automated testing

`tests/e2e/accessibility.spec.ts` and `tests/e2e/onboarding.spec.ts` run axe-core with tags `wcag2a, wcag2aa, wcag21a, wcag21aa, wcag22aa` on:

- anonymous pages (home, sign-in, catalog, help, benefits guide, accessibility, privacy);
- every role's dashboards, reports, audit log, API docs, departments, track, my applications;
- application detail and decision form;
- wizard steps 1, 2 (with errors), 3, 6, 8 (after uploads), review page and confirmation;
- home, form and my-applications at 320 px width.

Plus keyboard checks for the skip link and a reflow overflow check. All pass.

## Not yet verified

Automated tools find only part of WCAG issues. Manual testing with screen readers (VoiceOver, NVDA, JAWS), speech input and zoom at 400% **has not been done** and is required before production use. Generated PDFs are not tagged PDFs; the same content is available as accessible HTML.
