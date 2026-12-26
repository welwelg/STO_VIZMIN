<?php

namespace App\Models;

use App\Concerns\RecordsHistory;
use App\Enums\MonthStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One month of monitoring. A trip stays in its own month, also when it is
 * finished later.
 *
 * @property int $id
 * @property string $month Such as "2026-12".
 * @property Carbon|null $closed_at When someone closed it. Its trips and quantities then stay as they are.
 */
#[Fillable(['month'])]
class MonitoringPeriod extends Model
{
    use RecordsHistory;

    /**
     * A month is added by itself with its first trip, so only closing and
     * reopening it are in the history.
     *
     * @var list<string>
     */
    protected static array $recordEvents = ['updated'];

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
     * The month to work in, on STO monitoring and the dispatch plan alike: the
     * current one, or the next one after it is closed.
     */
    public static function working(): string
    {
        $month = now()->startOfMonth();
        $closed = self::query()->whereNotNull('closed_at')->where('month', '>=', $month->format('Y-m'))->pluck('month');

        while ($closed->contains($month->format('Y-m'))) {
            $month = $month->addMonth();
        }

        return $month->format('Y-m');
    }

    public static function statusOf(string $month): MonthStatus
    {
        return match (true) {
            self::query()->where('month', $month)->whereNotNull('closed_at')->exists() => MonthStatus::Closed,
            $month > now()->format('Y-m') => MonthStatus::Upcoming,
            default => MonthStatus::Active,
        };
    }

    /**
     * The same as options(), without the closed months. For a trip to be in.
     *
     * @param  list<string>  $alsoMonths
     * @return list<array{value: string, label: string}>
     */
    public static function openOptions(array $alsoMonths = []): array
    {
        $closed = self::query()->whereNotNull('closed_at')->pluck('month')->all();

        return array_values(array_filter(
            self::options($alsoMonths),
            fn (array $month): bool => ! in_array($month['value'], $closed, true),
        ));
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

    public function historyLabel(): string
    {
        return self::label($this->month);
    }

    /**
     * @return list<string>
     */
    protected function historyAttributes(): array
    {
        return ['closed_at'];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['closed_at' => 'datetime'];
    }
}
