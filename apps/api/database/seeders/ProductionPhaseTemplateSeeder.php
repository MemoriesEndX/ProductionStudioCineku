<?php

namespace Database\Seeders;

use App\Enums\PhaseCode;
use App\Models\Project;
use Illuminate\Database\Seeder;

class ProductionPhaseTemplateSeeder extends Seeder
{
    public function run(): void
    {
        foreach (Project::query()->lazyById() as $project) {
            foreach (PhaseCode::cases() as $order => $phase) {
                $project->phases()->firstOrCreate(['code' => $phase->value], ['workspace_id' => $project->workspace_id, 'sort_order' => $order]);
            }
        }
    }
}
