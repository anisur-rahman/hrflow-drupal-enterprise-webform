# REST API

Base path: `/api/hrflow/v1`. Always append `?_format=json`. The machine-readable description is at `/api/hrflow/v1/openapi.json` (signed-in reviewers) and in `web/modules/custom/hrflow_api/openapi.yml`.

## Authentication

| Method | Use | Notes |
|---|---|---|
| HTTP Basic | System-to-system | HTTPS only. Use a dedicated account with the least-privileged role. |
| Session cookie | Browser clients | `POST` requests also need `X-CSRF-Token` from `GET /session/token`. |

Permissions are the core REST ones (`restful get hrflow_application`, `restful get hrflow_application_collection`, `restful post hrflow_application_decision`), granted per role in config.

## Endpoints

### `GET /applications`
Applications visible to the caller (row-level security as on the dashboards), newest first.

Query: `stage`, `department` (term ID), `page` (0-based), `per_page` (1–100, default 25).

```json
{ "total": 31, "page": 0, "per_page": 25,
  "items": [{ "tracking_number": "HRF-2026-7KQ2MX-4", "stage": "hr_review", "stage_label": "HR review",
              "applicant_name": "Avery Sample", "department": {"id": 1, "name": "Information Technology"},
              "equipment_total": 1700, "benefits_monthly_total": null, "requires_finance_approval": false,
              "can_decide": true, "_links": {"self": "…", "html": "…"} }] }
```
`benefits_monthly_total` (and other restricted values) are `null` when the caller's role may not see them.

### `GET /applications/{tracking_number}`
Summary plus `route` (stages this application passes through), `decisions`, `documents` (access-checked download links) and `data` (submission values the caller may see). Not found **and** not authorized both return **404**.

### `POST /applications/{tracking_number}/decisions`
```json
{ "decision": "approve" }
{ "decision": "reject", "comment": "Reason of at least 10 characters" }
```
| Status | Meaning |
|---|---|
| 200 | Recorded; body is the updated application |
| 400 | Invalid body or missing rejection reason |
| 403 | Caller may not decide at this stage (role, department, own application) or missing CSRF token |
| 404 | Not found or not visible |
| 409 | Changed concurrently by another reviewer |
| 429 | Rate limit (120 requests / minute / user) |

## Examples (local DDEV)

```bash
# Cookie session from a one-time login link, then read and decide.
JAR=$(mktemp)
curl -sk -c $JAR -b $JAR -L -o /dev/null "$(ddev drush uli --name=demo_hr --no-browser)"
curl -sk -b $JAR "https://hrflow.ddev.site/api/hrflow/v1/applications?_format=json&stage=hr_review"
TOKEN=$(curl -sk -b $JAR https://hrflow.ddev.site/session/token)
curl -sk -b $JAR -X POST -H "Content-Type: application/json" -H "X-CSRF-Token: $TOKEN" \
  -d '{"decision":"approve"}' \
  "https://hrflow.ddev.site/api/hrflow/v1/applications/HRF-2026-XXXXXX-X/decisions?_format=json"
```

Every API call is written to the audit log (`api.application_read`, `api.application_list`, `application.decision`, `api.decision_denied`).
