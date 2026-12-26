<?php

namespace App\Actions\OldData;

use App\Enums\OldDataResult;
use App\Enums\TableColumn;
use App\Models\MonitoringPeriod;
use App\Models\Shipment;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Finds which rows are one trip. In one month, the rows of one CV Ref. are one
 * trip. An unfinished trip is often copied to the file of the next month, so a
 * later row with the same items is the same trip, carried over. Anything that
 * can mean two things comes back as a note, and is not guessed.
 *
 * @phpstan-import-type OldRow from ReadOldFile
 * @phpstan-import-type OldNote from ReadOldFile
 *
 * @phpstan-type OldTrip array{month: string, name: string, rows: list<int>, values: array<string, string>}
 * @phpstan-type OldTrips array{rows: array<int, OldRow>, trips: list<OldTrip>, waiting: list<int>, same: array<int, int>, notes: list<OldNote>, tripsInSheet: array<string, int>}
 */
class GroupOldRows
{
    /** What belongs to a trip, and is the same on each of its rows. */
    public const array TRIP_COLUMNS = [
        TableColumn::Cv->value, TableColumn::Line->value, TableColumn::Vessel->value, TableColumn::Etd->value, TableColumn::Eta->value,
        TableColumn::LatestEtd->value, TableColumn::LatestEta->value, TableColumn::Atd->value, TableColumn::Ata->value,
        TableColumn::Discharged->value, ReadOldFile::DELIVERED, TableColumn::Pier->value, TableColumn::Trucker->value,
        TableColumn::Plate->value, TableColumn::Warehouse->value, TableColumn::Sd->value, TableColumn::Schedule->value,
        TableColumn::Booking->value, TableColumn::Dispatched->value, TableColumn::Mode->value, TableColumn::BookingNo->value,
        TableColumn::Remarks->value,
    ];

    /** What moves on from month to month, so the latest file is right. */
    private const array MOVING_COLUMNS = [
        TableColumn::LatestEtd->value, TableColumn::LatestEta->value, TableColumn::Pier->value,
        TableColumn::Warehouse->value, TableColumn::Schedule->value,
    ];

    /** What can be blank first, and follow in a later file. */
    private const array FOLLOWING_COLUMNS = [TableColumn::Dr->value, TableColumn::WeeksCover->value, TableColumn::StrRef->value];

    /** @var array<int, OldRow> */
    private array $rows = [];

    /** @var array<int, OldTrip> */
    private array $trips = [];

    /** @var array<string, array<int, int|null>> The trip of each row of the earlier months, by item. Null means it has none. */
    private array $earlier = [];

    /** @var array<string, array<int, true>> The trips of each STO. */
    private array $tripsOfSto = [];

    /** @var array<int, int> The row that is used in place of a repeated one. */
    private array $same = [];

    /** @var list<OldNote> */
    private array $notes = [];

    /**
     * @param  array<int, OldRow>  $rows  Ordered by month.
     * @return OldTrips
     */
    public function handle(array $rows): array
    {
        [$this->rows, $this->trips, $this->earlier, $this->tripsOfSto, $this->same, $this->notes] = [$rows, [], [], [], [], []];
        $tripsInSheet = [];

        foreach (collect($rows)->groupBy('month', preserveKeys: true) as $monthRows) {
            $ids = array_values($monthRows->keys()->all());
            $this->checkSheets($ids);
            [$groups, $waiting] = $this->groupsOfMonth($ids);
            $added = [];

            foreach ($groups as $group) {
                foreach (array_unique(array_map($this->sheetOf(...), $group)) as $sheet) {
                    $tripsInSheet[$sheet] = ($tripsInSheet[$sheet] ?? 0) + 1;
                }

                $index = $this->addTrip($group);
                $added += $index === null ? [] : array_fill_keys($group, $index);
            }

            foreach ($waiting as $row) {
                $added += $this->addWaiting($row) ? [$row => null] : [];
            }

            // Two rows of one month are never the same row, so only now.
            foreach ($added as $row => $trip) {
                $this->earlier[$this->itemOf($row)][$row] = $trip;
            }
        }

        foreach ($this->trips as $trip) {
            $this->checkIsClear($trip);
        }

        $waiting = [];

        foreach ($this->earlier as $items) {
            array_push($waiting, ...array_keys($items, null, true));
        }

        sort($waiting);

        return [
            'rows' => $this->rows,
            'trips' => array_values($this->trips),
            'waiting' => $waiting,
            'same' => $this->same,
            'notes' => $this->notes,
            'tripsInSheet' => $tripsInSheet,
        ];
    }

