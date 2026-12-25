<?php

namespace App\Actions\OldData;

use App\Actions\Shipments\CheckMovements;
use App\Enums\OldDataResult;
use App\Enums\PierStatusCode;
use App\Enums\TableColumn;
use App\Enums\WarehouseStatusCode;
use App\Http\Requests\SaveStoRequest;
use App\Http\Requests\UpdateShipmentRequest;
use App\Models\Destination;
use App\Models\MasterRecord;
use App\Models\PierStatus;
use App\Models\Product;
use App\Models\Shipment;
use App\Models\ShippingLine;
use App\Models\SourcePlant;
use App\Models\Sto;
use App\Models\StoDr;
use App\Models\Trucker;
use App\Models\WarehouseStatus;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Works out what the old Excel files add, with the same rules as the screens.
 * It saves nothing. STOs and containers that belong together form a group,
 * which is added completely or not at all. So an STO that is in the system was
 * added with everything, and running the import again is safe.
 *
 * @phpstan-import-type OldRow from ReadOldFile
 * @phpstan-import-type OldNote from ReadOldFile
 * @phpstan-import-type OldSheet from ReadOldFile
 * @phpstan-import-type OldTrip from GroupOldRows
 *
 * @phpstan-type PlannedItem array{row: int, item: string, description: string, quantity: int, weeks_cover: string|null, str_ref: string|null}
 * @phpstan-type PlannedSto array{attributes: array<string, mixed>, drs: list<array{dr_number: string|null, items: list<PlannedItem>}>}
 * @phpstan-type PlannedTrip array{month: string, attributes: array<string, mixed>, rows: list<int>}
 * @phpstan-type PlannedGroup array{rows: list<int>, stos: list<PlannedSto>, trips: list<PlannedTrip>}
 * @phpstan-type TripTotal array{month: string, plant: string, destination: string, quantity: int, row: int}
 * @phpstan-type OldDataPlan array{
 *     stops: list<array{file: string, message: string}>, warnings: list<array{file: string, message: string}>,
 *     sheets: list<array{file: string, sheet: string, month: string, rows: int, trips: int|null, containers: int}>,
 *     rows: array<int, OldRow>, results: array<int, OldDataResult>, trips: list<TripTotal>, notes: list<OldNote>, groups: list<PlannedGroup>
 * }
 */
class PlanOldData
{
    private const array DATES = [
        TableColumn::Booking->value => 'booking_date', TableColumn::Schedule->value => 'dispatch_schedule',
        TableColumn::Dispatched->value => 'date_dispatched', TableColumn::Etd->value => 'etd', TableColumn::Eta->value => 'eta_port',
        TableColumn::LatestEtd->value => 'latest_etd', TableColumn::LatestEta->value => 'latest_eta_port',
        TableColumn::Atd->value => 'atd', TableColumn::Ata->value => 'ata_port', TableColumn::Discharged->value => 'discharged_date',
        ReadOldFile::DELIVERED => 'delivered_date',
    ];

    private const array TEXTS = [
        TableColumn::Cv->value => 'cv_ref', TableColumn::Sd->value => 'sd_ref', TableColumn::BookingNo->value => 'booking_no',
        TableColumn::Vessel->value => 'vessel', TableColumn::Mode->value => 'shipment_mode', TableColumn::Plate->value => 'plate_number',
        ReadOldFile::REMARKS => 'remarks',
    ];

    /** The columns of an STO that are the same on each of its rows. */
    private const array STO_COLUMNS = [
        TableColumn::Area->value => 'source_area', TableColumn::StoDate->value => 'sto_date',
        TableColumn::Transmittal->value => 'transmittal_date', TableColumn::Plan->value => 'plan_to_dispatch_transmittal',
    ];

