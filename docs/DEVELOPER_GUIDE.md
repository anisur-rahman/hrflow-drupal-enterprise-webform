# Developer guide: HRFlow from scratch

This guide is for a developer who has just downloaded the repository. It explains:

1. **[Run it](#part-1--run-the-project)**: get the application working on your machine.
2. **[Understand how it was built](#part-2--how-it-was-built-step-by-step)**: the same phases the project went through, in order, with the reasoning behind each decision.
3. **[Reuse it in your own application](#part-3--reuse-it-in-your-own-application)**: what to rename and change.
4. **[Work on it day to day](#part-4--daily-development-workflow)**.
5. **[Fix the problems you will meet](#part-5--troubleshooting-and-lessons-learned)**: every one listed here actually happened while building this project.

You should know basic PHP, Git and the command line. Drupal experience helps but is not required; Drupal terms are explained the first time they appear.

---

## Part 1 — Run the project

### 1.1 Install the tools

| Tool | Why | Install (macOS) |
|---|---|---|
| Docker Desktop (or OrbStack) | Runs the containers | https://www.docker.com/products/docker-desktop/ |
| DDEV ≥ 1.24 | Local Drupal stack (PHP, web server, database, Mailpit) | `brew install ddev/ddev/ddev` then `mkcert -install` |
| Git | Version control | `xcode-select --install` |
| Node.js ≥ 20 | Only for the browser tests and rebuilding theme CSS | `brew install node` |
| VS Code (optional) | Editor | https://code.visualstudio.com |

You do **not** need PHP, Composer or MySQL on your computer; DDEV runs them inside containers (`ddev composer …`, `ddev drush …`, `ddev exec php …`).

**Windows**: install WSL2 + Docker Desktop, then DDEV inside WSL2 and keep the project inside the Linux filesystem (`~/projects`, not `/mnt/c`). **Linux**: Docker Engine + DDEV.

> **Use a normal disk.** Do not put the project on an exFAT/FAT USB drive. Docker cannot build there (macOS writes `._*` extended-attribute files) and Composer needs symlinks. `scripts/install.sh` refuses to run on such a drive. See [5.1](#51-ddev-fails-to-build-on-an-external-drive).

### 1.2 Clone and install

```bash
mkdir -p ~/Projects && cd ~/Projects
git clone https://github.com/anisur-rahman/hrflow-drupal-enterprise-webform.git
cd hrflow-drupal-enterprise-webform
bash scripts/install.sh
```

What `install.sh` does, step by step (read the script, it is short):

1. Checks Docker and DDEV are present and that the folder is not on exFAT/FAT.
2. `ddev start`: creates the containers from `.ddev/config.yaml` (PHP 8.3, nginx, MariaDB 10.11, Node 22).
3. `ddev composer install`: downloads Drupal core, Webform, Drush, dompdf and test tools into `vendor/` and `web/core`, exactly as pinned in `composer.lock`.
4. Stops if a site is already installed, unless you pass `--force`, which wipes the database.
5. `drush site:install --existing-config`: installs Drupal **using the configuration in `config/sync`**, so you get exactly the same form, views, roles and settings as everyone else. The admin password is random and never printed.
6. `drush hrflow:seed`: creates synthetic departments, users, help pages and 24 applications in different workflow stages.
7. `drush config:status` (should say "No differences") and `drush hrflow:audit-verify`.

### 1.3 Sign in

No passwords are shared. Drupal can create a one-time login link:

```bash
ddev drush uli --name=demo_employee      # opens as the new hire
open "$(ddev drush uli --no-browser /admin)"   # site administrator, straight to /admin
```

| User | Role | Try this |
|---|---|---|
| `demo_employee` | New hire | Fill in the onboarding form at `/onboarding` |
| `demo_hr` | HR | Approve it from **Dashboards ▸ HR dashboard** |
| `demo_manager` | Manager (IT dept.) | Approve IT-department applications |
| `demo_finance` | Finance | Approve equipment over $2,000 |
| `demo_it` | IT | Mark provisioning complete |
| `demo_auditor` | Auditor | **Reports ▸ Audit log** |
| `demo_admin` | HRFlow admin | Settings and every dashboard |

Want a classic username/password locally? `ddev drush user:password admin "something"` (local database only; never commit passwords).

Useful URLs: site `https://hrflow.ddev.site`, captured emails (Mailpit) `https://hrflow.ddev.site:8026`, Drupal admin `/admin`.

### 1.4 A five-minute tour

1. As `demo_employee`, open **Applications ▸ Onboarding form**. Notice the 10-step indicator. Choose "Contractor" (a new field appears), click **Save draft**, leave, come back via **My applications** (your answers are restored).
2. On step 3 change **Department**: the **Division** list reloads from the server.
3. On steps 6 and 7 watch the **estimated cost** update as you tick boxes; it is calculated on the server.
4. Submit and note the tracking number (e.g. `HRF-2026-7KQ2MX-4`). Open Mailpit: a confirmation email arrived.
5. As `demo_hr`, open the application from the HR dashboard and **Approve**. As `demo_manager` approve again; above $2,000 it goes to Finance, otherwise to IT.
6. Open the same application as `demo_finance` and as `demo_hr`: Finance sees fewer fields. That is the field-level policy.
7. As `demo_auditor`, open the audit log: every view, download and decision is there.

---

## Part 2 — How it was built, step by step

The project was built in the phases below. Each one ended with tests before moving on. If you want to rebuild something similar yourself, follow the same order.

### Phase 0 — Plan the application

Before writing code, write down:

- **The form**: 10 steps (personal, contact, employment, history, dependents, benefits, equipment, documents, certification, review).
- **The people and what each may do**: employee, HR, manager, Finance, IT, auditor, admin.
- **The process**: HR review → manager review → Finance review (only when equipment > $2,000) → IT provisioning → completed; any stage can reject.
- **Sensitive data and who may see it**: date of birth (HR), salary (HR + Finance), …
- **Non-functional requirements**: WCAG 2.2 AA, audit trail, no real PII, reproducible install.

These decisions became the modules described below. Keep this list; it is your acceptance checklist.

### Phase 1 — Project skeleton and local environment

1. **DDEV config** (`.ddev/config.yaml`): project name `hrflow` (gives `https://hrflow.ddev.site`), `type: drupal11`, `docroot: web`, PHP 8.3, MariaDB 10.11, and `upload_dirs` for public and private files.
2. **Composer project** (`composer.json`), based on `drupal/recommended-project`:
   - `drupal/core-recommended ^11`, `drupal/webform ^6.3`, `drush/drush ^13`, `dompdf/dompdf ^3`;
   - `drupal/core-dev ^11` for PHPUnit, PHPCS (Drupal standards) and PHPStan;
   - `extra.installer-paths` puts contrib modules in `web/modules/contrib`;
   - `allow-plugins` must allow `symfony/runtime`, because Drupal 11.4's `index.php` boots through it ([5.2](#52-every-page-is-a-php-fatal-but-returns-http-200)).
3. **Verify versions** before going further: `ddev composer show drupal/core drupal/webform` and check `web/modules/contrib/webform/webform.info.yml` says `core_version_requirement: ^10.3 || ^11.0`.
4. **`web/sites/default/settings.php` is committed but contains no secrets**. It sets:
   ```php
   $settings['config_sync_directory'] = '../config/sync';
   $settings['file_private_path'] = $app_root . '/../private';   // outside the web root
   // then includes settings.ddev.php (local DB, git-ignored) and settings.local.php (other envs)
   ```
5. **`.gitignore`** excludes `vendor/`, `web/core/`, contrib, uploaded files, `private/`, local settings, `node_modules/`.
6. Smoke test: `ddev drush site:install standard -y && ddev drush en webform -y`.

### Phase 2 — Split the application into modules

A Drupal **module** is a folder with an `.info.yml` file; it can provide services (PHP classes), routes (pages), permissions, hooks, plugins and default configuration (`config/install`). Splitting by responsibility keeps each piece small and testable:

```
hrflow_core      business rules (no UI)          ← everything depends on it
hrflow_audit     audit log                        ← used by workflow, API, reports
hrflow_security  field-level policy + headers
hrflow_workflow  applications + approval process + the Webform
hrflow_notify / hrflow_reports / hrflow_api / hrflow_dashboard   features on top of workflow
hrflow_site      roles, menus, content type – "turns the application on"
hrflow_demo      demo data (never enable in production)
```

Modern Drupal 11 patterns used throughout:

- **Services with autowiring** (`*.services.yml` + `_defaults: autowire: true`). If autowiring cannot find an interface alias, pass the argument explicitly, e.g. `$lock: '@lock'`.
- **OOP hooks**: a class in `src/Hook/` with `#[Hook('form_alter')]` methods instead of `function mymodule_form_alter()`.
- **PHP attributes for plugins** (`#[RestResource]`, `#[ViewsField]`).
- **Drush commands** in `src/Drush/Commands` with `#[CLI\Command]`.

### Phase 3 — Business rules (`hrflow_core`)

1. **One calculator for all money** (`OnboardingCalculator`). Rates live in configuration (`hrflow_core.settings.yml`), not code, so an admin can change prices at `/admin/config/hrflow/settings`. The *same* class is used by the live form display, the stored values, the workflow threshold, PDFs, CSV and the API, so numbers can never disagree.
2. **Server-side validation** (`OnboardingValidator`): one method per wizard page returning `[field => message]`. It is plain PHP with no form dependency, which makes it easy to unit test (22 invalid cases + 1 valid application in `OnboardingValidatorTest`).
3. **Tracking numbers** (`TrackingNumberGenerator`): `PREFIX-YEAR-6 random chars-check char`. Random, not sequential, so they don't reveal how many people applied and can't be guessed. The check character uses odd weights mod 32 so *every* single-character typo is detected ([5.6](#56-a-check-digit-that-misses-typos)).
4. **Departments as taxonomy** (`DepartmentCatalog`): top-level terms are departments, child terms are divisions. A user field `field_hrflow_department` stores a manager's department.

### Phase 4 — The 10-step form (Webform)

The form is a Webform config entity: `web/modules/custom/hrflow_workflow/config/install/webform.webform.employee_onboarding.yml` (and its exported copy in `config/sync`). Open it next to the Webform UI (**Structure ▸ Webforms ▸ Employee onboarding ▸ Build**) to see how YAML maps to the UI.

How each requirement was met:

| Requirement | How |
|---|---|
| Multipage wizard + progress | Nine `webform_wizard_page` elements + `preview: 2` (required review page) = 10 steps; `wizard_progress_bar: true` |
| Save and resume | `draft: authenticated`, `draft_auto_save: true` |
| Conditional fields | `#states` (`visible`, `required`), e.g. contract company only for contractors. Webform evaluates conditions that refer to earlier pages on the server |
| Repeatable rows | `webform_custom_composite` with `#multiple: 5` (education, employment history, dependents) |
| Dependent dropdown | `CoreHooks::onboardingFormAlter()` adds `#ajax` to *Department* and rebuilds *Division* options server-side |
| Dynamic option lists | Empty `webform_options` entities filled by `hook_webform_options_alter()` from taxonomy/config, so labels are right everywhere (form, preview, PDF, CSV) |
| Live calculations | `webform_computed_twig` elements calling Twig functions (`hrflow_benefits_total(data)`) that wrap the PHP calculator; `#ajax: true` recalculates on change |
| Server validation | `OnboardingHandler::validateForm()` runs the current page's rules; on the review page it runs all of them |
| Trustworthy stored values | `OnboardingHandler::preSave()` recomputes totals (ignores browser input) and sets the tracking number |
| Private uploads | `managed_file` with `#uri_scheme: private` |
| Clear buttons | A root-level `webform_actions` element sets "Save and continue", "Review and submit", "Submit application" |

A **Webform handler** is a plugin that hooks into the submission lifecycle (`validateForm`, `preSave`, `postSave`). Two handlers are attached in the YAML: `hrflow_onboarding` (rules) and `hrflow_workflow` (starts the approval process).

### Phase 5 — The approval workflow (`hrflow_workflow`)

1. **Own tables** (`hrflow_workflow.install` → `hook_schema()`): `hrflow_application` (one row per submitted application: tracking number, applicant, department, totals, stage) and `hrflow_application_decision` (history). Submission field values stay in Webform; the workflow table only holds what listings need.
2. **State machine** (`WorkflowManager`): `nextStage()` encodes the route; `decide()` checks permission → requires a reason for rejection → writes the decision → dispatches an event.
3. **Concurrency**: `ApplicationRepository::recordDecision()` runs `UPDATE … WHERE stage = :expected` inside a transaction; if another reviewer got there first, zero rows change and the user sees "updated by someone else" (API: HTTP 409).
4. **Record-level access** (`ApplicationAccess`): own applications, any application, or own department. The same rules become SQL through a **query tag**: every query tagged `hrflow_application_access` is altered by `hook_query_TAG_alter()`, so Views dashboards, CSV and the API can never list rows the detail page would refuse.
5. **Segregation of duties**: `canDecide()` returns false when the reviewer is the applicant.
6. **Pages**: a **param converter** turns `{application}` in a URL into an `Application` object, and a custom **access check** (`_hrflow_application_access: view|decide`) guards the routes.
7. **Events** (`ApplicationEvent::SUBMITTED / TRANSITIONED`) let the audit and notification modules react without the workflow knowing about them.

### Phase 6 — Security and audit

- **Field-level policy** (`hrflow_security`): a simple matrix in configuration, `field: [roles allowed]`. `ApplicationRenderer` passes the hidden fields to Webform's renderer as `excluded_elements`, and the same list filters PDF, CSV and API output. Applicants always see their own data.
- **Documents**: Webform's own private-file URLs deny reviewers, so reviewers download through `/hrflow/applications/{tracking}/documents/{fid}`, which checks record *and* field access and writes an audit entry.
- **Security headers** (`SecurityHeadersSubscriber`): a strict Content-Security-Policy on front-end pages, `no-store` on pages with personal data.
- **Audit log** (`hrflow_audit`): each row stores the previous row's hash and its own SHA-256 hash, so editing or deleting history breaks the chain; `drush hrflow:audit-verify` checks it. Never write field values (PII) into audit messages.

### Phase 7 — Features on top

- **Notifications** (`hrflow_notify`): an event subscriber emails the applicant and the next stage's reviewers (`hook_mail()` builds the text). Emails contain only the tracking number and a link. In DDEV they land in Mailpit.
- **PDF and CSV** (`hrflow_reports`): dompdf renders a Twig template with remote loading disabled; CSV is streamed and cells starting with `= + - @` are neutralized (spreadsheet formula injection).
- **REST API** (`hrflow_api`): three core REST resource plugins + `rest.resource.*.yml` config (formats, auth methods). Unauthorized and unknown applications both return 404. A flood-based rate limiter returns 429. `openapi.yml` documents it and is shown at `/hrflow/api-docs`.
- **Dashboards** (`hrflow_dashboard`): a controller shows stat cards and embeds **Views** displays (`views.view.hrflow_applications.yml`): one work-queue display per stage plus an "all applications" display with exposed filters. `hook_views_data()` in the workflow module describes the custom table to Views. View caching is **off** on purpose; results differ per user.

### Phase 8 — Site building (`hrflow_site`)

- **Roles** as config files (`user.role.hrflow_*.yml`) with least-privilege permissions.
- **Content type** `hrflow_resource` for help/policy pages.
- **Menus** in `hrflow_site.links.menu.yml`: dropdown parents use `route_name: '<nolink>'`; every child link is hidden automatically when the user cannot access its route, and the theme drops empty dropdowns.
- **Site settings** in `hook_install()`: front page `/hrflow`, registration `admin_only`.

### Phase 9 — The theme (`hrflow_uswds`)

1. **USWDS from Sass** (`src/scss/uswds-theme.scss`): every USWDS colour token is mapped to a gray, and only the USWDS packages actually used are compiled. `npm run build` (in the theme folder) writes `css/uswds-theme.css` and copies fonts, icons and `uswds.min.js` into `assets/`. The build output is committed so the server needs no Node.
2. **Single Directory Components** in `components/`: each folder has `name.component.yml` (props schema), `name.twig` and optional CSS. Used as `{{ include('hrflow_uswds:step-indicator', {...}) }}`. Optional props must allow `null` in the schema ([5.4](#54-500-error-component-validation-failed)).
3. **Preprocess functions** (`hrflow_uswds.theme`) add USWDS classes to every Drupal/Webform input, select, textarea and fieldset, so one theme styles all forms.
4. **Templates**: `form-element.html.twig` renders label → hint → error → control (USWDS order); `status-messages.html.twig` uses the alert component; `webform-progress-*.html.twig` uses the step indicator; module templates (`hrflow-*`) are overridden with components.
5. **Accessibility details**: skip link, visible focus, text (not colour) for statuses, `aria-live` hints that reserve their space ([5.8](#58-clicks-get-lost-on-the-last-wizard-step)).

### Phase 10 — Demo data (`hrflow_demo`)

`drush hrflow:seed` creates the departments, users (random passwords), resource pages and menu links, then 24 applications. It walks each one through the **real** workflow as the right reviewer (using Drupal's account switcher), so history and audit entries are genuine. All data is fake: `.invalid` email domain, 555-01xx phone numbers, generated "SYNTHETIC SAMPLE" PDFs. `drush hrflow:demo-application` creates one fresh application (used by the tests).

### Phase 11 — Configuration management

Drupal stores site building (forms, views, roles, settings) as **configuration**, separate from **content** (users, nodes, submissions).

1. Build once from module `config/install` (`scripts/dev-reinstall.sh`).
2. `ddev drush config:export` writes ~235 YAML files to `config/sync`. Remove things you don't want (the project deleted the sample contact form and node REST resource) and re-export.
3. From then on, every install uses `drush site:install --existing-config`, and every change goes UI → export → commit.

### Phase 12 — Tests

| Layer | Tool | Location | Run |
|---|---|---|---|
| Unit (pure PHP) | PHPUnit | `web/modules/custom/*/tests/src/Unit` | `ddev exec vendor/bin/phpunit --testsuite unit` |
| Kernel (real DB) | PHPUnit + SQLite | `…/tests/src/Kernel` | `ddev exec vendor/bin/phpunit --testsuite kernel` |
| Browser | Playwright | `tests/e2e/*.spec.ts` | `npx playwright test --project=chromium` |
| Accessibility | axe-core | inside the browser tests | (same) |
| Standards | PHPCS, PHPStan | `phpcs.xml.dist`, `phpstan.neon.dist` | `ddev exec vendor/bin/phpcs`, `… phpstan analyse` |

Tips that made the browser tests reliable:
- Sign in with `drush user:login` links; tests never need passwords (`tests/e2e/helpers.ts`).
- Each test creates its own data with `drush hrflow:demo-application`, so tests can run repeatedly.
- USWDS hides real radio/checkbox inputs, so click the `<label>` like a user would.
- Wait for Drupal's JavaScript behaviors and for AJAX responses before interacting ([5.9](#59-tests-pass-locally-but-fail-in-ci)).
- The strict CSP blocks `page.waitForFunction`; poll from Node with `expect.poll(() => page.evaluate(...))`.

### Phase 13 — CI, documentation and publishing

- `.github/workflows/ci.yml`: job 1 runs composer validate/audit, PHPCS, PHPStan and PHPUnit; job 2 installs the whole site on DDEV with the same `install.sh`, runs Playwright, checks for configuration drift and verifies the audit chain.
- Docs in `docs/`, screenshots generated by `npm run screenshots`. This guide is also rendered on the site at **Help ▸ Developer guide** (`/hrflow/developer-guide`, administrators only) by `DeveloperGuideController` using `league/commonmark`, so the Markdown file stays the single source.
- Before the first push: scan for secrets and real email addresses (`git grep`), make sure ignored folders are not staged, then `gh repo create … --source . --push`.

---

## Part 3 — Reuse it in your own application

### 3.1 Start your own copy

```bash
git clone https://github.com/anisur-rahman/hrflow-drupal-enterprise-webform.git my-eforms
cd my-eforms
rm -rf .git && git init -b main
```

Then rename:

| What | Where |
|---|---|
| DDEV project name / URL | `.ddev/config.yaml` → `name:` (URL becomes `https://<name>.ddev.site`); update `playwright.config.ts` / `tests/e2e/helpers.ts` base URL |
| Composer package name | `composer.json` → `name` |
| Site name, slogan, emails | `config/sync/system.site.yml` (or the admin UI, then export) |
| Tracking prefix | `/admin/config/hrflow/settings` or `config/sync/hrflow_core.settings.yml` → `tracking_prefix` |
| Module prefix `hrflow_` | Optional and large: renaming modules means renaming folders, namespaces, service IDs, config names, permissions and roles consistently. Easier: keep the `hrflow_` modules and add your own modules beside them. |

Run `bash scripts/install.sh --force`, then `git add -A && git commit`.

### 3.2 Change the form

1. Edit in the UI: **Structure ▸ Webforms ▸ Employee onboarding ▸ Build** (add an element, set it required, add `#states`).
2. `ddev drush config:export -y` → the change appears in `config/sync/webform.webform.employee_onboarding.yml`.
3. If the field needs a **business rule**, add it to `OnboardingValidator` (and a unit test).
4. If the field is **sensitive**, add it to `hrflow_security.settings` → `restricted_fields` with the roles allowed to see it.
5. If it affects **money**, change `OnboardingCalculator` and its tests, and update the `{# Recalculate on: data.… #}` comment in the computed element ([5.5](#55-computed-totals-never-update)).
6. Copy the change into `web/modules/custom/hrflow_workflow/config/install/…` too if you want fresh module installs to match.

### 3.3 Change the approval process

- **Threshold**: `config/sync/hrflow_workflow.settings.yml` → `finance_threshold`.
- **Add a stage** (e.g. "Security review" after IT):
  1. `WorkflowManager`: add it to `stages()`, `STAGE_PERMISSIONS` and `nextStage()`/`route()`.
  2. `hrflow_workflow.permissions.yml`: add `decide hrflow security review`.
  3. A new role (or an existing one) with that permission; a dashboard route + Views display; `hrflow_notify.settings` → `stage_roles`.
  4. Update `WorkflowManagerTest` and `workflow.spec.ts`. Export config.

### 3.4 Use a different form entirely

The workflow is attached through Webform **handlers**. Build your new Webform, add the `hrflow_workflow` handler (and your own rules handler modelled on `OnboardingHandler`), and make sure the submission data contains `tracking_number`, the department and the totals that `ApplicationRepository::createFromSubmission()` reads (or adapt that method).

### 3.5 Restyle

- Colours: change the `$theme-color-*` tokens in `src/scss/uswds-theme.scss`, then `cd web/themes/custom/hrflow_uswds && npm ci && npm run build`.
- Layout and header: `templates/layout/page.html.twig`. Logo: `logo.svg`.
- Keep running the axe tests after visual changes; contrast is the most common regression.

### 3.6 Going to production

Follow [DEPLOYMENT.md](DEPLOYMENT.md): `composer install --no-dev`, secrets in `settings.local.php`/environment variables, private files outside the web root, `drush deploy` for releases, an SMTP module for email, cron, backups, **do not enable `hrflow_demo`**, and add SSO/MFA for reviewers. Manual screen-reader testing is still required (see [STATUS.md](STATUS.md)).

---

## Part 4 — Daily development workflow

```bash
ddev start                                   # start containers
ddev drush cr                                # clear caches after code/template changes
ddev drush config:export -y                  # after changing anything in the admin UI
git diff config/sync                         # review what changed
ddev drush config:import -y                  # after pulling someone else's config changes
ddev drush hrflow:demo-application --finance # make a fresh test application
ddev drush watchdog:show --count=20          # recent log messages and PHP errors
ddev logs -s web                             # nginx/PHP-FPM logs
ddev exec vendor/bin/phpunit && ddev exec vendor/bin/phpcs && ddev exec vendor/bin/phpstan analyse
npx playwright test --project=chromium       # browser tests (site must be installed)
npx playwright test --project=chromium --headed tests/e2e/workflow.spec.ts   # watch one test
ddev xdebug on                               # step debugging (VS Code PHP Debug extension)
```

**Golden rule**: code and configuration go in Git; content and uploaded files don't. Before every commit, run the static checks and the relevant tests; after a UI change, export config.

Branching: create a branch per change, push, open a pull request; CI must be green before merging.

---

## Part 5 — Troubleshooting and lessons learned

Every item below happened during the build of this project.

### 5.1 DDEV fails to build on an external drive
`failed to xattr …/._Dockerfile: operation not permitted`. The drive is exFAT. Move the project to an APFS/ext4 disk (`~/Projects`).

### 5.2 Every page is a PHP fatal but returns HTTP 200
`Failed opening required '…/vendor/autoload_runtime.php'`. Drupal 11.4 uses `symfony/runtime`; allow the plugin (`composer config allow-plugins.symfony/runtime true`) and run `composer install`. Lesson: smoke tests must check page **content** for errors, not only status codes.

### 5.3 "Cannot autowire service … references interface … but no such service exists"
Some interfaces have no alias (e.g. `LockBackendInterface`, Webform's element manager). Pass the argument explicitly in `*.services.yml`: `arguments: { $lock: '@lock' }`.

### 5.4 500 error: "Component validation failed"
An SDC received `null` for a prop declared as `type: string`. Declare optional props as `type: [string, 'null']`. Check `ddev drush watchdog:show --severity=Error`.

### 5.5 Computed totals never update
Webform decides which inputs trigger an AJAX recalculation by scanning the Twig template for `data.<key>`. If your template only calls a function with `data`, add a comment: `{# Recalculate on: data.medical_plan data.dental_plan #}`.

### 5.6 A check digit that misses typos
Weighted sums mod 32 with even weights miss some substitutions. Use weights coprime with the modulus (odd weights for 32). A unit test that tries *every* substitution caught this.

### 5.7 A single composite field silently loses data
`webform_custom_composite` is always multi-value; with `#multiple: false` the data was stored empty. Use separate fields inside a `fieldset` instead.

### 5.8 Clicks get lost on the last wizard step
A hint inserted on `blur` moved the button between mouse-down and mouse-up. Reserve the space for live messages (`min-height`) so nothing shifts.

### 5.9 Tests pass locally but fail in CI
Slower machines expose races: the test acted before Drupal's JavaScript behaviors attached (AJAX and file auto-upload not yet bound), or while `core/file.js` had temporarily disabled other file inputs. Wait for a `data-once` marker, for the specific AJAX response, and for inputs to be enabled.

### 5.10 Other quick fixes
| Symptom | Cause / fix |
|---|---|
| Register page still open | `user.settings:register` value is `admin_only` (not `administrators_only`) |
| Dropdown option list empty, log says "Options … do not exist" | No departments yet; run `drush hrflow:seed` or add taxonomy terms |
| Confirmation shows `[webform_submission:values:…]` literally | Keep `confirmation_exclude_token: false` so the confirmation page can load the submission |
| `config:import` fails with "property doesn't exist" | Custom Views plugins need config schema (`config/schema/*.views.schema.yml`) |
| `UnmetDependenciesException … field.storage.node.body` | Don't rely on profile-provided field storage; ship your own (`field_hrflow_body`) |
| Playwright `waitForFunction` → "unsafe-eval" | The CSP is working; poll with `expect.poll(() => page.evaluate(...))` |
| Forms fail after AJAX with serialization errors | Don't use `private readonly` promoted properties in forms (they are serialized) |

---

## Glossary

| Term | Meaning |
|---|---|
| **Config / config sync** | Site building stored as YAML; exported to `config/sync`, imported on other environments |
| **Content** | Users, nodes, submissions, files; created by people or the seeder, never in Git |
| **Hook** | A function/method Drupal calls at a certain moment (`#[Hook('form_alter')]`) |
| **Service** | A shared PHP object defined in `*.services.yml`, injected into constructors |
| **Plugin** | A swappable class discovered by attribute/annotation (Webform handler, Views field, REST resource) |
| **Webform handler** | Plugin that runs on submission events (validate, pre-save, post-save) |
| **Views** | Drupal's query builder for lists/tables; used for dashboards and the audit log |
| **SDC** | Single Directory Component: a theme component with its own schema, Twig and CSS |
| **Drush** | Drupal's command-line tool (`ddev drush …`) |
| **DDEV** | Docker-based local environment used to run everything |
