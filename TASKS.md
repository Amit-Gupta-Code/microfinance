# Apna Finance — Build Tasks

Legend: [x] done · [ ] not done (see "Known limitations")

## Phase 1 — Environment & project
- [x] PHP 8.4 (project-local ini), MariaDB 10.4, Node 24
- [x] Laravel 13, Livewire 4, Spatie Permission 8, Fortify, mPDF, Laravel Excel 4
- [x] Chart.js, signature_pad, self-hosted Hind font (no CDN, no trackers)
- [x] `.env.example`: Hindi default, Asia/Kolkata, MySQL, encrypted sessions

## Phase 2 — Auth, permissions, database
- [x] Migrations: all tables, foreign keys, unique references, idempotency keys
- [x] Models, casts and immutability guards; MySQL triggers on journal tables (with safe fallback)
- [x] Roles and permissions: owner, partner (read-only), staff (assigned only)
- [x] Fortify login, 2FA, password confirmation, rate limiting; registration and reset disabled

## Phase 3 — Accounting engine
- [x] Integer paise, Indian formatting, amount in words (EN/HI)
- [x] Double-entry ledger, idempotency, row locks, locked periods, reversals
- [x] Integrity check screen (7 automatic checks)

## Phase 4 — Capital, partners, cash accounts
- [x] Opening capital counted once; additional investment; capital and profit withdrawal
- [x] Profit distribution from realized profit only; reinvestment not counted twice
- [x] Cash accounts (office, staff, partner, bank record); transfers; cashbook; daily report; reconciliation

## Phase 5 — Borrowers and documents
- [x] 5-step wizard, duplicate detection, consent records, guarantors
- [x] Masked Aadhaar (last 4 digits only), encrypted private vault, authorised streaming with no-store headers

## Phase 6 — Loans and repayments
- [x] Fixed, flat, simple annual, reducing EMI and custom schedules; compliance limits
- [x] Draft → approve → agreement → disburse workflow
- [x] Allocation modes, overpayment refusal, duplicate-safe saving
- [x] Restructure (no compounding), settlement, waivers, write-off

## Phase 7 — Agreements and receipts
- [x] Bilingual agreement PDF with DEMO watermark; captured signature acknowledgements
- [x] Lock after signing; new version needs fresh consent
- [x] Receipts (HTML and PDF)

## Phase 8 — Dashboard, reports, collections
- [x] Dashboard with as-of date, period filters and charts
- [x] 26 reports with filter, search, sort and pagination; PDF, Excel, CSV and print export
- [x] Collection calendar (5 views), daily sheet, overdue aging, follow-ups

## Phase 9 — Security, backups, audit
- [x] Audit log; session management; staff management
- [x] Encrypted backups (AES-256-GCM, no shell needed), command-line-only restore with safety backup
- [x] Scheduler: `loans:daily` at 06:00, backup at 23:30

## Phase 10 — Demo data, tests, deployment, documents
- [x] `app:install` (non-destructive; `--demo` only on an empty database)
- [x] DemoSeeder built through the real services (25 borrowers, 15 running loans with 3 overdue, 5 completed)
- [x] Hindi translations (`lang/hi.json` with about 1,230 strings, plus validation, auth and pagination)
- [x] 49 feature tests passing on MySQL
- [x] Dockerfile, docker-compose (MySQL not published), Nginx and MySQL configs, setup and backup scripts
- [x] GitHub Actions CI, Hostinger deploy over SSH with atomic releases and rollback
- [x] README, LOCAL_SETUP, VPS_DEPLOYMENT, HOSTINGER_DEPLOYMENT, ACCOUNTING_RULES, USER_GUIDE_HINDI

## Known limitations / follow-ups
- [ ] Docker image not built on the development machine (Docker daemon not running); compose config validated only
- [ ] GitHub Actions workflows not yet run (no git repository / remote configured yet)
- [ ] Agreement templates must be reviewed by a lawyer before real lending mode is enabled
- [ ] Password reset by email is disabled by design (owner resets passwords); enabling it needs a mail server