    /** The date that each status at pier needs. */
    private const array PIER_DATES = [
        PierStatusCode::AtPortOfOrigin->value => TableColumn::Dispatched->value,
        PierStatusCode::InTransit->value => TableColumn::Atd->value,
        PierStatusCode::AtDestinationPort->value => TableColumn::Ata->value,
        PierStatusCode::Discharged->value => TableColumn::Discharged->value,
        PierStatusCode::Delivered->value => ReadOldFile::DELIVERED,
    ];

    /** A date this many months from the month of the file is probably a typing mistake. */
    private const int FAR_MONTHS = 6;

    /** The most items on one container, as on the screen. */
    private const int MOST_LOADS = 500;

    /** @var array<int, OldRow> */
    private array $rows = [];

    /** @var list<OldNote> */
    private array $notes = [];

    /** @var array<string, array<string, MasterRecord>> The active records by lower case name and code. */
    private array $lists = [];

    public function __construct(
        private ReadOldFile $readFile,
        private GroupOldRows $groupRows,
        private CheckMovements $checkMovements,
    ) {}

    /**
     * @param  list<string>  $paths
     * @return OldDataPlan
     */
    public function handle(array $paths): array
    {
        $files = $this->read($paths);
        $this->loadLists();

        $found = $this->groupRows->handle($this->rows);
        $this->rows = $found['rows'];
        array_push($this->notes, ...$found['notes']);

        $itemRows = [...$found['waiting'], ...array_merge(...array_column($found['trips'], 'rows'))];
        sort($itemRows);
        $this->checkRows($itemRows);
        $this->checkDrs($itemRows);

        $stos = $this->planStos($itemRows);
        $trips = array_map($this->planTrip(...), $found['trips']);
        [$results, $groups] = $this->planGroups($itemRows, $found['same'], $stos, $trips);

        return [
            'stops' => $files['stops'],
            'warnings' => $files['warnings'],
            'sheets' => array_map(fn (array $sheet): array => [
                ...$sheet,
                'containers' => $found['tripsInSheet']["{$sheet['file']}|{$sheet['sheet']}"] ?? 0,
            ], $files['sheets']),
            'rows' => $this->rows,
            'results' => $results,
            'trips' => array_map($this->totalOf(...), $found['trips']),
            'notes' => $this->notesFor($results),
            'groups' => $groups,
        ];
    }

    /**
     * Read every file, and number the rows from the first month to the last.
     *
     * @param  list<string>  $paths
     * @return array{stops: list<array{file: string, message: string}>, warnings: list<array{file: string, message: string}>, sheets: list<OldSheet>}
     */
    private function read(array $paths): array
    {
        $result = ['stops' => [], 'warnings' => [], 'sheets' => []];
        $rows = [];
        $notes = [];

        foreach ($paths as $path) {
            $file = $this->readFile->handle($path);
            $offset = count($rows);

            foreach (['stops', 'warnings'] as $kind) {
                foreach ($file[$kind] as $message) {
                    $result[$kind][] = ['file' => basename($path), 'message' => $message];
                }
            }

            array_push($result['sheets'], ...$file['sheets']);
            array_push($rows, ...$file['rows']);

            foreach ($file['notes'] as $note) {
                $notes[] = [...$note, 'rows' => array_map(fn (int $row): int => $row + $offset, $note['rows'])];
            }
        }

        $order = array_keys($rows);
        usort($order, fn (int $a, int $b): int => [$rows[$a]['month'], $a] <=> [$rows[$b]['month'], $b]);
        $numbers = array_flip($order);

        $this->rows = array_map(fn (int $row): array => $rows[$row], $order);
        $this->notes = array_map(fn (array $note): array => [
            ...$note, 'rows' => array_map(fn (int $row): int => $numbers[$row], $note['rows']),
        ], $notes);

        return $result;
    }

