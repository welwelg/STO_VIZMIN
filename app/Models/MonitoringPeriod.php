<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One month of monitoring. A trip stays in its own month, also when it is
 * finished later.
 *
 * @property int $id
 * @property string $month Such as "2026-12".
 */
#[Fillable(['month'])]
class MonitoringPeriod extends Model
{
    /**
     * @return HasMany<Shipment, $this>
     */
    public function shipments(): HasMany
    {
        return $this->hasMany(Shipment::class);
    }

    public static function forMonth(string $month): self
    {
        return self::query()->createOrFirst(['month' => $month]);
    }

    /**
     * The months as the options of a select field, newest first. The current
     * month and the given ones are always included.
     *
     * @param  list<string>  $alsoMonths
     * @return list<array{value: string, label: string}>
     */
    public static function options(array $alsoMonths = []): array
    {
        return array_values(self::query()->pluck('month')
            ->push(now()->format('Y-m'), ...$alsoMonths)
            ->unique()
            ->sortDesc()
            ->map(fn (string $month): array => ['value' => $month, 'label' => self::label($month)])
            ->all());
    }

    public static function label(string $month): string
    {
        return CarbonImmutable::createFromFormat('!Y-m', $month)->format('F Y');
    }
}