    /**
     * Two versions of one month would add everything twice.
     *
     * @param  list<int>  $ids
     */
    private function checkSheets(array $ids): void
    {
        foreach (collect($ids)->groupBy($this->stoOf(...)) as $number => $stoRows) {
            if ((string) $number !== '' && $stoRows->unique($this->sheetOf(...))->count() > 1) {
                $this->note(OldDataResult::Unclear, __('STO :sto is on more than one sheet of the same month.', [
                    'sto' => $this->value($stoRows[0], TableColumn::Sto->value),
                ]), array_values($stoRows->all()));
            }
        }
    }

    /**
     * @param  list<int>  $ids
     * @return array{list<list<int>>, list<int>} The rows of each trip, and those without a trip.
     */
    private function groupsOfMonth(array $ids): array
    {
        $groups = [];
        $waiting = [];

        foreach ($ids as $id) {
            $name = $this->value($id, ReadOldFile::GROUP);
            $cv = Shipment::cleanCvRef($this->value($id, TableColumn::Cv->value));

            if ($name !== '') {
                $groups['group '.Str::lower($name)][] = $id;
            } elseif ($cv !== '') {
                $groups["cv {$cv}"][] = $id;
            } elseif ($this->tripDetails($id) !== []) {
                $groups["row {$id}"][] = $id;
            } else {
                $waiting[] = $id;
            }
        }

        return [array_values($groups), $waiting];
    }

    /**
     * @return list<string> The columns that say a row is on a trip.
     */
    private function tripDetails(int $id): array
    {
        $details = array_filter(self::TRIP_COLUMNS, fn (string $column): bool => $column !== TableColumn::Remarks->value && $this->value($id, $column) !== '');

        if (! in_array($this->value($id, TableColumn::Trips->value), ['', '0'], true)) {
            $details[] = TableColumn::Trips->value;
        }

        return array_values($details);
    }

    /**
     * @param  list<int>  $ids  The rows of one trip in one month.
     * @return int|null The new trip, or null when it is one of an earlier month.
     */
    private function addTrip(array $ids): ?int
    {
        $trip = [
            'month' => $this->rows[$ids[0]]['month'],
            'name' => $this->value($ids[0], ReadOldFile::GROUP),
            'rows' => $ids,
            'values' => $this->valuesOf($ids),
        ];
        $matches = $this->matches($ids, $trip['values'][TableColumn::Cv->value], $trip['name']);
        $earlierTrips = [];

        foreach ($matches as $id => $match) {
            $index = $this->earlier[$this->itemOf($id)][$match];

            if ($index !== null) {
                $earlierTrips[$index][] = $match;
            }
        }

        $same = $trip['name'] !== ''
            ? array_find_key($this->trips, fn (array $other): bool => Str::lower($other['name']) === Str::lower($trip['name']))
            : ($this->isCarriedOver($trip, $matches, $earlierTrips) ? array_key_first($earlierTrips) : null);

        if ($same !== null) {
            $this->carryOver($same, array_keys($earlierTrips), $trip, $matches);

            return null;
        }

        if ($earlierTrips !== []) {
            $this->note(OldDataResult::Unclear, __('These items are also on container :other in :month, but not in the same way. It can be the same trip, a split, or a changed CV Ref.', [
                'other' => $this->nameOf($this->trips[array_key_first($earlierTrips)]),
                'month' => $this->monthName($this->trips[array_key_first($earlierTrips)]['month']),
            ]), [...array_merge(...$earlierTrips), ...$ids]);
        } elseif ($trip['name'] === '' && ($other = $this->sameCvAndSto($trip)) !== null) {
            $this->note(OldDataResult::Unclear, __('STO :sto is on container :cv in :month and in :later, but with other items or quantities.', [
                'sto' => $this->value($other['id'], TableColumn::Sto->value),
                'cv' => $this->nameOf($trip),
                'month' => $this->monthName($other['trip']['month']),
                'later' => $this->monthName($trip['month']),
            ]), [...$other['trip']['rows'], ...$ids]);
        } else {
            // They waited in an earlier month, and are loaded now.
            foreach ($matches as $id => $match) {
                $this->useInPlaceOf($id, $match);
            }
        }

        $this->trips[] = $trip;
        $index = array_key_last($this->trips);
        $this->rememberStos($index);

        return $index;
    }

