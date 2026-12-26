<?php

namespace App\Models;

use App\Enums\PermissionName;
use App\Enums\PlantGroup;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use LogicException;
use Spatie\Activitylog\Models\Activity as BaseActivity;

/**
 * One entry in the change history. It keeps names as they were at the time, so
 * it still reads correctly after a user or record is renamed or deleted.
 *
 * @property string|null $causer_name
 * @property string|null $causer_branch
 * @property string|null $subject_label
 */
class Activity extends BaseActivity
{
    /**
     * Field names that do not read well when made from the column name.
     */
    private const array FIELD_LABELS = [
        'ata_port' => 'ATA port',
        'atd' => 'ATD',
        'booking_no' => 'Booking no.',
        'branch.name' => 'Branch',
        'closed_at' => 'Closed',
        'critical_rdd' => 'CRITICAL-RDD',
        'cv_approved_at' => 'Same CV approved',
        'cv_ref' => 'CV Ref.',
        'destination.name' => 'Destination',
        'dr.dr_number' => 'DR #',
        'dr_number' => 'DR #',
        'eta_port' => 'ETA port',
        'etd' => 'ETD',
        'first_leg_sd_ref' => 'SD Ref. (1st leg)',
        'is_active' => 'Active',
        'latest_eta_port' => 'Latest ETA port',
        'latest_etd' => 'Latest ETD',
        'overallStatus.name' => 'Overall status',
        'period.month' => 'Month',
        'pierStatus.name' => 'Status at pier',
        'plant_group' => 'Dashboard group',
        'plate_number' => 'Plate #',
        'product.item_code' => 'Item code',
        'sd_ref' => 'SD Ref. (2nd leg)',
        'shipmentMode.name' => 'Shipment mode',
        'shippingLine.name' => 'Shipping line',
        'sort_order' => 'Position',
        'sourcePlant.name' => 'Source plant',
        'sto_date' => 'STO date',
        'sto_number' => 'STO #',
        'str_ref' => 'STR Ref.',
        'trucker.name' => 'Trucker',
        'two_factor_confirmed_at' => 'Two-factor login',
        'warehouseStatus.name' => 'Status at warehouse',
    ];

    /**
     * Dates whose column name does not end in _date.
     */
    private const array DATE_FIELDS = [
        'ata_port', 'atd', 'date_dispatched', 'dispatch_schedule', 'eta_port', 'etd', 'latest_eta_port', 'latest_etd',
    ];

    /**
     * Kinds of record that do not read well when made from the class name.
     */
    private const array TYPE_LABELS = [
        'MonitoringPeriod' => 'Month',
        'SapImport' => 'SAP upload',
        'Shipment' => 'Container',
        'ShipmentAllocation' => 'Loaded item',
        'Sto' => 'STO',
        'StoDr' => 'DR',
        'StoItem' => 'STO item',
    ];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('The change history cannot be edited.'));
        static::deleting(fn () => throw new LogicException('The change history cannot be deleted.'));
    }

    /**
     * A short name for a kind of record, such as "user" for the User model.
     */
    public static function typeKey(string $subjectType): string
    {
        return Str::kebab(class_basename($subjectType));
    }

    public static function typeLabel(string $subjectType): string
    {
        $name = class_basename($subjectType);

        return self::TYPE_LABELS[$name] ?? Str::ucfirst(Str::lower(Str::headline($name)));
    }

    /**
     * The changed fields with their old and new value, ready to show. A secret
     * field, such as a password, has no old value at all.
     *
     * @param  list<string>  $hidden  Fields to leave out.
     * @return list<array{field: string, old?: string|null, new: string|null}>
     */
    public function fieldChanges(array $hidden = []): array
    {
        $old = $this->attribute_changes['old'] ?? [];
        $new = $this->attribute_changes['attributes'] ?? [];
        $changes = [];

        foreach (array_diff(array_keys([...$old, ...$new]), $hidden) as $field) {
            $change = [
                'field' => self::FIELD_LABELS[$field] ?? Str::headline($field),
                'old' => $this->displayValue($field, $old[$field] ?? null),
                'new' => $this->displayValue($field, $new[$field] ?? null),
            ];

            // A new or deleted record lists all its fields, also the empty ones.
            if ($change['old'] === $change['new']) {
                continue;
            }

            if ($this->event === 'updated' && ! array_key_exists($field, $old)) {
                unset($change['old']);
            }

            $changes[] = $change;
        }

        return $changes;
    }

    private function displayValue(string $field, mixed $value): ?string
    {
        return match (true) {
            $value === null, $value === '', $value === [] => null,
            is_bool($value) => $value ? 'Yes' : 'No',
            $field === 'permissions' && is_array($value) => implode(', ', array_map(
                fn (string $name): string => PermissionName::tryFrom($name)?->label() ?? $name,
                $value,
            )),
            $field === 'plant_group' && is_string($value) => PlantGroup::tryFrom($value)?->label() ?? $value,
            is_array($value) => implode(', ', $value),
            Str::endsWith($field, '_date'), in_array($field, self::DATE_FIELDS, true) => Carbon::parse($value)->setTimezone(config('app.timezone'))->format('M j, Y'),
            Str::endsWith($field, '_at') => Carbon::parse($value)->setTimezone(config('app.timezone'))->format('M j, Y g:i A'),
            default => (string) $value,
        };
    }
}
