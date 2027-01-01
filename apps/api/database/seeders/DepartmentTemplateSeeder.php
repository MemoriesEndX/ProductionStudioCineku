<?php

namespace Database\Seeders;

use App\Models\Workspace;
use Illuminate\Database\Seeder;

class DepartmentTemplateSeeder extends Seeder
{
    public function run(): void
    {
        foreach (Workspace::query()->lazyById() as $workspace) {
            foreach (array_keys(CrewPositionTemplateSeeder::POSITIONS) as $name) {
                $workspace->departments()->firstOrCreate(compact('name'));
            }
        }
    }
}