    /**
     * The same container can come back with other STOs, and that is another
     * trip. With an STO it already had, it is probably not.
     *
     * @param  OldTrip  $trip
     * @return array{trip: OldTrip, id: int}|null
     */
    private function sameCvAndSto(array $trip): ?array
    {
        $cv = Shipment::cleanCvRef($trip['values'][TableColumn::Cv->value]);

        foreach ($cv === '' ? [] : $trip['rows'] as $id) {
            foreach (array_keys($this->tripsOfSto[$this->stoOf($id)] ?? []) as $index) {
                $other = $this->trips[$index] ?? null;

                if ($other !== null && Shipment::cleanCvRef($other['values'][TableColumn::Cv->value]) === $cv) {
                    return ['trip' => $other, 'id' => $id];
                }
            }
        }

        return null;
    }

    private function rememberStos(int $index): void
    {
        foreach ($this->trips[$index]['rows'] as $id) {
            $this->tripsOfSto[$this->stoOf($id)][$index] = true;
        }
    }

    private function stoOf(int $id): string
    {
        return Str::lower($this->value($id, TableColumn::Sto->value));
    }

    /**
     * @return bool Whether this item was not in an earlier month.
     */
    private function addWaiting(int $id): bool
    {
        $match = $this->matches([$id], '', null)[$id] ?? null;

        if ($match === null) {
            return true;
        }

        $index = $this->earlier[$this->itemOf($id)][$match];

        if ($index === null) {
            $this->useInPlaceOf($match, $id);

            return false;
        }

        $this->note(OldDataResult::Unclear, __('This item is on container :other in :month, but has no container in a later month.', [
            'other' => $this->nameOf($this->trips[$index]),
            'month' => $this->monthName($this->trips[$index]['month']),
        ]), [$match, $id]);

        return true;
    }

    /**
     * The row of an earlier month with the same STO, DR, item and quantity.
     *
     * @param  list<int>  $ids
     * @param  string|null  $name  Rows of a named trip only match that trip. Null matches any.
     * @return array<int, int>
     */
    private function matches(array $ids, string $cv, ?string $name): array
    {
        $matches = [];

        foreach ($ids as $id) {
            $best = null;
            $bestScore = -1;
            $dr = Str::lower($this->value($id, TableColumn::Dr->value));

            foreach ($this->earlier[$this->itemOf($id)] ?? [] as $earlier => $index) {
                $earlierDr = Str::lower($this->value($earlier, TableColumn::Dr->value));
                $trip = $index === null ? null : $this->trips[$index];

                if (in_array($earlier, $matches, true)
                    || ($dr !== '' && $earlierDr !== '' && $dr !== $earlierDr)
                    || ($trip !== null && $name !== null && Str::lower($trip['name']) !== Str::lower($name))) {
                    continue;
                }

                $earlierCv = Shipment::cleanCvRef($trip['values'][TableColumn::Cv->value] ?? '');
                $score = ($dr === $earlierDr ? 1 : 0) + match (true) {
                    $earlierCv === '' => 2,
                    $earlierCv === Shipment::cleanCvRef($cv) => 4,
                    default => 0,
                };

                if ($score > $bestScore) {
                    [$best, $bestScore] = [$earlier, $score];
                }
            }

            if ($best !== null) {
                $matches[$id] = $best;
            }
        }

        return $matches;
    }

