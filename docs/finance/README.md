# Phase 11 — Budgeting, Expense Management & Production Financial Control

## Overview

Phase 11 implements an operational film production finance system backed by Laravel 13, PostgreSQL 17, and exact decimal arithmetic (`bcmath`, scale `2`, half-up rounding). It is strictly separated from statutory accounting, payroll, tax filing, banking, and payment execution.

## Schema Changes

Migration: `apps/api/database/migrations/2027_01_09_000001_phase11_finance.php`

11 new tables (`cineku_studio`: `91` tables, `1,139` columns, `268` indexes):
- `project_budgets`, `budget_categories`, `budget_versions`, `budget_line_items`
- `cost_commitments`, `expense_requests`, `expense_line_items`, `expense_reversals`
- `financial_approval_histories`
- `petty_cash_funds`, `petty_cash_transactions`

## Authoritative Budget Availability Formula

$$A = B - E - C - R$$

- $B$: Active approved baseline (`budget_versions.total_amount WHERE status = 'approved'`). At most one `approved` baseline per project budget (enforced via PostgreSQL partial unique index).
- $E$: Net actual expenses (`SUM(recognized expenses) - SUM(expense_reversals)`).
- $C$: Outstanding commitments (`SUM(original_amount - consumed_amount - released_amount)` for `active`/`partially_consumed`).
- $R$: Approved expenses NOT linked to a commitment and NOT yet recognized.

### Mandatory Reference Scenario (IDR 250,000,000.00)
1. Baseline `250,000,000.00`, actual `142,000,000.00`, commitment `38,000,000.00` → Available `70,000,000.00`, actual `56.8%`, combined `72.0%`.
2. Recognize `10,000,000.00` against commitment → Actual `152,000,000.00`, commitment `28,000,000.00`, available `70,000,000.00` (no double counting!), combined `72.0%`.
3. Release `8,000,000.00` commitment → Actual `152,000,000.00`, commitment `20,000,000.00`, available `78,000,000.00`, combined `68.8%`.

### Mandatory Petty Cash Scenario
Opening `5,000,000.00` (cash transfer, NOT expense) → disbursement `1,200,000.00` → cash return `800,000.00` → balance `3,000,000.00`. Overdrafts rejected (`409`).

## Security, Permissions & Separation of Duties

- Added 3 narrowly scoped Phase 10.1 shooting permissions: `call_sheets.publish`, `production_reports.finalize`, `shooting.reopen`.
- Added 9 Phase 11 finance permissions (total: **44 permissions**): `budgets.approve`, `expenses.view`, `expenses.create`, `expenses.recognize`, `expenses.reverse`, `commitments.manage`, `petty_cash.manage`, `petty_cash.reconcile`, `finance.override_budget`.
- Strict separation of duties: requesters/submitters cannot approve their own budget versions or expenses (`403`) without an explicit workspace-owner exception and recorded reason.
- Over-budget commitments/approvals fail with `409 Conflict` unless authorized with `finance.override_budget` and an explicit reason.
- `crew_rate_snapshot` is hidden from actors lacking `crew.rates.view`.
- Cross-tenant requests return `404 Not Found` (anti-enumeration).

## Phase 11.1 Concurrency & Hardening Verification

- **Atomic budget provisioning**: `FinanceService::ensureBudget()` now uses PostgreSQL-native `INSERT ... ON CONFLICT DO NOTHING` (`insertOrIgnore`) for both `project_budgets` and the 20 default `budget_categories`, eliminating transaction-abort races inside PostgreSQL transactions and concurrent first-load requests.
- **Independent multi-process PostgreSQL concurrency harness**: `apps/api/tests/Support/concurrency-worker.php` + `apps/api/tests/Feature/FinanceConcurrencyTest.php` spawns independent PHP CLI worker processes with fresh PostgreSQL connections (`lock_timeout = 5s`, `statement_timeout = 10s`), explicit barrier synchronization, and committed-state assertions (automatically executed by CI job `laravel`).
  - Verified races (11 scenarios, `39 assertions` passing in `3.40s`): concurrent initial budget provisioning, concurrent budget version numbering, mandatory IDR 100k overspending fixture (two 70k commitments → `201` + `409`), concurrent expense numbering, concurrent expense recognition, concurrent full reversal, concurrent petty cash disbursement (two 70k against 100k → `201` + `409`, balance `30,000.00`), concurrent call sheet publication (`201` + `409`), concurrent take numbering, concurrent preferred-take selection (exactly 1 preferred), and expense approval vs commitment creation against remaining `30,000.00`.

## Limitations / Deferred

- Operational production finance only (no general ledger, payroll, overtime, tax filing, receipt uploads, banking, live FX, or payment gateways).
- Existing workspaces preserve custom role definitions (`if (! $role->wasRecentlyCreated) continue;`); administrators assign newly introduced permissions explicitly without silently overwriting customized roles.