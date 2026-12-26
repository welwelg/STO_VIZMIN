<?php

namespace App\Actions\Replens;

use App\Actions\Shipments\LoadShipment;
use App\Actions\Shipments\UpdateShipment;
use App\Actions\Stos\SaveSto;
use App\Enums\PermissionName;
use App\Models\Product;
use App\Models\ReplenImport;
use App\Models\Shipment;
use App\Models\Sto;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Saves what the preview showed: products, STOs with their DRs and items, and
 * one container without a CV Ref. for each "# of CV". The day of the upload is
 * the transmittal date of the STOs and the booking date of the containers.
 *
 * @phpstan-import-type Plan from PlanReplen
 * @phpstan-import-type PlannedSto from PlanReplen
 * @phpstan-import-type PlannedContainer from PlanReplen
 */
class ImportReplen
{
    public function __construct(
        private PlanReplen $planReplen,
        private SaveSto $saveSto,
        private LoadShipment $loadShipment,
        private UpdateShipment $updateShipment,
    ) {}

    /**
     * @throws ValidationException
     */
    public function handle(ReplenImport $replen, string $month, User $user): ReplenImport
    {
        return DB::transaction(function () use ($replen, $month, $user): ReplenImport {
            $replen = ReplenImport::query()->lockForUpdate()->findOrFail($replen->id);

            if ($replen->imported_at !== null) {
                $this->stop(__('This file was already imported.'));
            }

            // Planned again, because the system may have changed since the preview.
            $plan = $replen->readFile($this->planReplen->handle(...));

            if ($plan['errors'] !== []) {
                $this->stop($plan['errors'][0]['message']);
            }

            if ($plan['stos'] === []) {
                $this->stop(__('All STOs in this file are already in the system.'));
            }

            $this->addProducts($plan['newProducts']);
            $itemIds = $this->addStos($plan['stos'], $replen, $user);

            $this->updateShipment->announce(collect($plan['containers'])->map(
                fn (array $container): Shipment => $this->addContainer($container, $itemIds, $month, $replen, $user),
            ));

            $replen->forceFill([
                'imported_at' => now(),
                'stos_added' => count($plan['stos']),
                'containers_added' => count($plan['containers']),
            ])->save();

            return $replen;
        });
    }

    private function stop(string $message): never
    {
        throw ValidationException::withMessages(['file' => $message]);
    }

    /**
     * @param  array<string, string>  $products
     */
    private function addProducts(array $products): void
    {
        foreach ($products as $code => $description) {
            Product::create(['item_code' => (string) $code, 'description' => $description]);
        }
    }

    /**
     * @param  list<PlannedSto>  $stos
     * @return array<int|string, int> The id of each new item by its line in the file.
     */
    private function addStos(array $stos, ReplenImport $replen, User $user): array
    {
        $codes = [];

        foreach ($stos as $sto) {
            foreach ($sto['drs'] as $dr) {
                array_push($codes, ...array_column($dr['rows'], 'item'));
            }
        }

        $productIds = Product::query()
            ->whereIn('item_code', array_values(array_unique($codes)))
            ->pluck('id', 'item_code')
            ->mapWithKeys(fn (int $id, string|int $code): array => [Str::upper((string) $code) => $id]);
        $itemIds = [];

        foreach ($stos as $planned) {
            $sto = $this->saveSto->handle(new Sto, [
                'sto_number' => $planned['number'],
                'source_plant_id' => $planned['sourcePlantId'],
                'destination_id' => $planned['destinationId'],
                'sto_date' => $planned['date'],
                'transmittal_date' => $replen->created_at?->toDateString(),
                'plan_to_dispatch_transmittal' => $planned['plannedDispatch'],
                ...($user->can(PermissionName::EditCriticalRdd) ? ['critical_rdd' => $planned['criticalRdd']] : []),
            ], array_map(fn (array $dr): array => [
                'dr_number' => $dr['number'],
                'items' => array_map(fn (array $row): array => [
                    'product_id' => $productIds[Str::upper($row['item'])],
                    'quantity' => (int) $row['quantity'],
                    'weeks_cover' => $row['weeks'],
                    'str_ref' => $row['str'] === '' ? null : $row['str'],
                ], $dr['rows']),
            ], $planned['drs']));

            // Both are in the order they were saved.
            foreach ($sto->drs()->with(['items' => fn ($query) => $query->orderBy('line_number')])->orderBy('id')->get() as $drIndex => $dr) {
                foreach ($dr->items as $itemIndex => $item) {
                    $itemIds[$planned['drs'][$drIndex]['rows'][$itemIndex]['line']] = $item->id;
                }
            }
        }

        return $itemIds;
    }

    /**
     * @param  PlannedContainer  $container
     * @param  array<int|string, int>  $itemIds
     */
    private function addContainer(array $container, array $itemIds, string $month, ReplenImport $replen, User $user): Shipment
    {
        $requested = $container['requestedLine'];

        return $this->loadShipment->create([
            'month' => $month,
            'shipping_line_id' => $container['shippingLineId'],
            'booking_date' => $replen->created_at?->toDateString(),
            'dispatch_schedule' => $container['schedule'],
            'remarks' => $container['remarks'],
            'notes' => $requested === null ? null : __('Requested shipping line: :line', ['line' => $requested]),
            ...$container['details'],
        ], array_map(fn (array $row): array => [
            'item_id' => $itemIds[$row['line']],
            'quantity' => (int) $row['quantity'],
        ], $container['rows']), $user);
    }
}