    /**
     * Whether the trip has exactly the items of an earlier one. The rows of a
     * container without a CV Ref. are separate at first, until a later file
     * gives the number they share.
     *
     * @param  OldTrip  $trip
     * @param  array<int, int>  $matches
     * @param  array<int, list<int>>  $earlierTrips
     */
    private function isCarriedOver(array $trip, array $matches, array $earlierTrips): bool
    {
        $found = array_map(fn (int $index): array => $this->trips[$index], array_keys($earlierTrips));
        $cvs = array_filter([
            Shipment::cleanCvRef($trip['values'][TableColumn::Cv->value]),
            ...array_map(fn (array $other): string => Shipment::cleanCvRef($other['values'][TableColumn::Cv->value]), $found),
        ]);
        $isOneTrip = count($found) === 1
            || (array_filter($found, fn (array $other): bool => $other['values'][TableColumn::Cv->value] !== '') === []
                && count(array_unique(array_column($found, 'month'))) === 1);

        return $found !== []
            && $isOneTrip
            && count(array_unique($cvs)) <= 1
            && count($matches) === count($trip['rows'])
            && count(array_merge(...$earlierTrips)) === count($trip['rows'])
            && count(array_merge(...array_column($found, 'rows'))) === count($trip['rows']);
    }

    /**
     * The trip stays in its first month, with what the later file adds.
     *
     * @param  list<int>  $others  Trips that turn out to be this one.
     * @param  OldTrip  $later
     * @param  array<int, int>  $matches
     */
    private function carryOver(int $index, array $others, array $later, array $matches): void
    {
        $trip = $this->trips[$index];

        foreach (array_diff($others, [$index]) as $other) {
            $trip = $this->merge($trip, $this->trips[$other]);
            array_push($trip['rows'], ...$this->trips[$other]['rows']);
            unset($this->trips[$other]);
        }

        $trip = $this->merge($trip, $later);

        foreach ($later['rows'] as $id) {
            if (isset($matches[$id])) {
                $this->useInPlaceOf($matches[$id], $id);
            }

            // Only a trip with a Container Group can get more items.
            if (! isset($matches[$id]) || $this->earlier[$this->itemOf($id)][$matches[$id]] === null) {
                $trip['rows'][] = $matches[$id] ?? $id;
            }
        }

        sort($trip['rows']);
        $this->trips[$index] = $trip;
        $this->rememberStos($index);

        foreach ($trip['rows'] as $id) {
            $this->earlier[$this->itemOf($id)][$id] = $index;
        }
    }

    /**
     * @param  OldTrip  $trip
     * @param  OldTrip  $later
     * @return OldTrip
     */
    private function merge(array $trip, array $later): array
    {
        foreach (self::TRIP_COLUMNS as $column) {
            $old = $trip['values'][$column];
            $new = $later['values'][$column];

            if ($column === TableColumn::Remarks->value) {
                $trip['values'][$column] = implode("\n", array_unique(array_filter([$old, $new])));
            } elseif ($old === '' || ($new !== '' && in_array($column, self::MOVING_COLUMNS, true))) {
                $trip['values'][$column] = $new === '' ? $old : $new;
            } elseif ($new !== '' && $this->comparable($column, $old) !== $this->comparable($column, $new)) {
                $this->note(OldDataResult::Unclear, __('Container :container has another :column in a later file: :old in :oldMonth and :new in :newMonth.', [
                    'container' => $this->nameOf($trip),
                    'column' => ReadOldFile::label($column),
                    'old' => $this->display($old),
                    'oldMonth' => $this->monthName($trip['month']),
                    'new' => $this->display($new),
                    'newMonth' => $this->monthName($later['month']),
                ]), [...$trip['rows'], ...$later['rows']]);
            }
        }

        return $trip;
    }

