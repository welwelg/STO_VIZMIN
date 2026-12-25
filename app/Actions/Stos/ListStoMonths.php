<?php

namespace App\Actions\Stos;

use App\Models\Sto;
use App\Models\User;
use Carbon\CarbonImmutable;

class ListStoMonths
{
    /**
     * The months this user has STOs in, newest first, with the current and the
     * selected month always included. STOs without a date come last.
     *
     * @return list<array{value: string, label: string}>
     */
    public function handle(User $user, string $selected): array
    {
        $dates = Sto::query()->visibleTo($user)->toBase()->distinct()->pluck('sto_date');

        $months = collect([now()->format('Y-m'), $selected === Sto::NO_DATE ? '' : $selected])
            ->concat($dates->map(fn (?string $date): string => substr((string) $date, 0, 7)))
            ->filter()
            ->unique()
            ->sortDesc()
            ->map(fn (string $month): array => [
                'value' => $month,
                'label' => CarbonImmutable::createFromFormat('!Y-m', $month)->format('F Y'),
            ]);

        if ($dates->containsStrict(null) || $selected === Sto::NO_DATE) {
            $months->push(['value' => Sto::NO_DATE, 'label' => __('No STO date')]);
        }

        return array_values($months->all());
    }
}
