<?php

namespace Database\Seeders;

use App\Enums\PermissionName;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

class RolesAndPermissionsSeeder extends Seeder
{
    /**
     * The roles a new system starts with. After that they belong to the admin.
     *
     * @var array<string, list<PermissionName>>
     */
    private const STARTING_ROLES = [
        'Planner' => [
            PermissionName::ViewShipments,
            PermissionName::ManageStos,
            PermissionName::EditCriticalRdd,
            PermissionName::ViewReports,
            PermissionName::ExportReports,
            PermissionName::ViewAllBranches,
        ],
        'Monitoring' => [
            PermissionName::ViewShipments,
            PermissionName::ManageStos,
            PermissionName::EditCriticalRdd,
            PermissionName::ManageShipments,
            PermissionName::ManageDispatch,
            PermissionName::ImportSap,
            PermissionName::ViewReports,
            PermissionName::ExportReports,
            PermissionName::ViewAllBranches,
            PermissionName::ViewRemarks,
        ],
        'Branch' => [
            PermissionName::ViewShipments,
            PermissionName::UpdateArrivals,
            PermissionName::CorrectArrivals,
            PermissionName::ViewReports,
            PermissionName::ExportReports,
            PermissionName::ViewRemarks,
        ],
        'Viewer' => [
            PermissionName::ViewShipments,
            PermissionName::ViewReports,
            PermissionName::ExportReports,
            PermissionName::ViewAllBranches,
            PermissionName::ViewRemarks,
        ],
    ];

    /**
     * Safe to re-run: it adds new permissions and gives them to the admin role,
     * but leaves every other role as the admin set it on screen.
     */
    public function run(PermissionRegistrar $registrar): void
    {
        // All or nothing: a half-finished first run would look like a later one
        // and never get its starting roles.
        DB::transaction(fn () => $this->sync($registrar));

        $registrar->forgetCachedPermissions();
    }

    private function sync(PermissionRegistrar $registrar): void
    {
        $names = array_column(PermissionName::cases(), 'value');
        $isFirstRun = Permission::query()->whereIn('name', $names)->doesntExist();

        // Permissions that no longer exist in the code protect nothing.
        Permission::query()->whereNotIn('name', $names)->delete();

        foreach ($names as $name) {
            Permission::query()->firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        // DatabaseSeeder mutes the model events that normally clear this cache.
        $registrar->forgetCachedPermissions();

        Role::findOrCreate(User::ADMIN_ROLE, 'web')->syncPermissions($names);

        if ($isFirstRun) {
            foreach (self::STARTING_ROLES as $role => $permissions) {
                Role::findOrCreate($role, 'web')->syncPermissions($permissions);
            }
        }
    }
}
