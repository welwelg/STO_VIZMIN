<?php

namespace App\Enums;

use App\Models\Branch;
use App\Models\Destination;
use App\Models\MasterRecord;
use App\Models\OverallStatus;
use App\Models\PierStatus;
use App\Models\Product;
use App\Models\ShipmentMode;
use App\Models\ShippingLine;
use App\Models\SourcePlant;
use App\Models\Trucker;
use App\Models\WarehouseStatus;
use Illuminate\Support\Str;

/**
 * The lists on the Master data page. They share one controller, form and page;
 * only their fields differ.
 *
 * @phpstan-type MasterDataField array{name: string, label: string, max?: int, optional?: bool, repeats?: bool, choices?: 'branches'|'plant_groups'}
 */
enum MasterDataList: string
{
    case SourcePlants = 'source-plants';
    case Destinations = 'destinations';
    case Branches = 'branches';
    case Products = 'products';
    case ShippingLines = 'shipping-lines';
    case Truckers = 'truckers';
    case ShipmentModes = 'shipment-modes';
    case WarehouseStatuses = 'warehouse-statuses';
    case PierStatuses = 'pier-statuses';
    case OverallStatuses = 'overall-statuses';

    public function title(): string
    {
        return Str::ucfirst(str_replace('-', ' ', $this->value));
    }

    /**
     * One record of the list in lower case, such as "shipping line".
     */
    public function singular(): string
    {
        return Str::singular(str_replace('-', ' ', $this->value));
    }

    public function description(): string
    {
        return match ($this) {
            self::SourcePlants => 'Where shipments come from. The group decides where a plant is counted on the dashboard.',
            self::Destinations => 'Where shipments go. The branch decides who enters the arrival dates.',
            self::Branches => 'The branches that receive shipments and enter arrival dates.',
            self::Products => 'The items that can be put on an STO.',
            self::ShippingLines => 'The lines that carry the containers.',
            self::Truckers => 'The companies that bring containers to the port.',
            self::ShipmentModes => 'How far a shipment is carried, such as Door to Door.',
            self::WarehouseStatuses => 'The steps of a trip at the warehouse, in order.',
            self::PierStatuses => 'The steps of a container from port to delivery, in order.',
            self::OverallStatuses => 'The steps of a shipment from request to completion, in order.',
        };
    }

    /**
     * @return class-string<MasterRecord>
     */
    public function model(): string
    {
        return match ($this) {
            self::SourcePlants => SourcePlant::class,
            self::Destinations => Destination::class,
            self::Branches => Branch::class,
            self::Products => Product::class,
            self::ShippingLines => ShippingLine::class,
            self::Truckers => Trucker::class,
            self::ShipmentModes => ShipmentMode::class,
            self::WarehouseStatuses => WarehouseStatus::class,
            self::PierStatuses => PierStatus::class,
            self::OverallStatuses => OverallStatus::class,
        };
    }

    /**
     * What the admin fills in. The first field names the record. Text must be
     * unique in the list, unless the field repeats.
     *
     * @return non-empty-list<MasterDataField>
     */
    public function fields(): array
    {
        $name = ['name' => 'name', 'label' => 'Name', 'max' => 100];

        return match ($this) {
            self::SourcePlants => [
                $name,
                ['name' => 'code', 'label' => 'Plant code', 'max' => 20, 'optional' => true],
                ['name' => 'plant_group', 'label' => 'Dashboard group', 'choices' => 'plant_groups'],
            ],
            self::Destinations => [
                $name,
                ['name' => 'code', 'label' => 'Plant code', 'max' => 20, 'optional' => true],
                ['name' => 'branch_id', 'label' => 'Branch', 'choices' => 'branches'],
            ],
            self::Products => [
                ['name' => 'item_code', 'label' => 'Item code', 'max' => 50],
                ['name' => 'description', 'label' => 'Description', 'max' => 255, 'repeats' => true],
            ],
            default => [$name],
        };
    }

    /**
     * Statuses follow the order the admin gives them. Other lists are sorted.
     */
    public function isOrdered(): bool
    {
        return in_array($this, [self::WarehouseStatuses, self::PierStatuses, self::OverallStatuses], true);
    }
}
