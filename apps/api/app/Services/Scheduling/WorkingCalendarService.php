<?php

namespace App\Services\Scheduling;

use App\Enums\CalendarExceptionType;
use App\Models\Project;
use App\Models\ProjectScheduleSetting;
use App\Models\WorkingCalendar;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;

class WorkingCalendarService
{
    public const MAX_ITERATIONS = 3650;

    public function ensureDefaultCalendar(Workspace $workspace, int $actorId): WorkingCalendar
    {
        $existing = WorkingCalendar::forWorkspace($workspace->id)
            ->where('is_default', true)
            ->whereNull('archived_at')
            ->with('exceptions')
            ->first();

        if ($existing) {
            return $existing;
        }

        try {
            $calendar = new WorkingCalendar;
            $calendar->forceFill([
                'id' => Str::uuid7()->toString(),
                'workspace_id' => $workspace->id,
                'name' => 'Default Studio Calendar',
                'timezone' => $workspace->timezone ?: 'Asia/Jakarta',
                'working_days' => [1, 2, 3, 4, 5],
                'is_default' => true,
                'created_by' => $actorId,
            ])->save();

            return $calendar->load('exceptions');
        } catch (UniqueConstraintViolationException) {
            return WorkingCalendar::forWorkspace($workspace->id)
                ->where('is_default', true)
                ->whereNull('archived_at')
                ->with('exceptions')
                ->firstOrFail();
        }
    }

    public function ensureProjectSettings(Workspace $workspace, Project $project, int $actorId): ProjectScheduleSetting
    {
        $existing = ProjectScheduleSetting::forWorkspace($workspace->id)
            ->where('project_id', $project->id)
            ->with('workingCalendar.exceptions')
            ->first();

        if ($existing) {
            if (! $existing->workingCalendar || $existing->workingCalendar->archived_at !== null) {
                $default = $this->ensureDefaultCalendar($workspace, $actorId);
                $existing->working_calendar_id = $default->id;
                $existing->save();
                $existing->setRelation('workingCalendar', $default);
            }

            return $existing;
        }

        $default = $this->ensureDefaultCalendar($workspace, $actorId);

        try {
            $setting = new ProjectScheduleSetting;
            $setting->forceFill([
                'id' => Str::uuid7()->toString(),
                'workspace_id' => $workspace->id,
                'project_id' => $project->id,
                'working_calendar_id' => $default->id,
                'default_mode' => 'manual',
                'schedule_version' => 1,
                'enforce_project_bounds' => false,
            ])->save();

            return $setting->setRelation('workingCalendar', $default);
        } catch (UniqueConstraintViolationException) {
            return ProjectScheduleSetting::forWorkspace($workspace->id)
                ->where('project_id', $project->id)
                ->with('workingCalendar.exceptions')
                ->firstOrFail();
        }
    }

    /**
     * @return array<string, string> date (Y-m-d) => 'holiday' | 'working_day'
     */
    public function buildExceptionMap(WorkingCalendar $calendar): array
    {
        $calendar->loadMissing('exceptions');
        $map = [];
        foreach ($calendar->exceptions as $ex) {
            $type = $ex->exception_type instanceof CalendarExceptionType
                ? $ex->exception_type->value
                : (string) $ex->exception_type;
            $map[$ex->exception_date->toDateString()] = $type;
        }

        return $map;
    }

    /**
     * @param  array<int, int>  $workingDays  ISO-8601 weekdays 1 (Mon) .. 7 (Sun)
     * @param  array<string, string>  $exceptionMap
     */
    public function isWorkingDay(CarbonImmutable $date, array $workingDays, array $exceptionMap = []): bool
    {
        $key = $date->toDateString();
        if (isset($exceptionMap[$key])) {
            return $exceptionMap[$key] === CalendarExceptionType::WORKING_DAY->value;
        }

        return in_array((int) $date->isoWeekday(), $workingDays, true);
    }

