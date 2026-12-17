# Apna Finance — अपना फाइनेंस

Record-keeping software for a small, privately funded lender: borrowers, loans, repayment
schedules, collections, partner capital, cash accounts, expenses, agreements and reports, in
**Hindi (default) and English**, mobile-first.

> **This app never moves money.** It has no payment gateway, UPI collection, bank API, wallet,
> payment link or borrower payment portal. Recording a loan does not transfer money and recording
> a repayment does not collect money. Every financial entry needs an explicit on-screen confirmation.

> **Legal.** Lending is regulated (state money-lending acts, RBI rules, contract and consumer law).
> Real lending mode is **OFF** by default: agreements and receipts are watermarked **DEMO**. The
> agreement templates are drafts. Have a lawyer review the templates, rates, charges and your licensing
> before you switch real lending mode on (Settings → Compliance).

## Quick start (local)

Requirements: PHP 8.3+ (`pdo_mysql, mbstring, bcmath, gd, zip, intl, openssl, fileinfo`), Composer 2,
Node.js 20+, MySQL 8 or MariaDB 10.4+ listening on `127.0.0.1`.

```bash
cp .env.example .env            # set DB_USERNAME / DB_PASSWORD
scripts/setup.sh --demo         # or: scripts/setup.sh --owner-name "Your Name" --owner-email you@example.com
php artisan serve --host=127.0.0.1 --port=8000
```

Open <http://localhost:8000>. Full instructions, including Windows/XAMPP and Docker, are in [LOCAL_SETUP.md](LOCAL_SETUP.md).

### Demo logins (fictional data — only when installed with `--demo`)

| Role | Email | Password |
|---|---|---|
| Owner | owner@apnafinance.test | Demo@12345 |
| Partner (read-only) | partner1@apnafinance.test | Demo@12345 |
| Partner (read-only) | partner2@apnafinance.test | Demo@12345 |
| Staff | staff1@apnafinance.test | Demo@12345 |
| Staff | staff2@apnafinance.test | Demo@12345 |

Demo data loads only into an empty database. It is made through the same services as real entries:
- ₹5,00,000 capital from 3 partners
- 25 fictional borrowers in West Champaran villages
- 20 loans: 15 running (3 overdue) and 5 completed, one of them settled early
- signed DEMO agreements, repayments and staff cash hand-overs
- expenses (one pending), a cash count, and a profit distribution with a withdrawal and a reinvestment

## Features

- **Dashboard**:
  - Cards: available cash, outstanding principal, receivable, realized profit, capital, expected interest (labelled *estimate*), book value and projected value.
  - Period filters and an as-of date for historical position.
  - Charts: collections, disbursements, outstanding trend, aging.
  - Quick actions.
- **Borrowers**:
  - 5-step onboarding wizard with duplicate detection and recorded consent.
  - Masked Aadhaar: only the last 4 digits are stored, and it is optional.
  - Encrypted private documents.
  - Guarantors.
  - Profile with 10 tabs and full history.
- **Loans**:
  - Interest methods: fixed total interest, flat (term, monthly or yearly), simple annual (actual/365), reducing-balance EMI, or a custom schedule.
  - Frequencies: daily, weekly, fortnightly, monthly, single payment.
  - Live calculator with an annualized-cost disclosure; configurable compliance limits are enforced.
  - Lifecycle: draft → submit → approve → agreement → disburse.
  - After disbursal: restructure (no compounding), early settlement with waiver, interest waiver (memo), write-off.
- **Repayments**:
  - Allocation modes: auto (oldest due first, interest then principal), principal-only, interest-only, manual.
  - Allocation preview, idempotent saving and overpayment refusal.
  - Bilingual receipts (HTML and PDF), reversal with a reason.
- **Collections**:
  - Calendar with day, week, month, list and village views, and a printable daily sheet.
  - Overdue aging buckets and polite follow-ups.
  - No automatic penalties and no automated calls.
- **Capital and partners**:
  - Opening capital is counted only once; additional investment.
  - Capital and profit withdrawals.
  - Profit distribution uses **realized** profit only.
  - Reinvestment is not counted twice.
  - Ownership % and profit-share % are kept separately.
- **Cash accounts**:
  - Office, staff, partner and bank accounts (the bank account is a manual record only).
  - Internal transfers (not income), cashbook, daily cash report.
  - Cash count and reconciliation with an optional adjustment.
- **Expenses**: categories, an approval workflow and private bill uploads.
- **Agreements**:
  - Bilingual agreement PDFs (Hindi font included).
  - On-screen *captured signature acknowledgements*; these are not eSign.
  - Locked after signing; any change creates a new version and needs fresh consent.
- **Ledger**:
  - Immutable double-entry journal in integer paise, with database triggers.
  - Corrections are made by reversal entries.
  - Locked accounting periods and an integrity check screen.
- **Reports**: 26 reports, each with filters, search, sort and pagination, exportable as PDF, Excel, CSV or print.
- **Security**:
  - Roles: owner, partner (read-only), staff (assigned borrowers only, no profit or capital view). Enforced on the server.
  - No public registration; 2FA; login rate limiting; session management.
  - Audit log of every change.
  - Encrypted backups (AES-256-GCM) that work on shared hosting.

## Commands

| Command | Purpose |
|---|---|
| `php artisan app:install [--demo] [--owner-name= --owner-email= --owner-password=]` | Install (non-destructive) |
| `php artisan backup:create [--no-files]` | Encrypted backup to `storage/app/backups` |
| `php artisan backup:restore <file> --inspect` / `--force` | Verify / restore (takes a safety backup first) |
| `php artisan loans:daily` | Refresh overdue/completed statuses and reminders (scheduled 06:00) |
| `php artisan schedule:run` | Run from cron every minute (daily status refresh + 23:30 backup) |
| `php artisan test` | Test suite (MySQL database `apna_finance_test`) |

## Documentation

- [LOCAL_SETUP.md](LOCAL_SETUP.md): install on Windows, Linux or macOS, or with Docker.
- [HOSTINGER_DEPLOYMENT.md](HOSTINGER_DEPLOYMENT.md): Hostinger Business shared hosting with GitHub Actions CI/CD.
- [VPS_DEPLOYMENT.md](VPS_DEPLOYMENT.md): Ubuntu VPS with Nginx, PHP-FPM, MySQL bound to localhost, TLS and backups.
- [ACCOUNTING_RULES.md](ACCOUNTING_RULES.md): chart of accounts, posting rules and profit rules.
- [USER_GUIDE_HINDI.md](USER_GUIDE_HINDI.md): उपयोगकर्ता गाइड (हिंदी).

## Security notes

- Never commit `.env`, `.env.docker`, backups (`*.afbk`) or keys. They are already in `.gitignore`.
- Keep an **offline** copy of `.env`. Without `APP_KEY` and `BACKUP_ENCRYPTION_KEY`, the encrypted documents and backups cannot be read.
- Identity documents and signatures live in `storage/app/private`, encrypted. They are only streamed through authorised routes with `no-store` headers and never have public URLs.
- The app loads no external analytics, trackers, CDNs or financial APIs. Fonts and scripts are self-hosted.
