<?php

namespace App\Exports;

use App\Actions\OldData\CompareOldData;
use App\Actions\OldData\PlanOldData;
use App\Enums\TableColumn;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * What the import of old data did, or would do: the problems to decide, every
 * row with its result, and the totals next to those of the system.
 *
 * @phpstan-import-type OldDataPlan from PlanOldData
 * @phpstan-import-type ComparedTotal from CompareOldData
 */
class OldDataReport implements Export, WithMultipleSheets
{
    /**
     * @param  OldDataPlan  $plan
     * @param  list<ComparedTotal>  $totals
     */
    public function __construct(private array $plan, private array $totals) {}

    /**
     * @return list<OldDataSheet>
     */
    public function sheets(): array
    {
        return [
            new OldDataSheet('Problems', ['Result' => 12, 'Problem' => 90, 'File' => 34, 'Sheet' => 18, 'Rows' => 40], $this->problems()),
            new OldDataSheet('Rows', [
                'Result' => 12, 'File' => 34, 'Sheet' => 18, 'Row' => 8, 'Month' => 10, 'STO #' => 14, 'DR #' => 14, 'Item Code' => 16,
                'STO Qty' => 10, 'CV Ref.' => 18, 'Problem' => 90,
            ], $this->rows()),
            new OldDataSheet('Totals', [
                'Month' => 10, 'Source Plant' => 16, 'Destination' => 16, 'Excel trips' => 12, 'System trips' => 13, 'Trips difference' => 16,
                'Excel qty' => 12, 'System qty' => 12, 'Qty difference' => 15,
            ], array_map(fn (array $total): array => [
                $total['month'], $total['plant'], $total['destination'],
                $total['fileTrips'], $total['systemTrips'], $total['systemTrips'] - $total['fileTrips'],
                $total['fileQuantity'], $total['systemQuantity'], $total['systemQuantity'] - $total['fileQuantity'],
            ], $this->totals)),
        ];
    }

    /**
     * @return list<list<string|null>>
     */
    private function problems(): array
    {
        $lines = [];

        foreach (['stops' => 'Stops', 'warnings' => 'Warning'] as $kind => $label) {
            foreach ($this->plan[$kind] as $note) {
                $lines[] = [$label, $note['message'], $note['file'], null, null];
            }
        }

        foreach ($this->plan['notes'] as $note) {
            foreach (collect($note['rows'])->groupBy(fn (int $id): string => "{$this->plan['rows'][$id]['file']}|{$this->plan['rows'][$id]['sheet']}") as $ids) {
                $row = $this->plan['rows'][$ids[0]];
                $lines[] = [
                    $note['result']?->label() ?? 'Warning', $note['message'], $row['file'], $row['sheet'],
                    $ids->map(fn (int $id): int => $this->plan['rows'][$id]['line'])->implode(', '),
                ];
            }
        }

        return $lines;
    }

    /**
     * @return list<list<int|string|null>>
     */
    private function rows(): array
    {
        $messages = [];

        foreach ($this->plan['notes'] as $note) {
            foreach ($note['rows'] as $id) {
                $messages[$id][] = $note['message'];
            }
        }

        $lines = [];

        foreach ($this->plan['rows'] as $id => $row) {
            $result = $this->plan['results'][$id];
            $value = fn (TableColumn $column): string => $row['values'][$column->value];
            $quantity = $value(TableColumn::Quantity);

            $lines[] = [
                $result->label(), $row['file'], $row['sheet'], $row['line'], $row['month'],
                $value(TableColumn::Sto), $value(TableColumn::Dr), $value(TableColumn::Item),
                ctype_digit($quantity) ? (int) $quantity : $quantity,
                $value(TableColumn::Cv),
                isset($messages[$id]) ? implode("\n", $messages[$id]) : $result->reason(),
            ];
        }

        return $lines;
    }
}
