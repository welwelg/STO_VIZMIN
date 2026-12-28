<?php

namespace Tests\Feature;

use App\Enums\ExportStatus;
use App\Enums\TableColumn;
use App\Http\Controllers\TableExportController;
use App\Jobs\WriteTableExport;
use App\Models\Branch;
use App\Models\Destination;
use App\Models\MonitoringPeriod;
use App\Models\Product;
use App\Models\ReportExport;
use App\Models\Shipment;
use App\Models\ShipmentAllocation;
use App\Models\ShipmentMode;
use App\Models\ShippingLine;
use App\Models\SourcePlant;
use App\Models\Sto;
use App\Models\StoDr;
use App\Models\StoItem;
use App\Models\User;
use Database\Seeders\BranchSeeder;
use Database\Seeders\MasterDataSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class ExportTest extends TestCase
{
    use RefreshDatabase;

    private User $monitoring;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-24 09:00:00');
        Storage::fake('local');
        $this->seed([BranchSeeder::class, MasterDataSeeder::class, RolesAndPermissionsSeeder::class]);
        $this->monitoring = User::factory()->create()->assignRole('Monitoring');
        $this->actingAs($this->monitoring);
    }

    // The full table

    public function test_the_file_has_the_columns_of_the_excel_file_with_real_dates_and_numbers_as_text()
    {
        $item = $this->item(1000, ['sto_number' => '0047000001', 'critical_rdd' => '=1+1', 'transmittal_date' => '2026-12-02'], '0080000001');
        $item->update(['weeks_cover' => 2.5]);
        $this->trip([[$item, 600]], [
            'cv_ref' => '123456789012', 'etd' => '2026-12-26', 'shipping_line_id' => ShippingLine::firstWhere('name', 'MCC')->id,
            'shipment_mode_id' => ShipmentMode::firstWhere('name', 'Door to Pier')->id,
            'remarks' => "Vessel down\n=1+1",
        ]);

        $sheet = $this->sheet($this->get(route('shipments.table.export')));

        $this->assertSame([
            'Item Code', 'Product Description', 'STO #', 'DR #', 'STO Qty', 'Source Plant', 'Destination', 'Shipping Line',
            'CV Ref.', '# of Trips', 'Vessel', 'ETD', 'ETA Port', 'Latest ETD', 'Latest ETA Port', 'ATD', 'ATA Port',
            'Discharged Date', 'Status at Pier', 'Trucker', 'Plate #', 'Status at Warehouse', 'CRITICAL-RDD',
            'SD Ref. (2nd Leg)', 'Dispatch Schedule', 'Transmittal Date', 'STO Date', 'Booking Date', 'Date Dispatched',
            'Shipment Mode', 'Source Area', 'Plan to Dispatch Transmittal', 'Weeks Cover', 'STR Ref.', 'Booking No.', 'Remarks',
        ], $sheet->rangeToArray('A1:AJ1')[0]);
        $this->assertSame('AJ2', $sheet->getHighestDataColumn().$sheet->getHighestDataRow());

        foreach (['C2' => '0047000001', 'D2' => '0080000001', 'I2' => '123456789012', 'W2' => '=1+1', 'H2' => 'MCC', 'AD2' => 'Door to Pier', 'AJ2' => "Vessel down\n=1+1"] as $cell => $text) {
            $this->assertSame([$text, DataType::TYPE_STRING], [$sheet->getCell($cell)->getValue(), $sheet->getCell($cell)->getDataType()], $cell);
        }
        foreach (['E2' => 600, 'J2' => 1, 'AG2' => 2.5] as $cell => $number) {
            $this->assertEquals([$number, DataType::TYPE_NUMERIC], [$sheet->getCell($cell)->getValue(), $sheet->getCell($cell)->getDataType()], $cell);
        }
        foreach (['L2' => '2026-12-26', 'Z2' => '2026-12-02'] as $cell => $date) {
            $this->assertTrue(Date::isDateTime($sheet->getCell($cell)), $cell);
            $this->assertSame($date, Date::excelToDateTimeObject($sheet->getCell($cell)->getValue())->format('Y-m-d'));
        }
        $this->assertNull($sheet->getCell('M2')->getValue());
    }

    #[TestWith([[], [['STO-A', 600], ['STO-B', 50], ['STO-A', 400], ['STO-WAIT', 7]], 2])]
    #[TestWith([['show' => 'month'], [['STO-A', 600], ['STO-B', 50], ['STO-A', 400]], 2])]
    #[TestWith([['show' => 'carried'], [['STO-OLD', 5]], 1])]
    #[TestWith([['show' => 'waiting'], [['STO-WAIT', 7]], 0])]
    #[TestWith([['search' => 'STO-B'], [['STO-B', 50]], 1])]
    #[TestWith([['month' => 'all', 'sort' => 'quantity'], [['STO-OLD', 5], ['STO-WAIT', 7], ['STO-B', 50], ['STO-A', 400], ['STO-A', 600]], 3])]
    #[TestWith([['sort' => 'cv', 'direction' => 'desc'], [['STO-A', 400], ['STO-A', 600], ['STO-B', 50], ['STO-WAIT', 7]], 2])]
    public function test_the_file_has_the_same_rows_order_and_totals_as_the_page(array $filters, array $rows, int $trips)
    {
        $split = $this->item(1000, ['sto_number' => 'STO-A']);
        $this->item(7, ['sto_number' => 'STO-WAIT']);
        $this->trip([[$this->item(5, ['sto_number' => 'STO-OLD']), 5]], ['monitoring_period_id' => MonitoringPeriod::forMonth('2026-11')->id]);
        $this->trip([[$split, 400]], ['cv_ref' => 'CV-B']);
        $this->trip([[$split, 600], [$this->item(50, ['sto_number' => 'STO-B']), 50]], ['cv_ref' => 'CV-A']);

        $page = $this->get(route('shipments.table', $filters))->assertOk();
        $sheet = $this->sheet($this->get(route('shipments.table.export', $filters)));
        $file = $sheet->rangeToArray('A2:AI'.$sheet->getHighestDataRow(), formatData: false);

        $this->assertSame($rows, array_map(fn (array $row): array => [$row[2], (int) $row[4]], $file));
        $this->assertSame($rows, array_map(
            fn (array $row): array => [$row['values']['sto'], (int) $row['values']['quantity']],
            $page->inertiaProps('rows.data'),
        ));
        $this->assertSame(
            ['rows' => count($rows), 'trips' => $trips, 'quantity' => array_sum(array_column($rows, 1))],
            $page->inertiaProps('totals'),
        );
        $this->assertSame($trips, (int) array_sum(array_column($file, 9)));
    }

    public function test_the_table_and_its_file_are_filtered_by_source_plant()
    {
        $this->trip([[$this->item(10, ['sto_number' => 'STO-KALAWAAN']), 10], [$this->item(20, ['sto_number' => 'STO-TFAC'], plant: 'TFAC'), 20]]);
        $filters = ['plant' => SourcePlant::firstWhere('name', 'TFAC')->id];

        $page = $this->get(route('shipments.table', $filters))->assertOk();
        $this->assertSame(['STO-TFAC'], array_column(array_column($page->inertiaProps('rows.data'), 'values'), 'sto'));
        $this->assertSame(['rows' => 1, 'trips' => 1, 'quantity' => 20], $page->inertiaProps('totals'));

        $sheet = $this->sheet($this->get(route('shipments.table.export', $filters)));
        $this->assertSame([2, 'STO-TFAC'], [$sheet->getHighestDataRow(), $sheet->getCell('C2')->getValue()]);
    }

    public function test_the_file_leaves_out_the_remarks_without_the_permission()
    {
        $this->trip([[$this->item(10), 10]], ['booking_no' => 'BOOKING-1', 'remarks' => 'Vessel down']);
        $this->actingAs(User::factory()->create()->assignRole('Planner'));

        $sheet = $this->sheet($this->get(route('shipments.table.export')));

        $this->assertSame('AI2', $sheet->getHighestDataColumn().$sheet->getHighestDataRow());
        $this->assertSame(['Booking No.', 'BOOKING-1'], [$sheet->getCell('AI1')->getValue(), $sheet->getCell('AI2')->getValue()]);
    }

    public function test_every_column_can_be_sorted_with_blanks_last()
    {
        $this->trip([[$this->item(10), 10]], ['vessel' => 'Beta', 'etd' => '2026-12-26']);
        $this->trip([[$this->item(20), 20]], ['vessel' => 'Alpha', 'etd' => '2026-12-27']);
        $this->item(30);
        $quantities = fn (string $sort, string $direction): array => array_column(array_column(
            $this->get(route('shipments.table', ['sort' => $sort, 'direction' => $direction]))->assertOk()->inertiaProps('rows.data'),
            'values',
        ), 'quantity');

        foreach (TableColumn::cases() as $column) {
            $this->assertCount(3, $quantities($column->value, 'asc'), $column->value);
        }
        $this->assertSame(['20', '10', '30'], $quantities('vessel', 'asc'));
        $this->assertSame(['10', '20', '30'], $quantities('vessel', 'desc'));
        $this->assertSame(['20', '10', '30'], $quantities('etd', 'desc'));

        $this->get(route('shipments.table', ['sort' => 'id; drop', 'direction' => 'up', 'show' => 'x']))->assertSessionHasErrors(['sort', 'direction', 'show']);
    }

    public function test_the_trips_of_the_month_add_up_to_the_dashboard()
    {
        $dispatched = ['date_dispatched' => '2026-12-01'];
        $this->trip([[$this->item(100), 100], [$this->item(50), 50]], $dispatched);
        $this->trip([[$this->item(30), 20]]);
        $this->trip([[$this->item(5), 5]], ['monitoring_period_id' => MonitoringPeriod::forMonth('2026-11')->id, ...$dispatched]);

        $line = $this->get(route('dashboard'))->inertiaProps('report.trips.0');
        $totals = $this->get(route('shipments.table', ['show' => 'month']))->inertiaProps('totals');

        $this->assertSame([$line['dispatched'] + $line['newlyBooked'], $line['dispatchedQuantity'] + $line['newlyBookedQuantity']], [$totals['trips'], $totals['quantity']]);
        $this->assertSame([2, 170], [$totals['trips'], $totals['quantity']]);
    }

    public function test_a_branch_only_exports_its_own_rows()
    {
        $this->trip([[$this->item(10, ['sto_number' => 'STO-CEBU']), 10]]);
        $this->trip([[$this->item(20, ['sto_number' => 'STO-ILOILO'], destination: 'ILOILO'), 20]]);
        $this->actingAs(User::factory()->create(['branch_id' => Branch::firstWhere('name', 'Iloilo')->id])->assignRole('Branch'));

        $table = $this->sheet($this->get(route('shipments.table.export')));
        $this->assertSame([2, 'STO-ILOILO'], [$table->getHighestDataRow(), $table->getCell('C2')->getValue()]);

        $report = $this->sheet($this->get(route('dashboard.export')))->rangeToArray('A1:P150');
        foreach ([1, 10] as $column) {
            $this->assertSame(['ILOILO'], array_values(array_unique(array_filter(array_column($report, $column), fn (?string $name): bool => ! in_array($name, [null, 'Destination'], true)))));
        }
    }

    public function test_viewing_and_exporting_each_need_their_own_permission()
    {
        $viewer = User::factory()->create()->givePermissionTo('reports.view', 'branches.view_all');
        $others = [
            User::factory()->create()->givePermissionTo('reports.export', 'shipments.view'),
            User::factory()->create()->givePermissionTo('shipments.view'),
        ];

        $page = $this->actingAs($viewer)->get(route('shipments.table'))->assertOk();
        $this->assertSame([false, null], [$page->inertiaProps('canOpen'), $page->inertiaProps('export')]);
        $this->assertFalse($this->get(route('dashboard'))->inertiaProps('report.canExport'));

        foreach ([$viewer, ...$others] as $user) {
            $this->actingAs($user);
            $this->get(route('shipments.table.export'))->assertForbidden();
            $this->get(route('dashboard.export'))->assertForbidden();
            $this->post(route('exports.store'))->assertForbidden();
        }
        foreach ($others as $user) {
            $this->actingAs($user)->get(route('shipments.table'))->assertForbidden();
        }

        $this->app['auth']->logout();
        $this->get(route('shipments.table.export'))->assertRedirect(route('login'));
    }

    // Large files

    public function test_a_large_file_is_made_in_the_background_for_its_owner_only()
    {
        $this->trip([[$this->item(10, ['sto_number' => 'STO-A']), 10]]);
        $this->trip([[$this->item(20, ['sto_number' => 'STO-B']), 20]]);

        $this->post(route('exports.store', ['search' => 'STO-B']))->assertSessionHasNoErrors()->assertRedirect();

        $first = ReportExport::sole();
        $this->assertSame([ExportStatus::Ready, 1, 'STO monitoring 2026-12.xlsx'], [$first->status, $first->total_rows, $first->file_name]);
        $this->assertSame('READY', $this->get(route('shipments.table'))->inertiaProps('export.file.status'));
        $this->get(route('exports.download', $first))->assertOk()->assertDownload('STO monitoring 2026-12.xlsx');
        $sheet = IOFactory::load(Storage::disk('local')->path($first->path))->getActiveSheet();
        $this->assertSame([2, 'STO-B'], [$sheet->getHighestDataRow(), $sheet->getCell('C2')->getValue()]);

        // The next file replaces this one.
        $this->post(route('exports.store'));
        $second = ReportExport::sole();
        Storage::disk('local')->assertMissing($first->path)->assertExists($second->path);

        $this->actingAs(User::factory()->create()->assignRole('Monitoring'))->get(route('exports.download', $second))->assertNotFound();
        $this->assertNull($this->get(route('shipments.table'))->inertiaProps('export.file'));

        $this->actingAs($this->monitoring)->travel(25)->hours();
        $this->get(route('exports.download', $second))->assertNotFound();
        $this->assertNull($this->get(route('shipments.table'))->inertiaProps('export.file'));
    }

    public function test_the_background_file_uses_the_branch_of_the_user_at_that_moment()
    {
        Queue::fake();
        $this->trip([[$this->item(10, ['sto_number' => 'STO-CEBU']), 10]]);
        $this->trip([[$this->item(20, ['sto_number' => 'STO-ILOILO'], destination: 'ILOILO'), 20]]);
        $this->post(route('exports.store'));

        $this->monitoring->update(['branch_id' => Branch::firstWhere('name', 'Iloilo')->id]);
        $this->monitoring->syncRoles('Branch');
        $this->app->call([new WriteTableExport(ReportExport::sole()), 'handle']);

        $sheet = IOFactory::load(Storage::disk('local')->path(ReportExport::sole()->path))->getActiveSheet();
        $this->assertSame([2, 'STO-ILOILO'], [$sheet->getHighestDataRow(), $sheet->getCell('C2')->getValue()]);
    }

    public function test_a_file_that_fails_or_is_no_longer_wanted_is_not_offered()
    {
        $failed = ReportExport::factory()->for($this->monitoring)->create();
        (new WriteTableExport($failed))->failed(null);
        $this->assertSame('FAILED', $this->get(route('shipments.table'))->inertiaProps('export.file.status'));
        $this->get(route('exports.download', $failed))->assertNotFound();

        $replaced = ReportExport::factory()->for($this->monitoring)->create();
        $job = new WriteTableExport($replaced);
        ReportExport::query()->whereKey($replaced->id)->delete();
        $this->app->call([$job, 'handle']);
        Storage::disk('local')->assertMissing($replaced->path);
    }

    public function test_the_number_of_rows_decides_how_the_file_is_made()
    {
        $dr = $this->item(1)->dr;
        $product = Product::factory()->create();
        $add = function (int $from, int $to) use ($dr, $product): void {
            foreach (array_chunk(range($from, $to), 1000) as $lines) {
                StoItem::insert(array_map(fn (int $line): array => [
                    'sto_dr_id' => $dr->id, 'product_id' => $product->id, 'line_number' => $line, 'quantity' => 1,
                ], $lines));
            }
        };

        $add(2, TableExportController::MAX_ROWS_NOW);
        $this->assertFalse($this->get(route('shipments.table'))->inertiaProps('export.isLarge'));

        $add(TableExportController::MAX_ROWS_NOW + 1, TableExportController::MAX_ROWS + 1);
        $this->assertTrue($this->get(route('shipments.table'))->inertiaProps('export.isLarge'));
        $this->get(route('shipments.table.export', ['sort' => 'sto']))->assertRedirect(route('shipments.table', ['month' => '2026-12', 'sort' => 'sto', 'direction' => 'asc']));
        $this->post(route('exports.store'))->assertSessionHasErrors(['export' => 'One file holds up to 20,000 rows, and this has 20,001. Choose a month or another filter first.']);
        $this->assertSame(0, ReportExport::count());
    }

    // The dashboard

    public function test_the_dashboard_file_has_the_numbers_of_the_page()
    {
        $dates = ['date_dispatched' => '2026-12-01', 'atd' => '2026-12-02'];
        $this->trip([[$this->item(100), 100]], $dates);
        $this->trip([[$this->item(1200, plant: 'TFAC', destination: 'ILOILO'), 1200]], array_slice($dates, 0, 1));
        $this->trip([[$this->item(30), 30]]);
        $this->trip([[$this->item(5), 5]], ['monitoring_period_id' => MonitoringPeriod::forMonth('2026-11')->id]);

        $response = $this->get(route('dashboard.export', ['month' => '2026-12']))->assertDownload('Monthly report 2026-12.xlsx');
        $sheet = $this->sheet($response);
        $rows = $sheet->rangeToArray('A1:P'.$sheet->getHighestRow(), formatData: false);
        $left = array_map(fn (array $row): array => array_slice($row, 0, 8), $rows);
        $right = array_map(fn (array $row): array => array_slice($row, 9), $rows);

        $this->assertSame("DECEMBER - '2026", $rows[0][0]);
        $this->assertSame(['EX-KALAWAAN/MARILAO TO VISMIN', 'EX-LUZON TO VISMIN'], [$left[2][0], $right[2][0]]);

        // The plant is only on its first row, and both tables have it on the same row.
        $this->assertSame(['DM01', 'ADSIA CEBU', 1, 100, 0, 0, 1, 30], $left[5]);
        $this->assertSame(['DM01', 'ADSIA CEBU', 0, 1, 0, 0, 1], $right[5]);
        $this->assertSame([null, 'PFC CEBU', 0, 0, 0, 0, 0, 0], $left[6]);

        $this->assertContains([null, 'ILOILO', 1, 1200, 0, 0, 0, 0], $left);
        $this->assertContains('TFAC', array_column($left, 0));
        $this->assertContains('TOLLERS/PET', array_column($right, 0));

        $totals = fn (array $table): array => array_values(array_map(fn (array $row): array => array_slice($row, 2), array_filter($table, fn (array $row): bool => $row[0] === 'TOTAL')));
        $this->assertSame([[1, 100, 0, 0, 1, 30], [1, 1200, 0, 0, 0, 0]], $totals($left));
        $this->assertSame([[0, 1, 0, 0, 1], [1, 0, 0, 0, 1], [1, 1, 0, 0, 2]], $totals($right));

        $this->assertContains(['ALL PLANTS', null, 2, 1300, 0, 0, 1, 30], $left);
        $this->assertContains('As of Dec 24, 2026 9:00 AM', array_column($left, 0));
        $this->assertContains('Not counted here: 1 trips carried over from earlier months', array_column($left, 0));
    }

    /**
     * @param  array<string, mixed>  $sto
     */
    private function item(int $quantity, array $sto = [], ?string $dr = null, string $destination = 'ADSIA CEBU', string $plant = 'Kalawaan'): StoItem
    {
        $sto = Sto::factory()->create([
            'source_plant_id' => SourcePlant::firstWhere('name', $plant)->id,
            'destination_id' => Destination::firstWhere('name', $destination)->id,
            'sto_date' => null,
            ...$sto,
        ]);

        return StoItem::factory()->for(StoDr::factory()->for($sto)->create(['dr_number' => $dr]), 'dr')->create(['quantity' => $quantity]);
    }

    /**
     * @param  list<array{StoItem, int}>  $loads
     * @param  array<string, mixed>  $attributes
     */
    private function trip(array $loads, array $attributes = []): Shipment
    {
        $trip = Shipment::factory()->create(['branch_id' => $loads[0][0]->dr->sto->destination->branch_id, ...$attributes]);

        foreach ($loads as $position => [$item, $quantity]) {
            ShipmentAllocation::factory()->for($trip)->for($item, 'item')->create([
                'quantity' => $quantity,
                'load_type' => $position === 0 ? 'PRIMARY' : 'CO_LOAD',
            ]);
        }

        return $trip;
    }

    private function sheet(TestResponse $response): Worksheet
    {
        $response->assertOk();

        return IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet();
    }
}
