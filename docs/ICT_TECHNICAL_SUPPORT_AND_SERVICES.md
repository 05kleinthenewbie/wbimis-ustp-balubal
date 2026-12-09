# USTP Balubal ICT Technical Support and Services Module Guide

Reference Documents: `DPM-USTP-ICT-001 Rev 00` (Technical Support and Services) and `FM-USTP-ICT-001 Rev 00` (Job Request Form).

---

## 1. Module Overview

The ICT Technical Support and Services module digitizes the campus technical support lifecycle directly inside the USTP Balubal ICT Portal (`wbimis-ustp-balubal`). It reuses existing campus authentication, user accounts, roles, campuses, departments, inventory items, defective equipment logs, notifications, web push subscriptions, and audit logging without duplicating user or inventory tables.

Core pages:
- **ICT Dashboard:** `/ict-support/dashboard`
- **Submit Job Request (FM-USTP-ICT-001):** `/ict-support/requests/create`
- **Job Requests / My Job Requests:** `/ict-support/requests`
- **Incoming Requests Queue:** `/ict-support/incoming`
- **Priority Evaluation:** `/ict-support/priority-evaluation`
- **Staff Assignment:** `/ict-support/staff-assignment`
- **Technical Services Workspace:** `/ict-support/technical-services`
- **Technical Reports:** `/ict-support/technical-reports`
- **Repair Approvals Queue:** `/ict-support/repair-approvals`
- **Verification & Feedback:** `/ict-support/verification-feedback`
- **Closed & Archived Requests:** `/ict-support/closed`
- **ICT Support Reports & Exports:** `/ict-support/reports`, `/ict-support/reports/export`, `/ict-support/reports/print`

---

## 2. User Guide for Faculty, Non-Teaching Staff, and Students

### Submitting a Request
1. Open **ICT Technical Support -> Submit Job Request** (`/ict-support/requests/create`).
2. Confirm your prefilled profile, campus, department, and contact information.
3. Select the requested ICT service type(s).
   - **Faculty / Non-Teaching Staff:** May select Network, Hardware, Software, or Information System services and optionally attach affected registered equipment from campus Inventory.
   - **Students:** Scoped by policy to **Information System Services** (`E-mail` and `Microsoft 365`).
4. Describe the problem clearly, indicate whether it affects an entire department or involves non-operational hardware/virus issues, and optionally upload up to 5 supporting files (`.pdf`, `.jpg`, `.jpeg`, `.png`, `.webp`, `.doc`, `.docx`, `.txt`, `.log`, max 5 MB each).
5. If requesting remote support troubleshooting, explicitly check remote support consent (`DPM Note 3.5`). Consent can also be granted or revoked later from the request details page.

### Tracking, Resubmitting, and Verifying Completion
- **My Job Requests (`/ict-support/requests`):** Track request numbers (`ICT-JR-YYYY-NNNN`), workflow status, priority, and assigned staff.
- **Needs Info (`needs_info`):** If ICT staff request clarification, edit and resubmit details directly from the request details page.
- **Verification & Feedback (`/ict-support/verification-feedback`):** Once a technician completes technical work (`completed`), test the resolution:
  - Select **Confirm Resolved & Rate** (1 to 5 stars + optional comments) to move the request to `verified`.
  - Select **Issue Persists** with remarks to reopen and return the task to the assigned technician (`reopened`).

---

## 3. ICT Staff User Guide (Personnel & Designated Technicians)

1. **Incoming Intake (`/ict-support/incoming`):** Acknowledge incoming requests (`response_due_at` tracked against official Mon-Fri working hours), request missing information (`needs_info`), or allow coordinators to reject invalid requests (`rejected`).
2. **Technical Services (`/ict-support/technical-services`):**
   - View assigned tasks prioritized by urgency and first-come-first-served (FIFO) timestamp.
   - Click **Accept & Start Service** (`assigned -> in_progress`).
   - Record chronological service entries (`JobRequestLog`), upload photos/logs, link registered equipment (`inventory_items`), update equipment condition (`working`, `defective`, `under_repair`) with mandatory reasons, and issue 5-day temporary replacement units when hardware downtime exceeds the configured threshold (`DPM Note 2.1.e`).
   - Remote tool usage (`remote_tool_used`) is blocked by backend policy unless the requestor explicitly granted consent.
   - Click **Mark Work Completed** (`completed`) once troubleshooting findings and recommendations are documented. Marking a task completed does **not** close the request.
3. **Technical Reports (`/ict-support/technical-reports`):** For repair requests (`is_repair_request = true`), submit a formal Technical Report documenting diagnosis, work performed, parts/materials used, equipment condition, repair outcome (`repaired`, `for_parts`, `beyond_economical_repair`), and recommendations. If a revision is requested (`revision_requested`), submit a linked new revision (`revision_no + 1`) rather than overwriting the prior version.

---

