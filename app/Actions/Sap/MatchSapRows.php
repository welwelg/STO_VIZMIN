<?php

namespace App\Actions\Sap;

use App\Enums\SapMatchResult;
use App\Models\Shipment;
use App\Models\Sto;
use App\Models\StoDr;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Compares every row of a SAP file with the system, by STO # first and then by
 * DR #. It changes nothing, and it never picks for the user: when more than one
 * answer is possible, the row says so. A DR to follow helps to find the trip, but
 * its number is always entered by hand.
 *
 * @phpstan-import-type SapRow from ReadSapRows
 *
 * The SD Ref. in SAP is the one of the first leg. The second one is entered by
 * hand, so it is never compared.
 *
 * @phpstan-type SapValues array{cv_ref: string|null, sd_ref: string|null}
 * @phpstan-type SapMatch array{
 *     result: SapMatchResult, reason: string|null, old_values: SapValues, new_values: SapValues, asks_trip: bool,
 *     sto_id: int|null, sto_dr_id: int|null, shipment_id: int|null, other_shipment_id: int|null
 * }
 */
class MatchSapRows
{
    private const int STOS_AT_A_TIME = 500;

    /** The length of the columns that keep these numbers. */
    private const int MAX_LENGTH = 50;

    /**
     * @param  list<SapRow>  $rows
     * @param  Closure(int): void  $onProgress  Gets the number of rows done.
     * @return list<SapMatch> In the order of the rows.
     */
    public function handle(array $rows, Closure $onProgress): array
    {
        $matches = [];

        $groups = collect($rows)->groupBy(fn (array $row): string => $this->key($row['sto']), preserveKeys: true);

        foreach ($groups->chunk(self::STOS_AT_A_TIME) as $chunk) {
            $stos = $this->stos($chunk);
            $drOwners = $this->drOwners($chunk);

            foreach ($chunk as $key => $stoRows) {
                $matches += $this->matchSto($stos->get($key), $stoRows, $drOwners);
            }

            $onProgress(count($matches));
        }

        ksort($matches);

        return $this->askAboutOtherTrips($rows, $this->stopSharedTrips($rows, $matches));
    }

    private function key(string $number): string
    {
        return Str::upper($number);
    }

    /**
     * @param  Collection<array-key, Collection<int, SapRow>>  $groups
     * @return Collection<array-key, Sto>
     */
    private function stos(Collection $groups): Collection
    {
        return Sto::query()
            ->whereIn('sto_number', $this->numbers($groups, 'sto'))
            ->with('drs.items.allocations.shipment')
            ->get()
            ->toBase()
            ->keyBy(fn (Sto $sto): string => $this->key($sto->sto_number));
    }

    /**
     * The STO that has each DR # now. A DR # is never on two STOs.
     *
     * @param  Collection<array-key, Collection<int, SapRow>>  $groups
     * @return array<array-key, int>
     */
    private function drOwners(Collection $groups): array
    {
        $owners = [];

        foreach (array_chunk($this->numbers($groups, 'dr'), 1000) as $numbers) {
            foreach (StoDr::query()->whereIn('dr_number', $numbers)->get(['dr_number', 'sto_id']) as $dr) {
                $owners[$this->key((string) $dr->dr_number)] = $dr->sto_id;
            }
        }

        return $owners;
    }

    /**
     * Always as text. A number would make MySQL ignore the zeros at the front.
     *
     * @param  Collection<array-key, Collection<int, SapRow>>  $groups
     * @param  'sto'|'dr'  $field
     * @return list<string>
     */
    private function numbers(Collection $groups, string $field): array
    {
        return array_values($groups->flatten(1)
            ->map(fn (array $row): string => $row[$field])
            ->filter(fn (string $number): bool => $number !== '')
            ->uniqueStrict()
            ->all());
    }

