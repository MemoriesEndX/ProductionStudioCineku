# Phase 12 — Post-Production Management, Version Review, Approval & Deliverables

## Overview

Phase 12 manages post-production workflows and metadata (pipelines, handoffs, work items, immutable submitted versions, timecoded review rounds, manual QC checklists, and user-confirmed deliveries) without binary media storage, video streaming, transcoding, or FFmpeg processing (deferred to Phase 13 / Phase 14).

## Schema Changes

Migration: `apps/api/database/migrations/2027_01_10_000001_phase12_postproduction.php`

12 new tables (`cineku_studio`: `103` tables, `1,321` columns, `296` indexes):
- `postproduction_pipelines`, `postproduction_stages`, `postproduction_handoffs`
- `postproduction_work_items`, `postproduction_versions`, `postproduction_status_histories`
- `postproduction_review_rounds`, `postproduction_reviewers`, `postproduction_review_comments`
- `deliverables`, `deliverable_quality_checks`, `deliverable_deliveries`

## Rational Frame Rates & Timecode Policy

`TimecodeService` uses exact rational `fps_num / fps_den` (`23.976` → `24000/1001`, `24`, `25`, `29.97` → `30000/1001`, `30`, `50`, `59.94` → `60000/1001`, `60`) with `bcmath` exact seconds calculation. Drop-frame timecode (`;`) is explicitly rejected (`422`). Only `http`/`https` metadata-only reference URLs are accepted.

## Progress Formulas

- `completion_percent = round(completed / active_non_cancelled * 100, 1)`
- `approved_or_completed_percent = round((completed + approved) / active_non_cancelled * 100, 1)`
- `delivery_percent = round((delivered + accepted) / active_non_cancelled_deliverables * 100, 1)`
- `acceptance_percent = round(accepted / active_non_cancelled_deliverables * 100, 1)`

## Security & Privacy

- 6 new permissions added (total: **50 permissions**): `postproduction.submit`, `postproduction.review`, `postproduction.approve`, `deliverables.manage`, `deliverables.qc`, `deliverables.deliver`.
- Existing custom workspace roles are preserved (`if (! $role->wasRecentlyCreated) continue;`).
- Review comment body text is excluded from `audit_logs`.
- Blocking change requests prevent version approval (`409 Conflict`).
- Mandatory QC failures or incomplete required checks block delivery confirmation (`409 Conflict`).

## Known Limitations / Deferred

- No binary media uploads, transcoding, streaming, FFmpeg/ffprobe, anonymous review sharing, email/WhatsApp dispatch, or Go engine jobs.
- Dedicated `PP01`–`PP14` multi-process concurrency suite to be completed during Phase 12.1 review.