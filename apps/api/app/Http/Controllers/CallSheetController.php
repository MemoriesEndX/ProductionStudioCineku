<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesProject;
use App\Models\CallSheet;
use App\Models\CallSheetRevision;
use App\Models\ShootingDay;
use App\Services\OutboxService;
use App\Services\SecurityAudit;
use App\Services\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class CallSheetController
{
    use ResolvesProject;

    public function __construct(private TenantContext $c) {}

    public function showOrCreate(Request $r, string $workspace, string $projectId, string $dayId)
    {
        abort_unless(Str::isUuid($dayId), 404);
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);
        Gate::authorize('perform', [$this->c->workspace, 'shooting.view']);

        $day = ShootingDay::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->findOrFail($dayId);
        $sheet = CallSheet::forWorkspace($this->c->workspace->id)
            ->where('project_id', $project->id)
            ->where('shooting_day_id', $day->id)
            ->with('revisions')
            ->first();

        if ($sheet) {
            $snapshot = $this->buildSnapshot($project, $day, $sheet);
            $sheet->setAttribute('state_fingerprint', $this->fingerprint($snapshot));
        }

        return response()->json(['data' => $sheet]);
    }

    public function upsert(Request $r, string $workspace, string $projectId, string $dayId)
    {
        abort_unless(Str::isUuid($dayId), 404);
        $validated = $r->validate([
            'title' => ['required', 'string', 'max:180'],
            'parking_instructions' => ['nullable', 'string', 'max:1000'],
            'emergency_info' => ['nullable', 'string', 'max:1000'],
            'general_notes' => ['nullable', 'string', 'max:2000'],
            'operational_contacts' => ['nullable', 'array', 'max:20'],
            'operational_contacts.*.role' => ['required_with:operational_contacts', 'string', 'max:80'],
            'operational_contacts.*.name' => ['required_with:operational_contacts', 'string', 'max:100'],
            'operational_contacts.*.contact' => ['required_with:operational_contacts', 'string', 'max:100'],
        ]);

        $sheet = DB::transaction(function () use ($projectId, $dayId, $validated) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'shooting.manage']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot modify call sheets.');

            $day = ShootingDay::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->lockForUpdate()->findOrFail($dayId);
            $sheet = CallSheet::forWorkspace($this->c->workspace->id)->where('shooting_day_id', $day->id)->lockForUpdate()->first();

            if (! $sheet) {
                $sheet = new CallSheet;
                $sheet->forceFill([
                    'id' => Str::uuid7()->toString(),
                    'workspace_id' => $this->c->workspace->id,
                    'project_id' => $project->id,
                    'shooting_day_id' => $day->id,
                    'title' => trim($validated['title']),
                    'parking_instructions' => $validated['parking_instructions'] ?? null,
                    'emergency_info' => $validated['emergency_info'] ?? null,
                    'general_notes' => $validated['general_notes'] ?? null,
                    'operational_contacts' => $validated['operational_contacts'] ?? [],
                    'next_revision_number' => 1,
                    'version' => 1,
                    'created_by' => auth()->id(),
                ])->save();
                SecurityAudit::record($this->c->workspace, 'call_sheet.created', $sheet->id, [], ['title' => $sheet->title], ['entity_title' => $sheet->title]);
            } else {
                $sheet->fill($validated);
                $sheet->version = (int) $sheet->version + 1;
                $sheet->save();
                SecurityAudit::record($this->c->workspace, 'call_sheet.updated', $sheet->id, [], ['title' => $sheet->title], ['entity_title' => $sheet->title]);
            }

            $sheet->load('revisions');
            $sheet->setAttribute('state_fingerprint', $this->fingerprint($this->buildSnapshot($project, $day, $sheet)));

            return $sheet;
        });

        return response()->json(['data' => $sheet]);
    }

    /**
     * Atomically publish an immutable historical call sheet revision snapshot.
     * Any previously published revision is marked `superseded` while preserving its exact snapshot.
     */
    public function publish(Request $r, string $workspace, string $projectId, string $dayId)
    {
        abort_unless(Str::isUuid($dayId), 404);
        $validated = $r->validate([
            'expected_version' => ['required', 'integer', 'min:1'],
            'expected_state_fingerprint' => ['required', 'string', 'size:64', 'regex:/^[0-9a-f]{64}$/i'],
        ]);

        $rev = DB::transaction(function () use ($projectId, $dayId, $validated) {
            $project = $this->resolveProject($this->c, $projectId, true);
            Gate::authorize('view', $project);
            Gate::authorize('perform', [$this->c->workspace, 'call_sheets.publish']);
            abort_if($project->archived_at !== null, 409, 'Archived projects cannot publish call sheets.');

            $day = ShootingDay::forWorkspace($this->c->workspace->id)
                ->where('project_id', $project->id)
                ->lockForUpdate()
                ->findOrFail($dayId);

            $sheet = CallSheet::forWorkspace($this->c->workspace->id)
                ->where('shooting_day_id', $day->id)
                ->lockForUpdate()
                ->firstOrFail();

            abort_if((int) $sheet->version !== (int) $validated['expected_version'], 409, 'Call sheet version conflict. Refresh before publishing.');

            // Privacy-safe operational snapshot (no crew rates, contracts, private emails/phones, or script dialogue)
            $snapshot = $this->buildSnapshot($project, $day, $sheet);
            $contentHash = $this->fingerprint($snapshot);

            abort_if(
                ! hash_equals($contentHash, strtolower($validated['expected_state_fingerprint'])),
                409,
                'Call sheet schedule state changed since preview. Refresh before publishing.',
            );

            // Mark previously published revisions superseded without altering their snapshots
            CallSheetRevision::forWorkspace($this->c->workspace->id)
                ->where('call_sheet_id', $sheet->id)
                ->where('status', 'published')
                ->update(['status' => 'superseded']);

            $revNum = (int) $sheet->next_revision_number;
            $sheet->next_revision_number = $revNum + 1;
            $sheet->version = (int) $sheet->version + 1;
            $sheet->save();

            $rev = new CallSheetRevision;
            $rev->forceFill([
                'id' => Str::uuid7()->toString(),
                'workspace_id' => $this->c->workspace->id,
                'project_id' => $project->id,
                'call_sheet_id' => $sheet->id,
                'revision_number' => $revNum,
                'status' => 'published',
                'timezone' => $day->timezone,
                'snapshot_json' => $snapshot,
                'content_hash' => $contentHash,
                'published_at' => now(),
                'published_by' => auth()->id(),
                'created_by' => auth()->id(),
            ])->save();

            SecurityAudit::record($this->c->workspace, 'call_sheet.published', $rev->id, [], [], ['entity_title' => $sheet->title, 'count' => $revNum]);
            OutboxService::record($this->c->workspace, 'call_sheet.published', $rev->id, ['project_id' => $project->id, 'call_sheet_id' => $sheet->id, 'revision_number' => $revNum], $project->id);

            return $rev;
        });

        return response()->json(['data' => $rev], 201);
    }

    public function revisions(string $workspace, string $projectId, string $dayId)
    {
        abort_unless(Str::isUuid($dayId), 404);
        $project = $this->resolveProject($this->c, $projectId);
        Gate::authorize('view', $project);
        Gate::authorize('perform', [$this->c->workspace, 'shooting.view']);

        $sheet = CallSheet::forWorkspace($this->c->workspace->id)->where('project_id', $project->id)->where('shooting_day_id', $dayId)->first();
        if (! $sheet) {
            return response()->json(['data' => []]);
        }

        return response()->json(['data' => $sheet->revisions()->get()]);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildSnapshot($project, ShootingDay $day, CallSheet $sheet): array
    {
        $day->load([
            'unit:id,name,code',
            'location:id,name,address_text,int_ext',
            'strips.scene:id,scene_number,heading,int_ext,time_of_day',
            'callAssignments',
        ]);

        return [
            'project_title' => $project->title,
            'project_code' => $project->project_code,
            'call_sheet_title' => $sheet->title,
            'day_number' => (int) $day->day_number,
            'shooting_date' => $day->shooting_date?->toDateString(),
            'timezone' => $day->timezone,
            'unit' => $day->unit ? ['name' => $day->unit->name, 'code' => $day->unit->code] : null,
            'location' => $day->location ? ['name' => $day->location->name, 'address_text' => $day->location->address_text] : null,
            'general_call_at' => $day->general_call_at?->toIso8601String(),
            'estimated_wrap_at' => $day->estimated_wrap_at?->toIso8601String(),
            'parking_instructions' => $sheet->parking_instructions,
            'emergency_info' => $sheet->emergency_info,
            'general_notes' => $sheet->general_notes,
            'operational_contacts' => $sheet->operational_contacts ?? [],
            'schedule' => $day->strips->sortBy([['sort_order', 'asc'], ['id', 'asc']])->map(fn ($st) => [
                'strip_type' => $st->strip_type,
                'label' => $st->label,
                'scene_number' => $st->scene?->scene_number,
                'scene_heading' => $st->scene?->heading,
                'starts_at' => $st->starts_at?->toIso8601String(),
                'ends_at' => $st->ends_at?->toIso8601String(),
                'estimated_duration_seconds' => $st->estimated_duration_seconds,
            ])->values()->all(),
            'calls' => $day->callAssignments->sortBy([['call_type', 'asc'], ['display_name', 'asc'], ['id', 'asc']])->map(fn ($ca) => [
                'call_type' => $ca->call_type,
                'display_name' => $ca->display_name,
                'role_label' => $ca->role_label,
                'call_time_at' => $ca->call_time_at?->toIso8601String(),
                'reporting_location' => $ca->reporting_location,
            ])->values()->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $snapshot
     */
    private function fingerprint(array $snapshot): string
    {
        return hash('sha256', json_encode($this->canonicalize($snapshot), JSON_THROW_ON_ERROR));
    }

    private function canonicalize(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        if (array_is_list($value)) {
            return array_map(fn ($item) => $this->canonicalize($item), $value);
        }
        ksort($value);
        foreach ($value as $k => $v) {
            $value[$k] = $this->canonicalize($v);
        }

        return $value;
    }
}
