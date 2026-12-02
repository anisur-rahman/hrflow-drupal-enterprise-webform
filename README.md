<a id="top"></a>

# HRFlow Enterprise eForms

[![CI](https://github.com/anisur-rahman/hrflow-drupal-enterprise-webform/actions/workflows/ci.yml/badge.svg)](https://github.com/anisur-rahman/hrflow-drupal-enterprise-webform/actions/workflows/ci.yml)
![Drupal 11.4](https://img.shields.io/badge/Drupal-11.4-0678BE)
![PHP 8.3](https://img.shields.io/badge/PHP-8.3-777BB4)
![WCAG 2.2 AA](https://img.shields.io/badge/WCAG-2.2%20AA-000000)
![License GPL-2.0+](https://img.shields.io/badge/license-GPL--2.0--or--later-lightgrey)

<p align="center">
  <a href="#what-it-does"><b>Features</b></a> ·
  <a href="#quick-start-macos-apple-silicon"><b>Quick start</b></a> ·
  <a href="#sign-in"><b>Sign in</b></a> ·
  <a href="#project-structure"><b>Structure</b></a> ·
  <a href="#screenshots"><b>Screenshots</b></a> ·
  <a href="#testing"><b>Testing</b></a> ·
  <a href="docs/DEVELOPER_GUIDE.md"><b>Developer guide</b></a> ·
  <a href="#documentation"><b>Docs</b></a> ·
  <a href="#stack"><b>Stack</b></a>
</p>

A Drupal 11 employee-onboarding application: a 10-step accessible eForm, a persistent multilevel approval workflow (HR → manager → Finance → IT), role dashboards, field-level PII protection, a tamper-evident audit log, PDF/CSV reporting and a REST API — on a black-and-white U.S. Web Design System (USWDS) theme built with Single Directory Components.

> **Demonstration project.** Every person, address and document in it is synthetic. Do not enter real personal information.

![HR dashboard](docs/screenshots/07-dashboard-hr.png)

| | |
|---|---|
| ![Onboarding wizard](docs/screenshots/03-form-step-1-personal.png) | ![Validation errors](docs/screenshots/05-form-validation-errors.png) |
| ![Application detail](docs/screenshots/08-application-detail-hr.png) | ![Mobile](docs/screenshots/18-mobile-form.png) |

<details>
<summary><b>Table of contents</b></summary>

- [What it does](#what-it-does)
- [Quick start (macOS, Apple Silicon)](#quick-start-macos-apple-silicon)
  - [Sign in](#sign-in)
- [Project structure](#project-structure)
- [Screenshots](#screenshots)
  - [Applicant](#applicant-demo_employee)
  - [Reviewers](#reviewers)
  - [Administration and email](#administration-and-email)
  - [Navigation](#navigation)
- [Testing](#testing)
- [Documentation](#documentation)
  - [Developer guide](docs/DEVELOPER_GUIDE.md) · [Architecture](docs/ARCHITECTURE.md) · [Pages](docs/PAGES.md) · [API](docs/API.md) · [Security](docs/SECURITY.md) · [Accessibility](docs/ACCESSIBILITY.md) · [Testing](docs/TESTING.md) · [Deployment](docs/DEPLOYMENT.md) · [Status](docs/STATUS.md) · [Project structure](docs/PROJECT_STRUCTURE.md)
- [Stack](#stack)
- [License](#license)

</details>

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
- **Role-aware navigation**: USWDS header with Applications / Dashboards / Reports / Help dropdowns (keyboard and mobile friendly); each person sees only the pages they can open.
- **Accessibility**: WCAG 2.2 AA target; axe-core runs on every page and wizard step in CI.

<p align="right"><a href="#top">↑ Back to top</a></p>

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

<p align="right"><a href="#top">↑ Back to top</a></p>

## Project structure

```text
hrflow-drupal-enterprise-webform/
├── .ddev/config.yaml            Local stack: PHP 8.3, MariaDB 10.11, Node 22
├── .github/workflows/ci.yml     Static analysis + PHPUnit, then DDEV install + Playwright/axe
├── config/sync/                 All Drupal configuration (Webform, Views, roles, content type, …)
├── docs/                        Architecture, API, security, accessibility, testing, deployment, status
│   └── screenshots/             28 generated screenshots
├── scripts/install.sh           One-command reproducible install from config/sync
├── tests/e2e/                   Playwright + axe-core suites
├── web/
│   ├── modules/custom/
│   │   ├── hrflow_core/         Calculator, validator, tracking numbers, departments, AJAX dropdown
│   │   ├── hrflow_workflow/     Approval state machine, record-level access, application pages, the Webform
│   │   ├── hrflow_security/     Field-level PII policy, security headers
│   │   ├── hrflow_audit/        Hash-chained audit log + drush hrflow:audit-verify
│   │   ├── hrflow_dashboard/    Home and HR / manager / finance / IT dashboards (Views)
│   │   ├── hrflow_reports/      PDF (dompdf) and CSV export
│   │   ├── hrflow_api/          REST API + OpenAPI
│   │   ├── hrflow_notify/       Email notifications
│   │   ├── hrflow_site/         Roles, permissions, content type, menus
│   │   └── hrflow_demo/         Synthetic demo data (drush hrflow:seed)
│   ├── themes/custom/hrflow_uswds/   USWDS theme: SDC components, Twig templates, Sass build
│   └── sites/default/settings.php    Committed, contains no secrets
├── composer.json                Drupal 11.4, Webform 6.3, Drush 13, dompdf 3
├── package.json                 Playwright, axe-core
└── phpunit.xml.dist · phpcs.xml.dist · phpstan.neon.dist · playwright.config.ts
```

The full annotated tree, including every module's internals, is in [docs/PROJECT_STRUCTURE.md](docs/PROJECT_STRUCTURE.md).

<p align="right"><a href="#top">↑ Back to top</a></p>

## Screenshots

All screenshots are generated by `npm run screenshots` (Playwright) from the seeded demo site.

### Applicant (`demo_employee`)
| | |
|---|---|
| ![Home, signed out](docs/screenshots/01-home-anonymous.png) Home (signed out) | ![Sign in](docs/screenshots/19-sign-in.png) Sign in |
| ![Home, employee](docs/screenshots/02-home-employee.png) Home (employee tasks) | ![Step 1](docs/screenshots/03-form-step-1-personal.png) Wizard step 1 of 10 |
| ![Conditional field](docs/screenshots/04-form-conditional-contractor.png) Conditional field (contractor) | ![Validation](docs/screenshots/05-form-validation-errors.png) Server-side validation errors |
| ![My applications](docs/screenshots/06-my-applications.png) My applications | ![Mobile](docs/screenshots/18-mobile-form.png) Mobile (390 px) |

### Reviewers
| | |
|---|---|
| ![HR dashboard](docs/screenshots/07-dashboard-hr.png) HR dashboard (`demo_hr`) | ![Application detail](docs/screenshots/08-application-detail-hr.png) Application detail, all fields (HR) |
| ![Decision form](docs/screenshots/09-decision-form.png) Approve / reject | ![Reports](docs/screenshots/10-reports.png) Reports and CSV export |
| ![Manager dashboard](docs/screenshots/12-dashboard-manager.png) Manager dashboard (`demo_manager`, own department) | ![Finance dashboard](docs/screenshots/13-dashboard-finance.png) Finance dashboard (`demo_finance`) |
| ![Finance redacted view](docs/screenshots/14-application-detail-finance-redacted.png) Same application seen by Finance (restricted fields omitted) | ![IT dashboard](docs/screenshots/15-dashboard-it.png) IT dashboard (`demo_it`) |
| ![Audit log](docs/screenshots/16-audit-log.png) Audit log (`demo_auditor`) | ![API docs](docs/screenshots/11-api-docs.png) API documentation |

### Administration and email
| | |
|---|---|
| ![Admin dashboard](docs/screenshots/20-admin-dashboard.png) Drupal administration (`admin`) | ![Webform builder](docs/screenshots/21-admin-webform-builder.png) Onboarding Webform builder |
| ![HRFlow settings](docs/screenshots/22-admin-hrflow-settings.png) HRFlow settings (rates, prices, thresholds) | ![People](docs/screenshots/23-admin-people-roles.png) People, roles and permissions |
| ![Mailpit inbox](docs/screenshots/24-mailpit-inbox.png) Notification emails in Mailpit | ![Notification](docs/screenshots/25-mailpit-notification.png) Reviewer notification (no personal data) |
| ![Catalog](docs/screenshots/17-catalog.png) Equipment and benefits catalog | |

### Navigation
| | |
|---|---|
| ![Dropdown navigation](docs/screenshots/26-navigation-dropdown.png) Dropdown navigation (`demo_hr`) | ![Mobile navigation](docs/screenshots/27-navigation-mobile.png) Mobile menu (`demo_employee`) |
| ![Developer guide](docs/screenshots/28-developer-guide.png) Developer guide on the site (**Help ▸ Developer guide**, administrators) | |

<p align="right"><a href="#top">↑ Back to top</a></p>

## Testing

```bash
ddev exec vendor/bin/phpunit            # 70 unit + kernel tests
ddev exec vendor/bin/phpcs              # Drupal + DrupalPractice standards
ddev exec vendor/bin/phpstan analyse    # level 5
npm ci && npx playwright install chromium
npx playwright test --project=chromium  # 29 end-to-end, navigation, security and axe-core tests
```

See [docs/TESTING.md](docs/TESTING.md). New to the project? Read the [developer guide](docs/DEVELOPER_GUIDE.md). CI runs all of the above on every push (`.github/workflows/ci.yml`), including a full DDEV install.

<p align="right"><a href="#top">↑ Back to top</a></p>

## Documentation

| Document | Contents |
|---|---|
| [docs/DEVELOPER_GUIDE.md](docs/DEVELOPER_GUIDE.md) | **Start here:** run it, how it was built step by step, reuse it in your own app, troubleshooting. Also shown on the site at **Help ▸ Developer guide** for administrators. |
| [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) | Modules, data model, workflow state machine, request flows |
| [docs/PAGES.md](docs/PAGES.md) | The 20+ application pages and who can open them |
| [docs/API.md](docs/API.md) | REST endpoints, authentication, examples |
| [docs/SECURITY.md](docs/SECURITY.md) | Access model, PII handling, headers, audit log, threat notes |
| [docs/ACCESSIBILITY.md](docs/ACCESSIBILITY.md) | WCAG 2.2 AA / Section 508 approach and test coverage |
| [docs/TESTING.md](docs/TESTING.md) | Test suites and how to run them |
| [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md) | Production deployment checklist |
| [docs/STATUS.md](docs/STATUS.md) | What is verified, and known limitations |
| [docs/PROJECT_STRUCTURE.md](docs/PROJECT_STRUCTURE.md) | Annotated repository tree |

<p align="right"><a href="#top">↑ Back to top</a></p>

## Stack

Drupal 11.4 · PHP 8.3 · MariaDB 10.11 · Webform 6.3 · Drush 13 · dompdf 3 · USWDS 3.13 (Sass) · PHPUnit 11 · Playwright · axe-core · DDEV · GitHub Actions.

<p align="right"><a href="#top">↑ Back to top</a></p>

## License

GPL-2.0-or-later, like Drupal. USWDS assets are public domain (see `web/themes/custom/hrflow_uswds/assets/uswds/LICENSE.md`).

<p align="right"><a href="#top">↑ Back to top</a></p>
