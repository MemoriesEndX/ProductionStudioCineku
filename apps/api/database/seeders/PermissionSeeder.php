<?php

namespace Database\Seeders;

use App\Models\Permission;
use Illuminate\Database\Seeder;

class PermissionSeeder extends Seeder
{
    public function run(): void
    {
        foreach (explode(' ', 'workspace.view workspace.update workspace.members.manage workspace.roles.manage projects.view projects.create projects.update projects.delete crew.view crew.manage crew.contacts.view crew.rates.view crew.rates.manage crew.contracts.view crew.contracts.manage tasks.view tasks.manage schedules.view schedules.manage scripts.view scripts.manage shooting.view shooting.manage budgets.view budgets.manage expenses.approve postproduction.view postproduction.manage assets.view assets.manage reports.view audit.view') as $code) {
            Permission::firstOrCreate(compact('code'), ['name' => str_replace('.', ' ', $code)]);
        }
    }
}
