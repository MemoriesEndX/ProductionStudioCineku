<?php

declare(strict_types=1);

use App\Models\User;
use App\Services\WorkspaceProvisioning;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Shared deterministic multi-process PostgreSQL concurrency helpers.
 * Fixtures are committed to PostgreSQL (no outer DatabaseTransactions) and
 * thoroughly deleted inside finally blocks.
 */
function runConcurrentWorkers(array $specA, array $specB): array
{
    $barrierDir = sys_get_temp_dir().'/cineku-conc-'.Str::random(12);
    mkdir($barrierDir, 0700, true);
    $workerScript = __DIR__.'/concurrency-worker.php';

    $start = function (array $spec, string $id) use ($barrierDir, $workerScript) {
        $payload = json_encode([...$spec, 'barrier_dir' => $barrierDir, 'worker_id' => $id], JSON_THROW_ON_ERROR);
        $cmd = [PHP_BINARY, $workerScript, $payload];
        $proc = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (! is_resource($proc)) {
            throw new RuntimeException("Failed to spawn worker {$id}");
        }
        fclose($pipes[0]);

        return ['proc' => $proc, 'pipes' => $pipes];
    };

    try {
        $w1 = $start($specA, 'A');
        $w2 = $start($specB, 'B');

        $deadline = microtime(true) + 15.0;
        while (! (file_exists("{$barrierDir}/ready-A") && file_exists("{$barrierDir}/ready-B"))) {
            if (microtime(true) > $deadline) {
                throw new RuntimeException('Workers failed to reach barrier in time');
            }
            usleep(5000);
        }

        file_put_contents("{$barrierDir}/go", '1');

        $results = [];
        foreach (['A' => $w1, 'B' => $w2] as $id => $w) {
            $stdout = stream_get_contents($w['pipes'][1]);
            $stderr = stream_get_contents($w['pipes'][2]);
            fclose($w['pipes'][1]);
            fclose($w['pipes'][2]);
            $exit = proc_close($w['proc']);
            if ($exit !== 0) {
                throw new RuntimeException("Worker {$id} exited {$exit}: {$stderr} {$stdout}");
            }
            $results[$id] = json_decode(trim($stdout), true, 512, JSON_THROW_ON_ERROR);
        }

        return $results;
    } finally {
        foreach (glob("{$barrierDir}/*") ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($barrierDir);
    }
}

function asConcUser(User $user)
{
    auth()->forgetGuards();

    return test()->actingAs($user, 'web')->withSession([
        'version' => $user->session_version,
        'auth.password_confirmed_at' => 0,
    ]);
}

function createConcUser(string $label = 'Conc User'): User
{
    return User::factory()->create([
        'name' => $label,
        'email' => strtolower(Str::slug($label)).'-'.Str::random(8).'@example.invalid',
        'email_verified_at' => now(),
    ])->refresh();
}

function createConcWorkspace(User $owner, string $prefix = 'cw'): object
{
    return app(WorkspaceProvisioning::class)->create($owner, [
        'name' => "Conc Studio {$prefix}",
        'slug' => strtolower($prefix).'-'.strtolower(Str::random(8)),
    ]);
}

function cleanupConcWorkspace(string $wsId, array $userIds): void
{
    if (DB::getSchemaBuilder()->hasTable('assets')) {
        DB::table('assets')->where('workspace_id', $wsId)->update(['current_version_id' => null]);
    }
    $tables = [
        'outbox_events', 'activity_logs', 'audit_logs',
        'asset_purge_requests', 'asset_lifecycle_histories', 'asset_links',
        'asset_tag_assignments', 'asset_tags', 'storage_reservations',
        'asset_upload_parts', 'asset_upload_sessions', 'workspace_storage_quotas',
        'asset_versions', 'assets', 'asset_objects', 'asset_folders',
        'deliverable_deliveries', 'deliverable_quality_checks', 'deliverables',
        'postproduction_status_histories', 'postproduction_review_comments',
        'postproduction_reviewers', 'postproduction_review_rounds',
        'postproduction_versions', 'postproduction_work_items',
        'postproduction_handoffs', 'postproduction_stages', 'postproduction_pipelines',
        'petty_cash_transactions', 'petty_cash_funds', 'financial_approval_histories',
        'expense_reversals', 'expense_line_items', 'expense_requests', 'cost_commitments',
        'budget_line_items', 'budget_versions', 'budget_categories', 'project_budgets',
        'daily_production_reports', 'production_issues', 'continuity_notes', 'takes',
        'shot_executions', 'call_sheet_revisions', 'call_sheets', 'shooting_call_assignments',
        'shooting_strip_shots', 'shooting_strips', 'shooting_days', 'shooting_units',
        'shot_task_links', 'scene_task_links', 'shot_status_histories', 'shots',
        'script_annotations', 'scene_breakdown_elements', 'breakdown_elements',
        'breakdown_categories', 'scene_characters', 'scenes', 'characters',
        'production_locations', 'screenplay_revisions', 'screenplays',
        'schedule_baseline_items', 'schedule_baselines', 'production_calendar_events',
        'working_calendar_exceptions', 'working_calendars', 'project_schedule_settings',
        'task_label_assignments', 'task_labels', 'task_comments', 'task_dependencies',
        'task_checklist_items', 'task_assignees', 'tasks', 'task_statuses', 'task_workflows',
        'project_tag_assignments', 'project_tags', 'project_milestones', 'production_phases',
        'project_status_histories', 'project_members', 'project_settings', 'projects',
        'workspace_member_roles', 'role_permissions', 'roles',
        'crew_positions', 'departments', 'workspace_settings',
    ];
    foreach ($tables as $t) {
        if (DB::getSchemaBuilder()->hasTable($t)) {
            DB::table($t)->where('workspace_id', $wsId)->delete();
        }
    }
    DB::transaction(function () use ($wsId) {
        DB::statement('SET CONSTRAINTS ALL DEFERRED');
        DB::table('workspace_members')->where('workspace_id', $wsId)->delete();
        DB::table('workspaces')->where('id', $wsId)->delete();
    });
    if ($userIds) {
        DB::table('user_profiles')->whereIn('user_id', $userIds)->delete();
        DB::table('users')->whereIn('id', $userIds)->delete();
    }
}
