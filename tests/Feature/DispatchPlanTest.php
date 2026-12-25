<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Branch;
use App\Models\Destination;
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

        $row = $this->get(route('dispatch.index'))->inertiaProps('trips.data.0');
        $this->assertSame(['8:00 AM', 'ABC 123', 20], [$row['fields']['call_time_from']['text'], $row['fields']['plate_number']['text'], $row['quantity']]);
        $this->assertSame($early->allocations->pluck('item.dr.sto.sto_number')->all(), array_column($row['items'], 'sto'));
        $this->assertCount(2, $row['items']);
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
        $this->assertSame(['' => 1, 'late' => 1, 'unscheduled' => 1], $this->get(route('dispatch.index'))->inertiaProps('counts'));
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

    public function test_one_truck_can_have_two_trips_at_the_same_call_time()
    {
        $details = ['dispatch_schedule' => self::TODAY, 'call_time_from' => '08:00', 'plate_number' => 'ABC 123'];
        $first = $this->trip($details);
        $second = $this->trip(['dispatch_schedule' => self::TODAY]);

        $this->patch(route('shipments.update', $second), ['version' => 1, 'call_time_from' => '08:00', 'plate_number' => 'ABC 123'])->assertSessionHasNoErrors();

        $this->assertSame([$first->id, $second->id], $this->listed());
    }

    public function test_only_dispatch_managers_edit_the_plan()
    {
        $trip = $this->trip(['dispatch_schedule' => self::TODAY]);
        $this->assertSame(
            ['trucker_id', 'plate_number', 'warehouse_status_id', 'dispatch_schedule', 'call_time_from', 'call_time_to', 'date_dispatched', 'remarks'],
            $this->get(route('dispatch.index'))->inertiaProps('trips.data.0.editable'),
        );

        foreach (['Planner', 'Viewer'] as $role) {
            $this->actingAs(User::factory()->create()->assignRole($role));
            $this->assertSame([], $this->get(route('dispatch.index'))->assertOk()->inertiaProps('trips.data.0.editable'));
            $this->patch(route('shipments.update', $trip), ['version' => 1, 'plate_number' => 'ABC 123'])->assertForbidden();
        }

        $this->actingAs(User::factory()->create())->get(route('dispatch.index'))->assertForbidden();
    }

    public function test_a_branch_sees_only_its_own_trips()
    {
        $own = $this->trip(['dispatch_schedule' => self::TODAY]);
        $this->trip(['dispatch_schedule' => self::TODAY], destination: 'ILOILO');
        $this->trip([], destination: 'ILOILO');
        $this->actingAs(User::factory()->create(['branch_id' => Branch::where('name', 'Cebu')->sole()->id])->assignRole('Branch'));

        $this->assertSame([$own->id], $this->listed());
        $page = $this->get(route('dispatch.index'));
        $this->assertSame(['' => 1, 'late' => 0, 'unscheduled' => 0], $page->inertiaProps('counts'));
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
     * @param  array<string, string|int>  $filters
     * @return list<int>
     */
    private function listed(array $filters = []): array
    {
        return array_column($this->get(route('dispatch.index', $filters))->assertOk()->inertiaProps('trips.data'), 'id');
    }
}
