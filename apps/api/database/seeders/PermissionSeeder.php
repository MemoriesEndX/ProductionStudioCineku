<?php

namespace Database\Seeders;

use App\Models\Permission;
use Illuminate\Database\Seeder;

class PermissionSeeder extends Seeder
{
    public function run(): void
    {
        foreach (explode(' ', 'workspace.view workspace.update workspace.members.manage workspace.roles.manage projects.view projects.create projects.update projects.delete crew.view crew.manage crew.contacts.view crew.rates.view crew.rates.manage crew.contracts.view crew.contracts.manage tasks.view tasks.manage schedules.view schedules.manage scripts.view scripts.manage shooting.view shooting.manage call_sheets.publish production_reports.finalize shooting.reopen budgets.view budgets.manage budgets.approve expenses.view expenses.create expenses.approve expenses.recognize expenses.reverse commitments.manage petty_cash.manage petty_cash.reconcile finance.override_budget postproduction.view postproduction.manage postproduction.submit postproduction.review postproduction.approve deliverables.manage deliverables.qc deliverables.deliver assets.view assets.upload assets.manage assets.download assets.archive assets.purge storage.quotas.manage processing.view processing.request processing.cancel processing.retry processing.manage processing.diagnostics.view reports.view audit.view') as $code) {
            Permission::firstOrCreate(compact('code'), ['name' => str_replace('.', ' ', $code)]);
        }
    }
}
