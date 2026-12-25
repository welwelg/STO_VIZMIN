<?php

namespace Tests;

use App\Models\Destination;
use App\Models\MonitoringPeriod;
use App\Models\SapImport;
use App\Models\Shipment;
use App\Models\ShipmentAllocation;
use App\Models\Sto;
use App\Models\StoDr;
use App\Models\StoItem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * STOs, trips and SAP files with made-up numbers.
 */
trait BuildsSapData
{
    private const array TITLES = ['STO #', 'DR #', 'CV Ref.', 'SD Ref.', 'Material', 'Quantity'];

    private function dr(string $stoNumber, ?string $drNumber): StoDr
    {
        $sto = Sto::firstWhere('sto_number', $stoNumber) ?? Sto::factory()->create([
            'sto_number' => $stoNumber,
            'destination_id' => Destination::query()->value('id') ?? Destination::factory(),
        ]);
        $dr = StoDr::factory()->for($sto)->create(['dr_number' => $drNumber]);
        StoItem::factory()->for($dr, 'dr')->create(['quantity' => 1000]);

        return $dr;
    }

    /**
     * @param  list<StoDr>  $drs
     * @param  array<string, mixed>  $attributes
     */
    private function trip(array $drs, array $attributes = [], string $month = '2026-12', int $quantity = 1): Shipment
    {
        $trip = Shipment::factory()->create([
            'branch_id' => $drs[0]->sto->destination->branch_id,
            ...$attributes,
            'monitoring_period_id' => MonitoringPeriod::forMonth($month)->id,
        ]);

        foreach ($drs as $dr) {
            ShipmentAllocation::factory()->for($trip)->for($dr->items()->firstOrFail(), 'item')->create(['quantity' => $quantity]);
        }

        return $trip->refresh();
    }

    /**
     * @param  list<list<mixed>>  $rows
     * @param  list<string>  $titles
     * @param  array<string, list<list<mixed>>>  $moreSheets  A name that starts with "-" is a hidden sheet.
     */
    private function upload(array $rows, array $titles = self::TITLES, ?int $hiddenLine = null, ?int $zeroFormatLine = null, array $moreSheets = []): SapImport
    {
        $path = $this->file($rows, $titles, $hiddenLine, $zeroFormatLine, $moreSheets);
        $this->post(route('sap.store'), ['file' => $this->copyOf($path)])->assertSessionHasNoErrors();

        return SapImport::latest('id')->firstOrFail();
    }

    private function copyOf(string $path): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('sap.xlsx', Storage::disk('local')->get($path));
    }

    /**
     * Text stays text and numbers stay numbers, as in a real file.
     *
     * @param  list<list<mixed>>  $rows
     * @param  list<string>  $titles
     * @param  array<string, list<list<mixed>>>  $moreSheets
     */
    private function file(array $rows, array $titles = self::TITLES, ?int $hiddenLine = null, ?int $zeroFormatLine = null, array $moreSheets = []): string
    {
        $workbook = new Spreadsheet;
        $this->write($workbook->getActiveSheet(), [$titles, ...$rows]);

        if ($hiddenLine !== null) {
            $workbook->getActiveSheet()->getRowDimension($hiddenLine)->setVisible(false);
        }

        if ($zeroFormatLine !== null) {
            $workbook->getActiveSheet()->getStyle("A{$zeroFormatLine}:B{$zeroFormatLine}")->getNumberFormat()->setFormatCode('0000000000');
        }

        foreach ($moreSheets as $name => $sheetRows) {
            $sheet = $workbook->createSheet()->setTitle(ltrim($name, '-'));
            $sheet->setSheetState(str_starts_with($name, '-') ? Worksheet::SHEETSTATE_HIDDEN : Worksheet::SHEETSTATE_VISIBLE);
            $this->write($sheet, $sheetRows);
        }

        Storage::disk('local')->makeDirectory('test-files');
        $path = 'test-files/'.fake()->uuid().'.xlsx';
        (new Xlsx($workbook))->save(Storage::disk('local')->path($path));

        return $path;
    }

    /**
     * @param  list<list<mixed>>  $rows
     */
    private function write(Worksheet $sheet, array $rows): void
    {
        foreach ($rows as $row => $values) {
            foreach ($values as $column => $value) {
                if ($value !== '') {
                    $sheet->setCellValueExplicit([$column + 1, $row + 1], $value, is_string($value) ? DataType::TYPE_STRING : DataType::TYPE_NUMERIC);
                }
            }
        }
    }
}
