<?php

namespace App\Models;

use App\Concerns\RecordsHistory;
use App\Enums\MonthStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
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
     * The status of a month, and whether this user may change it.
     *
     * @return array{month: string, label: string, status: string, isClosed: bool, canClose: bool}
     */
    public static function describe(string $month, User $user): array
    {
        $status = self::statusOf($month);

        return [
            'month' => $month,
            'label' => self::label($month),
            'status' => $status->label(),
            'isClosed' => $status === MonthStatus::Closed,
            'canClose' => $status !== MonthStatus::Upcoming && $user->can('close', self::class),
        ];
    }

    /**
     * The months that are over but still open, oldest first, to remind the one
     * who may close them. A month without trips has nothing to close.
     *
     * @return list<array{value: string, label: string}>
     */
    public static function toClose(User $user): array
    {
        if (! $user->can('close', self::class)) {
            return [];
        }

        return array_values(self::query()
            ->whereNull('closed_at')
            ->where('month', '<', now()->format('Y-m'))
            ->whereHas('shipments')
            ->orderBy('month')
            ->pluck('month')
            ->map(fn (string $month): array => ['value' => $month, 'label' => self::label($month)])
            ->all());
    }

    /**
     * The months for the filter of STO monitoring and the dispatch plan: those
     * with trips, and the one in use. A closed one leaves the list when all its
     * trips are delivered, and is then only in Closed months.
     *
     * @param  string|null  $shown  Always in the list. Null for all months.
     * @return list<array{value: string, label: string}>
     */
    public static function filterOptions(?string $shown): array
    {
        $closed = self::query()->whereNotNull('closed_at')->pluck('month');

        return array_values(self::query()
            ->whereHas('shipments')
            ->where(fn (Builder $query) => $query
                ->whereNull('closed_at')
                ->orWhereHas('shipments', fn (Builder $query) => $query->whereNull('delivered_date')))
            ->pluck('month')
            ->push(self::working(), $shown)
            ->filter()
            ->unique()
            ->sortDesc()
            ->map(fn (string $month): array => [
                'value' => $month,
                // The page itself says it when the month that is shown is closed.
                'label' => $month !== $shown && $closed->contains($month)
                    ? __(':month (closed)', ['month' => self::label($month)])
                    : self::label($month),
            ])
            ->all());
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
