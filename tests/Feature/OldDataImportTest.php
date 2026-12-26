<?php

namespace Tests\Feature;

use App\Enums\TableColumn;
use App\Models\Activity;
use App\Models\Product;
use App\Models\Shipment;
use App\Models\ShipmentAllocation;
use App\Models\Sto;
use App\Models\StoItem;
use App\Models\User;
use Database\Seeders\BranchSeeder;
use Database\Seeders\MasterDataSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\PendingCommand;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class OldDataImportTest extends TestCase
{
    use RefreshDatabase;

    private const string QUESTION = 'Save %d containers to the database ":memory:"? Make a backup first.';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-25 09:00:00');
        Storage::fake('local');
        $this->seed([BranchSeeder::class, MasterDataSeeder::class, RolesAndPermissionsSeeder::class]);
        $this->admin = User::factory()->create(['email' => 'admin@example.com'])->assignRole('admin');
    }

    public function test_the_first_run_saves_nothing_and_reports_every_row()
    {
        $this->file('Monitoring December 2026', [
            $this->row(),
            $this->row(['sto' => 'STO-2', 'dr' => 'DR-2', 'plant' => 'KALAWAN', 'cv' => 'CV 2']),
        ]);

        $output = $this->runImport();

        $this->assertStringContainsString('"KALAWAN" is not an active Source Plant in Master data. Is it Kalawaan?', $output);
        $this->assertStringContainsString('Nothing was saved.', $output);
        $this->assertSame([0, 0, 0], [Sto::count(), Shipment::count(), Product::count()]);
        $this->assertSame([
            ['Add', 2, 'STO-1', null],
            ['Rejected', 3, 'STO-2', '"KALAWAN" is not an active Source Plant in Master data. Is it Kalawaan?'],
        ], array_map(fn (array $row): array => [$row[0], $row[3], $row[5], str_contains($row[10], 'KALAWAN') ? explode("\n", $row[10])[0] : null], $this->report('Rows')));
    }

    public function test_saving_adds_the_trips_with_their_items_dates_and_month()
    {
        $details = [
            'line' => 'everbest', 'vessel' => 'MV ONE', 'etd' => '2026-11-10', 'latestEtd' => '2026-11-12', 'atd' => '2026-11-12',
            'ata' => '2026-11-15', 'pier' => 'AT DESTINATION PORT', 'warehouse' => 'DISPATCHED', 'dispatched' => '2026-11-09',
            'mode' => 'PIER TO PIER', 'plate' => 'ABC 123', 'trips' => 1,
        ];
        $this->file('Monitoring', [
            $this->row(['item' => 'A', 'quantity' => 600, 'cv' => 'SUDU 09833-9', 'weeks' => 5.84, 'rdd' => 'Earliest ETA', ...$details]),
            // The details are only on the first row of the container.
            $this->row(['item' => 'A', 'quantity' => 600, 'cv' => 'SUDU098339']),
            $this->row(['sto' => 'STO-2', 'dr' => 'TO FOLLOW', 'item' => 'B', 'quantity' => 50, 'cv' => 'SUDU 09833-9']),
            $this->row(['sto' => 'STO-3', 'dr' => 'DR-3', 'item' => 'B', 'quantity' => 70, 'cv' => '']),
        ], sheet: 'NOV 2026');

        $this->save(1);

        $trip = Shipment::with('period', 'shippingLine', 'pierStatus', 'warehouseStatus', 'shipmentMode', 'allocations.item.dr.sto')->sole();
        $this->assertSame(
            ['2026-11', 'SUDU 09833-9', 'EVERBEST', 'MV ONE', 'AT DESTINATION PORT', 'DISPATCHED', 'Pier to Pier', 'ABC 123'],
            [$trip->period->month, $trip->cv_ref, $trip->shippingLine->name, $trip->vessel, $trip->pierStatus->name, $trip->warehouseStatus->name, $trip->shipmentMode->name, $trip->plate_number],
        );
        $this->assertSame(
            ['2026-11-10', '2026-11-12', '2026-11-12', '2026-11-15', null],
            array_map(fn (string $field): ?string => $trip->$field?->format('Y-m-d'), ['etd', 'latest_etd', 'atd', 'ata_port', 'discharged_date']),
        );
        $this->assertSame(
            [['STO-1', 'DR-1', 600, 'PRIMARY'], ['STO-1', 'DR-1', 600, 'PRIMARY'], ['STO-2', null, 50, 'CO_LOAD']],
            $trip->allocations->map(fn (ShipmentAllocation $load): array => [$load->item->dr->sto->sto_number, $load->item->dr->dr_number, $load->quantity, $load->load_type->value])->all(),
        );
        $this->assertSame(['5.84', 'Earliest ETA'], [StoItem::orderBy('id')->first()->weeks_cover, Sto::firstWhere('sto_number', 'STO-1')->critical_rdd]);
        $this->assertTrue(Sto::firstWhere('sto_number', 'STO-3')->allocations()->doesntExist());
        $this->assertContains('This container of an earlier month has no delivered date, so it stays open and is carried over to this month.', array_column($this->report('Problems'), 1));
        $this->assertSame([['2026-11', 'Kalawaan', 'ADSIA CEBU', 1, 1, 0, 1250, 1250, 0]], $this->report('Totals'));
    }

    public function test_imported_records_can_be_recognized_in_the_history()
    {
        $this->file('December 2026', [$this->row()]);

        $this->save(1);

        $this->assertSame(['old-data'], Activity::query()->where('causer_id', $this->admin->id)->distinct()->pluck('log_name')->all());
        $this->assertSame('Imported from the old Excel file December 2026.xlsx, sheet Sheet1, row 2', Shipment::sole()->events()->first()->description);
        $this->actingAs($this->admin)->get(route('admin.history.index'))->assertInertia(fn ($page) => $page
            ->where('entries.data.0.isOldData', true)
            ->where('entries.data.0.user', $this->admin->name));
    }

    public function test_a_second_run_adds_only_what_was_corrected()
    {
        $good = $this->row();
        $wrong = $this->row(['sto' => 'STO-2', 'dr' => 'DR-2', 'cv' => 'CV 2', 'destination' => 'NOWHERE']);
        $this->file('December 2026', [$good, $wrong]);
        $this->save(1);

        $this->file('December 2026', [$good, [...$wrong, 'destination' => 'ILOILO']]);
        $this->save(1);

        $this->assertSame(['STO-1', 'STO-2'], Sto::orderBy('id')->pluck('sto_number')->all());
        $this->assertSame([2, 2], [Shipment::count(), StoItem::count()]);

        $output = $this->runImport(['--save' => true]);
        $this->assertStringContainsString('There is nothing to add.', $output);
        $this->assertSame([['Skipped', 'Already in the system.'], ['Skipped', 'Already in the system.']], array_map(fn (array $row): array => [$row[0], $row[10]], $this->report('Rows')));
    }

    public function test_a_trip_copied_to_the_next_month_is_carried_over_and_not_added_twice()
    {
        $trip = ['cv' => 'CV 1', 'etd' => '2026-11-28', 'dispatched' => '2026-11-27'];
        $this->file('November 2026', [
            $this->row([...$trip, 'dr' => '', 'latestEtd' => '2026-11-29', 'pier' => 'AT PORT OF ORIGIN']),
            // No container yet in November.
            $this->row(['sto' => 'STO-2', 'dr' => 'DR-2', 'cv' => '']),
            // Booked without a CV Ref., so November alone does not say which rows are one container.
            $this->row(['sto' => 'STO-3', 'dr' => 'DR-3', 'item' => 'A', 'cv' => '', 'warehouse' => 'NEWLY BOOKED']),
            $this->row(['sto' => 'STO-3', 'dr' => 'DR-3', 'item' => 'B', 'cv' => '', 'warehouse' => 'NEWLY BOOKED']),
        ]);
        $this->file('December 2026', [
            $this->row([...$trip, 'latestEtd' => '2026-12-02', 'atd' => '2026-12-02', 'pier' => 'IN TRANSIT']),
            $this->row(['sto' => 'STO-2', 'dr' => 'DR-2', 'cv' => 'CV 2']),
            $this->row(['sto' => 'STO-3', 'dr' => 'DR-3', 'item' => 'A', 'cv' => 'CV 3']),
            $this->row(['sto' => 'STO-3', 'dr' => 'DR-3', 'item' => 'B', 'cv' => 'CV 3']),
        ]);
        // The container came back with another STO.
        $this->file('January 2027', [$this->row(['sto' => 'STO-4', 'dr' => 'DR-4', 'cv' => 'CV 1'])]);

        $this->save(4);

        $this->assertSame(
            [['CV 1', '2026-11', 1], ['CV 3', '2026-11', 2], ['CV 2', '2026-12', 1], ['CV 1', '2027-01', 1]],
            Shipment::with('period')->withCount('allocations')->get()->sortBy(fn (Shipment $trip): string => "{$trip->period->month} ".Sto::whereRelation('drs.items.allocations', 'shipment_id', $trip->id)->value('sto_number'))
                ->map(fn (Shipment $trip): array => [$trip->cv_ref, $trip->period->month, $trip->allocations_count])->values()->all(),
        );
        $first = Shipment::where('cv_ref', 'CV 1')->orderBy('id')->first();
        $this->assertSame(['2026-11-28', '2026-12-02', '2026-12-02'], [$first->etd->toDateString(), $first->latest_etd->toDateString(), $first->atd->toDateString()]);
        $this->assertSame(5, StoItem::count());
        $this->assertTrue(Sto::firstWhere('sto_number', 'STO-1')->drs()->where('dr_number', 'DR-1')->exists());
        $this->assertSame([0, 0], [array_sum(array_column($this->report('Totals'), 5)), array_sum(array_column($this->report('Totals'), 8))]);
    }

    /**
     * @param  array<string, list<array<string, mixed>>>  $files
     */
    #[DataProvider('unclearRows')]
    public function test_what_can_mean_two_things_is_listed_and_not_saved(array $files, string $message)
    {
        foreach ($files as $name => $rows) {
            $this->file($name, array_map($this->row(...), $rows));
        }

        $output = $this->runImport(['--save' => true]);

        $this->assertStringContainsString($message, $output);
        $this->assertSame([0, 0], [Sto::count(), Shipment::count()]);
        $this->assertSame(['Unclear'], array_values(array_unique(array_column($this->report('Rows'), 0))));
    }

    public static function unclearRows(): array
    {
        return [
            'different dates on one container' => [
                ['December 2026' => [['etd' => '2026-12-01'], ['item' => 'B', 'etd' => '2026-12-03']]],
                'Container CV 1 has more than one ETD in December 2026: Dec 1, 2026, Dec 3, 2026.',
            ],
            'no CV Ref.' => [
                ['December 2026' => [['cv' => '', 'vessel' => 'MV ONE']]],
                'This row has container details but no CV Ref., so it is not clear which rows are one container.',
            ],
            'a date with two meanings' => [
                ['December 2026' => [['etd' => '12/05/2026']]],
                'The ETD "12/05/2026" can be Dec 5, 2026 or May 12, 2026.',
            ],
            'delivered without a date' => [
                ['December 2026' => [['pier' => 'DELIVERED']]],
                'The Status at Pier is DELIVERED, but the Delivered Date is blank.',
            ],
            'another CV Ref. in the next month' => [
                ['November 2026' => [[]], 'December 2026' => [['cv' => 'CV 2']]],
                'These items are also on container CV 1 in November 2026, but not in the same way.',
            ],
            'other items on the same container in the next month' => [
                ['November 2026' => [[]], 'December 2026' => [['quantity' => 999]]],
                'STO STO-1 is on container CV 1 in November 2026 and in December 2026, but with other items or quantities.',
            ],
            'another ATD in the next month' => [
                ['November 2026' => [['dispatched' => '2026-11-01', 'atd' => '2026-11-02']], 'December 2026' => [['dispatched' => '2026-11-01', 'atd' => '2026-11-03']]],
                'Container CV 1 has another ATD in a later file: Nov 2, 2026 in November 2026 and Nov 3, 2026 in December 2026.',
            ],
            'two versions of one month' => [
                ['December 2026' => [[]], 'December 2026 final' => [[]]],
                'STO STO-1 is on more than one sheet of the same month.',
            ],
            'one STO to two destinations' => [
                ['December 2026' => [[], ['item' => 'B', 'destination' => 'PFC CEBU']]],
                'STO STO-1 has more than one Destination: ADSIA CEBU, PFC CEBU.',
            ],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    #[DataProvider('rejectedRows')]
    public function test_old_rows_follow_the_same_rules_as_the_screens(array $rows, string $message)
    {
        $this->file('December 2026', array_map($this->row(...), $rows));

        $output = $this->runImport(['--save' => true]);

        $this->assertStringContainsString($message, $output);
        $this->assertSame([0, 0], [Sto::count(), Shipment::count()]);
        $this->assertSame(['Rejected'], array_values(array_unique(array_column($this->report('Rows'), 0))));
    }

    public static function rejectedRows(): array
    {
        return [
            'dates in the wrong order' => [
                [['dispatched' => '2026-12-02', 'atd' => '2026-12-05', 'ata' => '2026-12-04']],
                'Container CV 1: The ATA port cannot be earlier than the ATD.',
            ],
            'a missing date' => [[['atd' => '2026-12-05']], 'Container CV 1: Enter the date dispatched first.'],
            'arrival in the future' => [
                [['dispatched' => '2026-12-02', 'atd' => '2026-12-05', 'ata' => '2026-12-26']],
                'The ATA port cannot be in the future.',
            ],
            'two branches on one container' => [
                [[], ['sto' => 'STO-2', 'dr' => 'DR-2', 'destination' => 'ILOILO']],
                'All STOs in one container must go to the same branch.',
            ],
            'unknown shipping line' => [[['line' => 'MC']], '"MC" is not an active Shipping Line in Master data. Is it MCC?'],
            'unknown shipment mode' => [[['mode' => 'By sea']], '"By sea" is not an active Shipment Mode in Master data.'],
            'no quantity' => [[['quantity' => '']], 'The STO Qty must be a whole number, more than zero.'],
            'no STO' => [[['sto' => '']], 'The STO # is blank.'],
            'text as a date' => [[['etd' => 'next week']], 'The ETD "next week" is not a date.'],
        ];
    }

    public function test_a_wrong_row_also_stops_the_containers_that_share_its_sto()
    {
        $this->file('December 2026', [
            $this->row(['quantity' => 600]),
            $this->row(['quantity' => 400, 'cv' => 'CV 2', 'line' => 'UNKNOWN']),
            $this->row(['sto' => 'STO-2', 'dr' => 'DR-2', 'cv' => 'CV 2']),
            $this->row(['sto' => 'STO-3', 'dr' => 'DR-3', 'cv' => 'CV 3']),
        ]);

        $this->save(1);

        $this->assertSame(['STO-3'], Sto::pluck('sto_number')->all());
        $this->assertSame(['Rejected', 'Rejected', 'Rejected', 'Add'], array_column($this->report('Rows'), 0));
        $this->assertSame([['2026-12', 'Kalawaan', 'ADSIA CEBU', 3, 1, -2, 1200, 100, -1100]], $this->report('Totals'));
    }

    public function test_the_container_group_column_decides_what_is_one_trip()
    {
        $this->file('December 2026', [
            $this->row(['cv' => '', 'vessel' => 'MV ONE', 'group' => 'a']),
            $this->row(['sto' => 'STO-2', 'dr' => 'DR-2', 'cv' => '', 'group' => 'A']),
            $this->row(['sto' => 'STO-3', 'dr' => 'DR-3', 'cv' => '', 'group' => 'b']),
        ]);

        $this->save(2);

        $this->assertSame([2, 1], Shipment::withCount('allocations')->orderBy('id')->pluck('allocations_count')->all());
    }

    #[TestWith(['Monitoring', 'The month of sheet "Sheet1" is not clear.'])]
    #[TestWith(['Nov-Dec 2026', 'The month of sheet "Sheet1" is not clear.'])]
    public function test_nothing_is_saved_while_a_file_has_no_clear_month(string $name, string $message)
    {
        $this->file('November 2026', [$this->row()]);
        $this->file($name, [$this->row(['sto' => 'STO-2', 'dr' => 'DR-2'])]);

        $output = $this->runImport(['--save' => true]);

        $this->assertStringContainsString($message, $output);
        $this->assertStringContainsString('Correct the files first.', $output);
        $this->assertSame(0, Sto::count());
    }

    public function test_merged_cells_hidden_rows_and_text_dates_are_read()
    {
        $this->file('December 2026', [
            $this->row(['item' => 'A', 'etd' => 'December 5, 2026']),
            $this->row(['item' => 'B', 'cv' => '']),
            $this->row(['item' => 'C', 'cv' => 'CV 2', 'etd' => '12/25/2026']),
        ], merge: 'I2:I3', hiddenLine: 4);

        $this->save(2);

        $this->assertSame([[2, '2026-12-05'], [1, '2026-12-25']], Shipment::withCount('allocations')->orderBy('id')->get()
            ->map(fn (Shipment $trip): array => [$trip->allocations_count, $trip->etd->toDateString()])->all());
        $this->assertContains('Sheet "Sheet1": 1 hidden or filtered rows are included.', array_column($this->report('Problems'), 1));
    }

    public function test_answering_no_saves_nothing()
    {
        $this->file('December 2026', [$this->row()]);

        $this->command(['--save' => true])
            ->expectsConfirmation(sprintf(self::QUESTION, 1), 'no')
            ->expectsOutputToContain('Nothing was saved.')
            ->assertFailed();

        $this->assertSame(0, Sto::count());
    }

    #[TestWith(['Monitoring', 'arrivals.update'])]
    #[TestWith(['Branch', 'stos.manage'])]
    public function test_a_user_who_may_not_do_all_of_it_cannot_import(string $role, string $missing)
    {
        User::factory()->create(['email' => 'other@example.com'])->assignRole($role);
        $this->file('December 2026', [$this->row()]);

        $this->command(['--save' => true, '--user' => 'other@example.com'])->expectsOutputToContain($missing)->assertFailed();

        $this->assertSame(0, Sto::count());
    }

    #[TestWith([null])]
    #[TestWith(['nobody@example.com'])]
    #[TestWith(['inactive@example.com'])]
    public function test_an_active_user_is_needed(?string $email)
    {
        User::factory()->create(['email' => 'inactive@example.com', 'is_active' => false])->assignRole('admin');
        $this->file('December 2026', [$this->row()]);

        $this->command(['--user' => $email])->expectsOutputToContain('Say who imports')->assertFailed();
    }

    /**
     * @param  array<string, mixed>  $options
     */
    private function command(array $options = []): PendingCommand
    {
        $this->travel(1)->minutes();

        return $this->artisan('old-data:import', ['--user' => $this->admin->email, ...$options]);
    }

    /**
     * @param  array<string, mixed>  $options
     * @return string What the command says, on one line.
     */
    private function runImport(array $options = []): string
    {
        $this->travel(1)->minutes();
        $this->withoutMockingConsoleOutput();
        Artisan::call('old-data:import', ['--user' => $this->admin->email, '--no-interaction' => true, ...$options]);

        return (string) preg_replace('/\s+/', ' ', Artisan::output());
    }

    private function save(int $containers): void
    {
        $this->command(['--save' => true])
            ->expectsConfirmation(sprintf(self::QUESTION, $containers), 'yes')
            ->assertSuccessful()
            ->run();
    }

    /**
     * @param  array<string, mixed>  $changes  By TableColumn, or "group" and "delivered".
     * @return array<string, mixed>
     */
    private function row(array $changes = []): array
    {
        return [
            'item' => 'A', 'description' => 'Product', 'sto' => 'STO-1', 'dr' => 'DR-1', 'quantity' => 100,
            'plant' => 'Kalawaan', 'destination' => 'AD01', 'cv' => 'CV 1',
            ...$changes,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function file(string $name, array $rows, string $sheet = 'Sheet1', ?string $merge = null, ?int $hiddenLine = null): void
    {
        $titles = [
            ...array_combine(array_column(TableColumn::cases(), 'value'), array_map(fn (TableColumn $column): string => $column->label(), TableColumn::cases())),
            'delivered' => 'Delivered Date',
            'group' => 'Container Group',
        ];
        $workbook = new Spreadsheet;
        $worksheet = $workbook->getActiveSheet()->setTitle($sheet);
        $worksheet->fromArray(array_values($titles));

        foreach ($rows as $index => $row) {
            foreach (array_keys($titles) as $position => $column) {
                $value = $row[$column] ?? '';
                $isDate = is_string($value) && preg_match('/^\d{4}-\d\d-\d\d$/', $value) === 1;

                if ($value !== '') {
                    $worksheet->setCellValueExplicit(
                        [$position + 1, $index + 2],
                        $isDate ? Date::PHPToExcel($value) : $value,
                        $isDate || ! is_string($value) ? DataType::TYPE_NUMERIC : DataType::TYPE_STRING,
                    );
                }
            }
        }

        if ($merge !== null) {
            $worksheet->mergeCells($merge);
        }

        if ($hiddenLine !== null) {
            $worksheet->getRowDimension($hiddenLine)->setVisible(false);
        }

        Storage::disk('local')->makeDirectory('old-data');
        (new Xlsx($workbook))->save(Storage::disk('local')->path("old-data/{$name}.xlsx"));
    }

    /**
     * The rows of one sheet of the latest report, without the titles.
     *
     * @return list<list<mixed>>
     */
    private function report(string $sheet): array
    {
        $path = collect(Storage::disk('local')->files('old-data/reports'))->sort()->last();

        return array_slice(IOFactory::load(Storage::disk('local')->path($path))->getSheetByName($sheet)->toArray(formatData: false), 1);
    }
}
