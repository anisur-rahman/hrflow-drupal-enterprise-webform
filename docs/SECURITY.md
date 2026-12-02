# Security

## Access model

Three layers, all enforced on the server:

1. **Route / page access**: permissions per role (`config/sync/user.role.hrflow_*.yml`). Self-registration is disabled (`admin_only`).
2. **Record-level access** (`ApplicationAccess`): applicants see their own applications; HR, Finance and IT see all; managers see only applications whose department matches the department on their account. Views, CSV, counters and the REST collection all go through the `hrflow_application_access` query tag, so a listing can never show a row the detail page would refuse.
3. **Field-level access** (`FieldAccessPolicy`, `hrflow_security.settings:restricted_fields`): e.g. date of birth and dependents → HR only; salary and benefits → HR and Finance; contact details → HR, manager, IT; résumé → HR and manager. Applicants always see their own data. The same policy filters the detail page, PDF, CSV and API.

| Role | Decides at | Sees |
|---|---|---|
| Employee | — | Own applications, all fields |
| HR | HR review | All applications, all fields |
| Manager | Manager review (own department) | Own department; no DOB, salary, dependents, benefits, ID document |
| Finance | Finance review | All; salary and benefits, no contact/ID/résumé |
| IT | IT provisioning | All; contact, address, accommodations, equipment; no salary/benefits |
| Auditor | — | Audit log only |
| HRFlow admin | — | Settings, dashboards, audit log (not restricted PII) |

Workflow guards: stage permission, **segregation of duties** (no one decides on their own application), department match for managers, closed applications cannot be changed, and optimistic concurrency.

## Personal data

- Only synthetic data in this repository; the seeder uses reserved `.invalid` email domains and the 555-01xx fictional phone range.
- Uploaded documents use the **private** file system outside the web root (`../private`). Webform's own `/system/files/...` URLs deny reviewers; reviewers download through `/hrflow/applications/{tracking}/documents/{fid}`, which checks record and field access, sends `Content-Disposition: attachment`, `nosniff` and `no-store`, and is audited.
- Notification emails contain only a tracking number, stage and link.
- Benefit/equipment totals and tracking numbers are computed server-side; client-sent values are ignored.
- CSV cells starting with `= + - @ TAB CR` are prefixed with `'` (CWE-1236). PDFs are rendered with dompdf remote/PHP/JS disabled and a chroot.

## Tracking numbers

Random (Crockford base32, 30 bits per year) rather than sequential, so they don't reveal volume and can't be enumerated. Lookups are rate-limited (20/hour/user). Unknown and unauthorized numbers return the same response (web) or 404 (API).

## Headers

Set by `SecurityHeadersSubscriber` on front-end pages:
`Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self' data:; connect-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'`, plus `X-Content-Type-Options`, `Referrer-Policy`, `Permissions-Policy`, `X-Frame-Options`, and `Cache-Control: no-store, private` on application, document, report and API responses. (`style-src 'unsafe-inline'` is needed for Drupal/Webform inline style attributes; scripts are strictly same-origin.)

## Audit log

`hrflow_audit_log` records: sign-in/out, role changes, submissions, draft saves, views, denied access, document downloads/denials, PDF and CSV generation, API reads/lists/decisions, decisions and notifications. Each row stores `prev_hash` and `hash = sha256(row + prev_hash)`; `drush hrflow:audit-verify` exits non-zero if any row was edited, deleted or reordered. Messages never contain field values; reviewer comments are recorded only as a length. (The chain detects tampering; it does not prevent a database administrator from rewriting the whole chain — ship it to write-once storage or a SIEM for that.)

## Secrets

No secrets are committed. `settings.php` is committed and contains no credentials; database settings come from DDEV's `settings.ddev.php` (git-ignored) or `settings.local.php` / environment variables in other environments (`HRFLOW_HASH_SALT`). Demo accounts have random, unprinted passwords; use `drush uli`.

## Dependency hygiene

CI runs `composer audit`, PHPCS (Drupal + DrupalPractice) and PHPStan level 5. Composer and npm dependencies are locked.

## Reporting

This is a demonstration project; please open a GitHub issue (without exploit details) or contact the maintainer privately.
