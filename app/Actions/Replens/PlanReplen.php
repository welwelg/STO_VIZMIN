<?php

namespace App\Actions\Replens;

use App\Models\Destination;
use App\Models\MasterRecord;
use App\Models\Product;
use App\Models\ShippingLine;
use App\Models\SourcePlant;
use App\Models\Sto;
use App\Models\StoDr;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Works out what a replenishment file or a loading plan adds: the new STOs, and the container
 * each item goes in. It saves nothing. An error stops the whole import, a
 * warning does not.
 *
 * @phpstan-import-type ReplenRow from ReadReplenFile
 * @phpstan-import-type ContainerDetails from ReadContainerDetails
 *
 * @phpstan-type Note array{message: string, lines: list<string>}
 * @phpstan-type PlannedSto array{
 *     number: string, sourcePlantId: int, sourcePlant: string, destinationId: int, destination: string, branchId: int,
 *     date: string|null, plannedDispatch: string|null, criticalRdd: string|null, drs: list<array{number: string|null, rows: list<ReplenRow>}>
 * }
 * @phpstan-type PlannedContainer array{rows: list<ReplenRow>, shippingLineId: int|null, requestedLine: string|null, schedule: string|null, remarks: string|null, details: ContainerDetails}
 * @phpstan-type Plan array{
 *     sheets: list<string>, errors: list<Note>, warnings: list<Note>, stos: list<PlannedSto>, containers: list<PlannedContainer>,
 *     waiting: list<ReplenRow>, newProducts: array<string, string>, existingStos: list<string>
 * }
 */
class PlanReplen
{
    /** @var array<string, list<string>> */
    private array $errors = [];

    /** @var array<string, list<string>> */
    private array $warnings = [];

    public function __construct(private ReadReplenFile $readFile, private ReadContainerDetails $readDetails) {}

    /**
     * @return Plan
     */
    public function handle(string $path): array
    {
        $this->errors = [];
        $this->warnings = [];

        $file = $this->readFile->handle($path);
        $rows = $file['rows'];

        if ($file['error'] !== null) {
            $this->errors[$file['error']] = [];
        } elseif ($rows === []) {
            $this->errors[__('This file has no items.')] = [];
        }

        if ($file['hiddenRows'] > 0) {
            $this->warnings[__(':count hidden or filtered rows in the file are not included.', ['count' => $file['hiddenRows']])] = [];
        }

        if ($file['noQuantity'] !== []) {
            $this->warnings[__('Items with 0 quantity are not added.')] = $file['noQuantity'];
        }

        if ($file['notItems'] !== []) {
            $this->warnings[__('Rows with only an item code are not added.')] = $file['notItems'];
        }

        $existing = $this->existingStos($rows);
        $isNew = fn (array $row): bool => ! isset($existing[Str::lower($row['sto'])]);
        $newRows = array_values(array_filter($rows, $isNew));

        $this->checkRows($newRows);
        $stos = $this->stos($newRows);
        [$containers, $waiting] = $this->containers($rows, $isNew, $stos);

        return [
            'sheets' => $file['sheets'],
            'errors' => $this->notes($this->errors),
            'warnings' => $this->notes($this->warnings),
            'stos' => array_values($stos),
            'containers' => $containers,
            'waiting' => $waiting,
            'newProducts' => $this->newProducts($newRows),
            'existingStos' => array_values($existing),
        ];
    }

    /**
     * Uploading a file again must not add its STOs twice.
     *
     * @param  list<ReplenRow>  $rows
     * @return array<string, string> The number by its lower case number.
     */
    private function existingStos(array $rows): array
    {
        return Sto::query()
            ->whereIn('sto_number', array_values(array_unique(array_filter(array_column($rows, 'sto')))))
            ->pluck('sto_number')
            ->mapWithKeys(fn (string $number): array => [Str::lower($number) => $number])
            ->all();
    }

