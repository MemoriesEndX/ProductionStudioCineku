# Phase 8 — Production Timeline, Gantt Chart, Calendar & Scheduling Engine

## Overview

Phase 8 introduces deterministic, workspace-scoped production scheduling built directly on top of the Phase 5 project foundation, Phase 6 crew availability/assignments, and Phase 7 tasks & finish-to-start dependencies. No duplicate task tables are introduced: `tasks.start_date` and `tasks.due_date` remain the authoritative planned dates across Kanban, Task Detail, My Tasks, Timeline, Gantt, and Calendar views.

## Schema Changes

Migration: `apps/api/database/migrations/2027_01_06_000001_phase8_scheduling.php`

- `working_calendars` — Workspace-scoped calendars (default Mon–Fri `[1,2,3,4,5]` in workspace timezone; supports 7-day shooting schedules).
- `working_calendar_exceptions` — Date-specific `holiday` and `working_day` overrides.
- `project_schedule_settings` — Links each project to a working calendar and stores the optimistic concurrency token `schedule_version`.
- `production_calendar_events` — Timed UTC calendar events (meetings, casting, rehearsals, scouting, equipment, production, review, delivery).
- `schedule_baselines` & `schedule_baseline_items` — Immutable point-in-time schedule snapshots for variance analysis.
- `tasks` (altered) — Adds `scheduling_mode` (`manual`|`automatic`), `duration_days` (`integer >= 0`), and `is_milestone` (`boolean`).
- `audit_logs` & `activity_logs` — Extends `entity_type` (`schedule`, `calendar`, `baseline`) and `event_name` check constraints.

## Working Calendar Arithmetic

- **Inclusive finish semantics**: a 1-day task starting Monday finishes Monday; a 2-day task starting Monday finishes Tuesday.
- **Duration 0 (milestone)**: snaps to a working day without advancing duration.
- **Iteration guard**: bounded to 3,650 days (10 years) to prevent infinite loops on malformed calendars.
- **Timezone**: date-only task calculations execute in the working calendar's timezone (defaulting to workspace timezone, e.g. `Asia/Jakarta`). Timed calendar events are stored as UTC `timestamptz`.

## Critical Path Method (CPM)

`CriticalPathService::calculate()` uses **Kahn's topological sort** (fail-closed `422` on cycle or >500 tasks) with deterministic tie-breaking (`task_number`, `id`).

### Worked Diamond Example (Mon–Fri)

| Task | Predecessor | Duration | ES | EF | LS | LF | Float | Critical |
|------|-------------|----------|----|----|----|----|-------|----------|
| A | — | 2d | 2027-01-04 | 2027-01-05 | 2027-01-04 | 2027-01-05 | 0d | Yes |
| B | A | 3d | 2027-01-06 | 2027-01-08 | 2027-01-06 | 2027-01-08 | 0d | Yes |
| C | A | 1d | 2027-01-06 | 2027-01-06 | 2027-01-08 | 2027-01-08 | 2d | No |
| D | B, C | 2d | 2027-01-11 | 2027-01-12 | 2027-01-11 | 2027-01-12 | 0d | Yes |

Tasks missing usable dates or duration are reported explicitly in `unscheduled_task_ids` without inventing durations.

## Preview & Apply Concurrency

- `POST .../schedule/preview` is strictly non-persistent and returns both `schedule_version` and a SHA-256 `state_fingerprint` covering settings, working calendar + exceptions, active task versions/dates/durations/modes/completion/archive state, and dependencies.
- `POST .../schedule/apply` runs inside `DB::transaction()`, acquires `lockForUpdate()` on `projects` and `project_schedule_settings`, authorizes inside the transaction, verifies `expected_schedule_version` and optional `expected_fingerprint` (`409 Conflict` if stale), increments task `version` and `schedule_version`, and writes `audit_logs`, `activity_logs`, and `outbox_events`.
- Completed tasks are never overwritten during automatic schedule application.

## Privacy & Isolation

- Reuses existing `schedules.view` and `schedules.manage` RBAC permissions.
- All queries are scoped by `workspace_id` and authorized project visibility.
- Cross-project crew commitment conflicts report that another confirmed commitment exists **without** disclosing the foreign project's title.

## Known Limitations / Deferred

- Only Finish-to-Start (FS) dependencies are scheduled (SS/FF/SF and lag are deferred).
- Automatic resource leveling, shooting-day call sheets, external calendar sync (iCal/Google), and drag-resizing bars on Gantt are deferred to later phases (accessible date editor modal is provided in Phase 8).
