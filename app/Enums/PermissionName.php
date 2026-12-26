<?php

namespace App\Enums;

/**
 * Every permission in the system. Each one protects a feature, so the list is
 * fixed here and synced to the database by RolesAndPermissionsSeeder.
 */
enum PermissionName: string
{
    case ViewShipments = 'shipments.view';
    case ManageShipments = 'shipments.manage';
    case ManageDispatch = 'dispatch.manage';
    case ManageDelivered = 'delivered.manage';
    case ViewAllBranches = 'branches.view_all';
    case ViewRemarks = 'remarks.view';
    case ManageStos = 'stos.manage';
    case EditCriticalRdd = 'critical_rdd.edit';
    case ImportSap = 'sap.import';
    case UpdateArrivals = 'arrivals.update';
    case CorrectArrivals = 'arrivals.correct';
    case ViewReports = 'reports.view';
    case ExportReports = 'reports.export';
    case ManageUsers = 'users.manage';
    case ManageRoles = 'roles.manage';
    case ManageMasterData = 'master_data.manage';
    case ViewActivity = 'activity.view';

    public function label(): string
    {
        return match ($this) {
            self::ViewShipments => 'View shipments',
            self::ManageShipments => 'Manage trips and vessel dates',
            self::ManageDispatch => 'Manage the dispatch plan',
            self::ManageDelivered => 'Change delivered trips',
            self::ViewAllBranches => 'See all branches',
            self::ViewRemarks => 'See remarks',
            self::ManageStos => 'Manage STOs, DRs and items',
            self::EditCriticalRdd => 'Edit CRITICAL-RDD',
            self::ImportSap => 'Upload SAP files',
            self::UpdateArrivals => 'Enter branch arrival dates',
            self::CorrectArrivals => 'Correct saved branch dates',
            self::ViewReports => 'View reports',
            self::ExportReports => 'Export reports',
            self::ManageUsers => 'Manage users',
            self::ManageRoles => 'Manage and assign roles',
            self::ManageMasterData => 'Manage master data',
            self::ViewActivity => 'View change history',
        };
    }

    public function group(): string
    {
        return match ($this) {
            self::ViewShipments, self::ManageShipments, self::ManageDispatch, self::ManageDelivered, self::ViewAllBranches, self::ViewRemarks => 'Shipments',
            self::ManageStos, self::EditCriticalRdd, self::ImportSap => 'STOs and SAP',
            self::UpdateArrivals, self::CorrectArrivals => 'Branch arrivals',
            self::ViewReports, self::ExportReports => 'Reports',
            self::ManageUsers, self::ManageRoles, self::ManageMasterData, self::ViewActivity => 'Administration',
        };
    }

    /**
     * The permissions as the Roles page shows them.
     *
     * @return list<array{label: string, permissions: list<array{name: string, label: string}>}>
     */
    public static function grouped(): array
    {
        $groups = [];

        foreach (self::cases() as $permission) {
            $groups[$permission->group()][] = [
                'name' => $permission->value,
                'label' => $permission->label(),
            ];
        }

        return array_map(
            fn (string $label, array $permissions): array => ['label' => $label, 'permissions' => $permissions],
            array_keys($groups),
            $groups,
        );
    }
}