    /**
     * @param  Collection<int, SapRow>  $rows  All rows of one STO.
     * @param  array<array-key, int>  $drOwners
     * @return array<int, SapMatch>
     */
    private function matchSto(?Sto $sto, Collection $rows, array $drOwners): array
    {
        $stoCvs = $this->cvs($rows);
        $drCvs = $rows->groupBy(fn (array $row): string => $this->key($row['dr']))->map($this->cvs(...));
        $drs = collect($sto->drs ?? [])->keyBy(fn (StoDr $dr): string => $this->key((string) $dr->dr_number));
        $drsToFollow = collect($sto->drs ?? [])->whereNull('dr_number')->values();
        $newDrs = $drCvs->keys()
            ->map(strval(...))
            ->filter(fn (string $dr): bool => $dr !== '' && ! $drs->has($dr) && ! isset($drOwners[$dr]));

        return $rows->map(function (array $row) use ($sto, $stoCvs, $drCvs, $drs, $drsToFollow, $newDrs): array {
            $cv = Shipment::cleanCvRef($row['cv']);
            $drKey = $this->key($row['dr']);

            if ($sto === null || $cv === '' || $this->isTooLong($row)) {
                return $this->match($row, SapMatchResult::Unmatched, match (true) {
                    $row['sto'] === '' => __('The STO # is blank.'),
                    $sto === null => __('This STO is not in the system.'),
                    $cv === '' => __('SAP has no CV for this row yet.'),
                    default => __('A number is longer than :count characters.', ['count' => self::MAX_LENGTH]),
                }, $sto);
            }

            $dr = $row['dr'] === '' ? null : $drs->get($drKey);
            $isNewDr = $drsToFollow->isNotEmpty() && $newDrs->containsStrict($drKey);

            // One new number and one DR to follow can only be the same DR.
            if ($isNewDr && $newDrs->count() === 1 && $drsToFollow->count() === 1) {
                $dr = $drsToFollow->first();
            }

            $isUnknownDr = $row['dr'] !== '' && $dr === null && ! $isNewDr;

            if ($isUnknownDr && count($stoCvs) > 1) {
                return $this->match($row, SapMatchResult::Unmatched, __('DR :dr is not under this STO in the system, and SAP has several CVs for the STO.', [
                    'dr' => $row['dr'],
                ]), $sto);
            }

            return $this->matchTrip(
                $row,
                $sto,
                $dr,
                // One CV for the whole STO needs no DR. Several CVs do.
                count($stoCvs) === 1 || $dr === null ? $stoCvs : $drCvs->get($drKey, []),
                match (true) {
                    $isNewDr => "The DR is to follow in the system, and SAP has {$row['dr']}.",
                    $isUnknownDr => "Matched by STO # only, because DR {$row['dr']} is not under this STO in the system.",
                    default => null,
                },
            );
        })->all();
    }

