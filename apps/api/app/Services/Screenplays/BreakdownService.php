<?php

namespace App\Services\Screenplays;

use App\Models\BreakdownCategory;
use App\Models\Project;
use App\Models\Workspace;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;

class BreakdownService
{
    public const DEFAULT_CATEGORIES = [
        ['code' => 'cast', 'name' => 'Cast', 'color' => 'rose'],
        ['code' => 'extras', 'name' => 'Background Performers', 'color' => 'pink'],
        ['code' => 'props', 'name' => 'Props', 'color' => 'amber'],
        ['code' => 'wardrobe', 'name' => 'Wardrobe', 'color' => 'violet'],
        ['code' => 'makeup', 'name' => 'Makeup & Hair', 'color' => 'fuchsia'],
        ['code' => 'vehicles', 'name' => 'Vehicles', 'color' => 'orange'],
        ['code' => 'stunts', 'name' => 'Stunts', 'color' => 'red'],
        ['code' => 'sfx', 'name' => 'Special Effects', 'color' => 'cyan'],
        ['code' => 'vfx', 'name' => 'Visual Effects', 'color' => 'indigo'],
        ['code' => 'sound', 'name' => 'Sound & Music', 'color' => 'teal'],
        ['code' => 'set_dressing', 'name' => 'Set Dressing & Art', 'color' => 'emerald'],
        ['code' => 'camera', 'name' => 'Camera & Lighting', 'color' => 'sky'],
        ['code' => 'locations', 'name' => 'Locations', 'color' => 'lime'],
        ['code' => 'other', 'name' => 'Other', 'color' => 'slate'],
    ];

    public function ensureDefaultCategories(Workspace $workspace, Project $project): void
    {
        $existingCodes = BreakdownCategory::forWorkspace($workspace->id)
            ->where('project_id', $project->id)
            ->pluck('code')
            ->all();

        $order = 10;
        foreach (self::DEFAULT_CATEGORIES as $def) {
            if (in_array($def['code'], $existingCodes, true)) {
                $order += 10;

                continue;
            }
            try {
                $cat = new BreakdownCategory;
                $cat->forceFill([
                    'id' => Str::uuid7()->toString(),
                    'workspace_id' => $workspace->id,
                    'project_id' => $project->id,
                    'code' => $def['code'],
                    'name' => $def['name'],
                    'color' => $def['color'],
                    'sort_order' => $order,
                ])->save();
            } catch (UniqueConstraintViolationException) {
                // Concurrent provisioning safe
            }
            $order += 10;
        }
    }
}
