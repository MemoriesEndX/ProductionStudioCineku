<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(fn () => $this->call([PermissionSeeder::class, RoleTemplateSeeder::class, DepartmentTemplateSeeder::class, CrewPositionTemplateSeeder::class, ProductionPhaseTemplateSeeder::class]));
    }
}