## 4. Administrator Guide (ICT Coordinators & ICT Directors)

- **Priority Evaluation (`/ict-support/priority-evaluation`):** Coordinators (`ict_authority_level = 'coordinator'` or `'director'`) review system-suggested priorities (department-wide disruption, computer virus/malware, non-operational hardware, FIFO tie-breaking) and finalize official priority and justification (`evaluated`).
- **Staff Assignment (`/ict-support/staff-assignment`):** Coordinators dispatch evaluated requests to eligible ICT personnel or designated technicians (`assigned`).
- **Repair Approvals (`/ict-support/repair-approvals`):** Authorized ICT Directors and Coordinators (`isIctDirector()`) review Technical Reports (`approved`, `revision_requested`, `rejected`). Finalized approvals and rejections are locked permanently.
- **Request Closure (`/ict-support/verification-feedback`):** Authorized Coordinators/Directors close requests (`closed`) only after requester verification (`verified`) and, for repair requests, after an approved Technical Report (`repair_approved`).
- **System Settings (`/admin/settings`):** Configure `DPM-USTP-ICT-001` document metadata, official working days/hours, 24-hour response SLA, priority resolution targets, and the 5-day temporary replacement threshold.
- **Reports & Exports (`/ict-support/reports`):** Filter campus-wide metrics by date range, category, department, and status, and export privacy-safe summaries as CSV, Excel SpreadsheetML (`.xls`), or printable Save-as-PDF (`/ict-support/reports/print`).

---

## 5. Workflow and Status Reference

Canonical statuses in `job_requests.status`:

| Status | Meaning | Next Valid Stage(s) |
| :--- | :--- | :--- |
| `incoming` | Newly submitted FM-USTP-ICT-001 request | `needs_info`, `evaluated`, `rejected` |
| `needs_info` | Returned to requestor for clarification | `incoming`, `rejected` |
| `evaluated` | Priority evaluated & SLA assigned | `assigned`, `rejected` |
| `assigned` | Dispatched to ICT staff / technician | `in_progress`, `completed`, `rejected` |
| `in_progress` | Active troubleshooting / repair ongoing | `completed`, `assigned` |
| `completed` | Technical work finished; awaiting requestor check | `verified`, `reopened`, `report_pending` |
| `pending_verification` | Explicit verification queue state | `verified`, `reopened` |
| `reopened` | Unresolved issue returned by requestor | `in_progress`, `completed` |
| `verified` | Confirmed resolved with requestor rating | `report_pending`, `closed` |
| `report_pending` | Technical Report awaiting Director/Coordinator approval | `repair_approved`, `reopened` |
| `repair_approved` | Repair Technical Report approved | `closed` |
| `closed` | Formally verified, approved (if repair), and archived | Terminal (preserved) |
| `rejected` | Rejected by Coordinator with reason | Terminal (preserved) |

---

## 6. Role and Permission Matrix

| Capability | Student | Faculty / Staff | Designated Tech | ICT Staff (`ict_admin`) | ICT Coordinator | ICT Director |
| :--- | :---: | :---: | :---: | :---: | :---: | :---: |
| Submit Job Request | IS Services | Full Catalog | Full Catalog | Full Catalog | Full Catalog | Full Catalog |
| View Requests | Own only | Own only | Own + Assigned | All | All | All |
| Download Attachments | Own only | Own only | Own + Assigned | All | All | All |
| Acknowledge / Request Info | No | No | Yes | Yes | Yes | Yes |
| Evaluate Priority / Reject / Assign | No | No | No | No | Yes | Yes |
| Work on Service / Update Condition | No | No | Assigned only | Yes | Yes | Yes |
| Submit Technical Report | No | No | Assigned repair | Yes | Yes | Yes |
| Approve / Reject Technical Report | No | No | No | No | Yes | Yes |
| Verify & Rate Completion / Grant Remote | Own only | Own only | Own only | Own only | Own only | Own only |
| Formally Close Request | No | No | No | No | Yes | Yes |
| View / Export Support Reports | No | No | Assigned scope | All scope | All scope | All scope |
| Hard Delete Historical Records | No | No | No | No | No | No |

---

## 7. Database and Technical Architecture Summary

- **Migrations:**
  - `2026_12_09_000001_add_ict_support_capabilities_to_users_table.php` (`is_designated_technician`, `ict_authority_level`)
  - `2026_12_09_000002_create_ict_service_catalog_tables.php` (`ict_service_categories`, `ict_service_types`)
  - `2026_12_09_000003_create_job_requests_and_workflow_tables.php` (`job_requests`, `job_request_services`, `job_request_items`, `job_request_attachments`, `job_request_logs`, `technical_reports`, plus `defective_equipment.job_request_id`)
  - `2026_12_09_000004_extend_technical_service_logs_and_reports.php` (service log fields, report revision history, log/report attachment links)
