<?php

namespace Tests\Feature;

use App\Events\ShipmentChanged;
use App\Models\Activity;
use App\Models\Branch;
use App\Models\Destination;
use App\Models\OverallStatus;
use App\Models\Shipment;
use App\Models\ShipmentAllocation;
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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class DispatchPlanTest extends TestCase
{
    use RefreshDatabase;

    private const string TODAY = '2026-12-24';

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(self::TODAY.' 09:00:00');
        $this->seed([BranchSeeder::class, MasterDataSeeder::class, RolesAndPermissionsSeeder::class]);
        $this->actingAs(User::factory()->create()->assignRole('Monitoring'));
    }

    public function test_guests_are_redirected_to_the_login_page()
    {
        auth()->logout();

        $this->get(route('dispatch.index'))->assertRedirect(route('login'));
    }

    public function test_the_plan_of_a_day_has_one_row_per_trip_by_call_time_with_its_items()
    {
        $noTime = $this->trip(['dispatch_schedule' => self::TODAY]);
        $late = $this->trip(['dispatch_schedule' => self::TODAY, 'call_time_from' => '13:00']);
        $early = $this->trip(['dispatch_schedule' => self::TODAY, 'call_time_from' => '08:00', 'plate_number' => 'ABC 123'], stos: 2);
        $this->trip(['dispatch_schedule' => '2026-12-25']);

        $this->assertSame([$early->id, $late->id, $noTime->id], $this->listed());

        $row = $this->get(route('dispatch.index', ['date' => self::TODAY]))->inertiaProps('trips.data.0');
        $this->assertSame(['8:00 AM', 'ABC 123', 20], [$row['fields']['call_time_from']['text'], $row['fields']['plate_number']['text'], $row['quantity']]);
        $this->assertSame($early->allocations->pluck('item.dr.sto.sto_number')->all(), array_column($row['items'], 'sto'));
        $this->assertCount(2, $row['items']);
    }

    public function test_the_page_opens_with_every_trip_that_did_not_leave_yet_by_schedule()
    {
        $unscheduled = $this->trip([]);
        $later = $this->trip(['dispatch_schedule' => '2026-12-30']);
        $late = $this->trip(['dispatch_schedule' => '2026-12-20']);
        $this->trip(['dispatch_schedule' => self::TODAY, 'date_dispatched' => self::TODAY]);

        $page = $this->get(route('dispatch.index'))->assertOk();

        $this->assertSame('waiting', $page->inertiaProps('filters.tab'));
        $this->assertSame([$late->id, $later->id, $unscheduled->id], array_column($page->inertiaProps('trips.data'), 'id'));
    }

    public function test_late_and_unscheduled_trips_are_not_lost()
    {
        $late = $this->trip(['dispatch_schedule' => '2026-12-20']);
        $this->trip(['dispatch_schedule' => '2026-12-20', 'date_dispatched' => '2026-12-21']);
        $unscheduled = $this->trip([]);
        $leftWithoutSchedule = $this->trip(['date_dispatched' => self::TODAY]);

        $this->assertSame([$leftWithoutSchedule->id], $this->listed());
        $this->assertSame([$late->id], $this->listed(['tab' => 'late']));
        $this->assertSame([$unscheduled->id], $this->listed(['tab' => 'unscheduled']));
        $this->assertSame(['waiting' => 2, '' => 1, 'late' => 1, 'unscheduled' => 1, 'dispatched' => 2], $this->get(route('dispatch.index'))->inertiaProps('counts'));
    }

    public function test_the_plan_can_be_filtered_by_plant_destination_and_warehouse_status()
    {
        $cebu = $this->trip(['dispatch_schedule' => self::TODAY]);
        $onsite = WarehouseStatus::where('code', 'ONSITE')->sole()->id;
        $iloilo = $this->trip(['dispatch_schedule' => self::TODAY, 'warehouse_status_id' => $onsite], destination: 'ILOILO', plant: 'Marilao');

        $this->assertSame([$iloilo->id], $this->listed(['destination' => Destination::where('name', 'ILOILO')->sole()->id]));
        $this->assertSame([$cebu->id], $this->listed(['plant' => SourcePlant::where('name', 'Kalawaan')->sole()->id]));
        $this->assertSame([$iloilo->id], $this->listed(['status' => $onsite]));
        $this->assertSame([], $this->listed(['status' => $onsite, 'plant' => SourcePlant::where('name', 'Kalawaan')->sole()->id]));
    }

    #[TestWith([['date' => '24-12-2026'], 'date'])]
    #[TestWith([['tab' => 'other'], 'tab'])]
    #[TestWith([['month' => '2026-13'], 'month'])]
    public function test_wrong_filters_are_rejected(array $filters, string $field)
    {
        $this->get(route('dispatch.index', $filters))->assertSessionHasErrors($field);
    }

    public function test_a_truck_or_status_change_shows_on_every_sto_with_its_event_and_history()
    {
        $trip = $this->trip(['dispatch_schedule' => self::TODAY], stos: 2);
        [$first, $second] = Trucker::factory()->count(2)->create()->all();

        foreach ([
            ['plate_number' => 'ABC 123'], ['plate_number' => 'XYZ 789'], ['trucker_id' => $first->id], ['trucker_id' => $second->id],
            ['trucker_id' => null], ['warehouse_status_id' => WarehouseStatus::where('code', 'ONSITE')->sole()->id],
        ] as $change) {
            $this->from(route('dispatch.index'))
                ->patch(route('shipments.update', $trip), ['version' => $trip->fresh()->version, ...$change])
                ->assertSessionHasNoErrors()
                ->assertRedirect(route('dispatch.index'));
        }

        $rows = $this->get(route('shipments.table'))->inertiaProps('rows.data');
        $this->assertCount(2, array_unique(array_column(array_column($rows, 'values'), 'sto')));
        $this->assertSame(['XYZ 789', 'XYZ 789'], array_column(array_column($rows, 'values'), 'plate'));
        $this->assertSame(['ONSITE', 'ONSITE'], array_column(array_column($rows, 'values'), 'warehouse'));
        $this->assertSame('FOR_DISPATCH', $trip->fresh()->overallStatus->code);
        $this->assertSame([
            'Plate #: ABC 123', 'Plate # changed from ABC 123 to XYZ 789', "Trucker: {$first->name}",
            "Trucker changed from {$first->name} to {$second->name}", "Trucker {$second->name} removed", 'Status at warehouse: ONSITE',
        ], $trip->events()->pluck('description')->reverse()->values()->all());
        $this->assertContains(
            ['field' => 'Plate #', 'old' => 'ABC 123', 'new' => 'XYZ 789'],
            Activity::query()->whereMorphedTo('subject', $trip)->where('event', 'updated')->get()->flatMap->fieldChanges()->all(),
        );
    }

    public function test_selected_trips_get_the_same_details_with_their_history_and_one_message_per_branch()
    {
        $cebu = [$this->trip(['plate_number' => 'ABC 123']), $this->trip([])];
        $iloilo = $this->trip([], destination: 'ILOILO');
        $notSelected = $this->trip([]);
        $trucker = Trucker::factory()->create();
        Event::fake([ShipmentChanged::class]);

        $this->updateTrips([...$cebu, $iloilo], ['trucker_id' => $trucker->id, 'date_dispatched' => self::TODAY])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('dispatch.index'));

        foreach ([...$cebu, $iloilo] as $trip) {
            $trip->refresh();
            $this->assertSame([$trucker->id, self::TODAY, 'DISPATCHED', 2], [
                $trip->trucker_id, $trip->date_dispatched->toDateString(), $trip->warehouseStatus->code, $trip->version,
            ]);
            $this->assertTrue($trip->events()->where('description', "Trucker: {$trucker->name}")->exists());
            $this->assertTrue(Activity::query()->whereMorphedTo('subject', $trip)->where('event', 'updated')->where('causer_id', auth()->id())->exists());
        }

        $this->assertSame('ABC 123', $cebu[0]->plate_number);
        $this->assertSame([null, 1], [$notSelected->fresh()->trucker_id, $notSelected->fresh()->version]);
        Event::assertDispatchedTimes(ShipmentChanged::class, 2);
        Event::assertDispatched(ShipmentChanged::class, fn (ShipmentChanged $event): bool => $event->broadcastWith() === ['ids' => array_column($cebu, 'id')]);
    }

    public function test_no_trip_is_saved_when_one_of_them_changed_in_the_meantime()
    {
        $first = $this->trip([]);
        $second = $this->trip(['cv_ref' => 'TCLU-1']);
        $this->patch(route('shipments.update', $second), ['version' => 1, 'vessel' => 'Someone else']);

        $this->updateTrips([$first, $second], ['vessel' => 'MV Test'])->assertSessionHasErrors([
            'trips' => "Trip {$second->id}, TCLU-1: Someone else changed this container first. The page now shows the latest version. Check it, then save again.",
        ]);

        $this->assertSame([null, 'Someone else'], [$first->fresh()->vessel, $second->fresh()->vessel]);
    }

    public function test_trips_that_cannot_take_a_detail_are_all_named_and_nothing_is_saved()
    {
        $open = $this->trip([]);
        $withEtd = [$this->trip(['etd' => '2026-12-20']), $this->trip(['etd' => '2026-12-21'])];
        $delivered = $this->trip(['date_dispatched' => '2026-12-01', 'atd' => '2026-12-02', 'ata_port' => '2026-12-03', 'discharged_date' => '2026-12-04', 'delivered_date' => '2026-12-05']);

        $this->updateTrips([$open, ...$withEtd, $delivered], ['etd' => '2026-12-28'])->assertSessionHasErrors([
            'etd' => "The first date is already saved and cannot change: Trip {$withEtd[0]->id}; Trip {$withEtd[1]->id}. Use the latest date for these.",
            'trips' => "Already delivered, so the details are locked: Trip {$delivered->id}.",
        ]);

        $this->assertNull($open->fresh()->etd);
    }

    public function test_a_wrong_bulk_change_is_explained()
    {
        $trip = $this->trip([]);

        $this->updateTrips([$trip], [])->assertSessionHasErrors(['trips' => 'Fill in at least one detail to change.']);
        $this->updateTrips([], ['vessel' => 'MV Test'])->assertSessionHasErrors('trips');
        $this->updateTrips([$trip], ['date_dispatched' => '2026-12-25'])->assertSessionHasErrors(['date_dispatched' => 'The date dispatched cannot be in the future.']);
        $this->updateTrips([$trip], ['warehouse_status_id' => WarehouseStatus::where('code', 'DISPATCHED')->sole()->id])
            ->assertSessionHasErrors(['warehouse_status_id' => "Trip {$trip->id}: Enter the date dispatched. The status then changes by itself."]);
        $this->assertSame(1, $trip->fresh()->version);
    }

    public function test_a_bulk_change_needs_the_permission_for_its_details_and_reaches_only_visible_trips()
    {
        $own = $this->trip([]);
        $other = $this->trip([], destination: 'ILOILO');
        $user = User::factory()->create(['branch_id' => $own->branch_id]);
        $user->givePermissionTo('shipments.view', 'dispatch.manage');
        $this->actingAs($user);

        $this->updateTrips([$own], ['vessel' => 'MV Test'])->assertForbidden();
        $this->updateTrips([$own, $other], ['call_time_from' => '08:00'])->assertSessionHasErrors([
            'trips' => 'Some of these containers are no longer in the list. Check it, then select them again.',
        ]);
        $this->assertNull($own->fresh()->call_time_from);
        $this->updateTrips([$own], ['call_time_from' => '08:00'])->assertSessionHasNoErrors();
        $this->assertStringStartsWith('08:00', $own->fresh()->call_time_from);

        $this->actingAs(User::factory()->create()->assignRole('Planner'));
        $this->updateTrips([$own], ['call_time_from' => '09:00'])->assertForbidden();
    }

    public function test_the_changed_lines_are_saved_together_each_with_its_own_details()
    {
        $first = $this->trip(['dispatch_schedule' => self::TODAY]);
        $second = $this->trip(['plate_number' => 'OLD 1']);
        $sto = $first->allocations[0]->item->dr->sto;
        $dispatched = WarehouseStatus::where('code', 'DISPATCHED')->sole()->id;
        $this->assertSame((string) $dispatched, $this->get(route('dispatch.index'))->inertiaProps('dispatchedStatus'));
        Event::fake([ShipmentChanged::class]);

        $this->saveLines([
            'trips' => [
                $first->id => ['version' => 1, 'details' => ['plate_number' => ' ABC 123 ', 'date_dispatched' => self::TODAY, 'warehouse_status_id' => (string) $dispatched]],
                $second->id => ['version' => 1, 'details' => ['plate_number' => '']],
            ],
            'stos' => [$sto->id => ['version' => $sto->fresh()->version, 'details' => ['sto_date' => '2026-12-22', 'critical_rdd' => " Rush\n"]]],
        ])->assertSessionHasNoErrors()->assertRedirect(route('dispatch.index'));

        $first->refresh();
        $this->assertSame(['ABC 123', self::TODAY, 'DISPATCHED'], [$first->plate_number, $first->date_dispatched->toDateString(), $first->warehouseStatus->code]);
        $this->assertNull($second->fresh()->plate_number);
        $this->assertSame(['2026-12-22', " Rush\n"], [$sto->fresh()->sto_date->toDateString(), $sto->fresh()->critical_rdd]);
        $this->assertTrue(Activity::query()->whereMorphedTo('subject', $first)->where('event', 'updated')->where('causer_id', auth()->id())->exists());
        Event::assertDispatchedOnce(ShipmentChanged::class);
    }

    public function test_nothing_is_saved_when_one_of_the_changed_lines_is_wrong_and_every_problem_is_named()
    {
        $good = $this->trip([]);
        $future = $this->trip([]);
        $this->saveLines(['trips' => [
            $good->id => ['version' => 1, 'details' => ['plate_number' => 'ABC 123']],
            $future->id => ['version' => 1, 'details' => ['date_dispatched' => '2026-12-25']],
        ]])->assertSessionHasErrors(["trips.{$future->id}.details.date_dispatched" => 'The date dispatched cannot be in the future.']);

        $noDate = $this->trip([]);
        $changed = $this->trip([]);
        $this->patch(route('shipments.update', $changed), ['version' => 1, 'vessel' => 'Someone else']);
        $withEtd = $this->trip(['etd' => '2026-12-20']);
        $sto = $good->allocations[0]->item->dr->sto;
        $this->saveLines([
            'trips' => [
                $good->id => ['version' => 1, 'details' => ['plate_number' => 'ABC 123']],
                $noDate->id => ['version' => 1, 'details' => ['warehouse_status_id' => WarehouseStatus::where('code', 'DISPATCHED')->sole()->id]],
                $changed->id => ['version' => 1, 'details' => ['vessel' => 'Mine']],
                $withEtd->id => ['version' => 1, 'details' => ['etd' => '2026-12-28']],
            ],
            'stos' => [$sto->id => ['version' => 99, 'details' => ['source_area' => 'North']]],
        ])->assertSessionHasErrors([
            "trips.{$noDate->id}.details.warehouse_status_id" => 'Enter the date dispatched. The status then changes by itself.',
            "trips.{$changed->id}.version" => 'Someone else changed this container first. The page now shows the latest version. Check it, then save again.',
            "trips.{$withEtd->id}.details.etd" => 'The first date is already saved and cannot change. Use the latest date.',
            "stos.{$sto->id}.version" => 'Someone else changed this STO while you were editing it, so your changes were not saved.',
        ]);

        $this->assertSame([null, 1], [$good->fresh()->plate_number, $good->fresh()->version]);
        $this->assertSame('Someone else', $changed->fresh()->vessel);
    }

    public function test_changed_lines_need_the_permission_and_reach_only_visible_trips_and_stos()
    {
        $own = $this->trip([]);
        $other = $this->trip([], destination: 'ILOILO');
        $otherSto = $other->allocations[0]->item->dr->sto;
        $plate = fn (Shipment $trip): array => [$trip->id => ['version' => 1, 'details' => ['plate_number' => 'ABC 123']]];
        $user = User::factory()->create(['branch_id' => $own->branch_id]);
        $user->givePermissionTo('shipments.view', 'dispatch.manage', 'critical_rdd.edit');
        $this->actingAs($user);
        $gone = ['trips' => 'Some of these containers are no longer in the list. Refresh the page and check them.'];

        $this->saveLines(['trips' => $plate($own) + $plate($other)])->assertSessionHasErrors($gone);
        $this->saveLines(['trips' => $plate($own), 'stos' => [$otherSto->id => ['version' => 1, 'details' => ['critical_rdd' => 'Rush']]]])->assertSessionHasErrors($gone);
        $this->assertNull($own->fresh()->plate_number);

        foreach ([
            ['trips' => [$own->id => ['version' => 1, 'details' => ['vessel' => 'MV Test']]]],
            ['trips' => [$own->id => ['version' => 1, 'details' => ['ata_port' => self::TODAY]]]],
            ['stos' => [$own->allocations[0]->item->dr->sto_id => ['version' => 1, 'details' => ['sto_date' => self::TODAY]]]],
        ] as $changes) {
            $this->saveLines($changes)->assertForbidden();
        }

        $this->saveLines([])->assertSessionHasErrors('trips');
        $this->saveLines(['trips' => $plate($own)])->assertSessionHasNoErrors();
        $this->assertSame('ABC 123', $own->fresh()->plate_number);
    }

    public function test_one_truck_can_have_two_trips_at_the_same_call_time()
    {
        $details = ['dispatch_schedule' => self::TODAY, 'call_time_from' => '08:00', 'plate_number' => 'ABC 123'];
        $first = $this->trip($details);
        $second = $this->trip(['dispatch_schedule' => self::TODAY]);

        $this->patch(route('shipments.update', $second), ['version' => 1, 'call_time_from' => '08:00', 'plate_number' => 'ABC 123'])->assertSessionHasNoErrors();

        $this->assertSame([$first->id, $second->id], $this->listed());
    }

    public function test_the_truck_vessel_and_booking_details_can_change_on_the_plan()
    {
        $trip = $this->trip(['dispatch_schedule' => self::TODAY, 'etd' => '2026-12-26']);

        $page = $this->get(route('dispatch.index'));
        // The first ETD never changes, and the dates after departure are not on the plan.
        $this->assertSame([
            'month', 'shipping_line_id', 'cv_ref', 'first_leg_sd_ref', 'sd_ref', 'booking_no', 'vessel', 'shipment_mode_id', 'booking_date', 'eta_port',
            'latest_etd', 'latest_eta_port', 'notes', 'trucker_id', 'plate_number', 'warehouse_status_id', 'dispatch_schedule',
            'call_time_from', 'call_time_to', 'date_dispatched', 'remarks', 'dispatch_remarks',
        ], $page->inertiaProps('trips.data.0.editable'));
        $this->assertSame(['month', 'shipping_line_id', 'trucker_id', 'warehouse_status_id', 'shipment_mode_id'], array_keys($page->inertiaProps('choices')));

        $this->from(route('dispatch.index'))
            ->patch(route('shipments.update', $trip), ['version' => 1, 'vessel' => 'MV Test'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('dispatch.index'));
        $this->assertSame('MV Test', $this->get(route('dispatch.index'))->inertiaProps('trips.data.0.fields.vessel.text'));
    }

    public function test_each_sto_on_the_plan_shows_its_own_details_to_change()
    {
        $trip = $this->trip(['dispatch_schedule' => self::TODAY], stos: 2);
        [$first, $second] = $trip->allocations->pluck('item.dr.sto')->all();
        $first->update(['sto_date' => '2026-12-22']);
        $second->update(['sto_date' => null]);

        $this->from(route('dispatch.index'))
            ->patch(route('stos.details', $second), ['version' => $second->fresh()->version, 'critical_rdd' => 'Rush'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('dispatch.index'));

        $row = $this->get(route('dispatch.index'))->inertiaProps('trips.data.0');
        $this->assertSame([$first->sto_number, $second->sto_number], array_column($row['stos'], 'number'));
        $this->assertSame(['Dec 22, 2026', null], array_column(array_column(array_column($row['stos'], 'fields'), 'sto_date'), 'text'));
        $this->assertSame('Rush', $row['stos'][1]['fields']['critical_rdd']['text']);
        $this->assertContains('critical_rdd', $row['editableSto']);
    }

    public function test_each_sto_on_the_plan_lists_its_drs_in_that_container()
    {
        $trip = $this->trip([], stos: 2);
        [$first, $second] = $trip->allocations->pluck('item.dr')->all();
        $first->update(['dr_number' => '82577941']);
        $second->update(['dr_number' => null]);
        $sameDr = StoItem::factory()->for($first, 'dr')->create(['line_number' => 2, 'quantity' => 10]);
        $anotherDr = StoItem::factory()->for(StoDr::factory()->for($first->sto)->create(['dr_number' => '82577942']), 'dr')->create(['quantity' => 10]);
        ShipmentAllocation::factory()->for($trip)->for($sameDr, 'item')->create(['quantity' => 10]);
        ShipmentAllocation::factory()->for($trip)->for($anotherDr, 'item')->create(['quantity' => 10]);
        StoDr::factory()->for($first->sto)->create(['dr_number' => 'NOT-LOADED']);

        $stos = $this->get(route('dispatch.index'))->assertOk()->inertiaProps('trips.data.0.stos');

        $this->assertSame([$first->sto->sto_number, $second->sto->sto_number], array_column($stos, 'number'));
        $this->assertSame([['82577941', '82577942'], [null]], array_map(fn (array $sto): array => array_column($sto['drs'], 'number'), $stos));
    }

    public function test_only_dispatch_managers_edit_the_trips_of_the_plan()
    {
        $trip = $this->trip(['dispatch_schedule' => self::TODAY]);

        foreach (['Planner' => true, 'Viewer' => false] as $role => $editsStos) {
            $this->actingAs(User::factory()->create()->assignRole($role));
            $row = $this->get(route('dispatch.index'))->assertOk()->inertiaProps('trips.data.0');
            $this->assertSame([[], $editsStos], [$row['editable'], in_array('sto_date', $row['editableSto'], true)]);
            $this->patch(route('shipments.update', $trip), ['version' => 1, 'plate_number' => 'ABC 123'])->assertForbidden();
        }

        $this->actingAs(User::factory()->create())->get(route('dispatch.index'))->assertForbidden();
    }

    public function test_dispatched_trips_are_listed_by_the_day_they_left_and_each_day_opens()
    {
        $this->trip(['dispatch_schedule' => '2026-12-20', 'date_dispatched' => '2026-12-22']);
        $late = $this->trip(['date_dispatched' => '2026-12-23', 'call_time_from' => '13:00']);
        $early = $this->trip(['date_dispatched' => '2026-12-23', 'call_time_from' => '08:00']);
        $iloilo = $this->trip(['date_dispatched' => self::TODAY], destination: 'ILOILO');
        $this->trip(['dispatch_schedule' => '2026-12-23']);
        foreach (['DISPATCHED' => [$early, $iloilo], 'IN_TRANSIT' => [$late]] as $code => $trips) {
            array_map(fn (Shipment $trip): bool => $trip->forceFill(['overall_status_id' => OverallStatus::where('code', $code)->sole()->id])->save(), $trips);
        }
        $page = fn (array $filters = []): TestResponse => $this->get(route('dispatch.index', ['tab' => 'dispatched', ...$filters]))->assertOk();
        $days = fn (array $filters = []): array => array_column($page($filters)->inertiaProps('days.data'), 'trips', 'date');

        $this->assertSame([self::TODAY => 1, '2026-12-23' => 2, '2026-12-22' => 1], $days());
        // Where a trip is after it left is only on STO monitoring.
        $this->assertSame(['date', 'trips', 'plants'], array_keys($page()->inertiaProps('days.data.1')));
        $this->assertNull($page()->inertiaProps('trips'));
        $this->assertSame([self::TODAY => 1], $days(['destination' => Destination::where('name', 'ILOILO')->sole()->id]));

        $opened = $page(['dispatched' => '2026-12-23']);
        $this->assertSame([$early->id, $late->id], array_column($opened->inertiaProps('trips.data'), 'id'));
        $this->assertArrayNotHasKey('status', $opened->inertiaProps('trips.data.1'));
        $this->assertSame(4, $opened->inertiaProps('counts.dispatched'));
        // The other days stay in the list.
        $this->assertSame($days(), $days(['dispatched' => '2026-12-23']));
        $this->assertNull($page(['tab' => 'waiting'])->inertiaProps('days'));
        $this->assertSame([], $page(['dispatched' => '2026-12-21'])->inertiaProps('trips.data'));
        $this->get(route('dispatch.index', ['dispatched' => 'yesterday']))->assertSessionHasErrors('dispatched');

        $this->actingAs(User::factory()->create(['branch_id' => $iloilo->branch_id])->assignRole('Branch'));
        $this->assertSame([self::TODAY => 1], $days());
        $this->assertSame([], $page(['dispatched' => '2026-12-23'])->inertiaProps('trips.data'));
    }

    public function test_the_plan_can_be_searched_by_sto_and_dr_in_every_tab()
    {
        $waiting = $this->trip([]);
        $left = $this->trip(['date_dispatched' => '2026-12-22']);
        $this->trip(['date_dispatched' => '2026-12-23']);
        $iloilo = $this->trip([], destination: 'ILOILO');
        $dr = fn (Shipment $trip): StoDr => $trip->allocations->sole()->item->dr;
        $page = fn (array $filters): TestResponse => $this->get(route('dispatch.index', $filters))->assertOk();

        $bySto = $page(['search' => " {$dr($waiting)->sto->sto_number} "]);
        $this->assertSame([$waiting->id], array_column($bySto->inertiaProps('trips.data'), 'id'));
        $this->assertSame([1, 0, 1], [$bySto->inertiaProps('counts.waiting'), $bySto->inertiaProps('counts.dispatched'), $bySto->inertiaProps('summary.total')]);

        $byDr = $page(['search' => $dr($left)->dr_number, 'tab' => 'dispatched']);
        $this->assertSame(['2026-12-22'], array_column($byDr->inertiaProps('days.data'), 'date'));
        // On another tab, the counts tell where it is.
        $this->assertSame([[], 1], [$page(['search' => $dr($left)->dr_number])->inertiaProps('trips.data'), $byDr->inertiaProps('counts.dispatched')]);

        $this->actingAs(User::factory()->create(['branch_id' => $iloilo->branch_id])->assignRole('Branch'));
        $this->assertSame([], $page(['search' => $dr($waiting)->sto->sto_number])->inertiaProps('trips.data'));
    }

    public function test_an_open_day_is_on_its_own_page_of_days_and_another_page_closes_it()
    {
        for ($day = 0; $day < 33; $day++) {
            $this->trip(['date_dispatched' => today()->subDays($day)->toDateString()]);
        }
        $page = fn (array $filters): TestResponse => $this->get(route('dispatch.index', ['tab' => 'dispatched', ...$filters]))->assertOk();
        $oldest = today()->subDays(32)->toDateString();

        $opened = $page(['dispatched' => $oldest]);
        $this->assertSame([2, $oldest], [$opened->inertiaProps('days.current_page'), $opened->inertiaProps('days.data.1.date')]);
        $this->assertCount(1, $opened->inertiaProps('trips.data'));
        $this->assertSame(1, $page(['dispatched' => today()->subDays(30)->toDateString()])->inertiaProps('days.current_page'));

        $first = $this->get($opened->inertiaProps('days.prev_page_url'))->assertOk();
        $this->assertSame([1, null], [$first->inertiaProps('days.current_page'), $first->inertiaProps('trips')]);
    }

    public function test_each_dispatched_day_counts_its_containers_by_source_plant()
    {
        $this->trip([], plant: 'TFAC');
        $this->trip(['date_dispatched' => '2026-12-22'], stos: 2);
        $mixed = $this->trip(['date_dispatched' => '2026-12-23']);
        $this->trip([], plant: 'Marilao')->allocations->sole()->update(['shipment_id' => $mixed->id]);

        // A container with STOs of two plants counts for both.
        $this->assertSame([
            '2026-12-23' => [['name' => 'Kalawaan (DM01)', 'total' => 1], ['name' => 'Marilao (NL01)', 'total' => 1]],
            '2026-12-22' => [['name' => 'Kalawaan (DM01)', 'total' => 1]],
        ], array_column($this->get(route('dispatch.index', ['tab' => 'dispatched']))->assertOk()->inertiaProps('days.data'), 'plants', 'date'));
    }

    public function test_the_dispatched_tab_is_empty_until_a_trip_leaves()
    {
        $this->trip(['dispatch_schedule' => self::TODAY]);

        $this->assertSame([], $this->get(route('dispatch.index', ['tab' => 'dispatched']))->assertOk()->inertiaProps('days.data'));
    }

    public function test_the_summary_counts_trips_and_quantity_by_warehouse_status()
    {
        $expected = fn (array $booked, array $onsite, array $dispatched): array => [
            'All' => [$booked[0] + $onsite[0] + $dispatched[0], $booked[1] + $onsite[1] + $dispatched[1]],
            'NEWLY BOOKED' => $booked, 'ONSITE' => $onsite, 'DISPATCHED' => $dispatched,
        ];
        $this->assertSame($expected([0, 0], [0, 0], [0, 0]), $this->summary());

        $this->trip([], stos: 2);
        $onsite = $this->trip([], destination: 'ILOILO');
        $moving = $this->trip([]);
        $delivered = $this->trip([]);
        $this->patch(route('shipments.update', $onsite), ['version' => 1, 'warehouse_status_id' => WarehouseStatus::where('code', 'ONSITE')->sole()->id])->assertSessionHasNoErrors();
        $this->patch(route('shipments.update', $moving), ['version' => 1, 'date_dispatched' => self::TODAY])->assertSessionHasNoErrors();
        $this->patch(route('shipments.update', $delivered), ['version' => 1, 'date_dispatched' => '2026-12-20'])->assertSessionHasNoErrors();
        $delivered->fresh()->forceFill(['delivered_date' => '2026-12-23'])->save();

        // A trip that is already delivered is still one that was dispatched.
        $all = $expected([1, 20], [1, 10], [2, 20]);
        $this->assertSame($all, $this->summary());
        // The chosen day and tab do not change it.
        $this->assertSame($all, $this->summary(['tab' => 'dispatched', 'dispatched' => '2026-12-20']));

        $iloilo = $expected([0, 0], [1, 10], [0, 0]);
        $this->assertSame($iloilo, $this->summary(['destination' => Destination::where('name', 'ILOILO')->sole()->id]));
        $this->actingAs(User::factory()->create(['branch_id' => $onsite->branch_id])->assignRole('Branch'));
        $this->assertSame($iloilo, $this->summary());
    }

    public function test_the_summary_splits_the_quantity_by_source_plant()
    {
        $mixed = $this->trip([]);
        $marilao = $this->trip([], plant: 'Marilao');
        $marilao->allocations->sole()->update(['shipment_id' => $mixed->id]);
        $onsite = $this->trip([], plant: 'TFAC');
        $this->patch(route('shipments.update', $onsite), ['version' => 1, 'warehouse_status_id' => WarehouseStatus::where('code', 'ONSITE')->sole()->id])->assertSessionHasNoErrors();
        SourcePlant::whereIn('name', ['TFAC', 'IPIC'])->update(['is_active' => false]);

        $summary = $this->get(route('dispatch.index'))->assertOk()->inertiaProps('summary');
        $plants = fn (array $totals): array => array_column($totals['plants'], 'quantity', 'name');

        // IPIC is not used any more. TFAC is not either, but still has a trip.
        // A plant is shown with its code, when it has one.
        $this->assertSame(['Kalawaan (DM01)' => 10, 'Marilao (NL01)' => 10, 'Pet Plant' => 0, 'TFAC' => 10, 'Innopack' => 0], $plants($summary));
        $this->assertSame(['Kalawaan (DM01)' => 10, 'Marilao (NL01)' => 10, 'Pet Plant' => 0, 'TFAC' => 0, 'Innopack' => 0], $plants($summary['statuses'][0]));
        $this->assertSame(['Kalawaan (DM01)' => 0, 'Marilao (NL01)' => 0, 'Pet Plant' => 0, 'TFAC' => 10, 'Innopack' => 0], $plants($summary['statuses'][1]));
        $this->assertSame(['kalawaan_marilao', 'kalawaan_marilao', 'toller', 'toller', 'toller'], array_column($summary['plants'], 'group'));
    }

    public function test_a_branch_sees_only_its_own_trips()
    {
        $own = $this->trip(['dispatch_schedule' => self::TODAY]);
        $this->trip(['dispatch_schedule' => self::TODAY], destination: 'ILOILO');
        $this->trip([], destination: 'ILOILO');
        $this->actingAs(User::factory()->create(['branch_id' => Branch::where('name', 'Cebu')->sole()->id])->assignRole('Branch'));

        $this->assertSame([$own->id], $this->listed());
        $page = $this->get(route('dispatch.index'));
        $this->assertSame(['waiting' => 1, '' => 1, 'late' => 0, 'unscheduled' => 0, 'dispatched' => 0], $page->inertiaProps('counts'));
        $this->assertSame(['ADSIA CEBU', 'PFC CEBU'], array_column($page->inertiaProps('destinations'), 'label'));
    }

    public function test_more_trips_do_not_need_more_queries()
    {
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get(route('dispatch.index'))->assertOk();

            return count(DB::getQueryLog());
        };

        $trucker = Trucker::factory()->create()->id;
        $this->trip(['dispatch_schedule' => self::TODAY, 'trucker_id' => $trucker]);
        $count();
        $before = $count();
        $this->trip(['dispatch_schedule' => self::TODAY, 'trucker_id' => $trucker], stos: 3);

        $this->assertSame($before, $count());
    }

    /**
     * A trip with 10 pieces of each STO.
     *
     * @param  array<string, mixed>  $details
     */
    private function trip(array $details, int $stos = 1, string $destination = 'ADSIA CEBU', string $plant = 'Kalawaan'): Shipment
    {
        $to = Destination::where('name', $destination)->sole();
        $trip = Shipment::factory()->create(['branch_id' => $to->branch_id, ...$details]);

        for ($number = 0; $number < $stos; $number++) {
            $sto = Sto::factory()->create(['source_plant_id' => SourcePlant::where('name', $plant)->sole()->id, 'destination_id' => $to->id]);
            $item = StoItem::factory()->for(StoDr::factory()->for($sto), 'dr')->create(['quantity' => 10]);
            ShipmentAllocation::factory()->for($trip)->for($item, 'item')->create(['quantity' => 10]);
        }

        return $trip->load('allocations.item.dr.sto');
    }

    /**
     * The number of trips and the quantity on each card.
     *
     * @param  array<string, string|int>  $filters
     * @return array<string, array{int, int}>
     */
    private function summary(array $filters = []): array
    {
        $summary = $this->get(route('dispatch.index', $filters))->assertOk()->inertiaProps('summary');

        return collect([['name' => 'All', ...$summary], ...$summary['statuses']])
            ->mapWithKeys(fn (array $card): array => [$card['name'] => [$card['total'], $card['quantity']]])
            ->all();
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function saveLines(array $changes): TestResponse
    {
        return $this->from(route('dispatch.index'))->patch(route('dispatch.save'), $changes);
    }

    /**
     * Change these trips together, from the version they were made with.
     *
     * @param  list<Shipment>  $trips
     * @param  array<string, mixed>  $details
     */
    private function updateTrips(array $trips, array $details): TestResponse
    {
        return $this->from(route('dispatch.index'))->patch(route('dispatch.update'), [
            'trips' => array_map(fn (Shipment $trip): array => ['id' => $trip->id, 'version' => 1], $trips),
            ...$details,
        ]);
    }

    /**
     * @param  array<string, string|int>  $filters
     * @return list<int>
     */
    private function listed(array $filters = []): array
    {
        return array_column($this->get(route('dispatch.index', ['date' => self::TODAY, ...$filters]))->assertOk()->inertiaProps('trips.data'), 'id');
    }
}
