<?php

namespace App\Actions\Sap;

use App\Models\SapImportRow;
use App\Models\Shipment;
use App\Models\Sto;
use App\Models\StoItem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * What the user can choose for a row with more than one possible answer. It
 * suggests quantities, but never a container or DR.
 *
 * @phpstan-type SapCase array{
 *     sto: Sto, items: Collection<int, StoItem>, trips: Collection<int, Shipment>,
 *     quantities: array<int, int|null>, token: string
 * }
 */
class ReadSapCase
{
    /**
     * @return SapCase
     */
    public function handle(SapImportRow $row): array
    {
        $sto = Sto::query()->with('destination', 'drs.items.product', 'drs.items.allocations')->findOrFail($row->sto_id);
        $items = new Collection($sto->drs
            ->when($row->sto_dr_id !== null, fn (Collection $drs) => $drs->where('id', $row->sto_dr_id))
            ->flatMap(fn ($dr) => $dr->items->each(fn (StoItem $item) => $item->setRelation('dr', $dr)))
            ->all());
        $trips = $this->trips($row, $sto, $items);

        return [
            'sto' => $sto,
            'items' => $items,
            'trips' => $trips,
            'quantities' => $this->quantities($row, $items),
            // The same as long as nothing changed since the user opened the page.
            'token' => hash('sha256', json_encode([
                $row->meaning(),
                $sto->version,
                $trips->map(fn (Shipment $trip): array => [$trip->id, $trip->version])->values(),
                $items->map(fn (StoItem $item): array => [
                    $item->id, $item->quantity, $item->allocations->pluck('quantity', 'shipment_id')->sortKeys(),
                ]),
            ], JSON_THROW_ON_ERROR)),
        ];
    }

    /**
     * The containers these items are on, and open ones that have this CV or get
     * it from the same file. A container only holds STOs of one branch.
     *
     * @param  Collection<int, StoItem>  $items
     * @return Collection<int, Shipment>
     */
    private function trips(SapImportRow $row, Sto $sto, Collection $items): Collection
    {
        return Shipment::query()
            ->where('branch_id', $sto->destination?->branch_id)
            ->where(fn (Builder $query) => $query
                ->whereKey(array_filter([$row->shipment_id, $row->other_shipment_id]))
                ->orWhereHas('allocations', fn (Builder $query) => $query->whereIn('sto_item_id', $items->modelKeys()))
                ->orWhere(fn (Builder $query) => $query->where('cv_ref_clean', $row->cv_ref_clean)->whereNull('delivered_date')))
            ->with('period', 'allocations.item.dr.sto')
            ->orderBy('id')
            ->get();
    }

    /**
     * What is on the container now, or else what SAP says. Blank when neither
     * tells how much goes with this CV.
     *
     * @param  Collection<int, StoItem>  $items
     * @return array<int, int|null>
     */
    private function quantities(SapImportRow $row, Collection $items): array
    {
        $sapRows = $row->sameCase()->get();
        $isOnlyCv = SapImportRow::query()
            ->where($row->only(['sap_import_id', 'sto_number']))
            ->when($row->sto_dr_id !== null, fn (Builder $query) => $query->where('dr_number', $row->dr_number))
            ->whereNotNull('cv_ref_clean')
            ->distinct()
            ->count('cv_ref_clean') === 1;
        $quantities = [];

        foreach ($items as $item) {
            $code = mb_strtoupper((string) $item->product?->item_code);
            $isOnlyItem = $items->filter(fn (StoItem $other): bool => mb_strtoupper((string) $other->product?->item_code) === $code)->count() === 1;
            $fromSap = $isOnlyItem ? $sapRows->filter(fn (SapImportRow $sapRow): bool => mb_strtoupper((string) $sapRow->item_code) === $code) : $sapRows->take(0);
            $loaded = $item->allocations->firstWhere('shipment_id', $row->shipment_id)?->quantity;

            $quantities[$item->id] = match (true) {
                $isOnlyCv && $row->shipment_id !== null => $loaded ?? 0,
                $fromSap->isNotEmpty() => $this->sum($fromSap),
                $isOnlyCv && $item->allocations->isEmpty() => $item->quantity,
                default => null,
            };
        }

        return $quantities;
    }

    /**
     * @param  Collection<int, SapImportRow>  $rows
     */
    private function sum(Collection $rows): ?int
    {
        $numbers = $rows->map(fn (SapImportRow $row): string => str_replace([',', ' '], '', (string) $row->quantity));
        $areWhole = $numbers->every(fn (string $number): bool => preg_match('/^\d{1,8}(\.0+)?$/', $number) === 1);

        return $areWhole ? (int) $numbers->sum(fn (string $number): int => (int) $number) : null;
    }
}