- **Data Protection:** `SoftDeletes` and `Policy::delete() === false` prevent deletion of `job_requests` and `technical_reports`. Foreign key constraints (`restrictOnDelete`) prevent hard-deleting users or inventory items linked to historical requests.
- **Services:** `JobRequestWorkflowService`, `PriorityEvaluationService`, `WorkingHoursSlaService`, `IctSupportNotificationService`.
- **Policies:** `JobRequestPolicy`, `TechnicalReportPolicy`.

---

## 8. Deployment and Rollback Guide

### Pre-Deployment Checklist
1. Take a full MySQL database backup and snapshot `storage/app/private`.
2. Verify `.env` settings (`APP_ENV=production`, `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true`, `MAIL_*`, `BREVO_API_KEY`, `VAPID_*` keys, and PHP OpenSSL config on Windows if applicable).
3. Ensure `storage/` and `bootstrap/cache/` are writable by the web/PHP-FPM user.
4. Confirm `npm run build` has generated updated `public/build/manifest.json` assets.

### Deployment Steps
1. Enable maintenance mode (`php artisan down`).
2. Pull latest release and install dependencies (`composer install --no-dev --optimize-autoloader`, `npm ci && npm run build`).
3. Run migrations safely without reset (`php artisan migrate --force`).
4. Run idempotent seeders (`php artisan db:seed --class=DpmSettingsSeeder --force` and `php artisan db:seed --class=IctServiceCatalogSeeder --force`).
5. Clear & warm caches (`php artisan optimize`).
6. Restart queue workers / scheduler if configured (`php artisan queue:restart`).
7. Exit maintenance mode (`php artisan up`) and run post-deployment smoke checks across `/health`, `/login`, `/ict-support/dashboard`, and `/ict-support/requests/create`.

### Rollback Procedure
1. Enable maintenance mode (`php artisan down`).
2. Restore the previous application code revision and built `public/build` assets.
3. Only if schema rollback of unpopulated ICT Support tables is explicitly required: run `php artisan migrate:rollback --step=<N>` against the 4 ICT Support migrations (`2026_12_09_000001` through `2026_12_09_000004`), or restore the pre-deployment MySQL backup to guarantee zero data loss.
4. Run `php artisan optimize:clear` and `php artisan up`.

---

## 9. User Acceptance Testing (UAT) Checklist

| ID | Scenario | Role | Expected Result | Actual Result |
| :--- | :--- | :--- | :--- | :--- |
| UAT-01 | Submit Faculty Job Request (Hardware + attachment) | Faculty | Auto-generates `ICT-JR-...`, stores private attachment, notifies ICT personnel | Pending UAT |
| UAT-02 | Submit Student Support Request | Student | Catalog restricted to E-mail & Microsoft 365; inventory picker hidden | Pending UAT |
| UAT-03 | Evaluate Incoming Request Priority | Coordinator | Displays suggested priority + basis; updates status to `evaluated` | Pending UAT |
| UAT-04 | Assign Request to Designated Technician | Coordinator | Assigns eligible staff; moves status to `assigned` and notifies technician | Pending UAT |
| UAT-05 | Record Troubleshooting & Update Equipment Condition | Technician | Preserves chronological `JobRequestLog`; updates inventory condition transactionally | Pending UAT |
| UAT-06 | Submit Repair Technical Report | Technician | Creates `ICT-TR-...` (Rev 1) linked to request & inventory item | Pending UAT |
| UAT-07 | Review / Approve Repair Report | Director / Coordinator | Approves report (`repair_approved`); locks finalized approval against overwrite | Pending UAT |
| UAT-08 | Verify Completed Service & Rate (or Reopen) | Faculty / Student | `verified` stores 1-5 rating without closing; `reopened` returns task to tech | Pending UAT |
| UAT-09 | Formally Close Verified Request | Coordinator / Director | Transitions `verified`/`repair_approved` -> `closed`; archives cleanly | Pending UAT |
| UAT-10 | Generate & Export SLA / Support Reports | ICT Admin | Filters accurately; exports CSV/Excel/PDF view without PII & logs audit entry | Pending UAT |

---

## 10. Known Issues and Limitations

1. **No Financial Repair Cap Policy Defined in Source DPM:** `DPM-USTP-ICT-001 Rev 00` Note 4.3 requires Technical Report approval for repairs without stating a peso limit. Confirm with USTP administration whether cost thresholds or procurement sign-offs are needed.
2. **Export Engine Without Binary PDF/XLSX Packages:** `composer.json` does not include `dompdf` or `phpspreadsheet`. Excel exports stream SpreadsheetML XML (`.xls`) and PDF reports render a dedicated print view (`/ict-support/reports/print`) for browser Save-as-PDF.
3. **Working-Hours Holidays Calendar:** `WorkingHoursSlaService` excludes configured non-working weekdays and outside-shift hours via `SystemSetting`, but does not yet maintain a separate campus holiday table.