    /**
     * The details of a trip. Old files often have them on the first row only.
     *
     * @param  list<int>  $ids
     * @return array<string, string>
     */
    private function valuesOf(array $ids): array
    {
        $values = [];

        foreach (self::TRIP_COLUMNS as $column) {
            $written = [];

            foreach ($ids as $id) {
                $value = $this->value($id, $column);

                if ($value !== '') {
                    $written[$this->comparable($column, $value)] ??= $value;
                }
            }

            $values[$column] = $column === TableColumn::Remarks->value ? implode("\n", $written) : (string) reset($written);

            if (count($written) > 1 && $column !== TableColumn::Remarks->value) {
                $this->note(OldDataResult::Unclear, __('Container :container has more than one :column in :month: :values.', [
                    'container' => $this->value($ids[0], TableColumn::Cv->value) ?: $this->value($ids[0], ReadOldFile::GROUP),
                    'column' => ReadOldFile::label($column),
                    'month' => $this->monthName($this->rows[$ids[0]]['month']),
                    'values' => implode(', ', array_map($this->display(...), $written)),
                ]), $ids);
            }
        }

        return $values;
    }

    /**
     * @param  OldTrip  $trip
     */
    private function checkIsClear(array $trip): void
    {
        if ($trip['name'] === '' && $trip['values'][TableColumn::Cv->value] === '') {
            $this->note(OldDataResult::Unclear, __('This row has container details but no CV Ref., so it is not clear which rows are one container. Add a column named "Container Group" and write the same number on the rows of one container.'), $trip['rows']);
        }
    }

    private function useInPlaceOf(int $row, int $repeated): void
    {
        unset($this->earlier[$this->itemOf($repeated)][$repeated]);
        $this->same[$repeated] = $row;

        foreach (self::FOLLOWING_COLUMNS as $column) {
            if ($this->value($row, $column) === '') {
                $this->rows[$row]['values'][$column] = $this->value($repeated, $column);
            }
        }
    }

    private function value(int $id, string $column): string
    {
        return $this->rows[$id]['values'][$column];
    }

    private function itemOf(int $id): string
    {
        return Str::lower(implode('|', array_map(
            fn (TableColumn $column): string => $this->value($id, $column->value),
            [TableColumn::Sto, TableColumn::Item, TableColumn::Quantity],
        )));
    }

    private function sheetOf(int $id): string
    {
        return "{$this->rows[$id]['file']}|{$this->rows[$id]['sheet']}";
    }

    private function comparable(string $column, string $value): string
    {
        return $column === TableColumn::Cv->value ? Shipment::cleanCvRef($value) : Str::lower($value);
    }

    /**
     * @param  OldTrip  $trip
     */
    private function nameOf(array $trip): string
    {
        return $trip['values'][TableColumn::Cv->value] ?: ($trip['name'] ?: __('without a CV Ref.'));
    }

    private function monthName(string $month): string
    {
        return MonitoringPeriod::label($month);
    }

    private function display(string $value): string
    {
        return preg_match('/^\d{4}-\d\d-\d\d$/', $value) === 1 ? Carbon::parse($value)->format('M j, Y') : $value;
    }

    /**
     * @param  array<int, int>  $rows
     */
    private function note(OldDataResult $result, string $message, array $rows): void
    {
        $this->notes[] = ['result' => $result, 'message' => $message, 'rows' => array_values($rows)];
    }
}
