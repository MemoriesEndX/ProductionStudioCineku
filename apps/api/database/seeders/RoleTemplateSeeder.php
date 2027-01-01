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
        'administrator' => 'workspace.update workspace.members.manage workspace.roles.manage projects.create projects.update crew.view crew.manage crew.contacts.view crew.contracts.view audit.view',
        'producer' => 'projects.create projects.update crew.view crew.manage crew.contacts.view crew.rates.view crew.rates.manage crew.contracts.view crew.contracts.manage reports.view schedules.view budgets.view',
        'director' => 'crew.view scripts.view scripts.manage shooting.view',
        'production_manager' => 'crew.view crew.manage crew.contacts.view crew.contracts.view crew.contracts.manage tasks.view tasks.manage schedules.view schedules.manage shooting.view shooting.manage',
        'department_head' => 'crew.view tasks.view tasks.manage',
        'crew_member' => 'tasks.view schedules.view',
        'finance' => 'crew.view crew.rates.view crew.rates.manage crew.contracts.view budgets.view budgets.manage expenses.approve reports.view',
        'editor' => 'postproduction.view postproduction.manage assets.view assets.manage',
        'reviewer' => 'postproduction.view',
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
