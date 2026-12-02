# Testing

| Suite | Tool | Where | Count |
|---|---|---|---|
| Unit | PHPUnit 11 | `web/modules/custom/*/tests/src/Unit` | 66 tests |
| Kernel (real DB) | PHPUnit 11 + SQLite | `web/modules/custom/*/tests/src/Kernel` | 4 tests |
| End-to-end | Playwright (Chromium) | `tests/e2e/*.spec.ts` | 29 tests |
| Accessibility | axe-core via `@axe-core/playwright` | inside the e2e suite | 30+ page states |
| Standards | PHPCS (Drupal, DrupalPractice), PHPStan level 5 | `phpcs.xml.dist`, `phpstan.neon.dist` | — |

## Running locally

```bash
ddev exec vendor/bin/phpunit                    # all PHPUnit
ddev exec vendor/bin/phpunit --testsuite unit
ddev exec vendor/bin/phpcs
ddev exec vendor/bin/phpstan analyse

npm ci
npx playwright install chromium
npx playwright test --project=chromium          # needs the site installed: bash scripts/install.sh
npx playwright test tests/e2e/workflow.spec.ts  # one file
npm run screenshots                              # regenerate docs/screenshots
```

The e2e tests sign in with `drush user:login` one-time links (no passwords) and create their own fresh applications with `drush hrflow:demo-application`, so they can be re-run against the same database. Set `HRFLOW_BASE_URL`, `HRFLOW_DRUSH` and `HRFLOW_MAILPIT_URL` to point them at another environment, or `HRFLOW_SKIP_MAIL=1` to skip the Mailpit check.

## What the suites cover

- **Unit**: benefit and equipment math (including tampered input and caps), the justification threshold, tracking number format/uniqueness/collision retry and typo detection, 22 invalid-data cases plus a fully valid application for the validator, state-machine transitions and finance routing, decision guards, the field-access matrix, CSV formula injection.
- **Kernel**: audit hash chain detects edits and deletions; decisions persist with audit entries; optimistic concurrency rejects stale decisions; segregation of duties; row-level query access for employee / manager / HR / no-permission users.
- **E2E `onboarding`**: all 10 steps in the browser — conditional fields, client-side and server-side validation, AJAX department→division, live server-calculated $590 premium and $3,650 equipment total, repeatable rows, private uploads, signature matching, review page, tracking number, stored values, My applications, notification email in Mailpit.
- **E2E `workflow`**: HR → manager → Finance → IT through the UI, rejection reasons, other-department manager blocked, applicant cannot self-approve, closed applications locked, PDF download, audit entries and chain verification.
- **E2E `api`**: 401 anonymous, field filtering per role, 404 for other departments, CSRF requirement, decision via API, 400 on bad paging, OpenAPI document.
- **E2E `security`**: headers, anonymous redirects, disabled registration, private files not public, Webform URLs denied, field-checked document downloads with audit, CSV row/field filtering.
- **E2E `drafts`**: save draft, resume from My applications.
- **E2E `navigation`**: menu items per role (anonymous, employee, Finance, admin), dropdown keyboard open/Escape close, current-section marking, mobile menu, axe on open menus; developer guide page restricted to admins, anchors, axe and 320 px reflow.

## CI

`.github/workflows/ci.yml`: job 1 runs composer validate/audit, PHPCS, PHPStan and PHPUnit; job 2 installs the whole site on DDEV with `scripts/install.sh`, runs Playwright + axe, then checks for configuration drift and verifies the audit chain. The Playwright HTML report is uploaded as an artifact.
