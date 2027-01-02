# Phase 11.1 — Persistent Acceptance & Concurrency Matrix

## Summary

- **Shooting concurrency (`S01`–`S13`)**: **13 / 13 PASSED** (`apps/api/tests/Feature/ShootingConcurrencyTest.php`)
- **Financial concurrency (`F01`–`F15`)**: **15 / 15 PASSED** (`apps/api/tests/Feature/FinanceConcurrencyTest.php`)
- **Provisioning concurrency (`P01`)**: **1 / 1 PASSED** (`apps/api/tests/Feature/FinanceConcurrencyTest.php`)
- **Mandatory overspending reference (`100,000.00` vs two `70,000.00`)**: **3 / 3 PASSED** (`F04`, `F05`, `F06`)
- **Total independent multi-process scenarios**: **29 / 29 PASSED** (`325` assertions, fresh PostgreSQL connections, `lock_timeout = 5s`, `statement_timeout = 10s`, file barrier synchronization, automatic CI execution inside job `laravel`).

## Scenario Matrix

| ID | Scenario | Test File | Expected | Actual | Final State | Status |
| --- | --- | --- | --- | --- | --- | --- |
| P01 | Concurrent initial budget provisioning | `FinanceConcurrencyTest.php` | `[200, 200]`, 0 errors | `[200, 200]` | 1 budget, 20 categories | PASS |
| S01 | Concurrent call sheet publication | `ShootingConcurrencyTest.php` | `[201, 409]` | `[201, 409]` | 1 revision | PASS |
| S02 | Publish vs draft modification | `ShootingConcurrencyTest.php` | Draft `200`, publish `201/409` | Verified | Snapshot matches `CS Initial` if published first | PASS |
| S03 | Publish vs shooting strip mutation | `ShootingConcurrencyTest.php` | Strip `201`, publish `201/409` | Verified | Coherent schedule snapshot | PASS |
| S04 | Publish vs call assignment mutation | `ShootingConcurrencyTest.php` | Call `201`, publish `201/409` | Verified | Coherent calls snapshot | PASS |
| S05 | Publish vs scene source mutation | `ShootingConcurrencyTest.php` | Scene `200`, publish `201/409` | Verified | Historical snapshot preserved | PASS |
| S06 | Concurrent take numbering | `ShootingConcurrencyTest.php` | `[201, 201]` | `[201, 201]` | Take numbers `[1, 2]` | PASS |
| S07 | Concurrent preferred-take selection | `ShootingConcurrencyTest.php` | `[200, 200]` | `[200, 200]` | Exactly 1 `is_preferred = true` | PASS |
| S08 | Concurrent execution updates | `ShootingConcurrencyTest.php` | `[200, 200]` | `[200, 200]` | Serialized `version = 3` | PASS |
| S09 | Shooting-day wrap vs execution mutation | `ShootingConcurrencyTest.php` | Wrap `200`, mut `200/409` | Verified | Day status `wrapped` | PASS |
| S10 | Wrapped-day reopen vs strip mutation | `ShootingConcurrencyTest.php` | Reopen `200`, strip `201/409` | Verified | Day status `in_progress` | PASS |
| S11 | DPR finalize vs take logging | `ShootingConcurrencyTest.php` | `[201, 201]` | `[201, 201]` | Coherent DPR (`0` or `1` takes) | PASS |
| S12 | Project archival vs shooting mutation | `ShootingConcurrencyTest.php` | Archive `200`, mut `201/409` | Verified | `archived_at` set | PASS |
| S13 | Permission revocation vs call sheet publish | `ShootingConcurrencyTest.php` | `403` | `403` | 0 revisions | PASS |
| F01 | Concurrent budget version creation | `FinanceConcurrencyTest.php` | `[201, 201]` | `[201, 201]` | Version numbers `[1, 2, 3]` | PASS |
| F02 | Competing budget version approvals | `FinanceConcurrencyTest.php` | `[200, 200]` | `[200, 200]` | Exactly 1 `approved` baseline | PASS |
| F03 | Concurrent expense numbering | `FinanceConcurrencyTest.php` | `[201, 201]` | `[201, 201]` | `['EXP-0001', 'EXP-0002']` | PASS |
| F04 | Concurrent expense approvals (`100k` vs 2×`70k`) | `FinanceConcurrencyTest.php` | `[200, 409]` | `[200, 409]` | Reserved `70000.00`, avail `30000.00` | PASS |
| F05 | Concurrent commitments (`100k` vs 2×`70k`) | `FinanceConcurrencyTest.php` | `[201, 409]` | `[201, 409]` | Committed `70000.00`, avail `30000.00` | PASS |
| F06 | Expense approval vs commitment (`100k` vs 2×`70k`) | `FinanceConcurrencyTest.php` | `[200/201, 409]` | Verified | Available `30000.00` | PASS |
| F07 | Concurrent expense recognition | `FinanceConcurrencyTest.php` | `[200, 409]` | `[200, 409]` | Single recognition | PASS |
| F08 | Concurrent commitment consumption | `FinanceConcurrencyTest.php` | `[200, 409]` | `[200, 409]` | Consumed `35000.00` of `50000.00` | PASS |
| F09 | Concurrent full expense reversal | `FinanceConcurrencyTest.php` | `[201, 409]` | `[201, 409]` | Exactly 1 reversal | PASS |
| F10 | Concurrent petty cash disbursement | `FinanceConcurrencyTest.php` | `[201, 409]` | `[201, 409]` | Balance `30000.00` | PASS |
| F11 | Petty cash reconcile vs disbursement | `FinanceConcurrencyTest.php` | `[200, 201]` | `[200, 201]` | Balance `80000.00` | PASS |
| F12 | Budget amendment approve vs expense approve | `FinanceConcurrencyTest.php` | `[200, 200]` | `[200, 200]` | Approved `150000.00`, avail `70000.00` | PASS |
| F13 | Concurrent identical transition / idempotency | `FinanceConcurrencyTest.php` | `[200, 409]` | `[200, 409]` | 1 `submitted` history row | PASS |
| F14 | Project archival vs financial mutation | `FinanceConcurrencyTest.php` | Archive `200`, mut `201/409` | Verified | `archived_at` set | PASS |
| F15 | Permission revocation vs expense approval | `FinanceConcurrencyTest.php` | `403` | `403` | Expense remains `submitted` | PASS |

## Permission Upgrade Semantics

- Reference seeders (`PermissionSeeder`, `RoleTemplateSeeder`) define **44 permissions** and **11 role templates**.
- Existing workspaces preserve customized role configurations (`if (! $role->wasRecentlyCreated) continue;`). No existing customized role is overwritten by reseeding.
- Administrators explicitly assign newly introduced permissions (`call_sheets.publish`, `production_reports.finalize`, `shooting.reopen`, `budgets.approve`, `expenses.view`, `expenses.create`, `expenses.recognize`, `expenses.reverse`, `commitments.manage`, `petty_cash.manage`, `petty_cash.reconcile`, `finance.override_budget`) via the existing workspace role management flow with immediate permission cache invalidation (`MembershipService::replace()`).