    private function loadLists(): void
    {
        $this->lists = [];

        foreach ([
            TableColumn::Plant->value => SourcePlant::query(), TableColumn::Destination->value => Destination::query(),
            TableColumn::Line->value => ShippingLine::query(), TableColumn::Trucker->value => Trucker::query(),
            TableColumn::Warehouse->value => WarehouseStatus::query(), TableColumn::Pier->value => PierStatus::query(),
        ] as $column => $query) {
            foreach ($query->where('is_active', true)->get() as $record) {
                foreach (array_filter([$record->getAttribute('name'), $record->getAttribute('code')]) as $name) {
                    $this->lists[$column][Str::lower(str_replace('_', ' ', $name))] = $record;
                }
            }
        }
    }

    /**
     * @param  list<int>  $ids
     */
    private function checkRows(array $ids): void
    {
        $products = $this->products($ids);
        $lines = [];

        foreach ($ids as $id) {
            $item = Str::upper($this->value($id, TableColumn::Item));
            $product = $products[$item] ?? null;

            foreach ([TableColumn::Sto, TableColumn::Item, TableColumn::Description] as $column) {
                $this->noteIf($this->value($id, $column) === '', OldDataResult::Reject, __('The :column is blank.', ['column' => $column->label()]), [$id]);
            }

            $this->noteIf($this->quantity($id) < 1, OldDataResult::Reject, __('The STO Qty must be a whole number, more than zero.'), [$id]);
            $this->noteIf(Str::length($item) > 50 || Str::length($this->value($id, TableColumn::Description)) > 255, OldDataResult::Reject, __('The item code or product description is too long.'), [$id]);
            $this->noteIf($product !== null && ! $product->is_active, OldDataResult::Reject, __('Product :code is inactive in Master data.', ['code' => $item]), [$id]);
            $this->noteIf($product === null && $item !== '', null, __('These items are new products.'), [$id]);
            $this->noteIf(
                $product !== null && $this->value($id, TableColumn::Description) !== '' && Str::lower($product->description) !== Str::lower($this->value($id, TableColumn::Description)),
                null,
                __('Product :code has another description in the system. That one stays.', ['code' => $item]),
                [$id],
            );

            foreach ([TableColumn::Plant, TableColumn::Destination] as $column) {
                $value = $this->value($id, $column);
                $this->noteIf($value === '', OldDataResult::Reject, __('The :column is blank.', ['column' => $column->label()]), [$id]);
                $this->noteIf($value !== '' && $this->find($column, $value) === null, OldDataResult::Reject, $this->unknown($column, $value), [$id]);
            }

            $lines[Str::lower(implode('|', [
                $this->value($id, TableColumn::Sto), $this->value($id, TableColumn::Dr), $item,
                $this->quantity($id), $this->value($id, TableColumn::Cv), $this->rows[$id]['month'],
            ]))][] = $id;
        }

        foreach ($lines as $repeated) {
            $this->noteIf(count($repeated) > 1, null, __('The same item and quantity is on one DR and container more than once. All are kept.'), $repeated);
        }
    }

    /**
     * @param  list<int>  $ids
     * @return array<string, Product> By upper case item code.
     */
    private function products(array $ids): array
    {
        $codes = array_values(array_unique(array_map(fn (int $id): string => $this->value($id, TableColumn::Item), $ids)));
        $products = [];

        foreach (array_chunk($codes, 1000) as $chunk) {
            foreach (Product::query()->whereIn('item_code', $chunk)->get() as $product) {
                $products[Str::upper($product->item_code)] = $product;
            }
        }

        return $products;
    }

    /**
     * A DR belongs to one STO.
     *
     * @param  list<int>  $ids
     */
    private function checkDrs(array $ids): void
    {
        $byDr = [];

        foreach ($ids as $id) {
            if ($this->value($id, TableColumn::Dr) !== '') {
                $byDr[Str::lower($this->value($id, TableColumn::Dr))][] = $id;
            }
        }

        $numbers = array_values(array_map(fn (array $rows): string => $this->value($rows[0], TableColumn::Dr), $byDr));

        foreach ($byDr as $rows) {
            $this->noteIf(count(array_unique(array_map($this->stoKey(...), $rows))) > 1, OldDataResult::Unclear, __('DR :dr is on more than one STO.', [
                'dr' => $this->value($rows[0], TableColumn::Dr),
            ]), $rows);
        }

        foreach (array_chunk($numbers, 1000) as $chunk) {
            foreach (StoDr::query()->whereIn('dr_number', $chunk)->with('sto')->get() as $dr) {
                $rows = $byDr[Str::lower((string) $dr->dr_number)] ?? [];
                $others = array_values(array_filter($rows, fn (int $id): bool => $this->stoKey($id) !== Str::lower((string) $dr->sto?->sto_number)));
                $this->noteIf($others !== [], OldDataResult::Reject, __('DR :dr is already on another STO in the system.', ['dr' => $dr->dr_number]), $others);
            }
        }
    }

