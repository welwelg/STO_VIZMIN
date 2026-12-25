<?php

namespace App\Jobs;

use App\Actions\Sap\FindSapColumns;
use App\Actions\Sap\MatchSapRows;
use App\Actions\Sap\ReadSapRows;
use App\Actions\Sap\RecheckSapRows;
use App\Enums\SapField;
use App\Enums\SapImportStatus;
use App\Models\SapImport;
use App\Models\SapImportRow;
use App\Models\Shipment;
use DomainException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Reads an uploaded SAP file and compares each row with the system. It only
 * writes to the tables of the upload.
 *
 * @phpstan-import-type SapRow from ReadSapRows
 * @phpstan-import-type SapMatch from MatchSapRows
 */
class ReadSapFile implements ShouldQueue
{
    use Queueable;

    /** A file that fails once fails again. The user can upload it again. */
    public int $tries = 1;

    /** Must stay below retry_after in config/queue.php. */
    public int $timeout = 300;

    public bool $failOnTimeout = true;

    /** The upload can be removed while it waits. */
    public bool $deleteWhenMissingModels = true;

    public function __construct(public SapImport $sapImport) {}

    public function handle(FindSapColumns $findColumns, ReadSapRows $readRows, MatchSapRows $matchRows, RecheckSapRows $recheckRows): void
    {
        $sapImport = $this->sapImport;
        $sapImport->update(['status' => SapImportStatus::Reading]);

        // The file is the same, and what was decided must stay.
        if ($sapImport->hasDecisions()) {
            $sapImport->update(['total_rows' => $sapImport->rows()->count()]);
            $recheckRows->handle($sapImport);
            $sapImport->update(['status' => SapImportStatus::Ready, 'finished_at' => now()]);

            return;
        }

        try {
            $rows = $this->read($findColumns, $readRows);
        } catch (DomainException $exception) {
            $this->stop($exception->getMessage());

            return;
        } catch (Throwable $exception) {
            report($exception);
            $this->failed($exception);

            return;
        }

        if ($rows === null) {
            $sapImport->update(['status' => SapImportStatus::NeedsColumns]);

            return;
        }

        $sapImport->update(['total_rows' => count($rows)]);

        $matches = $matchRows->handle($rows, function (int $done) use ($sapImport): void {
            $sapImport->update(['checked_rows' => $done]);
        });

        $this->save($rows, $matches);
    }

    /**
     * @return list<SapRow>|null Null when the user must choose the columns first.
     *
     * @throws DomainException With a message for the user.
     */
    private function read(FindSapColumns $findColumns, ReadSapRows $readRows): ?array
    {
        $sapImport = $this->sapImport;

        // The user chose the columns of this table, so it is not searched again.
        if ($sapImport->mapping === null || $sapImport->sheet === null) {
            $layout = $sapImport->readFile($findColumns->handle(...));
            $mapping = $findColumns->suggest($layout['columns']);
            $isMissing = fn (SapField $field): bool => $field->isRequired() && ! isset($mapping[$field->value]);

            $sapImport->update([
                'sheet' => $layout['sheet'],
                'other_sheets' => $layout['otherSheets'],
                'title_row' => $layout['titleRow'],
                'columns' => $layout['columns'],
            ]);

            if (array_any(SapField::cases(), $isMissing)) {
                return null;
            }

            $sapImport->update(['mapping' => $mapping]);
        }

        $rows = $sapImport->readFile(fn (string $path): array => $readRows->handle(
            $path,
            (string) $sapImport->sheet,
            (int) $sapImport->title_row,
            $sapImport->mapping ?? [],
        ));

        if ($rows === []) {
            throw new DomainException(__('No rows with an STO #, DR # or CV Ref. were found below the titles.'));
        }

        return $rows;
    }

    public function failed(?Throwable $exception): void
    {
        if ($this->sapImport->hasDecisions()) {
            $this->sapImport->update([
                'status' => SapImportStatus::Ready,
                'error' => __('The rows could not be compared again. They show the last comparison.'),
            ]);

            return;
        }

        $this->stop(__('This file could not be read. Upload it again. If it fails again, open it in Excel and save it as .xlsx first.'));
    }

    private function stop(string $error): void
    {
        $this->sapImport->update(['status' => SapImportStatus::Failed, 'error' => $error, 'finished_at' => now()]);
    }

    /**
     * Replaces the rows of an earlier reading, all together or not at all.
     *
     * @param  list<SapRow>  $rows
     * @param  list<SapMatch>  $matches
     */
    private function save(array $rows, array $matches): void
    {
        DB::transaction(function () use ($rows, $matches): void {
            $sapImport = SapImport::query()->lockForUpdate()->find($this->sapImport->id);

            // The user removed the upload in the meantime.
            if ($sapImport === null) {
                return;
            }

            $sapImport->rows()->delete();

            foreach (array_chunk($rows, 500, preserve_keys: true) as $chunk) {
                SapImportRow::query()->insert(array_map(fn (array $row, int $index): array => [
                    ...$matches[$index],
                    'result' => $matches[$index]['result']->value,
                    'old_values' => json_encode($matches[$index]['old_values'], JSON_THROW_ON_ERROR),
                    'new_values' => json_encode($matches[$index]['new_values'], JSON_THROW_ON_ERROR),
                    'sap_import_id' => $sapImport->id,
                    'line' => $row['line'],
                    'sto_number' => $row['sto'] ?: null,
                    'dr_number' => $row['dr'] ?: null,
                    'cv_ref' => $row['cv'] ?: null,
                    'cv_ref_clean' => Shipment::cleanCvRef($row['cv']) ?: null,
                    'sd_ref' => $row['sd'] ?: null,
                    'item_code' => $row['item'] ?: null,
                    'quantity' => $row['quantity'] ?: null,
                ], $chunk, array_keys($chunk)));
            }

            $sapImport->update(['status' => SapImportStatus::Ready, 'finished_at' => now()]);
        });
    }
}
