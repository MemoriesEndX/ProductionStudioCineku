# Phase 12.1 — Post-Production Acceptance & Concurrency Matrix

## Summary

- **Post-production concurrency (`PP01`–`PP14`)**: **14 / 14 PASSED** (`apps/api/tests/Feature/PostProductionConcurrencyTest.php`)
- **Shooting concurrency (`S01`–`S13`)**: **13 / 13 PASSED** (`apps/api/tests/Feature/ShootingConcurrencyTest.php`)
- **Financial concurrency (`F01`–`F15`)**: **15 / 15 PASSED** (`apps/api/tests/Feature/FinanceConcurrencyTest.php`)
- **Budget provisioning concurrency (`P01`)**: **1 / 1 PASSED** (`apps/api/tests/Feature/FinanceConcurrencyTest.php`)
- **Total independent multi-process PostgreSQL scenarios**: **43 / 43 PASSED** (`444` assertions, executed automatically inside CI job `laravel`).

## Post-Production Scenario Matrix (`PP01`–`PP14`)

| ID | Scenario | Expected | Actual | Final Persisted State | Status |
| --- | --- | --- | --- | --- | --- |
| PP01 | Concurrent pipeline initialization | `[200, 200]` | `[200, 200]` | 1 pipeline, 17 default stages | PASS |
| PP02 | Concurrent work item numbering | `[201, 201]` | `[201, 201]` | `['PP-0001', 'PP-0002', 'PP-0003']` | PASS |
| PP03 | Concurrent version submission & numbering | `[201, 201]` | `[201, 201]` | Version numbers `[1, 2, 3]` | PASS |
| PP04 | Concurrent review round creation | `[201, 201]` | `[201, 201]` | 3 distinct rounds | PASS |
| PP05 | Concurrent reviewer decisions | `[200, 200]` | `[200, 200]` | 1 effective reviewer row | PASS |
| PP06 | Final approval vs new version submission | Sub `201`, app `200/409` | Verified | V2 remains `submitted` | PASS |
| PP07 | Final approval vs blocking change request | Serialized `200/409` | Verified | No invalid bypass | PASS |
| PP08 | Comment resolution vs reopening | `[200, 200]` | `[200, 200]` | Valid serialized status | PASS |
| PP09 | Picture lock vs unreasoned transition | `[422, 422]` | `[422, 422]` | `is_picture_lock = true` | PASS |
| PP10 | QC failure vs delivery confirmation | QC `200`, deliver `409` | `[200, 409]` | 0 deliveries | PASS |
| PP11 | Concurrent delivery confirmation | `[201, 409]` | `[201, 409]` | Exactly 1 delivery row | PASS |
| PP12 | Project archival vs post-production mutation | Archive `200`, mut `201/409` | Verified | `archived_at` set | PASS |
| PP13 | Permission check for final approval (editor) | `403` | `403` | V1 remains `submitted` | PASS |
| PP14 | Work item archival vs version submission | Archive `200`, sub `201/409` | Verified | `archived_at` set | PASS |

## Security, Privacy & Timecode Verification

- `TimecodeService`: exact rational `bcmath` math verified (`240 @ 24 = 10.000s`, `1440 @ 24 = 60.000s`, `250 @ 25 = 10.000s`, `1500 @ 25 = 00:01:00:00`, `24000 @ 24000/1001 = 1001.000s`); drop-frame `;` rejected (`422`); unsafe reference URL schemes (`javascript:`, `file:`) rejected (`422`).
- Confidentiality: review comment body text excluded from `audit_logs`.
- RBAC: **50 seeded permissions**, custom workspace roles preserved (`if (! $role->wasRecentlyCreated) continue;`).
- Database catalog: `cineku_studio` **`103` tables, `1321` columns, `296` indexes (`312` FK, `257` CHECK, `109` UNIQUE, `103` PK)**.