    /**
     * @param  list<int>  $ids
     * @return array<string, PlannedSto> By lower case STO number.
     */
    private function planStos(array $ids): array
    {
        $request = new SaveStoRequest;
        $rules = Arr::except(SaveStoRequest::detailRules(new Sto), ['sto_number', 'drs.*.items.*.product_id']);
        $stos = [];

        $isItem = array_fill_keys($ids, true);

        foreach (collect(array_keys($this->rows))->groupBy($this->stoKey(...)) as $key => $stoRows) {
            $rows = array_values($stoRows->all());
            $number = $this->value($rows[0], TableColumn::Sto);

            if ($number === '') {
                continue;
            }

            $attributes = [
                'sto_number' => $number,
                'source_plant_id' => $this->onlyRecord(TableColumn::Plant, $rows, $number),
                'destination_id' => $this->onlyRecord(TableColumn::Destination, $rows, $number),
                'critical_rdd' => implode("\n", $this->different(TableColumn::CriticalRdd->value, $rows)) ?: null,
                // The number of weeks goes to the item, and any other text here.
                'weeks_cover' => implode(', ', array_filter($this->different(TableColumn::WeeksCover->value, $rows), fn (string $weeks): bool => ! is_numeric($weeks))) ?: null,
            ];

            foreach (self::STO_COLUMNS as $column => $attribute) {
                $attributes[$attribute] = $this->only($column, $rows, $number);
            }

            // A row that is copied to a later month is still one item.
            $drs = array_values($stoRows
                ->filter(fn (int $id): bool => isset($isItem[$id]))
                ->groupBy(fn (int $id): string => Str::lower($this->value($id, TableColumn::Dr)))
                ->map(fn ($drRows): array => [
                    'dr_number' => $this->value($drRows[0], TableColumn::Dr) ?: null,
                    'items' => array_values($drRows->map($this->planItem(...))->all()),
                ])->all());

            $this->validate($rows, [...$attributes, 'drs' => $drs], [...$rules, 'sto_number' => ['string', 'max:50'], 'critical_rdd' => SaveStoRequest::CRITICAL_RDD_RULES], $request->messages(), $request->attributes());

            $stos[(string) $key] = ['attributes' => $attributes, 'drs' => $drs];
        }

        return $stos;
    }

    /**
     * @return PlannedItem
     */
    private function planItem(int $id): array
    {
        $weeks = $this->value($id, TableColumn::WeeksCover);

        return [
            'row' => $id,
            'item' => $this->value($id, TableColumn::Item),
            'description' => $this->value($id, TableColumn::Description),
            'quantity' => $this->quantity($id),
            'weeks_cover' => is_numeric($weeks) ? (string) round((float) $weeks, 2) : null,
            'str_ref' => $this->value($id, TableColumn::StrRef) ?: null,
        ];
    }

