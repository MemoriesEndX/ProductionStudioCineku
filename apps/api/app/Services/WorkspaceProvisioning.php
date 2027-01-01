<?php

namespace App\Services;

use App\Models\CrewPosition;
use App\Models\User;
use App\Models\Workspace;
use Database\Seeders\CrewPositionTemplateSeeder;
use Database\Seeders\RoleTemplateSeeder;
use Illuminate\Support\Facades\DB;

class WorkspaceProvisioning
{
    public function create(User $owner, array $data): Workspace
    {
        return DB::transaction(function () use ($owner, $data) {
            $w = $owner->ownedWorkspaces()->create($data);
            $w->settings()->create(array_intersect_key($data, ['week_start' => true, 'allow_invitations' => true]));
            app(RoleTemplateSeeder::class)->provision($w);
            $role = $w->roles()->where('code', 'owner')->sole();
            if (! $role->permissions()->where('code', 'workspace.roles.manage')->exists()) {
                throw new \LogicException('Reference data missing');
            }
            app(MembershipService::class)->replace($w->members()->sole(), [$role]);
            foreach (CrewPositionTemplateSeeder::POSITIONS as $name => $positions) {
                $department = $w->departments()->create(compact('name'));
                foreach ($positions as $position) {
                    $department->positions()->save((new CrewPosition(['name' => $position]))->forceFill(['workspace_id' => $w->id]));
                }
            }
            SecurityAudit::record($w, 'workspace.created', $w->id);

            return $w->refresh();
        });
    }
}
