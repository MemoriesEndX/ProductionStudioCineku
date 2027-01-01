# Phase 9 — Screenplay Management, Script Breakdown, Scenes & Shot List

## Overview

Phase 9 delivers CineKU's pre-production planning layer directly on top of the existing project, crew, department, task, and scheduling foundations. Zero duplicate entities are introduced: characters optionally reference `crew_profiles` for cast planning, scenes/shots link to Phase 7 `tasks` via composite-FK join tables, and scenes optionally link to Phase 8 `production_phases`.

## Schema Changes

Migration: `apps/api/database/migrations/2027_01_07_000001_phase9_preproduction.php`

14 new tables (`cineku_studio`: `68` tables, `783` columns, `208` indexes):
- `screenplays`, `screenplay_revisions`
- `production_locations`, `characters`
- `scenes`, `scene_characters`
- `breakdown_categories`, `breakdown_elements`, `scene_breakdown_elements`, `script_annotations`
- `shots`, `shot_status_histories`
- `scene_task_links`, `shot_task_links`

## Fountain / Plain-Text Parser (`FountainParserService`)

- Bounded limits: `512 KB`, `15,000` lines, `400` scenes; strict UTF-8 validation with optional leading UTF-8 BOM stripping.
- Supports `INT.`, `EXT.`, `INT./EXT.`, `EXT./INT.`, `I/E`, forced `.HEADING`, explicit scene numbers `#12A#`, Indonesian time-of-day keywords (`PAGI`, `SIANG`, `SORE`, `MALAM`, `SENJA`, `FAJAR`, `BERSAMBUNG`, `KEMUDIAN`).
- Never silently drops leading unheaded content (preserved under `OPENING / UNHEADED` with warning).
- Duplicate scene headings produce explicit warnings.

## Revision Safety & Stable Scene Identity

- `POST .../import/preview` is strictly non-persistent and returns a SHA-256 `preview_fingerprint`.
- `POST .../import/apply` locks the project, screenplay, and scenes inside `DB::transaction()`, validates `expected_version` and `preview_fingerprint` (`409 Conflict` if stale), creates a published immutable revision, matches scenes by `scene_number` to preserve stable `scenes.id` (breakdowns, shots, character links, task links), and marks existing `script_annotations` as `is_stale = true` whenever scene text changes.
- Raw screenplay text is **never** written into `audit_logs`, `activity_logs`, or `outbox_events`.

## Shot Approval & Authorization

- Reuses existing `scripts.view` and `scripts.manage` RBAC permissions alongside `ProjectPolicy::view()`.
- Material edits to an `approved` shot automatically invalidate approval back to `revision_requested` and record an entry in `shot_status_histories`.

## Limitations / Deferred

- No PDF OCR, DOCX/FDX import, storyboard image uploads, shooting-day strips, call sheets, take logging, or AI-generated breakdowns (Phase 10+ / out of scope).
