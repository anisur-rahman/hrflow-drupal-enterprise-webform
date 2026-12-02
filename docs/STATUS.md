# Implementation status

Last verified: 2026-12-02 on macOS (Apple Silicon) with Docker Desktop 29.2, DDEV 1.25.1, PHP 8.3.30, MariaDB 10.11, Drupal 11.4.14, Webform 6.3.1, Drush 13.8.1.

## Verified

| Area | Evidence |
|---|---|
| Reproducible install from `config/sync` | `bash scripts/install.sh --force` on a clean database; `drush config:status` reports no drift |
| Composer / Drupal 11 compatibility | `composer install`, `composer validate --strict`, `composer audit` (no advisories); Webform 6.3.1 declares `^10.3 \|\| ^11.0` |
| 10-step wizard, drafts, conditional fields, AJAX dropdown, live calculations, repeatable rows, uploads, validation, tracking number, confirmation | Playwright `onboarding.spec.ts`, `drafts.spec.ts` |
| Multilevel workflow, segregation of duties, department scoping, rejection reasons, PDF | Playwright `workflow.spec.ts`; PHPUnit `WorkflowManagerTest`, `WorkflowPersistenceTest` |
| Dashboards (Views) with row-level security | Playwright `workflow.spec.ts`, `security.spec.ts` (CSV), kernel `testRowLevelAccessForManagers` |
| Field-level access in page / PDF / CSV / API | Playwright `api.spec.ts`, `security.spec.ts`; unit `FieldAccessPolicyTest` |
| REST API incl. CSRF and status codes | Playwright `api.spec.ts` |
| Email notifications | Mailpit check in `onboarding.spec.ts` (submission email) |
| Private documents, security headers, disabled registration | Playwright `security.spec.ts` |
| Audit log integrity | Kernel `AuditLoggerTest`; `drush hrflow:audit-verify` in install and after the workflow test |
| Accessibility (automated) | axe-core WCAG 2.0–2.2 A/AA on 30+ page states, skip link, 320 px reflow — 0 violations |
| Role-aware dropdown navigation (desktop + mobile, keyboard) | Playwright `navigation.spec.ts` |
| Code quality | PHPCS Drupal + DrupalPractice: clean; PHPStan level 5: clean; PHPUnit 70 tests / 738 assertions |

Totals at last run: **PHPUnit 70/70, Playwright 28/28.**

## Defects found and fixed during verification

- `symfony/runtime` Composer plugin had been disabled, so Drupal 11.4's `index.php` fatally errored (every page returned a PHP fatal with HTTP 200).
- Self-registration was not disabled (`administrators_only` is not a valid value; Drupal uses `admin_only`).
- Single "emergency contact" custom composite silently stored no data (Webform custom composites are always multi-value) → replaced with three fields.
- Tracking-number check character missed some single-character typos (even weights mod 32) → odd weights; now every substitution is detected (unit test enumerates all of them).
- Webform computed totals never recalculated (element keys are detected from the template text).
- SDC prop validation errors (nullable props) caused 500s on pages with status messages.
- Live hint inserted on blur shifted the submit button under the pointer, swallowing clicks.
- Webform action labels, confirmation token, duplicate "Home" menu link, menu active state.

## Known limitations / not done

- **Manual assistive-technology testing** (VoiceOver/NVDA/JAWS, speech input, 400% zoom) has not been performed; only automated axe-core and keyboard checks.
- **Browsers**: e2e tests run in Chromium only (not Firefox/WebKit).
- **PDFs are not tagged** (dompdf limitation); the HTML application page is the accessible equivalent.
- **Production deployment** is documented (`docs/DEPLOYMENT.md`) but was not executed against a real host. Email in DDEV goes to Mailpit; no SMTP transport is configured.
- **Notifications**: only the submission email is asserted automatically; transition emails are sent (audited as `notification.sent`) but not asserted in tests. Notifications are sent synchronously (no queue/retry).
- **API rate limiting** (HTTP 429) is implemented but not covered by an automated test.
- **No "return for correction"** stage: reviewers approve or reject; a rejected applicant contacts HR.
- **Authentication** is Drupal accounts only (no SSO/MFA); demo users sign in with one-time links.
- **Audit log** detects tampering but a database administrator could rewrite the entire chain; forward it to write-once storage in production.
- Performance/load testing has not been done.
- The original project folder is on an **exFAT** drive; DDEV cannot build there (no xattrs/symlinks), so the working copy must live on APFS (e.g. `~/Projects`). `install.sh` detects this and stops with an explanation.