    /**
     * @param  list<ReplenRow>  $rows
     */
    private function checkRows(array $rows): void
    {
        foreach ($rows as $row) {
            $this->errorIf($row['sto'] === '', __('The STO # is blank.'), $row);
            $this->errorIf($row['item'] === '', __('The material is blank.'), $row);
            $this->errorIf($row['item'] !== '' && $row['description'] === '', __('The product description is blank.'), $row);
            $this->errorIf($row['quantity'] === null || $row['quantity'] < 1, __('The STO Qty must be a whole number, more than zero.'), $row);
            $this->errorIf(max(strlen($row['sto']), strlen($row['dr']), strlen($row['item'])) > 50 || strlen($row['str']) > 100, __('The STO #, DR, material or STR is too long.'), $row);
            $this->errorIf(Str::length($row['description']) > 255, __('The product description is too long.'), $row);

            foreach ($row['unreadDates'] as $date) {
                $this->warnings[__('The date ":date" could not be read, so it stays blank.', ['date' => $date])][] = $row['line'];
            }

            if ($row['unreadWeeks'] !== '') {
                $this->warnings[__('The Wks Cover ":weeks" is not a number, so it stays blank.', ['weeks' => $row['unreadWeeks']])][] = $row['line'];
            }

            if ($row['dr'] !== '' && $row['dr'] !== $row['writtenDr']) {
                $this->warnings[__('":written" is read as DR :dr.', ['written' => $row['writtenDr'], 'dr' => $row['dr']])][] = $row['line'];
            }
        }

        $this->checkDrs($rows);
    }

    /**
     * A DR belongs to one STO.
     *
     * @param  list<ReplenRow>  $rows
     */
    private function checkDrs(array $rows): void
    {
        $withDr = collect($rows)->where('dr', '!=', '')->groupBy(fn (array $row): string => Str::lower($row['dr']));

        $taken = StoDr::query()
            ->whereIn('dr_number', $withDr->map(fn (Collection $rows): string => $rows[0]['dr'])->values())
            ->pluck('dr_number')
            ->map(Str::lower(...));

        foreach ($withDr as $number => $drRows) {
            if ($taken->contains((string) $number)) {
                $this->errors[__('DR :dr is already on another STO in the system.', ['dr' => $drRows[0]['dr']])] = $this->lines($drRows);
            }

            if ($drRows->where('sto', '!=', '')->unique(fn (array $row): string => Str::lower($row['sto']))->count() > 1) {
                $this->errors[__('DR :dr is on more than one STO in this file.', ['dr' => $drRows[0]['dr']])] = $this->lines($drRows);
            }
        }
    }

    /**
     * @param  list<ReplenRow>  $rows
     * @return array<string, PlannedSto> By lower case STO number.
     */
    private function stos(array $rows): array
    {
        $plants = $this->lookup(SourcePlant::query()->where('is_active', true)->get());
        $destinations = $this->lookup(Destination::query()->where('is_active', true)->get());
        $stos = [];

        foreach (collect($rows)->where('sto', '!=', '')->groupBy(fn (array $row): string => Str::lower($row['sto'])) as $key => $stoRows) {
            $number = $stoRows[0]['sto'];
            $plant = $this->onlyMatch($stoRows, 'sources', $plants, $number, 'source plant');
            $destination = $this->onlyMatch($stoRows, 'destinations', $destinations, $number, 'destination');
            $dates = $stoRows->pluck('date')->filter()->unique();

            if ($dates->count() > 1) {
                $this->errors[__('STO :sto has more than one STO date.', ['sto' => $number])] = $this->lines($stoRows);
            }

            // Planners copy sheets, which would add the same items twice.
            if ($stoRows->unique('sheet')->count() > 1) {
                $this->errors[__('STO :sto is on more than one sheet.', ['sto' => $number])] = $this->lines($stoRows);
            }

            if ($plant === null || $destination === null) {
                continue;
            }

            $stos[(string) $key] = [
                'number' => $number,
                'sourcePlantId' => $plant->id,
                'sourcePlant' => $plant->label(),
                'destinationId' => $destination->id,
                'destination' => (string) $destination->getAttribute('name'),
                'branchId' => (int) $destination->getAttribute('branch_id'),
                'date' => $dates->first(),
                'plannedDispatch' => $stoRows->pluck('schedule')->filter()->unique()
                    ->map(fn (string $date): string => CarbonImmutable::parse($date)->format('M j, Y'))
                    ->implode(', ') ?: null,
                'criticalRdd' => $stoRows->pluck('remarks')->filter()->unique()->implode("\n") ?: null,
                'drs' => array_values($stoRows
                    ->groupBy(fn (array $row): string => Str::lower($row['dr']))
                    ->map(fn (Collection $drRows): array => [
                        'number' => $drRows[0]['dr'] === '' ? null : $drRows[0]['dr'],
                        'rows' => array_values($drRows->all()),
                    ])->all()),
            ];
        }

        return $stos;
    }