    /**
     * @param  OldTrip  $trip
     * @return PlannedTrip
     */
    private function planTrip(array $trip): array
    {
        $values = $trip['values'];
        $rows = $trip['rows'];
        $attributes = [];

        foreach ([...self::DATES, ...self::TEXTS] as $column => $attribute) {
            if ($values[$column] !== '') {
                $attributes[$attribute] = $values[$column];
            }
        }

        foreach ([TableColumn::Line->value => 'shipping_line_id', TableColumn::Trucker->value => 'trucker_id', TableColumn::Warehouse->value => 'warehouse_status_id'] as $column => $attribute) {
            if ($values[$column] !== '') {
                $attributes[$attribute] = $this->find(TableColumn::from($column), $values[$column])?->id;
                $this->noteIf($attributes[$attribute] === null, OldDataResult::Reject, $this->unknown(TableColumn::from($column), $values[$column]), $rows);
            }
        }

        if (isset($attributes['shipment_mode'])) {
            $mode = array_find(Shipment::MODES, fn (string $mode): bool => Str::lower($mode) === Str::lower($attributes['shipment_mode']));
            $this->noteIf($mode === null, OldDataResult::Reject, __('":value" is not a shipment mode. Use :modes.', [
                'value' => $attributes['shipment_mode'], 'modes' => implode(' or ', Shipment::MODES),
            ]), $rows);
            $attributes['shipment_mode'] = $mode;
        }

        $attributes = $this->checkStatuses($values, $attributes, $rows);
        $this->checkFarDates($trip);
        $this->noteIf($trip['month'] < now()->format('Y-m') && $values[ReadOldFile::DELIVERED] === '', null, __('This container of an earlier month has no delivered date, so it stays open and is carried over to this month.'), $rows);
        $this->noteIf(count($rows) > self::MOST_LOADS, OldDataResult::Reject, __('This container has more than :count rows.', ['count' => self::MOST_LOADS]), $rows);

        $branches = array_filter(array_map(
            fn (int $id): ?int => $this->find(TableColumn::Destination, $this->value($id, TableColumn::Destination))?->getAttribute('branch_id'),
            $rows,
        ));
        $this->noteIf(count(array_unique($branches)) > 1, OldDataResult::Reject, __('All STOs in one container must go to the same branch.'), $rows);

        $request = new UpdateShipmentRequest;
        $isValid = $this->validate($rows, $attributes, Arr::only(UpdateShipmentRequest::fieldRules(new Shipment), array_keys(array_filter($attributes))), $request->messages(), $request->attributes());

        if ($isValid) {
            try {
                $this->checkMovements->handle(new Shipment($attributes));
            } catch (ValidationException $exception) {
                $this->noteIf(true, OldDataResult::Reject, __('Container :container: :message', [
                    'container' => $values[TableColumn::Cv->value] ?: $trip['name'], 'message' => $exception->getMessage(),
                ]), $rows);
            }
        }

        return ['month' => $trip['month'], 'attributes' => array_filter($attributes, fn (mixed $value): bool => $value !== null), 'rows' => $rows];
    }

    /**
     * The system takes the status from the dates. So a status without its date
     * would be lost, and that is not decided here.
     *
     * @param  array<string, string>  $values
     * @param  array<string, mixed>  $attributes
     * @param  list<int>  $rows
     * @return array<string, mixed>
     */
    private function checkStatuses(array $values, array $attributes, array $rows): array
    {
        $dispatched = $values[TableColumn::Dispatched->value] !== '';
        $warehouse = $values[TableColumn::Warehouse->value] === '' ? null : $this->find(TableColumn::Warehouse, $values[TableColumn::Warehouse->value])?->getAttribute('code');
        $this->noteIf(! $dispatched && $warehouse === WarehouseStatusCode::Dispatched->value, OldDataResult::Unclear, __('The Status at Warehouse is DISPATCHED, but the Date Dispatched is blank.'), $rows);
        $this->noteIf($dispatched && $values[TableColumn::Warehouse->value] !== '' && $warehouse !== WarehouseStatusCode::Dispatched->value, null, __('There is a Date Dispatched, so the Status at Warehouse becomes DISPATCHED.'), $rows);

        if ($dispatched) {
            unset($attributes['warehouse_status_id']);
        }

        $written = $values[TableColumn::Pier->value];

        if ($written === '') {
            return $attributes;
        }

        $code = $this->find(TableColumn::Pier, $written)?->getAttribute('code');
        $needed = self::PIER_DATES[$code] ?? null;

        if ($needed === null) {
            $this->noteIf(true, null, __('The Status at Pier ":status" is not kept. The system takes it from the dates.', ['status' => $written]), $rows);

            return $attributes;
        }

        $later = array_slice(self::PIER_DATES, (int) array_search($code, array_keys(self::PIER_DATES), true) + 1);
        $this->noteIf($values[$needed] === '', OldDataResult::Unclear, __('The Status at Pier is :status, but the :date is blank.', [
            'status' => $written, 'date' => ReadOldFile::label($needed),
        ]).($needed === ReadOldFile::DELIVERED ? ' '.__('Add a column named "Delivered Date".') : ''), $rows);
        $this->noteIf(array_filter(array_map(fn (string $column): string => $values[$column], $later)) !== [], null, __('The dates are further than the Status at Pier ":status". The system follows the dates.', ['status' => $written]), $rows);

        return $attributes;
    }