    /**
     * @param  SapRow  $row
     * @param  list<string>  $cvs  Every CV that SAP has for the same STO or DR.
     * @return SapMatch
     */
    private function matchTrip(array $row, Sto $sto, ?StoDr $dr, array $cvs, ?string $note): array
    {
        $cv = Shipment::cleanCvRef($row['cv']);
        $trips = ($dr === null ? $sto->drs : collect([$dr]))
            ->flatMap(fn (StoDr $dr) => $dr->items->flatMap(fn ($item) => $item->allocations->pluck('shipment')))
            ->filter()
            ->unique('id')
            ->sortByDesc('id')
            ->values();
        $trip = $trips->count() === 1 ? $trips->first() : null;
        $result = fn (SapMatchResult $result, ?string $reason, ?Shipment $trip = null): array => $this->match(
            $row, $result, $reason, $sto, $dr, $trip,
        );

        // Containers that were divided before are all saved already.
        if (array_diff($cvs, $trips->pluck('cv_ref_clean')->all()) === []) {
            $trip = $trips->first(fn (Shipment $trip): bool => $trip->cv_ref_clean === $cv);
        } elseif (count($cvs) > 1 && $dr === null && $row['dr'] !== '') {
            return $result(SapMatchResult::MultipleMatch, $this->sentences(
                $note,
                __('SAP has :count CVs for this STO.', ['count' => count($cvs)]),
                __('Enter the DR # on the STO first, or choose the container here.'),
            ), $trip);
        } elseif (count($cvs) > 1) {
            return $result(SapMatchResult::MultipleMatch, $row['dr'] === ''
                ? __('SAP has :count CVs for this STO, and this row has no DR.', ['count' => count($cvs)])
                : __('SAP has :count CVs for this STO and DR. Enter the quantity for each container.', ['count' => count($cvs)]), $trip);
        } elseif ($trips->count() > 1) {
            return $result(SapMatchResult::MultipleMatch, __('This is loaded on :count containers in the system. Choose the one that gets this CV.', [
                'count' => $trips->count(),
            ]));
        }

        if ($trip === null) {
            return [
                ...$result(SapMatchResult::Matched, $this->sentences(
                    $note, __('This is not loaded on a container in the system yet.'),
                )),
                'asks_trip' => true,
            ];
        }

        $differs = array_filter([
            'CV Ref.' => $trip->cv_ref_clean !== null && $trip->cv_ref_clean !== $cv,
            'SD Ref. (1st leg)' => $trip->first_leg_sd_ref !== null && $row['sd'] !== '' && $this->key($trip->first_leg_sd_ref) !== $this->key($row['sd']),
        ]);
        $isFilled = $trip->cv_ref_clean !== null && ($trip->first_leg_sd_ref !== null || $row['sd'] === '');

        return match (true) {
            $differs !== [] => $result(SapMatchResult::Conflict, $this->sentences($note, __('The saved :fields is different.', [
                'fields' => implode(' and ', array_keys($differs)),
            ])), $trip),
            $isFilled => $result(SapMatchResult::NoChange, $note, $trip),
            default => $result(SapMatchResult::Matched, $note, $trip),
        };
    }

    /**
     * A container has one CV and one SD Ref. of the first leg. When the file
     * gives one trip more than that, the user must split it first.
     *
     * @param  list<SapRow>  $rows
     * @param  array<int, SapMatch>  $matches
     * @return array<int, SapMatch>
     */
    private function stopSharedTrips(array $rows, array $matches): array
    {
        $trips = collect($matches)
            ->whereNotNull('shipment_id')
            ->map(fn (array $match, int $index): array => [
                'trip' => $match['shipment_id'],
                'cv' => Shipment::cleanCvRef($rows[$index]['cv']),
                'sd' => $this->key($rows[$index]['sd']),
            ])
            ->groupBy('trip')
            ->map(fn (Collection $trip): array => [
                'CVs' => $trip->pluck('cv')->uniqueStrict()->count(),
                'SD Refs. (1st leg)' => $trip->pluck('sd')->reject('')->uniqueStrict()->count(),
            ]);

        foreach ($matches as $index => $match) {
            if (! in_array($match['result'], SapMatchResult::clear(), true)) {
                continue;
            }

            $several = array_filter($trips->get($match['shipment_id'], []), fn (int $count): bool => $count > 1);

            if ($several !== []) {
                // A conflict stays one, but SAP cannot win with two values.
                if ($match['result'] === SapMatchResult::Conflict) {
                    $matches[$index]['asks_trip'] = true;
                } else {
                    $matches[$index]['result'] = SapMatchResult::MultipleMatch;
                }

                $matches[$index]['reason'] = $this->sentences($match['reason'], __('SAP has several :what for container :trip.', [
                    'what' => implode(' and ', array_keys($several)),
                    'trip' => $match['shipment_id'],
                ]));
            }
        }

        return $matches;
    }

