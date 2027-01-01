<?php

namespace App\Http\Controllers;

use App\Enums\CalendarExceptionType;
use App\Models\WorkingCalendar;
use App\Models\WorkingCalendarException;
use App\Services\Scheduling\WorkingCalendarService;
use App\Services\SecurityAudit;
use App\Services\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class WorkingCalendarController
{
    public function __construct(
        private TenantContext $c,
        private WorkingCalendarService $calendarService,
    ) {}

    public function index(Request $r)
    {
        Gate::authorize('perform', [$this->c->workspace, 'schedules.view']);

        $includeArchived = $r->boolean('archived');
        $query = WorkingCalendar::forWorkspace($this->c->workspace->id)
            ->with('exceptions')
            ->orderByDesc('is_default')
            ->orderBy('name');

        if (! $includeArchived) {
            $query->whereNull('archived_at');
            $this->calendarService->ensureDefaultCalendar($this->c->workspace, (int) auth()->id());
        }

        return response()->json(['data' => $query->get()->map(fn (WorkingCalendar $cal) => $this->format($cal))->values()]);
    }

    public function show(string $workspace, string $calendarId)
    {
        Gate::authorize('perform', [$this->c->workspace, 'schedules.view']);
        abort_unless(Str::isUuid($calendarId), 404);

        $calendar = WorkingCalendar::forWorkspace($this->c->workspace->id)
            ->with('exceptions')
            ->findOrFail($calendarId);

        return response()->json(['data' => $this->format($calendar)]);
    }

    public function store(Request $r)
    {
        $validated = $r->validate([
            'name' => ['required', 'string', 'max:120'],
            'timezone' => ['nullable', 'string', 'timezone:all'],
            'working_days' => ['required', 'array', 'min:1', 'max:7'],
            'working_days.*' => ['integer', 'min:1', 'max:7', 'distinct'],
            'is_default' => ['nullable', 'boolean'],
        ]);

        $calendar = DB::transaction(function () use ($validated) {
            Gate::authorize('perform', [$this->c->workspace, 'schedules.manage']);

            $makeDefault = (bool) ($validated['is_default'] ?? false);
            if ($makeDefault) {
                WorkingCalendar::forWorkspace($this->c->workspace->id)
                    ->where('is_default', true)
                    ->whereNull('archived_at')
                    ->lockForUpdate()
                    ->update(['is_default' => false]);
            }

            $days = array_values(array_unique(array_map('intval', $validated['working_days'])));
            sort($days);

            $calendar = new WorkingCalendar;
            $calendar->forceFill([
                'id' => Str::uuid7()->toString(),
                'workspace_id' => $this->c->workspace->id,
                'name' => trim($validated['name']),
                'timezone' => $validated['timezone'] ?? ($this->c->workspace->timezone ?: 'Asia/Jakarta'),
                'working_days' => $days,
                'is_default' => $makeDefault,
                'created_by' => auth()->id(),
            ])->save();

            SecurityAudit::record(
                $this->c->workspace,
                'calendar.created',
                $calendar->id,
                [],
                ['name' => $calendar->name, 'working_days' => $days, 'is_default' => $makeDefault],
            );

            return $calendar->load('exceptions');
        });

        return response()->json(['data' => $this->format($calendar)], 201);
    }

    public function update(Request $r, string $workspace, string $calendarId)
    {
        abort_unless(Str::isUuid($calendarId), 404);

        $validated = $r->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'timezone' => ['sometimes', 'string', 'timezone:all'],
            'working_days' => ['sometimes', 'array', 'min:1', 'max:7'],
            'working_days.*' => ['integer', 'min:1', 'max:7', 'distinct'],
            'is_default' => ['sometimes', 'boolean'],
        ]);

        $calendar = DB::transaction(function () use ($calendarId, $validated) {
            Gate::authorize('perform', [$this->c->workspace, 'schedules.manage']);

            $calendar = WorkingCalendar::forWorkspace($this->c->workspace->id)
                ->lockForUpdate()
                ->findOrFail($calendarId);

            abort_if($calendar->archived_at !== null, 409, 'Archived working calendars cannot be edited.');

            $prev = ['name' => $calendar->name, 'working_days' => $calendar->working_days, 'is_default' => $calendar->is_default];

            if (array_key_exists('name', $validated)) {
                $calendar->name = trim($validated['name']);
            }
            if (array_key_exists('timezone', $validated)) {
                $calendar->timezone = $validated['timezone'];
            }
            if (array_key_exists('working_days', $validated)) {
                $days = array_values(array_unique(array_map('intval', $validated['working_days'])));
                sort($days);
                $calendar->working_days = $days;
            }
            if (! empty($validated['is_default']) && ! $calendar->is_default) {
                WorkingCalendar::forWorkspace($this->c->workspace->id)
                    ->where('is_default', true)
                    ->whereNull('archived_at')
                    ->where('id', '!=', $calendar->id)
                    ->lockForUpdate()
                    ->update(['is_default' => false]);
                $calendar->is_default = true;
            }

            $calendar->save();

            SecurityAudit::record(
                $this->c->workspace,
                'calendar.updated',
                $calendar->id,
                $prev,
                ['name' => $calendar->name, 'working_days' => $calendar->working_days, 'is_default' => $calendar->is_default],
            );

            return $calendar->load('exceptions');
        });

        return response()->json(['data' => $this->format($calendar)]);
    }

    public function archive(string $workspace, string $calendarId)
    {
        abort_unless(Str::isUuid($calendarId), 404);

        $calendar = DB::transaction(function () use ($calendarId) {
            Gate::authorize('perform', [$this->c->workspace, 'schedules.manage']);

            $calendar = WorkingCalendar::forWorkspace($this->c->workspace->id)
                ->lockForUpdate()
                ->findOrFail($calendarId);

            abort_if($calendar->is_default, 422, 'The default working calendar cannot be archived.');
            abort_if($calendar->archived_at !== null, 409, 'Working calendar is already archived.');

            $calendar->archived_at = now();
            $calendar->archived_by = auth()->id();
            $calendar->save();

            SecurityAudit::record($this->c->workspace, 'calendar.archived', $calendar->id, [], ['archived_at' => $calendar->archived_at->toIso8601String()]);

            return $calendar->load('exceptions');
        });

        return response()->json(['data' => $this->format($calendar)]);
    }

    public function storeException(Request $r, string $workspace, string $calendarId)
    {
        abort_unless(Str::isUuid($calendarId), 404);

        $validated = $r->validate([
            'exception_date' => ['required', 'date_format:Y-m-d'],
            'exception_type' => ['required', 'string', Rule::enum(CalendarExceptionType::class)],
            'name' => ['required', 'string', 'max:120'],
        ]);

        $exception = DB::transaction(function () use ($calendarId, $validated) {
            Gate::authorize('perform', [$this->c->workspace, 'schedules.manage']);

            $calendar = WorkingCalendar::forWorkspace($this->c->workspace->id)
                ->lockForUpdate()
                ->findOrFail($calendarId);

            abort_if($calendar->archived_at !== null, 409, 'Cannot modify exceptions on an archived calendar.');

            $exists = WorkingCalendarException::forWorkspace($this->c->workspace->id)
                ->where('working_calendar_id', $calendar->id)
                ->whereDate('exception_date', $validated['exception_date'])
                ->exists();

            abort_if($exists, 409, 'An exception already exists for this date.');

            $ex = new WorkingCalendarException;
            $ex->forceFill([
                'id' => Str::uuid7()->toString(),
                'workspace_id' => $this->c->workspace->id,
                'working_calendar_id' => $calendar->id,
                'exception_date' => $validated['exception_date'],
                'exception_type' => $validated['exception_type'],
                'name' => trim($validated['name']),
            ])->save();

            SecurityAudit::record($this->c->workspace, 'calendar.updated', $calendar->id, [], ['exception_added' => $validated['exception_date']]);

            return $ex;
        });

        return response()->json(['data' => [
            'id' => $exception->id,
            'exception_date' => $exception->exception_date->toDateString(),
            'exception_type' => $exception->exception_type->value,
            'name' => $exception->name,
        ]], 201);
    }

    public function deleteException(string $workspace, string $calendarId, string $exceptionId)
    {
        abort_unless(Str::isUuid($calendarId) && Str::isUuid($exceptionId), 404);

        DB::transaction(function () use ($calendarId, $exceptionId) {
            Gate::authorize('perform', [$this->c->workspace, 'schedules.manage']);

            $calendar = WorkingCalendar::forWorkspace($this->c->workspace->id)
                ->lockForUpdate()
                ->findOrFail($calendarId);

            $ex = WorkingCalendarException::forWorkspace($this->c->workspace->id)
                ->where('working_calendar_id', $calendar->id)
                ->findOrFail($exceptionId);

            $date = $ex->exception_date->toDateString();
            $ex->delete();

            SecurityAudit::record($this->c->workspace, 'calendar.updated', $calendar->id, ['exception_removed' => $date], []);
        });

        return response()->json(['message' => 'Calendar exception removed.']);
    }

    private function format(WorkingCalendar $calendar): array
    {
        return [
            'id' => $calendar->id,
            'name' => $calendar->name,
            'timezone' => $calendar->timezone,
            'working_days' => array_values(array_map('intval', $calendar->working_days ?? [])),
            'is_default' => (bool) $calendar->is_default,
            'archived_at' => $calendar->archived_at?->toIso8601String(),
            'exceptions' => $calendar->exceptions->map(fn (WorkingCalendarException $ex) => [
                'id' => $ex->id,
                'exception_date' => $ex->exception_date->toDateString(),
                'exception_type' => $ex->exception_type instanceof CalendarExceptionType
                    ? $ex->exception_type->value
                    : (string) $ex->exception_type,
                'name' => $ex->name,
            ])->values(),
            'created_at' => $calendar->created_at?->toIso8601String(),
            'updated_at' => $calendar->updated_at?->toIso8601String(),
        ];
    }
}
