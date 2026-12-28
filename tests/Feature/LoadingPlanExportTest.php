<?php

namespace Tests\Feature;

use App\Actions\Replens\ReadReplenFile;
use App\Http\Controllers\LoadingPlanExportController;
use App\Models\Destination;
use App\Models\Shipment;
use App\Models\ShipmentAllocation;
use App\Models\ShipmentMode;
use App\Models\ShippingLine;
use App\Models\SourcePlant;
use App\Models\Sto;
use App\Models\StoDr;
use App\Models\StoItem;
use App\Models\Trucker;
use App\Models\User;
use App\Models\WarehouseStatus;
use Database\Seeders\BranchSeeder;
use Database\Seeders\MasterDataSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Tests\TestCase;

class LoadingPlanExportTest extends TestCase
{
    use RefreshDatabase;

    private const string TODAY = '2026-12-26';

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(self::TODAY.' 09:00:00');
        $this->seed([BranchSeeder::class, MasterDataSeeder::class, RolesAndPermissionsSeeder::class]);
        $this->actingAs(User::factory()->create()->assignRole('Monitoring'));
    }

    public function test_the_file_has_the_columns_of_the_loading_plan_with_one_merged_cell_for_each_container()
    {
        $this->trip([['Marilao', 'ADSIA CEBU', 30], ['Marilao', 'ADSIA CEBU', 1200]], [
            'dispatch_schedule' => self::TODAY, 'booking_date' => '2026-12-22', 'etd' => '2026-12-28', 'vessel' => 'MORETA', 'plate_number' => 'CCB 8230',
            'call_time_from' => '07:00', 'call_time_to' => '10:00', 'dispatch_remarks' => 'EARLIEST SAILING',
            'shipping_line_id' => ShippingLine::firstOrCreate(['name' => '2GO'])->id, 'trucker_id' => Trucker::firstOrCreate(['name' => 'Rne'])->id,
            'shipment_mode_id' => ShipmentMode::firstOrCreate(['name' => 'Door to Door'])->id,
            'warehouse_status_id' => WarehouseStatus::firstWhere('name', 'ONSITE')->id,
        ]);
        $this->trip([['Kalawaan', 'ILOILO', 5]], ['dispatch_schedule' => self::TODAY]);

        $sheet = $this->sheet($this->export()->assertDownload('STO LOADING PLAN DECEMBER 26, 2026.xlsx'));
        $rows = $sheet->rangeToArray('A1:R4');

        $this->assertSame([
            'Item Code', 'Product Description', 'STO #', 'DR #', 'STO Qty', 'Source Plant', 'DESTINATION', 'SHIPPING LINE', 'PLATE #', '#OF TRIPS',
            'VESSEL', 'ETD', 'STATUS WAREHOUSE', 'DISPATCH SCHEDULE', 'BOOKING DATE', 'SHIPMENT MODE', 'CALL TIME', 'REMARKS',
        ], $rows[0]);
        $this->assertSame([
            '30', 'MARILAO', 'ADSIA CEBU', '2GO/RNE', 'CCB 8230', '1', 'MORETA', '28-Dec', 'ONSITE', '26-Dec', '22-Dec', 'DOOR TO DOOR', '0700H-1000H', 'EARLIEST SAILING',
        ], array_slice($rows[1], 4));
        $this->assertSame(['1,200', null], [$rows[2][4], $rows[2][9]]);
        $this->assertSame(['TF', '5', 'KALAWAAN', 'ILOILO', null, null, '1'], array_slice($rows[3], 3, 7));

        $this->assertSame(['J2:J3'], array_values($sheet->getMergeCells()));
        $this->assertIsString($sheet->getCell('C2')->getValue());
        $this->assertFalse($sheet->getColumnDimension('B')->getVisible());
    }

    public function test_kalawaan_and_marilao_share_a_file_and_each_toller_has_its_own()
    {
        $this->trip([['Marilao', 'ADSIA CEBU', 1]], ['dispatch_schedule' => self::TODAY]);
        // A co-load goes with the plant of its primary STO, with all its items.
        $this->trip([['Kalawaan', 'ADSIA CEBU', 2], ['IPIC', 'ADSIA CEBU', 3]], ['dispatch_schedule' => self::TODAY]);
        $this->trip([['IPIC', 'ILOILO', 4]], ['dispatch_schedule' => self::TODAY]);
        $this->trip([['Pet Plant', 'ILOILO', 5]], ['dispatch_schedule' => self::TODAY]);
        $this->trip([['Innopack', 'ILOILO', 6]], ['dispatch_schedule' => '2026-12-27']);

        $id = fn (string $plant): string => (string) SourcePlant::firstWhere('name', $plant)->id;

        $this->assertSame([
            ['key' => 'kalawaan_marilao', 'name' => 'Kalawaan and Marilao', 'trips' => 2],
            ['key' => $id('Pet Plant'), 'name' => 'Pet Plant', 'trips' => 1],
            ['key' => $id('IPIC'), 'name' => 'IPIC', 'trips' => 1],
        ], $this->get(route('dispatch.index', ['date' => self::TODAY]))->inertiaProps('loadingPlans'));

        $this->assertSame([1, 2, 3], $this->quantities($this->export()));
        $this->assertSame([4], $this->quantities($this->export(['plan' => $id('IPIC')])->assertDownload('STO LOADING PLAN DECEMBER 26, 2026 - IPIC.xlsx')));
        $this->export(['plan' => $id('Pet Plant')])->assertDownload('STO LOADING PLAN DECEMBER 26, 2026 - PTC.xlsx');
        $this->export(['plan' => $id('Innopack'), 'date' => '2026-12-27'])->assertDownload('STO LOADING PLAN DECEMBER 27, 2026 - MAIN-INNO.xlsx');
    }

    public function test_the_file_has_the_list_on_the_page_and_the_days_in_it_are_in_its_name()
    {
        $this->trip([['Marilao', 'ADSIA CEBU', 1]], ['dispatch_schedule' => '2026-12-28']);
        $this->trip([['Marilao', 'ILOILO', 2]], ['dispatch_schedule' => '2026-12-27']);
        $this->trip([['Marilao', 'ILOILO', 3]], ['dispatch_schedule' => '2026-12-24', 'date_dispatched' => '2026-12-25']);

        $waiting = $this->export(['tab' => 'waiting'])->assertDownload('STO LOADING PLAN DECEMBER 27&28, 2026.xlsx');
        $this->assertSame([2, 1], $this->quantities($waiting));

        $filtered = $this->export(['tab' => 'waiting', 'destination' => Destination::firstWhere('name', 'ADSIA CEBU')->id]);
        $this->assertSame([1], $this->quantities($filtered->assertDownload('STO LOADING PLAN DECEMBER 28, 2026.xlsx')));

        $left = $this->export(['tab' => 'dispatched', 'dispatched' => '2026-12-25'])->assertDownload('STO LOADING PLAN DECEMBER 25, 2026.xlsx');
        $this->assertSame([3], $this->quantities($left));

        $this->trip([['Marilao', 'ILOILO', 4]], ['dispatch_schedule' => '2026-12-29']);
        $this->export(['tab' => 'waiting'])->assertDownload('STO LOADING PLAN DECEMBER 27-28-29, 2026.xlsx');
        $this->trip([['Marilao', 'ILOILO', 5]], ['dispatch_schedule' => '2027-01-02']);
        $this->export(['tab' => 'waiting'])->assertDownload('STO LOADING PLAN DECEMBER 27, 2026 TO JANUARY 2, 2027.xlsx');
    }

    public function test_the_file_can_be_read_back_as_a_loading_plan()
    {
        $this->trip([['IPIC', 'ILOILO', 4], ['IPIC', 'ILOILO', 6]], ['dispatch_schedule' => self::TODAY, 'booking_date' => '2026-12-22', 'call_time_from' => '07:00']);
        $this->trip([['IPIC', 'ILOILO', 5]], ['dispatch_schedule' => self::TODAY]);

        $response = $this->export(['plan' => SourcePlant::firstWhere('name', 'IPIC')->id]);
        $read = app(ReadReplenFile::class)->handle($response->baseResponse->getFile()->getPathname());

        $this->assertNull($read['error']);
        $this->assertSame([4, 6, 5], array_column($read['rows'], 'quantity'));
        $this->assertCount(2, array_unique(array_column($read['rows'], 'cv')));
        $this->assertSame([true, self::TODAY, '2026-12-22', '0700H'], [
            $read['rows'][0]['isLoadingPlan'], $read['rows'][0]['schedule'], $read['rows'][0]['booking'], $read['rows'][0]['callTime'],
        ]);
    }

    public function test_an_export_needs_its_permission_and_has_only_what_the_user_may_see()
    {
        $this->trip([['Marilao', 'ADSIA CEBU', 1]], ['dispatch_schedule' => self::TODAY, 'remarks' => 'SECRET']);
        $this->trip([['Marilao', 'ILOILO', 2]], ['dispatch_schedule' => self::TODAY, 'remarks' => 'SECRET']);

        $iloilo = User::factory()->create(['branch_id' => Destination::firstWhere('name', 'ILOILO')->branch_id])->assignRole('Branch');
        $this->actingAs($iloilo);
        $this->assertSame([2], $this->quantities($this->export()));

        $planner = User::factory()->create()->assignRole('Planner');
        $this->assertStringNotContainsString('SECRET', json_encode($this->sheet($this->actingAs($planner)->export())->toArray()));

        $viewer = User::factory()->create()->givePermissionTo(['shipments.view', 'branches.view_all']);
        $this->actingAs($viewer)->export()->assertForbidden();
        $this->assertNull($this->get(route('dispatch.index'))->assertOk()->inertiaProps('loadingPlans'));
    }

    public function test_a_list_without_containers_or_with_too_many_is_explained()
    {
        $this->export()->assertRedirect()->assertInertiaFlash('toast.type', 'info');
        $this->export(['tab' => 'dispatched'])->assertRedirect()->assertInertiaFlash('toast.type', 'info');
        $this->from(route('dispatch.index'))->export(['plan' => ''])->assertSessionHasErrors('plan');

        for ($number = 0; $number <= LoadingPlanExportController::MAX_TRIPS; $number++) {
            $item ??= $this->trip([['Marilao', 'ILOILO', 1]], ['dispatch_schedule' => self::TODAY])->allocations->sole()->item;
            ShipmentAllocation::factory()->for(Shipment::factory()->create(['branch_id' => $item->dr->sto->destination->branch_id, 'dispatch_schedule' => self::TODAY]))->for($item, 'item')->create();
        }

        $this->export()->assertRedirect()->assertInertiaFlash('toast.message', 'One file holds up to 200 containers, and this has 202. Choose a date or another filter first.');
    }

    /**
     * A trip with one STO for each load. The first is the primary one.
     *
     * @param  list<array{string, string, int}>  $loads  The plant, destination and quantity of each.
     * @param  array<string, mixed>  $details
     */
    private function trip(array $loads, array $details): Shipment
    {
        $trip = Shipment::factory()->create(['branch_id' => Destination::firstWhere('name', $loads[0][1])->branch_id, ...$details]);

        foreach ($loads as $position => [$plant, $destination, $quantity]) {
            $sto = Sto::factory()->create([
                'source_plant_id' => SourcePlant::firstWhere('name', $plant)->id,
                'destination_id' => Destination::firstWhere('name', $destination)->id,
            ]);
            $item = StoItem::factory()->for(StoDr::factory()->for($sto)->create(['dr_number' => null]), 'dr')->create(['quantity' => $quantity]);
            ShipmentAllocation::factory()->for($trip)->for($item, 'item')->create([
                'quantity' => $quantity,
                'load_type' => $position === 0 ? 'PRIMARY' : 'CO_LOAD',
            ]);
        }

        return $trip;
    }

    /**
     * @param  array<string, string|int>  $filters
     */
    private function export(array $filters = []): TestResponse
    {
        return $this->get(route('dispatch.loading-plan', ['date' => self::TODAY, 'plan' => 'kalawaan_marilao', ...$filters]));
    }

    private function sheet(TestResponse $response): Worksheet
    {
        $response->assertOk();

        return IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet();
    }

    /**
     * @return list<int>
     */
    private function quantities(TestResponse $response): array
    {
        $sheet = $this->sheet($response);

        return array_column($sheet->rangeToArray('E2:E'.$sheet->getHighestDataRow(), formatData: false), 0);
    }
}
