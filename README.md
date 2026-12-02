# HRFlow Enterprise eForms

A Drupal 11 employee-onboarding application: a 10-step accessible eForm, a persistent multilevel approval workflow (HR → manager → Finance → IT), role dashboards, field-level PII protection, a tamper-evident audit log, PDF/CSV reporting and a REST API — on a black-and-white U.S. Web Design System (USWDS) theme built with Single Directory Components.

> **Demonstration project.** Every person, address and document in it is synthetic. Do not enter real personal information.

![HR dashboard](docs/screenshots/07-dashboard-hr.png)

| | |
|---|---|
| ![Onboarding wizard](docs/screenshots/03-form-step-1-personal.png) | ![Validation errors](docs/screenshots/05-form-validation-errors.png) |
| ![Application detail](docs/screenshots/08-application-detail-hr.png) | ![Mobile](docs/screenshots/18-mobile-form.png) |

## What it does

- **10-step onboarding wizard** (Webform 6.3): personal, contact, employment, education & employment history, dependents, benefits, IT equipment, document uploads, certification & e-signature, review & submit — with a USWDS step indicator, save-and-resume drafts, conditional and conditionally-required fields, repeatable composite rows, and private file uploads.
- **Server-side AJAX dependent dropdowns** (department → division, from a Departments taxonomy) and **live server-calculated** benefit premiums and equipment cost, using the same PHP calculator that stores the authoritative values.
- **Client- and server-side validation**: HTML5 + progressive-enhancement hints in the browser, and more than 20 business rules enforced on the server on every step (signature must match legal name, family coverage needs dependents, >$2,000 equipment needs justification, …).
- **Unique tracking numbers** (`HRF-2026-7KQ2MX-4`): random, non-enumerable, with a check character that catches every single-character typo.
- **Multilevel approval workflow** persisted in its own tables, with optimistic concurrency, segregation of duties (nobody approves their own application), department-scoped managers, and conditional Finance routing above a configurable threshold.
- **Dashboards** for employees, HR, managers, Finance and IT built with Drupal Views, with **row-level security** applied by a query access tag.
- **Field-level access control**: one policy decides which fields each role sees, and it is applied identically on screen, in PDFs, CSV exports and the API.
- **Email notifications** to applicants and next-stage reviewers (no PII in email bodies).
- **PDF summaries** (dompdf) and **CSV reports** (formula-injection safe).
- **REST API** (core REST, Basic or cookie+CSRF auth, rate limited, OpenAPI 3 description).
- **Hash-chained audit log** of sign-ins, views, downloads, exports, API calls and decisions, with `drush hrflow:audit-verify`.
- **Accessibility**: WCAG 2.2 AA target; axe-core runs on every page and wizard step in CI.

## Quick start (macOS, Apple Silicon)

Prerequisites: [Docker Desktop](https://www.docker.com/products/docker-desktop/) (or OrbStack), [DDEV](https://ddev.com) ≥ 1.24, Git. Node.js 20+ only if you want to run the browser tests.

```bash
# Use an APFS disk (e.g. ~/Projects). exFAT/FAT external drives do not
# support the symlinks and extended attributes Docker and Composer need.
git clone https://github.com/anisur-rahman/hrflow-drupal-enterprise-webform.git ~/Projects/hrflow-drupal-enterprise-webform
cd ~/Projects/hrflow-drupal-enterprise-webform
bash scripts/install.sh          # ~3–5 minutes the first time
ddev launch                      # https://hrflow.ddev.site
```

`install.sh` starts DDEV, runs `composer install`, installs Drupal **from `config/sync`** (`drush site:install --existing-config`), seeds synthetic data and verifies the audit chain. It refuses to overwrite an existing site unless you pass `--force`.

### Sign in

There are no shared passwords: every account has a random password that is never printed. Use one-time login links:

| Command | Role | Can do |
|---|---|---|
| `ddev drush uli --name=demo_employee` | New hire | Complete the form, track own application |
| `ddev drush uli --name=demo_hr` | HR specialist | First review, sees all fields |
| `ddev drush uli --name=demo_manager` | Manager (IT dept.) | Approve own department only |
| `ddev drush uli --name=demo_finance` | Finance | Approve equipment over $2,000 |
| `ddev drush uli --name=demo_it` | IT specialist | Provision and complete |
| `ddev drush uli --name=demo_auditor` | Auditor | Read the audit log |
| `ddev drush uli --name=demo_admin` | HRFlow admin | Settings, all dashboards |
| `ddev drush uli` | Site administrator | Everything |

Captured notification emails: `https://hrflow.ddev.site:8026` (Mailpit).

## Testing

```bash
ddev exec vendor/bin/phpunit            # 70 unit + kernel tests
ddev exec vendor/bin/phpcs              # Drupal + DrupalPractice standards
ddev exec vendor/bin/phpstan analyse    # level 5
npm ci && npx playwright install chromium
npx playwright test --project=chromium  # 25 end-to-end, security and axe-core tests
```

See [docs/TESTING.md](docs/TESTING.md). CI runs all of the above on every push (`.github/workflows/ci.yml`), including a full DDEV install.

## Documentation

| Document | Contents |
|---|---|
| [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) | Modules, data model, workflow state machine, request flows |
| [docs/PAGES.md](docs/PAGES.md) | The 20+ application pages and who can open them |
| [docs/API.md](docs/API.md) | REST endpoints, authentication, examples |
| [docs/SECURITY.md](docs/SECURITY.md) | Access model, PII handling, headers, audit log, threat notes |
| [docs/ACCESSIBILITY.md](docs/ACCESSIBILITY.md) | WCAG 2.2 AA / Section 508 approach and test coverage |
| [docs/TESTING.md](docs/TESTING.md) | Test suites and how to run them |
| [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md) | Production deployment checklist |
| [docs/STATUS.md](docs/STATUS.md) | What is verified, and known limitations |

## Stack

Drupal 11.4 · PHP 8.3 · MariaDB 10.11 · Webform 6.3 · Drush 13 · dompdf 3 · USWDS 3.13 (Sass) · PHPUnit 11 · Playwright · axe-core · DDEV · GitHub Actions.

## License

GPL-2.0-or-later, like Drupal. USWDS assets are public domain (see `web/themes/custom/hrflow_uswds/assets/uswds/LICENSE.md`).