    /**
     * @param  OldTrip  $trip
     */
    private function checkFarDates(array $trip): void
    {
        $month = Carbon::parse("{$trip['month']}-01");

        foreach (array_keys(self::DATES) as $column) {
            $date = $trip['values'][$column];

            if ($date !== '' && abs(Carbon::parse($date)->startOfMonth()->diffInMonths($month)) > self::FAR_MONTHS) {
                $this->noteIf(true, null, __('The :column :date is far from :month. Check if it is a typing mistake.', [
                    'column' => ReadOldFile::label($column), 'date' => Carbon::parse($date)->format('M j, Y'), 'month' => $month->format('F Y'),
                ]), $trip['rows']);
            }
        }
    }

    /**
     * @param  list<int>  $itemRows
     * @param  array<int, int>  $same
     * @param  array<string, PlannedSto>  $stos
     * @param  list<PlannedTrip>  $trips
     * @return array{array<int, OldDataResult>, list<PlannedGroup>} The result of each row, and what to add.
     */
    private function planGroups(array $itemRows, array $same, array $stos, array $trips): array
    {
        $blocked = $this->blockedRows();
        $existing = $this->existingStos(array_values(array_map(fn (array $sto): string => $sto['attributes']['sto_number'], $stos)));
        $isItem = array_fill_keys($itemRows, true);
        $tripsByRow = [];

        foreach ($trips as $index => $trip) {
            $tripsByRow += array_fill_keys($trip['rows'], $index);
        }

        $results = [];
        $groups = [];

        foreach ($this->connectedRows($trips, $same) as $rows) {
            $keys = array_values(array_unique(array_filter(array_map($this->stoKey(...), $rows))));
            $known = array_filter($keys, fn (string $key): bool => isset($existing[$key]));
            $result = array_reduce($rows, fn (OldDataResult $worst, int $id): OldDataResult => match (true) {
                $worst === OldDataResult::Reject || ! isset($blocked[$id]) => $worst,
                default => $blocked[$id],
            }, OldDataResult::Add);

            if ($keys !== [] && count($known) === count($keys)) {
                $result = OldDataResult::Skip;
            } elseif ($known !== []) {
                $result = OldDataResult::Reject;
                $this->noteIf(true, $result, __('Some STOs of this container are already in the system: :stos. Add the rest by hand.', [
                    'stos' => implode(', ', array_map(fn (string $key): string => $existing[$key], $known)),
                ]), $rows);
            }

            $results += array_fill_keys($rows, $result);

            if ($result === OldDataResult::Add) {
                $items = array_values(array_filter($rows, fn (int $id): bool => isset($isItem[$id])));
                $groupTrips = array_unique(array_filter(array_map(fn (int $id): ?int => $tripsByRow[$id] ?? null, $items), fn (?int $trip): bool => $trip !== null));
                sort($groupTrips);
                $groups[] = [
                    'rows' => $items,
                    'stos' => array_map(fn (string $key): array => $stos[$key], $keys),
                    'trips' => array_map(fn (int $trip): array => $trips[$trip], $groupTrips),
                ];
            }
        }

        ksort($results);

        return [$results, $groups];
    }

