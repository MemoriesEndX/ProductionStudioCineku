<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Models\RolePermission;
use App\Models\Workspace;
use Illuminate\Database\Seeder;

class RoleTemplateSeeder extends Seeder
{
    private const GRANTS = [
        'owner' => '*',
        'administrator' => 'workspace.update workspace.members.manage workspace.roles.manage projects.create projects.update crew.view crew.manage crew.contacts.view crew.contracts.view assets.view assets.upload assets.manage assets.download assets.archive storage.quotas.manage processing.view processing.request processing.cancel processing.retry processing.manage processing.diagnostics.view audit.view',
        'producer' => 'projects.create projects.update crew.view crew.manage crew.contacts.view crew.rates.view crew.rates.manage crew.contracts.view crew.contracts.manage reports.view schedules.view budgets.view budgets.approve expenses.view finance.override_budget assets.view assets.upload assets.manage assets.download assets.archive processing.view processing.request processing.cancel processing.retry',
        'director' => 'crew.view scripts.view scripts.manage shooting.view assets.view assets.download processing.view',
        'production_manager' => 'crew.view crew.manage crew.contacts.view crew.contracts.view crew.contracts.manage tasks.view tasks.manage schedules.view schedules.manage shooting.view shooting.manage call_sheets.publish production_reports.finalize shooting.reopen expenses.view expenses.create assets.view assets.upload assets.manage assets.download assets.archive processing.view processing.request processing.cancel processing.retry',
        'department_head' => 'crew.view tasks.view tasks.manage assets.view assets.upload assets.download processing.view',
        'crew_member' => 'tasks.view schedules.view assets.view assets.upload assets.download processing.view',
        'finance' => 'crew.view crew.rates.view crew.rates.manage crew.contracts.view budgets.view budgets.manage expenses.view expenses.create expenses.approve expenses.recognize expenses.reverse commitments.manage petty_cash.manage petty_cash.reconcile reports.view',
        'editor' => 'postproduction.view postproduction.manage postproduction.submit postproduction.review assets.view assets.upload assets.manage assets.download assets.archive processing.view processing.request processing.cancel processing.retry',
        'reviewer' => 'postproduction.view postproduction.review assets.view assets.download processing.view',
        'viewer' => '',
    ];

    public function run(): void
    {
        foreach (self::GRANTS as $code => $grant) {
            Role::firstOrCreate(['workspace_id' => null, 'code' => $code], ['name' => ucwords(str_replace('_', ' ', $code)), 'is_template' => true]);
        }
        foreach (Workspace::query()->lazyById() as $workspace) {
            $this->provision($workspace);
        }
    }

    public function provision(Workspace $workspace): void
    {
        $permissions = Permission::all();
        foreach (self::GRANTS as $code => $grant) {
            $template = Role::whereNull('workspace_id')->where('code', $code)->sole();
            $role = $workspace->roles()->firstOrCreate(compact('code'), ['name' => $template->name]);
            // Never grant rights to a pre-existing custom role with a matching code.
            if (! $role->wasRecentlyCreated) {
                continue;
            }
            foreach ($permissions as $permission) {
                if ($grant === '*' || in_array($permission->code, explode(' ', 'workspace.view projects.view '.$grant), true)) {
                    (new RolePermission)->forceFill(['workspace_id' => $workspace->id, 'role_id' => $role->id, 'permission_id' => $permission->id])->save();
                }
            }
        }
    }
}
