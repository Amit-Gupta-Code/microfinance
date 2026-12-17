# Accounting rules

Apna Finance keeps an **immutable double-entry ledger**. Every figure on the dashboard and in reports is computed from posted journal lines. Nothing is typed in as a balance.

## Principles

1. **Money is integer paise.** ₹1.00 = 100. Floats are never used for money. Rates use exact decimal (bcmath) arithmetic.
2. **Every entry balances.** Total debits = total credits. An unbalanced entry is rejected before it is saved.
3. **Nothing is edited or deleted.**
   - Posted lines are protected by the application and, where the database permits, by MySQL triggers (`trg_journal_lines_no_update`, `trg_journal_lines_no_delete`, `trg_journal_entries_no_delete`).
   - A mistake is corrected by a **reversal entry** that mirrors the original. The reversal needs a reason and is audit-logged.
4. **No double posting.**
   - Each financial action carries an idempotency key, and receipts, disbursements, transfers and expenses use unique references.
   - Loans and cash accounts are row-locked (`SELECT … FOR UPDATE`) inside a database transaction.
   - A repeated submission returns the original record instead of creating a duplicate.
5. **Locked periods.** No entry or reversal can be dated inside a locked accounting period.
6. **Cash can never go negative.** A disbursement, expense, transfer or withdrawal that exceeds the balance of the chosen cash account is refused.
7. **Record-keeping only.** Entries record events that already happened outside the app. No money moves.

## Chart of accounts

| Code | Account | Type | Normal side |
|---|---|---|---|
| 1100 | Cash group: Office cash, Cash with staff/partners, Bank (manual record) | Asset | Debit |
| 1200 | Loan Principal Receivable | Asset | Debit |
| 1900 | Other recognised assets | Asset | Debit |
| 2000 | Liabilities | Liability | Credit |
| 3100 | Partner Capital (one sub-account per partner) | Equity | Credit |
| 3200 | Partner Profit balance (one per partner; distributed, withdrawable) | Equity | Credit |
| 3900 | Profit Distributed to Partners (appropriation, contra-equity) | Equity | Debit |
| 4100 | Interest Income | Income | Credit |
| 4200 | Fee Income (processing fee) | Income | Credit |
| 4300 | Other Income (e.g. cash excess) | Income | Credit |
| 5100 | Operating Expenses (by category) | Expense | Debit |
| 5800 | Cash Shortage | Expense | Debit |
| 5900 | Credit Losses (write-off, principal waiver) | Expense | Debit |

## Posting rules

| Event | Debit | Credit | Effect |
|---|---|---|---|
| Opening / additional capital | Cash | Partner Capital | Cash ↑, capital ↑. Not income. Opening capital is allowed **once** per partner. |
| Loan disbursement | Loan Principal Receivable | Cash | Cash ↓, outstanding ↑. Business value unchanged. |
| Processing fee collected at disbursement | Cash | Fee Income | Income when collected |
| Repayment | Cash | Loan Principal Receivable (principal part) + Interest Income (interest part) | Only the interest part is income |
| Internal cash transfer | Destination cash | Source cash | Total cash unchanged. Never income. |
| Expense (when approved) | Operating Expense | Cash | Pending expenses post nothing |
| Cash count shortage (optional adjustment) | Cash Shortage | Cash | |
| Cash count excess (optional adjustment) | Cash | Other Income | |
| Principal waiver / write-off | Credit Losses | Loan Principal Receivable | Loss of principal |
| Interest waiver | (no posting: memo only) | | Expected interest was never income, so there is nothing to reverse |
| Profit distribution | Profit Distributed (3900) | Each Partner Profit balance | No cash moves. Only **realized** profit. |
| Profit withdrawal | Partner Profit balance | Cash | Limited to that partner's distributed profit |
| Capital withdrawal | Partner Capital | Cash | Limited to that partner's capital |
| Profit reinvestment | Partner Profit balance | Partner Capital | No new cash. Shown separately and not counted again as "capital added". |
| Reversal | Mirror of the original | | Original kept for history |

## Interest and income

- **Cash basis.** Interest becomes income only when a repayment actually collects it.
- **Expected interest is a memo.** "Remaining expected interest" is shown as an *estimate* and is never counted as income or profit, and never distributed.
- **Principal is never profit.** Repaid principal only reduces the receivable.
- **No automatic penalty, penal interest or compounding.** Restructuring cannot raise interest above the remaining contractual interest. Any reduction is recorded as an approved interest waiver.

## Allocation of a repayment

- **Auto:** oldest unpaid installment first. Within each installment, interest first, then principal. Advance payments roll into future installments.
- **Principal only / Interest only:** only if enabled in Settings, and capped at the remaining amount.
- **Manual split:** owner only. Principal plus interest must equal the amount received.
- **Overpayment** beyond the total outstanding is refused.

## Interest calculation

| Method | Formula |
|---|---|
| Fixed total interest | The amount entered, for the whole term |
| Flat (per term / month / year) | Principal × rate × time on the **original** principal; months use a 30-day convention when the duration is in days |
| Simple annual | Principal × annual rate × actual days ÷ 365 |
| Reducing balance EMI | Standard EMI on the reducing balance. The nominal annual rate (monthly × 12) is disclosed and used for the compliance check. |
| Custom schedule | Entered installments must add up exactly to the total payable |

Installment rounding is done in whole rupees; the **last installment absorbs the difference** (for example ₹11,000 over 3 → ₹3,667 + ₹3,667 + ₹3,666).

**Annualized cost (simple)** = total interest ÷ principal × 365 ÷ days. It is shown on every loan. Loans above the configured ceilings are refused: maximum annualized rate (default 36%), maximum principal, and maximum processing fee %.

## Dashboard figures

| Figure | Definition |
|---|---|
| Available cash | Sum of all cash accounts (1100 group) |
| Outstanding principal | Balance of 1200 |
| Realized net profit | Interest + fee + other income − operating expenses − cash shortage − credit losses (posted) |
| Undistributed realized profit | Realized net profit − profit already distributed (3900) |
| Net capital | Capital contributed + reinvested − capital withdrawn |
| **Current book value** | Cash + principal receivable + other assets − liabilities. This equals net capital + undistributed profit + partner profit balances. |
| **Projected value** | Book value + remaining expected interest. An *estimate* that assumes full recovery, before future expenses and losses. |

The **Integrity check** screen verifies these on demand:
- every entry is balanced and the trial balance agrees;
- cash accounts match ledger cash;
- loan schedules match the receivable;
- assets = liabilities + equity + (income − expenses);
- the dashboard figures match the ledger.

## Profit sharing

- Ownership % follows net capital. Profit-sharing % is set separately and must total 100% across active partners before any distribution.
- Each partner's share is computed in paise. The last partner takes the rounding remainder, so the total always matches exactly.
- Only realized, undistributed profit as of the distribution date can be distributed.