    /**
     * The same container can return in a later month, or two STOs can share it.
     * When another open trip has the CV, or gets it from this file too, the
     * user says whether they are the same trip.
     *
     * @param  list<SapRow>  $rows
     * @param  array<int, SapMatch>  $matches
     * @return list<SapMatch>
     */
    private function askAboutOtherTrips(array $rows, array $matches): array
    {
        $changes = collect($matches)->filter(fn (array $match): bool => $match['result']->hasChange());
        $cvs = $changes->map(fn (array $match, int $index): string => Shipment::cleanCvRef($rows[$index]['cv']));
        $openTrips = $cvs->uniqueStrict()->chunk(1000)
            ->flatMap(fn (Collection $some) => Shipment::query()
                ->whereIn('cv_ref_clean', array_map(strval(...), $some->values()->all()))
                ->whereNull('delivered_date')
                ->with('allocations.item.dr:id,sto_id')
                ->orderByDesc('id')
                ->get())
            ->groupBy('cv_ref_clean');
        $tripsInFile = $changes
            ->map(fn (array $match, int $index): array => ['cv' => $cvs[$index], 'trip' => $match['shipment_id']])
            ->whereNotNull('trip')
            ->groupBy('cv')
            ->map(fn (Collection $trips): Collection => $trips->pluck('trip')->unique()->sortDesc()->values());

        foreach ($changes as $index => $match) {
            // Containers of a divided STO are not another trip for its own rows.
            $other = $openTrips->get($cvs[$index], collect())->first(fn (Shipment $trip): bool => $trip->id !== $match['shipment_id']
                && ($match['result'] !== SapMatchResult::MultipleMatch || $match['shipment_id'] !== null || ! $trip->allocations->contains('item.dr.sto_id', $match['sto_id'])));
            $otherInFile = $tripsInFile->get($cvs[$index], collect())->first(fn (int $trip): bool => $trip !== $match['shipment_id']);

            if ($other === null && $otherInFile === null) {
                continue;
            }

            $match['asks_trip'] = true;
            $match['other_shipment_id'] = $other->id ?? $otherInFile;
            $match['reason'] = $this->sentences($match['reason'], $other === null
                ? __('SAP also gives this CV to container :trip. Is it the same trip?', ['trip' => $otherInFile])
                : __('This CV is already on open container :trip. Is it the same trip or a new one?', ['trip' => $other->id]));
            $matches[$index] = $match;
        }

        return array_values($matches);
    }

    /**
     * @param  Collection<int, SapRow>  $rows
     * @return list<string>
     */
    private function cvs(Collection $rows): array
    {
        return array_values($rows
            ->map(fn (array $row): string => Shipment::cleanCvRef($row['cv']))
            ->reject('')
            ->uniqueStrict()
            ->all());
    }

    /**
     * @param  SapRow  $row
     */
    private function isTooLong(array $row): bool
    {
        return max(array_map(Str::length(...), [$row['dr'], $row['cv'], $row['sd']])) > self::MAX_LENGTH;
    }

    private function sentences(?string ...$sentences): ?string
    {
        return implode(' ', array_filter($sentences)) ?: null;
    }

    /**
     * @param  SapRow  $row
     * @return SapMatch
     */
    private function match(
        array $row,
        SapMatchResult $result,
        ?string $reason,
        ?Sto $sto,
        ?StoDr $dr = null,
        ?Shipment $trip = null,
    ): array {
        return [
            'result' => $result,
            'reason' => $reason,
            'old_values' => ['cv_ref' => $trip?->cv_ref, 'sd_ref' => $trip?->first_leg_sd_ref],
            'new_values' => ['cv_ref' => $row['cv'] ?: null, 'sd_ref' => $row['sd'] ?: null],
            'asks_trip' => false,
            'sto_id' => $sto?->id,
            'sto_dr_id' => $dr?->id,
            'shipment_id' => $trip?->id,
            'other_shipment_id' => null,
        ];
    }
}
