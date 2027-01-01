# Phase 10 — Shooting Management, Call Sheets, Take Logging & Daily Production Reports

## Overview

Phase 10 completes CineKU's on-set production operations layer on top of Phases 5–9. All planned entities remain authoritative: `shots` remain planned shots, `shot_executions` track actual shooting attempts (including pickups/reshoots), `takes` track individual takes (`OK`/`NG`/`HOLD` + preferred selection), and `call_sheet_revisions` / `daily_production_reports` preserve immutable point-in-time snapshots.

## Schema Changes

Migration: `apps/api/database/migrations/2027_01_08_000001_phase10_shooting.php`

12 new tables (`cineku_studio`: `80` tables, `961` columns, `233` indexes):
- `shooting_units`, `shooting_days`, `shooting_strips`, `shooting_strip_shots`
- `shooting_call_assignments`
- `call_sheets`, `call_sheet_revisions`
- `shot_executions`, `takes`
- `continuity_notes`, `production_issues`, `daily_production_reports`

## Overnight Shooting & Timezones

- `shooting_days.shooting_date` stores the local production date; `general_call_at`, `estimated_wrap_at`, `actual_first_shot_at`, and `actual_wrap_at` store UTC `timestamptz` instants alongside the shooting day's explicit IANA `timezone`.
- Overnight shoots (e.g. 18:00 WIB call → 04:00 WIB next day wrap) are natively supported and validated (`estimated_wrap_at > general_call_at`).
- Multiple units can shoot concurrently on the same local date.

## Call Sheet Immutable Snapshots & Printing

- `POST .../call-sheet/publish` checks `expected_version` (`409` if stale), marks any prior `published` revision as `superseded` without mutating its snapshot, stores a SHA-256 `content_hash`, and excludes private crew emails/phones, compensation, contracts, and raw screenplay dialogue.
- Browser print-to-PDF (`window.print()`) prints clean A4 documents with `print:hidden` navigation/controls.

## Shooting Progress Formula

`shot_completion_percent = round((COUNT(DISTINCT shot_id WHERE status = 'completed') / COUNT(active planned shots)) * 100, 1)`
- Repeated executions / pickups never inflate unique shot completion.
- Returns `null` when `planned_shots === 0` (never divides by zero).
- `total_takes`, `good_takes`, and `recorded_footage_seconds` are computed independently from non-archived `takes`.

## Limitations / Deferred

- No anonymous share links, external email/WhatsApp dispatch, automatic weather/geocoding, media asset uploads, payroll/overtime calculation, or Phase 11 budgeting/expenses.
