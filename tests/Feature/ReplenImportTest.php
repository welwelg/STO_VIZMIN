<?php

namespace Tests\Feature;

use App\Events\ShipmentChanged;
use App\Models\Activity;
use App\Models\MonitoringPeriod;
use App\Models\Product;
use App\Models\ReplenImport;
use App\Models\Shipment;
use App\Models\ShipmentAllocation;
use App\Models\ShippingLine;
use App\Models\Sto;
use App\Models\StoDr;
use App\Models\StoItem;
use App\Models\Trucker;
use App\Models\User;
use Database\Seeders\BranchSeeder;
use Database\Seeders\MasterDataSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class ReplenImportTest extends TestCase
{
    use RefreshDatabase;

    /** The titles of the loading plan of a toller. */
    private const array LOADING_PLAN_TITLES = [
        'Item Code', 'Product Desc.', 'STO #', 'DR #', 'STO Qty', 'Source Plant', 'DESTINATION', 'SHIPPING LINE', 'PLATE #', '#OF TRIPS',
        'STATUS WAREHOUSE', 'DISPATCH SCHEDULE', 'BOOKING DATE', 'SHIPMENT MODE', 'CALL TIME', 'REMARKS',
    ];

    /** The titles of the Planner's file, with those the system does not use. */
    private const array TITLES = [
        'MATERIAL', 'Product Description', 'STO Qty', 'Destination', 'SOURCE PLANT', 'Total Weight', 'No. Of Pallets', 'Wks Cover',
        'MAX CAP PER CV', '# of CV', 'BATCH TO SERVED/REMARKS', "Planner's Remarks /Target ETA", 'Requested Shipping Line (Planner)',
        'STO #', 'DR', 'Source Plant', 'Dest Plant', 'STO Date', 'PLANNED DISPATCH  SCHEDULE', 'STR',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-09-15 09:00:00');
        Storage::fake('local');
        $this->seed([BranchSeeder::class, MasterDataSeeder::class, RolesAndPermissionsSeeder::class]);
        ShippingLine::create(['name' => '2GO']);
        $this->actingAs(User::factory()->create()->assignRole('Monitoring'));
    }

    public function test_a_new_file_goes_to_the_next_month_after_closing()
    {
        $replen = $this->upload([$this->row(['item' => '9FSE56117', 'quantity' => 54, 'sto' => 4700423678, 'dr' => 82551768, 'cv' => 1])]);
        $month = $this->get(route('replens.show', $replen))->assertOk()->inertiaProps('month');
        MonitoringPeriod::forMonth($month)->forceFill(['closed_at' => now()])->save();

        $page = $this->get(route('replens.show', $replen))->assertOk();
        $next = $page->inertiaProps('month');
        $this->assertGreaterThan($month, $next);
        $this->assertNotContains($month, array_column($page->inertiaProps('months'), 'value'));

        $this->post(route('replens.import', $replen), ['month' => $month])->assertSessionHasErrors('month');
        $this->assertSame([0, 0, null], [Sto::count(), Shipment::count(), $replen->fresh()->imported_at]);

        // The next month takes it, and both pages open with its container.
        $this->post(route('replens.import', $replen), ['month' => $next])->assertSessionHasNoErrors();
        $id = Shipment::query()->sole()->id;
        $this->assertSame([$id], array_column($this->get(route('shipments.index'))->inertiaProps('shipments.data'), 'id'));
        $this->assertSame([$id], array_column($this->get(route('dispatch.index'))->inertiaProps('trips.data'), 'id'));
    }

    public function test_each_cv_cell_becomes_one_container_without_a_cv_number()
    {
        Product::factory()->create(['item_code' => '9FSE56117', 'description' => 'Name in the system']);

        $replen = $this->upload([
            $this->row(['item' => '9FSE56117', 'quantity' => 54, 'weeks' => 5.84, 'sto' => 4700423678, 'dr' => 82551768, 'cv' => 1]),
            $this->row(['item' => '9FSE56102', 'quantity' => 324, 'sto' => 4700423678, 'dr' => 82551768]),
            $this->row(['item' => '9DCN58040', 'quantity' => 124, 'sto' => 4700423678, 'dr' => 82551795]),
            [],
            $this->row(['item' => '9DCN57352', 'quantity' => 684, 'sto' => 4700423683, 'dr' => 82551776, 'cv' => 1, 'line' => '2GO', 'remarks' => 'Earliest ETA']),
            $this->row(['item' => '9TCN57917', 'quantity' => 800, 'sto' => 4700423700, 'dr' => '', 'cv' => 1, 'line' => 'Regular', 'source' => 'NL01']),
            ['', '', 1986],
        ], merges: ['J2:J4']);

        $this->get(route('replens.show', $replen))->assertOk()->assertInertia(fn ($page) => $page
            ->component('replens/show')
            ->where('errorNotes', [])
            ->where('counts', ['stos' => 3, 'drs' => 3, 'containers' => 3, 'newProducts' => 4, 'existingStos' => 0])
            ->where('containers.0.stos.0.drs', ['82551768', '82551795'])
            ->where('containers.0.quantity', 502)
            ->where('month', '2026-09'));
        $this->assertSame(0, Sto::count());

        $this->post(route('replens.import', $replen), ['month' => '2026-09'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('shipments.index', ['month' => '2026-09']));

        [$first, $second, $third] = Shipment::with('allocations.item.product', 'allocations.item.dr.sto', 'shippingLine', 'period')->orderBy('id')->get()->all();
        $this->assertSame(
            [['9FSE56117', '82551768', 54], ['9FSE56102', '82551768', 324], ['9DCN58040', '82551795', 124]],
            $first->allocations->map(fn (ShipmentAllocation $load): array => [$load->item->product->item_code, $load->item->dr->dr_number, $load->quantity])->all(),
        );
        $this->assertSame([null, null, null], [$first->cv_ref, $second->cv_ref, $third->cv_ref]);
        $this->assertSame(['2026-09', '2GO', null], [$second->period->month, $second->shippingLine?->name, $second->notes]);
        $this->assertSame([null, 'Requested shipping line: Regular'], [$third->shipping_line_id, $third->notes]);

        $sto = Sto::where('sto_number', '4700423683')->sole();
        $this->assertSame(['Earliest ETA', '2026-09-14', 'Kalawaan', 'ADSIA CEBU'], [$sto->critical_rdd, $sto->sto_date->format('Y-m-d'), $sto->sourcePlant->name, $sto->destination->name]);
        $this->assertSame([null, 'Marilao'], [$third->allocations[0]->item->dr->dr_number, $third->allocations[0]->item->dr->sto->sourcePlant->name]);
        $this->assertSame('5.84', StoItem::where('quantity', 54)->sole()->weeks_cover);
        $this->assertSame('Name in the system', Product::where('item_code', '9FSE56117')->sole()->description);
        $this->assertSame([3, 3], [$replen->fresh()->stos_added, $replen->fresh()->containers_added]);
        $this->assertTrue(Activity::query()->where('subject_label', '4700423683')->where('causer_id', auth()->id())->exists());
    }

    public function test_an_import_sends_one_message_for_each_branch()
    {
        $replen = $this->upload([
            $this->row(['sto' => 4700000001, 'dr' => 80000001, 'cv' => 1]),
            $this->row(['sto' => 4700000002, 'dr' => 80000002, 'cv' => 1]),
            $this->row(['sto' => 4700000003, 'dr' => 80000003, 'cv' => 1, 'destination' => 'ILOILO']),
        ]);
        Event::fake([ShipmentChanged::class]);

        $this->post(route('replens.import', $replen), ['month' => '2026-09'])->assertSessionHasNoErrors();

        $this->assertSame(
            Shipment::query()->orderBy('id')->get()->groupBy('branch_id')->map(fn ($trips): array => ['ids' => $trips->modelKeys()])->values()->all(),
            Event::dispatched(ShipmentChanged::class)->flatten(1)->map->broadcastWith()->all(),
        );
        Event::assertDispatchedTimes(ShipmentChanged::class, 2);
    }

    public function test_the_containers_are_booked_on_the_day_of_the_upload_and_wait_on_the_dispatch_plan()
    {
        $replen = $this->upload([
            $this->row(['sto' => 'STO-1', 'cv' => 1, 'schedule' => '']),
            $this->row(['sto' => 'STO-2', 'cv' => 1]),
        ]);
        $preview = $this->get(route('replens.show', $replen))->assertOk();
        $this->assertSame(['Sep 15, 2026', 'Sep 14, 2026'], [$preview->inertiaProps('replen.bookingDate'), $preview->inertiaProps('containers.0.stos.0.date')]);

        $this->travelTo('2026-09-17 09:00:00');
        $this->post(route('replens.import', $replen), ['month' => '2026-09'])->assertSessionHasNoErrors();

        $trips = $this->get(route('dispatch.index'))->assertOk()->inertiaProps('trips.data');
        $this->assertSame([['STO-2'], ['STO-1']], array_map(fn (array $trip): array => array_column($trip['stos'], 'number'), $trips));

        foreach ($trips as $trip) {
            $this->assertSame(['Sep 15, 2026', 'Sep 14, 2026'], [$trip['fields']['booking_date']['text'], $trip['stos'][0]['fields']['sto_date']['text']]);
            $this->assertSame('Sep 15, 2026', $trip['stos'][0]['fields']['transmittal_date']['text']);
            $this->assertContains('transmittal_date', $trip['editableSto']);
        }

        $sto = Sto::firstWhere('sto_number', 'STO-1');
        $this->patch(route('stos.details', $sto), ['version' => $sto->version, 'transmittal_date' => '2026-09-16'])->assertSessionHasNoErrors();
        $this->assertSame('2026-09-16', $sto->fresh()->transmittal_date->format('Y-m-d'));
    }

    public function test_the_planned_dispatch_and_weeks_cover_of_the_file_are_saved_and_blanks_stay_blank()
    {
        $replen = $this->upload([
            $this->row(['sto' => 'STO-1', 'cv' => 1, 'weeks' => 0.5085]),
            $this->row(['sto' => 'STO-1', 'weeks' => 5.2371]),
            $this->row(['sto' => 'STO-1', 'weeks' => null]),
            $this->row(['sto' => 'STO-2', 'cv' => 1, 'weeks' => 'No stock', 'schedule' => '']),
            $this->row(['sto' => 'STO-3', 'cv' => 2, 'weeks' => 3, 'schedule' => 46281]),
            $this->row(['sto' => 'STO-3', 'cv' => 2, 'weeks' => 3, 'schedule' => 46283]),
        ], merges: ['J2:J4']);

        $preview = $this->get(route('replens.show', $replen))->assertOk();
        $this->assertContains(['message' => 'The Wks Cover "No stock" is not a number, so it stays blank.', 'lines' => ['5']], $preview->inertiaProps('warningNotes'));
        $this->assertSame(['Sep 16, 2026', null], array_map(fn (array $group): ?string => $group['stos'][0]['plannedDispatch'], $preview->inertiaProps('containers')));
        $this->assertSame(['0.51', '5.24', null], array_column($preview->inertiaProps('containers.0.stos.0.items'), 'weeksCover'));

        $this->post(route('replens.import', $replen), ['month' => '2026-09'])->assertSessionHasNoErrors();

        // An STO without a container has them too.
        $this->assertSame(['Sep 16, 2026', null, 'Sep 16, 2026, Sep 18, 2026'], Sto::orderBy('id')->pluck('plan_to_dispatch_transmittal')->all());
        $this->assertSame(['0.51', '5.24', null, null, '3.00', '3.00'], StoItem::orderBy('id')->pluck('weeks_cover')->all());

        // The STO shows the lowest and highest of its items, but does not save it.
        $trips = array_column($this->get(route('dispatch.index'))->assertOk()->inertiaProps('trips.data'), null, 'id');
        [$first, $second] = Shipment::orderBy('id')->pluck('id')->all();
        $this->assertSame(['value' => '', 'text' => '0.51 to 5.24'], $trips[$first]['stos'][0]['fields']['weeks_cover']);
        $this->assertSame(['value' => '', 'text' => null], $trips[$second]['stos'][0]['fields']['weeks_cover']);
        $this->assertSame(['0.51', '5.24', null], array_column($trips[$first]['items'], 'weeksCover'));
        $this->assertSame('3', $this->get(route('stos.show', Sto::firstWhere('sto_number', 'STO-3')))->assertOk()->inertiaProps('sto.weeksCover'));
    }

    public function test_the_same_file_twice_adds_nothing_and_a_longer_file_adds_only_the_new_stos()
    {
        $old = $this->row(['sto' => 'STO-1', 'dr' => 'DR-1', 'cv' => 1]);
        $this->post(route('replens.import', $first = $this->upload([$old])), ['month' => '2026-09'])->assertSessionHasNoErrors();

        $this->post(route('replens.import', $first), ['month' => '2026-09'])->assertSessionHasErrors(['file' => 'This file was already imported.']);
        $this->post(route('replens.import', $this->upload([$old])), ['month' => '2026-09'])
            ->assertSessionHasErrors(['file' => 'All STOs in this file are already in the system.']);

        $this->post(route('replens.import', $this->upload([$old, $this->row(['sto' => 'STO-2', 'dr' => 'DR-2', 'cv' => 1])])), ['month' => '2026-09'])
            ->assertSessionHasNoErrors();
        $this->assertSame(['STO-1', 'STO-2'], Sto::orderBy('id')->pluck('sto_number')->all());
        $this->assertSame([2, 2], [Shipment::count(), StoItem::count()]);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    #[DataProvider('unclearContainers')]
    public function test_items_of_an_unclear_cv_are_added_without_a_container(array $rows, string $warning)
    {
        $replen = $this->upload(array_map($this->row(...), $rows), merges: ['J2:J3']);

        $page = $this->get(route('replens.show', $replen))->assertOk();
        $this->assertStringContainsString($warning, $page->inertiaProps('warningNotes.0.message'));
        $this->assertSame(['2', '3'], $page->inertiaProps('warningNotes.0.lines'));

        $this->post(route('replens.import', $replen), ['month' => '2026-09'])->assertSessionHasNoErrors();
        $this->assertSame([2, 0], [Sto::count(), Shipment::count()]);
    }

    /**
     * @return array<string, array{list<array<string, mixed>>, string}>
     */
    public static function unclearContainers(): array
    {
        $rows = fn (array $first, array $second = []): array => [['sto' => 'A', 'dr' => '1', ...$first], ['sto' => 'B', 'dr' => '2', ...$second]];

        return [
            'no number' => [$rows([]), 'The # of CV is blank.'],
            'two containers' => [$rows(['cv' => 2]), 'The # of CV is 2, not 1.'],
            'two branches' => [$rows(['cv' => 1], ['destination' => 'BG01']), 'STOs of different branches'],
        ];
    }

    /**
     * @param  array<string, mixed>  $change
     */
    #[TestWith([['destination' => 'XX99'], 'XX99 is not a known destination. Add this code to the right one in Master data.'])]
    #[TestWith([['source' => 'XX99'], 'XX99 is not a known source plant. Add this code to the right one in Master data.'])]
    #[TestWith([['sto' => ''], 'The STO # is blank.'])]
    #[TestWith([['quantity' => 0], 'The STO Qty must be a whole number, more than zero.'])]
    #[TestWith([['quantity' => 1.5], 'The STO Qty must be a whole number, more than zero.'])]
    #[TestWith([['dr' => 'TAKEN'], 'DR TAKEN is already on another STO in the system.'])]
    #[TestWith([['dr' => 'DR-1'], 'DR DR-1 is on more than one STO in this file.'])]
    public function test_a_wrong_row_stops_the_whole_file(array $change, string $message)
    {
        StoDr::factory()->create(['dr_number' => 'TAKEN']);
        $replen = $this->upload([
            $this->row(['sto' => 'STO-1', 'dr' => 'DR-1', 'cv' => 1]),
            $this->row(['sto' => 'STO-2', 'dr' => 'DR-2', 'cv' => 1, ...$change]),
        ]);

        $this->assertContains($message, array_column($this->get(route('replens.show', $replen))->assertOk()->inertiaProps('errorNotes'), 'message'));
        $this->post(route('replens.import', $replen), ['month' => '2026-09'])->assertSessionHasErrors(['file' => $message]);
        $this->assertSame([1, 0, null], [Sto::count(), Shipment::count(), $replen->fresh()->imported_at]);
    }

    public function test_drs_are_read_the_way_planners_write_them()
    {
        $replen = $this->upload([
            $this->row(['sto' => 'STO-1', 'dr' => 82553612, 'cv' => 1, 'str' => 3000000755]),
            $this->row(['sto' => 'STO-1', 'dr' => '82553612 (PARTIAL DR)', 'str' => 3000000753]),
            $this->row(['sto' => 'STO-2', 'dr' => 'TO FOLLOW']),
            $this->row(['sto' => 'STO-3', 'dr' => 'To follow', 'cv' => 1, 'schedule' => '']),
        ], merges: ['J2:J4']);

        $page = $this->get(route('replens.show', $replen))->assertOk();
        $this->assertSame([['message' => '"82553612 (PARTIAL DR)" is read as DR 82553612.', 'lines' => ['3']]], $page->inertiaProps('warningNotes'));

        $this->post(route('replens.import', $replen), ['month' => '2026-09'])->assertSessionHasNoErrors();
        $this->assertSame(['82553612', null, null], StoDr::orderBy('id')->pluck('dr_number')->all());
        $this->assertSame(['3000000755', '3000000753', null, null], StoItem::orderBy('id')->pluck('str_ref')->all());
        $this->assertSame(['2026-09-16', null], Shipment::orderBy('id')->get()->map(fn (Shipment $trip): ?string => $trip->dispatch_schedule?->format('Y-m-d'))->all());
        $this->assertSame([2, 1], Shipment::orderBy('id')->get()->map(fn (Shipment $trip): int => $trip->allocations->unique('item.dr.sto_id')->count())->all());
    }

    public function test_notes_beside_the_table_become_the_remarks_of_the_container()
    {
        $coload = 'PLEASE COLOAD SLIPSHEET';
        $replen = $this->upload([
            [...$this->row(['sto' => 'STO-1', 'dr' => 'DR-1', 'cv' => 1]), '', $coload],
            [...$this->row(['sto' => 'STO-2', 'dr' => 'DR-2']), 'Fragile', 'Please coload  slipsheet'],
            [...$this->row(['sto' => 'STO-3', 'dr' => 'DR-3', 'cv' => 1]), '', 1027.5],
            [...$this->row(['sto' => 'STO-4', 'dr' => 'DR-4', 'cv' => 2]), '', $coload],
        ], merges: ['J2:J3'], titles: [...self::TITLES, 'REMARKS']);

        $page = $this->get(route('replens.show', $replen))->assertOk();
        $this->assertSame(["{$coload}\nFragile", null], array_column($page->inertiaProps('containers'), 'remarks'));
        $this->assertContains(
            ['message' => "The note \"{$coload}\" is not saved for these items, because they have no container yet.", 'lines' => ['5']],
            $page->inertiaProps('warningNotes'),
        );

        $this->post(route('replens.import', $replen), ['month' => '2026-09'])->assertSessionHasNoErrors();
        $this->assertSame(["{$coload}\nFragile", null], Shipment::orderBy('id')->pluck('remarks')->all());
    }

    public function test_all_visible_sheets_are_read_and_a_copied_sto_is_stopped()
    {
        $one = $this->row(['sto' => 'STO-1', 'dr' => 'DR-1', 'cv' => 1]);
        $two = $this->row(['sto' => 'STO-2', 'dr' => 'DR-2', 'cv' => 1]);
        $old = $this->row(['sto' => 'STO-OLD', 'dr' => 'DR-3', 'cv' => 1]);

        $page = $this->get(route('replens.show', $this->upload([$one], moreSheets: ['CEBU' => [$two], '-SEPT 1' => [$old]])))->assertOk();
        $this->assertSame([['Worksheet', 'CEBU'], 2, 2, []], [
            $page->inertiaProps('replen.sheets'), $page->inertiaProps('counts.stos'), $page->inertiaProps('counts.containers'), $page->inertiaProps('errorNotes'),
        ]);

        $page = $this->get(route('replens.show', $this->upload([$one], moreSheets: ['CEBU' => [$one]])))->assertOk();
        $this->assertSame([['message' => 'STO STO-1 is on more than one sheet.', 'lines' => ['Worksheet 2', 'CEBU 2']]], $page->inertiaProps('errorNotes'));
    }

    public function test_hidden_rows_are_left_out_and_reported()
    {
        $replen = $this->upload([
            $this->row(['sto' => 'STO-1', 'dr' => 'DR-1', 'cv' => 1]),
            $this->row(['sto' => 'STO-2', 'dr' => 'DR-2', 'cv' => 1]),
        ], hiddenRow: 3);

        $page = $this->get(route('replens.show', $replen))->assertOk();
        $this->assertSame('1 hidden or filtered rows in the file are not included.', $page->inertiaProps('warningNotes.0.message'));
        $this->assertSame(1, $page->inertiaProps('counts.stos'));
    }

    public function test_a_loading_plan_of_a_toller_adds_a_container_with_its_details_for_each_trip()
    {
        Trucker::create(['name' => 'RNE']);
        $replen = $this->upload([
            $this->loadingPlanRow(['item' => 'A', 'sto' => '4700436487', 'plate' => 'KAT 5916', 'trips' => 1]),
            $this->loadingPlanRow(['item' => 'TAKEN-OFF', 'sto' => '4700436487', 'quantity' => '0']),
            $this->loadingPlanRow(['item' => 'B', 'sto' => '4700436488', 'trips' => 1]),
            $this->loadingPlanRow(['item' => 'C', 'sto' => '4700436488']),
            ['MNLCEB000000001'],
        ], merges: ['I2:I5', 'J2:J3', 'J4:J5'], titles: self::LOADING_PLAN_TITLES);

        $page = $this->get(route('replens.show', $replen))->assertOk();
        $this->assertSame([], $page->inertiaProps('errorNotes'));
        $this->assertSame([
            ['message' => 'Items with 0 quantity are not added.', 'lines' => ['3']],
            ['message' => 'Rows with only an item code are not added.', 'lines' => ['6']],
        ], $page->inertiaProps('warningNotes'));
        $this->assertSame('2026-08', $page->inertiaProps('month'));
        $this->assertSame(
            ['Aug 31, 2026', '2GO', 'RNE', 'KAT 5916', 'Pier to Pier', '7:00 AM to 10:00 AM'],
            array_map(fn (string $name): ?string => $page->inertiaProps("containers.1.{$name}"), ['bookingDate', 'shippingLine', 'trucker', 'plate', 'mode', 'callTime']),
        );

        $this->post(route('replens.import', $replen), ['month' => '2026-09'])->assertSessionHasNoErrors();

        $containers = Shipment::with(['shippingLine', 'trucker', 'shipmentMode', 'warehouseStatus', 'allocations.item.product', 'allocations.item.dr.sto.sourcePlant'])->orderBy('id')->get();
        $this->assertSame([['A'], ['B', 'C']], $containers->map(fn (Shipment $shipment): array => $shipment->allocations->pluck('item.product.item_code')->all())->all());

        foreach ($containers as $container) {
            $this->assertSame(
                ['2GO', 'RNE', 'Pier to Pier', 'NEWLY_BOOKED', 'KAT 5916', '2026-08-31', '2026-09-20', '07:00', '10:00', null, 'URGENT', null, null],
                [
                    $container->shippingLine->name, $container->trucker->name, $container->shipmentMode->name, $container->warehouseStatus->code,
                    $container->plate_number, $container->booking_date->toDateString(), $container->dispatch_schedule->toDateString(),
                    substr($container->call_time_from, 0, 5), substr($container->call_time_to, 0, 5), $container->remarks, $container->dispatch_remarks, $container->cv_ref, $container->notes,
                ],
            );
            $sto = $container->allocations[0]->item->dr->sto;
            $this->assertSame(['IPIC', null, '2026-09-15'], [$sto->sourcePlant->name, $sto->sto_date, $sto->transmittal_date->toDateString()]);
            $this->assertNull($container->allocations[0]->item->dr->dr_number);
        }
    }

    public function test_the_remarks_of_a_loading_plan_are_only_on_the_dispatch_plan()
    {
        $replen = $this->upload([$this->loadingPlanRow(['item' => 'A', 'sto' => 'S', 'trips' => 1])], titles: self::LOADING_PLAN_TITLES);
        $page = $this->get(route('replens.show', $replen))->assertOk();
        $this->assertSame([null, 'URGENT'], [$page->inertiaProps('containers.0.remarks'), $page->inertiaProps('containers.0.dispatchRemarks')]);

        $this->post(route('replens.import', $replen), ['month' => '2026-09'])->assertSessionHasNoErrors();
        $container = Shipment::sole();
        $this->assertSame('URGENT', $this->get(route('dispatch.index', ['month' => '2026-09']))->assertOk()->inertiaProps('trips.data.0.fields.dispatch_remarks.text'));

        $this->patch(route('shipments.update', $container), ['version' => $container->version, 'dispatch_remarks' => 'EARLIEST SAILING'])->assertSessionHasNoErrors();

        $page = $this->get(route('shipments.show', $container))->assertOk()->assertDontSee('URGENT')->assertDontSee('EARLIEST SAILING')->assertDontSee('dispatch_remarks');
        $this->assertSame(['value' => '', 'text' => null], $page->inertiaProps('shipment.fields.remarks'));
        $table = $this->get(route('shipments.table', ['month' => '2026-09']))->assertOk()->assertDontSee('EARLIEST SAILING');
        $this->assertSame([null], array_column(array_column($table->inertiaProps('rows.data'), 'values'), 'remarks'));
    }

    #[TestWith(['PTC', 'Pet Plant'])]
    #[TestWith(['PETPLANT', 'Pet Plant'])]
    #[TestWith(['MAIN-INNO', 'Innopack'])]
    #[TestWith(['TFAC', 'TFAC'])]
    public function test_the_plants_are_found_the_way_the_tollers_write_them(string $written, string $plant)
    {
        $replen = $this->upload([$this->loadingPlanRow(['item' => 'A', 'sto' => 'S', 'source' => $written, 'trips' => 1])], titles: self::LOADING_PLAN_TITLES);

        $this->assertSame("{$plant} to ADSIA CEBU", $this->get(route('replens.show', $replen))->assertOk()->inertiaProps('containers.0.stos.0.route'));
    }

    /**
     * @param  array<string, mixed>  $change
     */
    #[TestWith([['line' => '2GO/NOBODY'], '"2GO/NOBODY" is not a shipping line and trucker in Master data, so it is kept as a note.', 'notes', 'Requested shipping line: 2GO/NOBODY'])]
    #[TestWith([['callTime' => '2500H-1000H'], 'The call time "2500H-1000H" could not be read, so it stays blank.', 'call_time_from', null])]
    #[TestWith([['mode' => 'BY AIR'], '"BY AIR" is not a shipment mode in Master data, so it stays blank.', 'shipment_mode_id', null])]
    #[TestWith([['status' => 'DISPATCHED'], 'The file says DISPATCHED. The container starts as newly booked, until you enter its date dispatched on the dispatch plan.', 'date_dispatched', null])]
    public function test_an_unclear_detail_of_a_loading_plan_does_not_stop_the_import(array $change, string $warning, string $field, ?string $saved)
    {
        $replen = $this->upload([$this->loadingPlanRow(['item' => 'A', 'sto' => 'S', 'line' => '2GO', 'trips' => 1, ...$change])], titles: self::LOADING_PLAN_TITLES);

        $this->assertSame([['message' => $warning, 'lines' => ['2']]], $this->get(route('replens.show', $replen))->assertOk()->inertiaProps('warningNotes'));

        $this->post(route('replens.import', $replen), ['month' => '2026-09'])->assertSessionHasNoErrors();
        $container = Shipment::sole();
        $this->assertSame([$saved, 'NEWLY_BOOKED'], [$container->getAttribute($field), $container->warehouseStatus->code]);
    }

    public function test_a_container_that_is_onsite_in_the_loading_plan_starts_as_onsite()
    {
        $replen = $this->upload([$this->loadingPlanRow(['item' => 'A', 'sto' => 'S', 'status' => 'ONSITE', 'trips' => 1])], titles: self::LOADING_PLAN_TITLES);

        $this->post(route('replens.import', $replen), ['month' => '2026-09'])->assertSessionHasNoErrors();

        $this->assertSame(['ONSITE', 'FOR_DISPATCH'], [Shipment::sole()->warehouseStatus->code, Shipment::sole()->overallStatus->code]);
    }

    public function test_a_file_that_is_not_a_replen_is_explained()
    {
        $this->post(route('replens.store'), ['file' => UploadedFile::fake()->create('replen.csv', 5)])
            ->assertSessionHasErrors(['file' => 'Upload an .xlsx file. Open other files in Excel and save them as .xlsx first.']);
        $tooLarge = new UploadedFile(__FILE__, 'replen.xlsx', error: UPLOAD_ERR_INI_SIZE, test: true);
        $this->post(route('replens.store'), ['file' => $tooLarge])->assertSessionHasErrors('file');
        $this->assertStringStartsWith('This file is larger than the server accepts now', session('errors')->first('file'));
        $this->assertSame(0, ReplenImport::count());

        $this->post(route('replens.store'), ['file' => UploadedFile::fake()->createWithContent('replen.xlsx', 'not excel')])->assertSessionHasNoErrors();
        $this->assertSame(
            'This file could not be read. Open it in Excel, save it as .xlsx and upload it again.',
            $this->get(route('replens.show', ReplenImport::sole()))->assertOk()->inertiaProps('errorNotes.0.message'),
        );

        $replen = $this->upload([], titles: ['MATERIAL', 'STO #']);
        $this->assertSame(
            'These columns were not found in the file: Product Description, STO Qty, DR, # of CV or # of trips, Source Plant, Destination.',
            $this->get(route('replens.show', $replen))->assertOk()->inertiaProps('errorNotes.0.message'),
        );
    }

    #[TestWith(['Planner'])]
    #[TestWith(['Branch'])]
    #[TestWith(['Viewer'])]
    public function test_other_roles_cannot_upload_or_import(string $role)
    {
        $replen = $this->upload([$this->row(['sto' => 'STO-1', 'cv' => 1])]);
        $this->actingAs(User::factory()->create()->assignRole($role));

        $this->get(route('replens.index'))->assertForbidden();
        $this->get(route('replens.show', $replen))->assertForbidden();
        $this->post(route('replens.store'))->assertForbidden();
        $this->post(route('replens.import', $replen), ['month' => '2026-09'])->assertForbidden();
        $this->delete(route('replens.destroy', $replen))->assertForbidden();
        $this->assertFalse($this->get(route('shipments.index'))->inertiaProps('canUpload'));
        $this->assertSame(0, Sto::count());
    }

    public function test_an_upload_can_be_removed_until_it_is_imported()
    {
        $replen = $this->upload([$this->row(['sto' => 'STO-1', 'cv' => 1])]);
        $this->delete(route('replens.destroy', $replen))->assertRedirect(route('replens.index'));
        $this->assertModelMissing($replen);
        Storage::disk('local')->assertMissing($replen->path);

        $imported = $this->upload([$this->row(['sto' => 'STO-1', 'cv' => 1])]);
        $this->post(route('replens.import', $imported), ['month' => '2026-09'])->assertSessionHasNoErrors();
        $this->delete(route('replens.destroy', $imported))->assertForbidden();
    }

    /**
     * One line of the file, in the order of the titles.
     *
     * @param  array<string, mixed>  $values
     * @return list<mixed>
     */
    private function row(array $values): array
    {
        $values += [
            'item' => '9DCN55505', 'quantity' => 10, 'destination' => 'AD01', 'source' => 'DM01', 'weeks' => 4.5, 'cv' => null,
            'remarks' => '', 'line' => '', 'dr' => '', 'date' => 46279, 'schedule' => 46281, 'str' => null,
        ];

        return [
            $values['item'], "Product {$values['item']}", $values['quantity'], $values['destination'], $values['source'], 1027.62, 2, $values['weeks'],
            432, $values['cv'], '6230IN', $values['remarks'], $values['line'], $values['sto'], $values['dr'], $values['source'], $values['destination'], $values['date'], $values['schedule'], $values['str'],
        ];
    }

    /**
     * @param  array<string, mixed>  $values
     * @return list<mixed>
     */
    private function loadingPlanRow(array $values): array
    {
        $values += [
            'quantity' => 10, 'source' => 'IPIC', 'line' => '2GO/RNE', 'plate' => null, 'trips' => null,
            'status' => 'NEWLY BOOKED', 'mode' => 'PIER TO PIER', 'callTime' => '0700H-1000H',
        ];

        // 46285 is Sep 20, 2026 and 46265 is Aug 31, 2026.
        return [
            $values['item'], "Product {$values['item']}", $values['sto'], 'TF', $values['quantity'], $values['source'], 'ADSIA CEBU', $values['line'],
            $values['plate'], $values['trips'], $values['status'], 46285, 46265, $values['mode'], $values['callTime'], 'URGENT',
        ];
    }

    /**
     * @param  list<list<mixed>>  $rows
     * @param  list<string>  $merges
     * @param  list<string>  $titles
     * @param  array<string, list<list<mixed>>>  $moreSheets  A name that starts with "-" is a hidden sheet.
     */
    private function upload(array $rows, array $merges = [], ?int $hiddenRow = null, array $titles = self::TITLES, array $moreSheets = []): ReplenImport
    {
        $workbook = new Spreadsheet;
        $sheet = $workbook->getActiveSheet()->fromArray([$titles, ...$rows]);
        array_map($sheet->mergeCells(...), $merges);

        if ($hiddenRow !== null) {
            $sheet->getRowDimension($hiddenRow)->setVisible(false);
        }

        foreach ($moreSheets as $name => $sheetRows) {
            $workbook->createSheet()->setTitle(ltrim($name, '-'))->fromArray([$titles, ...$sheetRows])
                ->setSheetState(str_starts_with($name, '-') ? Worksheet::SHEETSTATE_HIDDEN : Worksheet::SHEETSTATE_VISIBLE);
        }

        $path = tempnam(sys_get_temp_dir(), 'replen');
        (new Xlsx($workbook))->save($path);

        $this->post(route('replens.store'), ['file' => new UploadedFile($path, 'replen.xlsx', test: true)])->assertSessionHasNoErrors();
        unlink($path);

        return ReplenImport::latest('id')->firstOrFail();
    }
}
