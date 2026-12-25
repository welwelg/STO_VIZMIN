<?php

namespace App\Actions\OldData;

use App\Actions\History\LogActivity;
use App\Actions\Shipments\LoadShipment;
use App\Actions\Shipments\RecordShipmentEvent;
use App\Actions\Shipments\UpdateShipment;
use App\Actions\Stos\SaveSto;
use App\Models\Product;
use App\Models\Sto;
use App\Models\User;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Saves the STOs and containers of one group, with the same actions as the
 * screens. All of it is saved, or nothing.
 *
 * @phpstan-import-type OldRow from ReadOldFile
 * @phpstan-import-type PlannedGroup from PlanOldData
 * @phpstan-import-type PlannedSto from PlanOldData
 * @phpstan-import-type PlannedTrip from PlanOldData
 */
class ImportOldGroup
{
    public function __construct(
        private SaveSto $saveSto,
        private LoadShipment $loadShipment,
        private UpdateShipment $updateShipment,
        private RecordShipmentEvent $recordEvent,
    ) {}

    /**
     * @param  PlannedGroup  $group
     * @param  array<int, OldRow>  $rows
     *
     * @throws ValidationException
     */
    public function handle(array $group, array $rows, User $user): void
    {
        Context::scope(fn () => DB::transaction(function () use ($group, $rows, $user): void {
            $numbers = array_map(fn (array $sto): string => $sto['attributes']['sto_number'], $group['stos']);

            // Someone may have added one since the files were checked.
            if (Sto::query()->whereIn('sto_number', $numbers)->exists()) {
                throw ValidationException::withMessages(['sto_number' => __('This STO # is already in the system.')]);
            }

            $itemIds = $this->addStos($group['stos']);

            foreach ($group['trips'] as $trip) {
                $this->addTrip($trip, $itemIds, $rows, $user);
            }
        }), [LogActivity::SOURCE => LogActivity::OLD_DATA]);
    }

    /**
     * @param  list<PlannedSto>  $stos
     * @return array<int, int> The id of each new item by its row.
     */
    private function addStos(array $stos): array
    {
        $productIds = $this->productIds($stos);
        $itemIds = [];

        foreach ($stos as $planned) {
            $sto = $this->saveSto->handle(new Sto, $planned['attributes'], array_map(fn (array $dr): array => [
                'dr_number' => $dr['dr_number'],
                'items' => array_map(fn (array $item): array => [
                    'product_id' => $productIds[Str::upper($item['item'])],
                    'quantity' => $item['quantity'],
                    'weeks_cover' => $item['weeks_cover'],
                    'str_ref' => $item['str_ref'],
                ], $dr['items']),
            ], $planned['drs']));

            // Both are in the order they were saved.
            foreach ($sto->drs()->with('items')->get() as $drIndex => $dr) {
                foreach ($dr->items as $itemIndex => $item) {
                    $itemIds[$planned['drs'][$drIndex]['items'][$itemIndex]['row']] = $item->id;
                }
            }
        }

        return $itemIds;
    }

    /**
     * Adds the products that are not in the system yet.
     *
     * @param  list<PlannedSto>  $stos
     * @return array<string, int> By upper case item code.
     */
    private function productIds(array $stos): array
    {
        $descriptions = [];

        foreach ($stos as $sto) {
            foreach ($sto['drs'] as $dr) {
                foreach ($dr['items'] as $item) {
                    $descriptions[$item['item']] ??= $item['description'];
                }
            }
        }

        $ids = [];

        foreach (Product::query()->whereIn('item_code', array_map(strval(...), array_keys($descriptions)))->pluck('id', 'item_code') as $code => $id) {
            $ids[Str::upper((string) $code)] = $id;
        }

        foreach ($descriptions as $code => $description) {
            $ids[Str::upper((string) $code)] ??= Product::create(['item_code' => (string) $code, 'description' => $description])->id;
        }

        return $ids;
    }

    /**
     * @param  PlannedTrip  $trip
     * @param  array<int, int>  $itemIds
     * @param  array<int, OldRow>  $rows
     */
    private function addTrip(array $trip, array $itemIds, array $rows, User $user): void
    {
        $shipment = $this->loadShipment->create(['month' => $trip['month']], array_map(fn (int $row): array => [
            'item_id' => $itemIds[$row],
            'quantity' => (int) $rows[$row]['values']['quantity'],
        ], $trip['rows']), $user);

        $this->updateShipment->handle($shipment, 1, $trip['attributes'], null, $user);
        $this->recordEvent->handle($shipment, $user, __('Imported from the old Excel file :file, sheet :sheet, row :line', [
            'file' => $rows[$trip['rows'][0]]['file'],
            'sheet' => $rows[$trip['rows'][0]]['sheet'],
            'line' => $rows[$trip['rows'][0]]['line'],
        ]));
    }
}
