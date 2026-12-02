# Architecture

## Overview

```mermaid
flowchart LR
  subgraph Browser
    A[Applicant] -->|10-step Webform| W
    R[Reviewers] -->|Dashboards, decisions| D
    S[Systems] -->|REST JSON| API
  end
  subgraph Drupal 11
    W[Webform employee_onboarding] -->|handler: hrflow_onboarding| CORE[hrflow_core<br/>validate, calculate, tracking no.]
    W -->|handler: hrflow_workflow| WF[hrflow_workflow<br/>state machine]
    WF -->|ApplicationEvent| AUD[hrflow_audit]
    WF -->|ApplicationEvent| NOT[hrflow_notify]
    D[hrflow_dashboard<br/>Views] --> WF
    API[hrflow_api<br/>core REST] --> WF
    REP[hrflow_reports<br/>PDF, CSV] --> WF
    WF --> SEC[hrflow_security<br/>FieldAccessPolicy]
    REP --> SEC
    API --> SEC
  end
  WF --> DB[(MariaDB<br/>hrflow_application<br/>hrflow_application_decision<br/>hrflow_audit_log)]
  W --> PRIV[(private:// files<br/>outside web root)]
  NOT --> MAIL[Mail / Mailpit]
```

## Custom modules (`web/modules/custom`)

| Module | Responsibility |
|---|---|
| `hrflow_core` | `OnboardingCalculator` (benefit premiums, equipment cost — the single source of truth for money), `OnboardingValidator` (server-side rules per wizard page), `TrackingNumberGenerator`, `DepartmentCatalog` (Departments taxonomy), the `hrflow_onboarding` Webform handler, AJAX department→division dropdown, dynamic Webform options, Twig functions used by computed elements, settings form, Departments vocabulary and user department field. |
| `hrflow_audit` | `AuditLogger`: append-only, SHA-256 hash-chained log; Views integration; `drush hrflow:audit-verify`; sign-in/out and role-change hooks. |
| `hrflow_security` | `FieldAccessPolicy` (role × field matrix in `hrflow_security.settings`), security headers subscriber (CSP, Referrer-Policy, Permissions-Policy, `Cache-Control: no-store` on application pages). |
| `hrflow_workflow` | Application storage (`ApplicationRepository`), `WorkflowManager` state machine, `ApplicationAccess` (record-level rules + query alter for row-level security), events, `hrflow_workflow` Webform handler, application detail / decision / lookup pages, access-checked document downloads, Views data and plugins, the Webform definition. |
| `hrflow_notify` | Subscribes to workflow events and emails the applicant and the next stage's reviewers. |
| `hrflow_reports` | `PdfGenerator` (dompdf, remote fetching disabled) and `CsvExporter` (formula-injection safe), reports page. |
| `hrflow_api` | Core REST resource plugins, per-user rate limiter, normalizer, OpenAPI document and docs page. |
| `hrflow_dashboard` | Landing page, HR/manager/finance/IT dashboards (stat cards + embedded Views), departments directory, price catalog. |
| `hrflow_site` | Site-building config: roles and permissions, `hrflow_resource` content type, menus, site settings. Enabling it enables the application. |
| `hrflow_demo` | `drush hrflow:seed` and `drush hrflow:demo-application` for synthetic data. |

Modules are wired with Drupal 11 OOP hooks (`#[Hook]` in `src/Hook`), autowired services and PHP attributes for plugins.

## Data model

```mermaid
erDiagram
  webform_submission ||--|| hrflow_application : "sid"
  hrflow_application ||--o{ hrflow_application_decision : "sid"
  users ||--o{ hrflow_application : "uid (applicant)"
  taxonomy_term ||--o{ hrflow_application : "department, division"
  hrflow_application {
    int sid PK
    varchar tracking_number UK
    int uid
    int department
    int equipment_total
    numeric benefits_monthly_total
    varchar stage
    int submitted
    int closed
  }
  hrflow_application_decision {
    serial id PK
    int sid
    varchar stage
    varchar decision
    varchar to_stage
    int uid
    text comment
  }
  hrflow_audit_log {
    serial id PK
    varchar action
    varchar tracking_number
    char prev_hash
    char hash
  }
```

Submission field values stay in Webform's own storage. `hrflow_application` holds only what the workflow, dashboards and reports need, so listings never have to unpack submission data.

## Workflow

```mermaid
stateDiagram-v2
  [*] --> hr_review: submitted
  hr_review --> manager_review: approve (HR)
  manager_review --> finance_review: approve and equipment > $2,000
  manager_review --> it_provisioning: approve and equipment <= $2,000
  finance_review --> it_provisioning: approve (Finance)
  it_provisioning --> completed: provisioned (IT)
  hr_review --> rejected: reject + reason
  manager_review --> rejected
  finance_review --> rejected
  it_provisioning --> rejected
```

Guards (in `ApplicationAccess::canDecide`): the stage's permission, the reviewer is not the applicant, and at manager review the reviewer's department matches the application's. Transitions use an `UPDATE … WHERE stage = :expected` inside a transaction, so two reviewers acting at once cannot both succeed (the loser gets "updated by someone else" / HTTP 409).

## Submission flow

1. Each wizard step: `hrflow_onboarding::validateForm()` runs that step's server rules (the review page re-runs all of them).
2. On save: `preSave()` recomputes benefit and equipment totals (ignoring anything the browser sent) and, for the final submission, assigns a tracking number and signature timestamp.
3. `hrflow_workflow::postSave()` creates the application row at `hr_review` and dispatches `ApplicationEvent::SUBMITTED` → audit entry + emails.

## Configuration management

All configuration — the Webform, Views, roles and permissions, content type, vocabulary, REST resources, blocks, theme settings and HRFlow settings — is exported to `config/sync`. `scripts/install.sh` installs with `drush site:install --existing-config`. Content (departments, demo users, resource pages, demo applications) is created by `drush hrflow:seed`.

## Theme (`web/themes/custom/hrflow_uswds`)

- Sass build of only the USWDS packages used, with every brand token mapped to grays (`src/scss/uswds-theme.scss`, `npm run build`); compiled CSS and the needed USWDS fonts/icons/JS are committed so the site needs no Node at runtime.
- Single Directory Components in `components/`: `step-indicator` (wizard and approval progress), `alert` (Drupal messages), `status-tag`, `stat-card`, `card`.
- Preprocess functions add USWDS classes to Drupal/Webform form controls; templates put label → hint → error → control in USWDS order.
