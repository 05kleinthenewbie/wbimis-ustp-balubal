# USTP Balubal ICT Management and Information System

Web-based ICT Management and Information System (`wbimis-ustp-balubal`) for the University of Science and Technology of Southern Philippines - Balubal Campus. Built with Laravel 13, React 19, TypeScript, Inertia.js 3, Tailwind CSS 4, and MySQL.

## Core Modules

- **ICT Technical Support & Services (`DPM-USTP-ICT-001 Rev 00` / `FM-USTP-ICT-001 Rev 00`):** Digital Job Request submission, intake triage, rule-assisted priority evaluation, coordinator dispatch, technical service logging, inventory/defective equipment integration, repair technical reports, director/coordinator repair approvals, requestor verification & feedback, formal request closure, role-scoped SLA dashboard, and privacy-safe CSV/Excel/printable PDF reporting.
- **Inventory Management:** Equipment registry, shelf-life monitoring, defective and under-repair tracking, and QR code labeling.
- **Facility Booking:** Computer laboratory and AV room reservations, calendar view, and booking approvals.
- **Laboratory Incident Recording:** Laboratory incident logging and tracking.
- **Administration & Communications:** Role-based user management, student/account verification approvals, configurable DPM/SLA settings, system audit logs, email notifications (SMTP/Brevo), and Web Push notifications.

## Documentation

- [ICT Technical Support and Services Module Guide](docs/ICT_TECHNICAL_SUPPORT_AND_SERVICES.md) (module overview, faculty/student/staff/admin guides, workflow status reference, role & permission matrix, UAT checklist, and deployment/rollback runbook)

## Tech Stack

- **Backend:** PHP 8.3+, Laravel 13, Fortify, Larastan / PHPStan (Level 7), Laravel Pint
- **Frontend:** React 19, TypeScript, Inertia.js 3, Vite, Tailwind CSS 4, shadcn/ui, Wayfinder
- **Database:** MySQL (with isolated SQLite `:memory:` execution for automated Pest test suites)

## Local Setup & Verification

```bash
# Install PHP and Node dependencies
composer setup

# Run code quality checks
composer lint:check
npm run types:check
npm run lint:check

# Build frontend assets
npm run build

# Run automated test suite
php artisan test --compact
```