    /**
     * The rows that share a trip or an STO, directly or through each other.
     *
     * @param  list<PlannedTrip>  $trips
     * @param  array<int, int>  $same
     * @return list<list<int>>
     */
    private function connectedRows(array $trips, array $same): array
    {
        $parents = array_combine(array_keys($this->rows), array_keys($this->rows));
        $first = function (int $id) use (&$parents): int {
            while ($parents[$id] !== $id) {
                $id = $parents[$id] = $parents[$parents[$id]];
            }

            return $id;
        };
        $connect = function (int $one, int $other) use (&$parents, $first): void {
            $parents[max($first($one), $first($other))] = min($first($one), $first($other));
        };
        $rowOfSto = [];

        foreach (array_keys($this->rows) as $id) {
            $key = $this->stoKey($id);

            if ($key !== '') {
                $connect($id, $rowOfSto[$key] ??= $id);
            }
        }

        foreach ($same as $repeated => $row) {
            $connect($repeated, $row);
        }

        foreach ($trips as $trip) {
            foreach ($trip['rows'] as $id) {
                $connect($id, $trip['rows'][0]);
            }
        }

        $connected = [];

        foreach (array_keys($this->rows) as $id) {
            $connected[$first($id)][] = $id;
        }

        return array_values($connected);
    }

    /**
     * @return array<int, OldDataResult> The worst note of each row that has one.
     */
    private function blockedRows(): array
    {
        $blocked = [];

        foreach ($this->notes as $note) {
            foreach ($note['result'] === null ? [] : $note['rows'] as $id) {
                if (($blocked[$id] ?? null) !== OldDataResult::Reject) {
                    $blocked[$id] = $note['result'];
                }
            }
        }

        return $blocked;
    }

    /**
     * @param  list<string>  $numbers
     * @return array<string, string> The number by its lower case number.
     */
    private function existingStos(array $numbers): array
    {
        $existing = [];

        foreach (array_chunk($numbers, 1000) as $chunk) {
            foreach (Sto::query()->whereIn('sto_number', $chunk)->pluck('sto_number') as $number) {
                $existing[Str::lower($number)] = $number;
            }
        }

        return $existing;
    }

    /**
     * One note for each message, without the rows that were added before.
     *
     * @param  array<int, OldDataResult>  $results
     * @return list<OldNote>
     */
    private function notesFor(array $results): array
    {
        $notes = [];

        foreach ($this->notes as ['result' => $result, 'message' => $message, 'rows' => $rows]) {
            $rows = array_filter($rows, fn (int $id): bool => $results[$id] !== OldDataResult::Skip);

            if ($rows !== []) {
                $notes[$message] ??= ['result' => $result, 'message' => $message, 'rows' => []];
                $notes[$message]['rows'] += array_combine($rows, $rows);
            }
        }

        $order = [OldDataResult::Unclear, OldDataResult::Reject, null];
        usort($notes, fn (array $a, array $b): int => array_search($a['result'], $order, true) <=> array_search($b['result'], $order, true));

        return array_map(function (array $note): array {
            sort($note['rows']);

            return $note;
        }, $notes);
    }

    /**
     * What one container of the files counts for on the dashboard.
     *
     * @param  OldTrip  $trip
     * @return TripTotal
     */
    private function totalOf(array $trip): array
    {
        $name = fn (TableColumn $column): string => $this->find($column, $this->value($trip['rows'][0], $column))?->getAttribute('name')
            ?? $this->value($trip['rows'][0], $column);

        return [
            'month' => $trip['month'],
            'plant' => $name(TableColumn::Plant),
            'destination' => $name(TableColumn::Destination),
            'quantity' => array_sum(array_map($this->quantity(...), $trip['rows'])),
            'row' => $trip['rows'][0],
        ];
    }

