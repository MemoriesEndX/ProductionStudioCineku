<?php

namespace Database\Seeders;

use App\Models\Department;
use Illuminate\Database\Seeder;

class CrewPositionTemplateSeeder extends Seeder
{
    public const POSITIONS = [
        'Production' => ['Executive Producer', 'Producer', 'Line Producer'],
        'Directing' => ['Director', 'Assistant Director'],
        'Camera' => ['Director of Photography', 'Camera Operator'],
        'Lighting' => ['Gaffer'], 'Sound' => ['Sound Recordist'], 'Art' => ['Production Designer'],
        'Costume' => ['Costume Designer'], 'Makeup' => ['Makeup Artist'], 'Editing' => ['Film Editor', 'Colorist'],
        'Visual Effects' => ['VFX Artist'], 'Music' => ['Composer'], 'Finance' => ['Accountant'],
    ];

    public function run(): void
    {
        foreach (Department::whereIn('name', array_keys(self::POSITIONS))->lazyById() as $department) {
            foreach (self::POSITIONS[$department->name] as $name) {
                $department->positions()->firstOrCreate(compact('name'), ['workspace_id' => $department->workspace_id]);
            }
        }
    }
}
