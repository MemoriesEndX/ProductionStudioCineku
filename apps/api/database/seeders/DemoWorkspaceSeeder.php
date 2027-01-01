<?php

namespace Database\Seeders;

use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DemoWorkspaceSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new \LogicException('Demo disabled');
        }
        DB::transaction(function () {
            $user = User::firstOrCreate(['email' => 'studio@example.invalid'], ['name' => 'Tim Fiksi', 'password' => Str::random(64)]);
            $studio = Workspace::firstOrCreate(['slug' => 'cineku-creative-studio', 'owner_id' => $user->id], ['name' => 'CineKU Creative Studio']);
            foreach (['Senja Terakhir', 'Di Balik Lensa', 'Ruang Sunyi'] as $i => $title) {
                $studio->projects()->firstOrCreate(['slug' => Str::slug($title)], ['project_code' => 'DEMO-'.($i + 1), 'title' => $title, 'created_by' => $user->id]);
            }
            $this->call(DatabaseSeeder::class);
        });
    }
}