    /**
     * @param  list<int>  $rows
     * @param  array<string, mixed>  $data
     * @param  array<string, list<mixed>>  $rules
     * @param  array<string, string>  $messages
     * @param  array<string, string>  $attributes
     */
    private function validate(array $rows, array $data, array $rules, array $messages, array $attributes): bool
    {
        $errors = Validator::make($data, $rules, $messages, $attributes)->errors();

        // The rows of a blank or unknown plant already have a clearer message.
        foreach ($errors->getMessages() as $field => $fieldMessages) {
            if (! in_array($field, ['source_plant_id', 'destination_id'], true) && ! Str::endsWith($field, '.quantity')) {
                $this->noteIf(true, OldDataResult::Reject, $fieldMessages[0], $rows);
            }
        }

        return $errors->isEmpty();
    }

    /**
     * @param  list<int>  $rows
     */
    private function onlyRecord(TableColumn $column, array $rows, string $sto): ?int
    {
        $records = [];

        foreach ($rows as $id) {
            $record = $this->find($column, $this->value($id, $column));

            if ($record !== null) {
                $records[$record->id] = (string) $record->getAttribute('name');
            }
        }

        $this->noteDifferences($column->value, $rows, $sto, array_values($records));

        return count($records) === 1 ? array_key_first($records) : null;
    }

    /**
     * @param  list<int>  $rows
     */
    private function only(string $column, array $rows, string $sto): ?string
    {
        $values = $this->different($column, $rows);
        $this->noteDifferences($column, $rows, $sto, $values);

        return $values[0] ?? null;
    }

    /**
     * @param  list<int>  $rows
     * @param  list<string>  $values
     */
    private function noteDifferences(string $column, array $rows, string $sto, array $values): void
    {
        $this->noteIf(count($values) > 1, OldDataResult::Unclear, __('STO :sto has more than one :column: :values.', [
            'sto' => $sto, 'column' => ReadOldFile::label($column), 'values' => implode(', ', $values),
        ]), $rows);
    }

    /**
     * @param  list<int>  $rows
     * @return list<string>
     */
    private function different(string $column, array $rows): array
    {
        $values = [];

        foreach ($rows as $id) {
            $value = $this->rows[$id]['values'][$column];

            if ($value !== '') {
                $values[Str::lower($value)] ??= $value;
            }
        }

        return array_values($values);
    }

    private function find(TableColumn $column, string $value): ?MasterRecord
    {
        return $this->lists[$column->value][Str::lower($value)] ?? null;
    }

    private function unknown(TableColumn $column, string $value): string
    {
        $written = Str::lower($value);
        $names = array_filter(
            array_map(strval(...), array_keys($this->lists[$column->value] ?? [])),
            fn (string $name): bool => levenshtein($name, $written) <= 2 || (strlen($written) > 3 && str_contains($name, $written)) || (strlen($name) > 3 && str_contains($written, $name)),
        );
        $similar = $names === [] ? null : $this->find($column, reset($names))?->getAttribute('name');

        return __('":value" is not an active :column in Master data.', ['value' => $value, 'column' => $column->label()])
            .($similar === null ? '' : ' '.__('Is it :name?', ['name' => $similar]));
    }

    private function stoKey(int $id): string
    {
        return Str::lower($this->value($id, TableColumn::Sto));
    }

    private function quantity(int $id): int
    {
        $written = $this->value($id, TableColumn::Quantity);

        return ctype_digit($written) && strlen($written) <= 8 ? (int) $written : 0;
    }

    private function value(int $id, TableColumn $column): string
    {
        return $this->rows[$id]['values'][$column->value];
    }

    /**
     * @param  OldDataResult|null  $result  Null is a warning, which stops nothing.
     * @param  list<int>  $rows
     */
    private function noteIf(bool $applies, ?OldDataResult $result, string $message, array $rows): void
    {
        if ($applies) {
            $this->notes[] = ['result' => $result, 'message' => $message, 'rows' => $rows];
        }
    }
}