    /**
     * Records by code and name, because files use either one.
     *
     * @template TRecord of SourcePlant|Destination
     *
     * @param  Collection<int, TRecord>  $records
     * @return array<string, TRecord>
     */
    private function lookup(Collection $records): array
    {
        $found = [];

        foreach ($records as $record) {
            foreach (array_filter([$record->name, $record->code]) as $key) {
                $found[MasterRecord::fileKey($key)] = $record;
            }
        }

        foreach ($records->first() instanceof SourcePlant ? SourcePlant::FILE_NAMES : [] as $written => $names) {
            foreach ($names as $name) {
                $record = $found[MasterRecord::fileKey($name)] ?? null;

                if ($record !== null) {
                    $found[MasterRecord::fileKey($written)] ??= $record;
                }
            }
        }

        return $found;
    }

    /**
     * The one plant or destination of an STO. The file can name it in two
     * columns, and one of them may be unknown.
     *
     * @template TRecord of SourcePlant|Destination
     *
     * @param  Collection<int, ReplenRow>  $rows
     * @param  'sources'|'destinations'  $field
     * @param  array<string, TRecord>  $records
     * @return TRecord|null
     */
    private function onlyMatch(Collection $rows, string $field, array $records, string $sto, string $noun): SourcePlant|Destination|null
    {
        $matches = [];

        foreach ($rows as $row) {
            $known = array_filter(array_map(fn (string $value) => $records[MasterRecord::fileKey($value)] ?? null, $row[$field]));

            foreach ($known as $record) {
                $matches[$record->id] = $record;
            }

            if ($known === []) {
                $message = $row[$field] === []
                    ? __('The :noun is blank.', ['noun' => $noun])
                    : __(':code is not a known :noun. Add this code to the right one in Master data.', ['code' => $row[$field][0], 'noun' => $noun]);
                $this->errors[$message][] = $row['line'];
            }
        }

        if (count($matches) > 1) {
            $this->errors[__('STO :sto has more than one :noun.', ['sto' => $sto, 'noun' => $noun])] = $this->lines($rows);
        }

        return count($matches) === 1 ? reset($matches) : null;
    }

