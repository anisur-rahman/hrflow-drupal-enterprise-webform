# Application pages

Access is enforced by route requirements; menus only show links the user can open.

Main navigation: **Home · Applications ▾** (form, my applications, track) **· Dashboards ▾** (HR, manager, Finance, IT) **· Reports ▾** (reports, audit log, API docs) **· Help ▾** (help, benefits guide, accessibility, privacy, catalog, departments, and the developer guide for admins). Dropdowns with no accessible links are not shown. The footer repeats the information pages and policies.

| # | Page | Path | Who |
|---|---|---|---|
| 1 | Home (role-aware task cards) | `/` (`/hrflow`) | Everyone |
| 2 | Employee onboarding wizard (10 steps) | `/onboarding` | Employees (`submit hrflow onboarding`) |
| 3 | Submission confirmation with tracking number | `/onboarding/confirmation` | The applicant |
| 4 | My applications (+ draft resume link) | `/hrflow/my-applications` | Employees |
| 5 | Track an application | `/hrflow/track` | Signed-in users |
| 6 | Application detail (summary, progress, history, documents, fields) | `/hrflow/applications/{tracking}` | Applicant, HR, Finance, IT, department manager |
| 7 | Approval decision | `/hrflow/applications/{tracking}/decision` | Reviewer of the current stage |
| 8 | HR dashboard | `/hrflow/dashboard/hr` | HR |
| 9 | Manager dashboard | `/hrflow/dashboard/manager` | Managers (own department) |
| 10 | Finance dashboard | `/hrflow/dashboard/finance` | Finance |
| 11 | IT dashboard | `/hrflow/dashboard/it` | IT |
| 12 | Reports and CSV export | `/hrflow/reports` | HR, managers, Finance |
| 13 | Audit log | `/hrflow/audit` | Auditors, HRFlow admins |
| 14 | Departments directory | `/hrflow/departments` | Signed-in users |
| 15 | Equipment and benefits catalog | `/hrflow/catalog` | Everyone |
| 16 | API documentation | `/hrflow/api-docs` | Reviewers, admins |
| 17 | Help and FAQ | `/help` | Everyone |
| 18 | Benefits guide | `/benefits-guide` | Everyone |
| 19 | Accessibility statement | `/accessibility` | Everyone |
| 20 | Privacy and security notice | `/privacy` | Everyone |
| 21 | Code of conduct | `/code-of-conduct` | Everyone |
| 22 | IT acceptable use policy | `/it-acceptable-use` | Everyone |
| 23 | HRFlow settings | `/admin/config/hrflow/settings` | HRFlow admins |
| 24 | Developer guide (renders `docs/DEVELOPER_GUIDE.md`) | `/hrflow/developer-guide` | HRFlow admins, site administrators |

Generated outputs: application PDF (`/hrflow/applications/{tracking}/pdf`), CSV (`/hrflow/reports/applications.csv`), document downloads (`/hrflow/applications/{tracking}/documents/{fid}`), REST endpoints under `/api/hrflow/v1` and the OpenAPI document.