    /**
     * @param  array<int, int>  $workingDays
     * @param  array<string, string>  $exceptionMap
     */
    public function nextWorkingDay(CarbonImmutable $date, array $workingDays, array $exceptionMap = []): CarbonImmutable
    {
        $current = $date;
        for ($i = 0; $i < self::MAX_ITERATIONS; $i++) {
            if ($this->isWorkingDay($current, $workingDays, $exceptionMap)) {
                return $current;
            }
            $current = $current->addDay();
        }

        abort(422, 'Working calendar has no available working day within search window.');
    }

    /**
     * @param  array<int, int>  $workingDays
     * @param  array<string, string>  $exceptionMap
     */
    public function prevWorkingDay(CarbonImmutable $date, array $workingDays, array $exceptionMap = []): CarbonImmutable
    {
        $current = $date;
        for ($i = 0; $i < self::MAX_ITERATIONS; $i++) {
            if ($this->isWorkingDay($current, $workingDays, $exceptionMap)) {
                return $current;
            }
            $current = $current->subDay();
        }

        abort(422, 'Working calendar has no available working day within search window.');
    }

    /**
     * Inclusive finish date for a task starting on $start with $durationDays working days.
     * - Duration 0 (milestone): snaps to $start (or next working day if requested).
     * - Duration 1: finishes on the same working day it starts.
     * - Duration N: counts N working days inclusively.
     *
     * @param  array<int, int>  $workingDays
     * @param  array<string, string>  $exceptionMap
     */
    public function addWorkingDays(
        CarbonImmutable $start,
        int $durationDays,
        array $workingDays,
        array $exceptionMap = [],
    ): CarbonImmutable {
        if ($durationDays <= 0) {
            return $this->nextWorkingDay($start, $workingDays, $exceptionMap);
        }

        $current = $this->nextWorkingDay($start, $workingDays, $exceptionMap);
        $remaining = $durationDays - 1;

        for ($i = 0; $i < self::MAX_ITERATIONS && $remaining > 0; $i++) {
            $current = $current->addDay();
            if ($this->isWorkingDay($current, $workingDays, $exceptionMap)) {
                $remaining--;
            }
        }

        if ($remaining > 0) {
            abort(422, 'Unable to compute finish date within calendar window.');
        }

        return $current;
    }

    /**
     * Inclusive start date given a finish date and working-day duration.
     *
     * @param  array<int, int>  $workingDays
     * @param  array<string, string>  $exceptionMap
     */
    public function subtractWorkingDays(
        CarbonImmutable $finish,
        int $durationDays,
        array $workingDays,
        array $exceptionMap = [],
    ): CarbonImmutable {
        if ($durationDays <= 0) {
            return $this->prevWorkingDay($finish, $workingDays, $exceptionMap);
        }

        $current = $this->prevWorkingDay($finish, $workingDays, $exceptionMap);
        $remaining = $durationDays - 1;

        for ($i = 0; $i < self::MAX_ITERATIONS && $remaining > 0; $i++) {
            $current = $current->subDay();
            if ($this->isWorkingDay($current, $workingDays, $exceptionMap)) {
                $remaining--;
            }
        }

        if ($remaining > 0) {
            abort(422, 'Unable to compute start date within calendar window.');
        }

        return $current;
    }

    /**
     * Inclusive count of working days between $start and $finish.
     * Returns negative if $finish < $start.
     *
     * @param  array<int, int>  $workingDays
     * @param  array<string, string>  $exceptionMap
     */
    public function countWorkingDays(
        CarbonImmutable $start,
        CarbonImmutable $finish,
        array $workingDays,
        array $exceptionMap = [],
    ): int {
        if ($finish->lt($start)) {
            return -$this->countWorkingDays($finish, $start, $workingDays, $exceptionMap);
        }

        $count = 0;
        $current = $start;
        for ($i = 0; $i < self::MAX_ITERATIONS && $current->lte($finish); $i++) {
            if ($this->isWorkingDay($current, $workingDays, $exceptionMap)) {
                $count++;
            }
            $current = $current->addDay();
        }

        return $count;
    }
}