    /**
     * Each "# of CV" cell with a 1 is one container. The system does not guess
     * the others: their items stay on the STO, ready to be loaded by hand.
     *
     * @param  list<ReplenRow>  $rows
     * @param  callable(ReplenRow): bool  $isNew
     * @param  array<string, PlannedSto>  $stos
     * @return array{list<PlannedContainer>, list<ReplenRow>}
     */
    private function containers(array $rows, callable $isNew, array $stos): array
    {
        $containers = [];
        $waiting = [];
        $lines = ShippingLine::query()->where('is_active', true)->pluck('id', 'name')
            ->mapWithKeys(fn (int $id, string $name): array => [Str::lower($name) => $id]);

        foreach (collect($rows)->groupBy(fn (array $row): string => $row['cv'] === null ? 'none' : (string) $row['cv']) as $cv => $group) {
            $new = array_values($group->filter($isNew)->all());

            if ($new === []) {
                continue;
            }

            $branches = array_unique(array_filter(array_map(
                fn (array $row): ?int => $stos[Str::lower($row['sto'])]['branchId'] ?? null,
                $new,
            )));

            $count = $new[0]['isLoadingPlan'] ? '# of trips' : '# of CV';
            $problem = match (true) {
                $cv === 'none' => "The {$count} is blank. These items are added without a container.",
                (float) $group[0]['cvCount'] !== 1.0 => "The {$count} is {$group[0]['cvCount']}, not 1. These items are added without a container, so you can split them.",
                count($new) !== $group->count() => 'Some STOs of this CV are already in the system. The new ones are added without a container.',
                count($branches) > 1 => 'This CV has STOs of different branches. They are added without a container.',
                default => null,
            };

            if ($problem !== null) {
                array_push($waiting, ...$new);
                $this->warnings[$problem] = [...$this->warnings[$problem] ?? [], ...array_column($new, 'line')];

                foreach ($this->notesOf($new) as $note) {
                    $message = __('The note ":note" is not saved for these items, because they have no container yet.', ['note' => $note]);
                    $this->warnings[$message] = [...$this->warnings[$message] ?? [], ...array_column($new, 'line')];
                }

                continue;
            }

            $requested = array_values(array_unique(array_filter(array_column($new, 'shippingLine'))));
            $lineId = count($requested) === 1 ? $lines->get(Str::lower($requested[0])) : null;
            $isUnderstood = $lineId !== null;
            $details = [];
            $remarks = implode("\n", $this->notesOf($new)) ?: null;

            if ($new[0]['isLoadingPlan']) {
                ['details' => $details, 'warnings' => $warnings] = $this->readDetails->handle($new);
                $lineId = $details['shipping_line_id'] ?? null;
                $isUnderstood = $lineId !== null && (isset($details['trucker_id']) || ! str_contains($requested[0], '/'));

                foreach ($warnings as $warning) {
                    $this->warnings[$warning] = [...$this->warnings[$warning] ?? [], ...array_column($new, 'line')];
                }

                // What a toller asks, such as URGENT, is only for the dispatch plan.
                if ($remarks !== null) {
                    $details['dispatch_remarks'] = $remarks;
                    $remarks = null;
                }
            }

            $containers[] = [
                'rows' => $new,
                'shippingLineId' => $lineId,
                // A line the system does not know, such as "Regular", is not lost.
                'requestedLine' => $requested === [] || $isUnderstood ? null : implode(', ', $requested),
                'schedule' => $this->onlySchedule($new),
                'remarks' => $remarks,
                'details' => $details,
            ];
        }

        return [$containers, $waiting];
    }

    /**
     * The same note is often on every line.
     *
     * @param  list<ReplenRow>  $rows
     * @return list<string>
     */
    private function notesOf(array $rows): array
    {
        return array_values(collect($rows)->pluck('notes')->flatten()->unique(Str::lower(...))->all());
    }

    /**
     * A container leaves on one day.
     *
     * @param  list<ReplenRow>  $rows
     */
    private function onlySchedule(array $rows): ?string
    {
        $dates = array_values(array_unique(array_filter(array_column($rows, 'schedule'))));

        if (count($dates) > 1) {
            $this->warnings[__('This CV has more than one planned dispatch schedule, so it stays blank.')] = array_column($rows, 'line');
        }

        return count($dates) === 1 ? $dates[0] : null;
    }

    /**
     * @param  list<ReplenRow>  $rows
     * @return array<string, string> The description by item code.
     */
    private function newProducts(array $rows): array
    {
        $descriptions = [];

        foreach ($rows as $row) {
            if ($row['item'] !== '') {
                $descriptions[Str::upper($row['item'])] ??= $row['description'];
            }
        }

        $known = Product::query()
            ->whereIn('item_code', array_map(strval(...), array_keys($descriptions)))
            ->pluck('item_code')
            ->map(Str::upper(...))
            ->all();

        return array_diff_key($descriptions, array_flip($known));
    }

    /**
     * @param  Collection<int, ReplenRow>  $rows
     * @return list<string>
     */
    private function lines(Collection $rows): array
    {
        return array_column($rows->all(), 'line');
    }

    /**
     * @param  ReplenRow  $row
     */
    private function errorIf(bool $wrong, string $message, array $row): void
    {
        if ($wrong) {
            $this->errors[$message][] = $row['line'];
        }
    }

    /**
     * @param  array<string, list<string>>  $notes
     * @return list<Note>
     */
    private function notes(array $notes): array
    {
        return array_map(
            fn (string $message, array $lines): array => ['message' => $message, 'lines' => array_values(array_unique($lines))],
            array_keys($notes),
            $notes,
        );
    }
}
