<?php

namespace Tests\Feature;

use App\Enums\LoadType;
use App\Events\ShipmentChanged;
use App\Models\Activity;
use App\Models\Branch;
use App\Models\Destination;
use App\Models\OverallStatus;
use App\Models\Product;
use App\Models\Shipment;
use App\Models\ShipmentAllocation;
use App\Models\ShipmentMode;
use App\Models\ShippingLine;
use App\Models\SourcePlant;
use App\Models\Sto;
use App\Models\StoDr;
use App\Models\StoItem;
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
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ShipmentManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $monitoring;

    private User $cebuUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-24 09:00:00');
        $this->seed([BranchSeeder::class, MasterDataSeeder::class, RolesAndPermissionsSeeder::class]);

        $this->monitoring = User::factory()->create()->assignRole('Monitoring');
        $this->cebuUser = User::factory()->create(['branch_id' => Branch::where('name', 'Cebu')->sole()->id])->assignRole('Branch');
    }

    public function test_guests_are_redirected_to_the_login_page()
    {
        $this->get(route('shipments.index'))->assertRedirect(route('login'));
    }

    // What is loaded

    public function test_one_container_holds_two_stos_and_the_first_is_primary()
    {
        $second = $this->item(50, 'STO-B');
        $first = $this->item(100, 'STO-A');

        $shipment = $this->createTrip([[$first, 100], [$second, 50]], ['cv_ref' => 'CICU 807303-6']);

        $this->assertSame([[$first->id, 100, LoadType::Primary], [$second->id, 50, LoadType::CoLoad]], $this->loads($shipment));
        $this->assertSame(['CICU 807303-6', 'CICU8073036'], [$shipment->cv_ref, $shipment->cv_ref_clean]);
        $this->assertSame('Cebu', $shipment->branch->name);
        $this->assertSame(['NEWLY_BOOKED', null, 'BOOKED'], $this->statuses($shipment));
    }

    public function test_an_item_is_split_600_and_400_and_one_more_is_rejected()
    {
        $item = $this->item(1000);
        $first = $this->createTrip([[$item, 600]]);
        $second = $this->createTrip([[$item, 400]]);

        $this->assertSame([600, 400], [$first->allocations->sole()->quantity, $second->allocations->sole()->quantity]);
        $this->post(route('shipments.store'), $this->tripPayload([[$item, 1]]))
            ->assertSessionHasErrors(['loads.0.quantity' => 'Only 0 is left to load.']);
        $this->patch(route('shipments.load.update', $first), ['version' => 1, 'quantities' => [$first->allocations->sole()->id => 601]])
            ->assertSessionHasErrors(["quantities.{$first->allocations->sole()->id}" => 'At most 600 can be loaded here.']);
        $this->assertSame(2, Shipment::count());
        $this->assertSame(1000, (int) ShipmentAllocation::sum('quantity'));
    }

    public function test_a_container_only_holds_stos_of_one_branch()
    {
        $cebu = $this->item(10);
        $cagayan = $this->item(10, destination: 'MDC CDO');
        $message = ['loads' => 'All STOs in one container must go to the same branch.'];

        $this->actingAs($this->monitoring)->post(route('shipments.store'), $this->tripPayload([[$cebu, 1], [$cagayan, 1]]))->assertSessionHasErrors($message);
        $this->assertSame(0, Shipment::count());

        $shipment = $this->createTrip([[$cebu, 1], [$this->item(10, destination: 'PFC CEBU'), 1]]);
        $this->post(route('shipments.load.add', $shipment), ['version' => 1, 'loads' => [['item_id' => $cagayan->id, 'quantity' => 1]]])->assertSessionHasErrors($message);
    }

    public function test_an_sto_can_be_added_later_as_co_load()
    {
        $item = $this->item(100, 'STO-A');
        $later = $this->item(5, 'STO-B');
        $shipment = $this->createTrip([[$item, 60]]);

        $this->post(route('shipments.load.add', $shipment), ['version' => 1, 'loads' => [
            ['item_id' => $later->id, 'quantity' => 5],
            ['item_id' => $item->id, 'quantity' => 40],
        ]])->assertSessionHasNoErrors()->assertRedirect(route('shipments.show', $shipment));

        $this->assertSame([[$item->id, 100, LoadType::Primary], [$later->id, 5, LoadType::CoLoad]], $this->loads($shipment));
        $this->assertSame(2, $shipment->fresh()->version);
        $this->assertSame(['Loaded STO STO-A, quantity 40', 'Loaded STO STO-B, quantity 5', 'Loaded STO STO-A, quantity 60'], $shipment->events()->pluck('description')->all());
    }

    public function test_taking_off_the_primary_sto_makes_the_next_one_primary()
    {
        $shipment = $this->createTrip([[$this->item(10), 10], [$next = $this->item(20), 20], [$last = $this->item(30), 30]]);
        $primary = $shipment->allocations->first();

        $this->patch(route('shipments.load.update', $shipment), ['version' => 1, 'quantities' => [$primary->id => 0]])->assertSessionHasNoErrors();

        $this->assertSame([[$next->id, 20, LoadType::Primary], [$last->id, 30, LoadType::CoLoad]], $this->loads($shipment));
    }

    public function test_a_container_keeps_at_least_one_item()
    {
        $shipment = $this->createTrip([[$this->item(10), 10]]);

        $this->patch(route('shipments.load.update', $shipment), ['version' => 1, 'quantities' => [$shipment->allocations->sole()->id => 0]])
            ->assertSessionHasErrors('quantities');

        $this->assertCount(1, $shipment->fresh()->allocations);
    }

    public function test_a_deleted_container_frees_its_items_and_stays_in_the_history()
    {
        $item = $this->item(10);
        $shipment = $this->createTrip([[$item, 10]]);

        $this->delete(route('shipments.destroy', $shipment))->assertRedirect(route('shipments.index'));

        $this->assertSame(1, StoItem::query()->notFullyLoaded()->count());
        $this->assertSame(['Trip '.$shipment->id.", {$item->historyLabel()}", 'Trip '.$shipment->id], Activity::where('event', 'deleted')->orderBy('id')->pluck('subject_label')->all());
    }

    public function test_adding_loading_changing_and_deleting_a_container_is_sent_to_the_open_screens()
    {
        $item = $this->item(10);
        $later = $this->item(5);
        $steps = [
            'add' => fn (): Shipment => $this->createTrip([[$item, 6]]),
            'load' => fn (Shipment $trip): TestResponse => $this->post(route('shipments.load.add', $trip), ['version' => 1, 'loads' => [['item_id' => $later->id, 'quantity' => 5]]]),
            'change' => fn (Shipment $trip): TestResponse => $this->patch(route('shipments.load.update', $trip), ['version' => 2, 'quantities' => [$trip->allocations->first()->id => 4]]),
            'delete' => fn (Shipment $trip): TestResponse => $this->delete(route('shipments.destroy', $trip)),
        ];
        $trip = null;

        foreach ($steps as $step => $run) {
            Event::fake([ShipmentChanged::class]);

            $result = $run($trip);
            $trip ??= $result;

            $sent = Event::dispatched(ShipmentChanged::class)->flatten(1);
            $this->assertSame([['ids' => [$trip->id]]], $sent->map->broadcastWith()->all(), $step);
            $this->assertSame(['private-shipments', "private-shipments.branch.{$trip->branch_id}"], array_map(strval(...), $sent->sole()->broadcastOn()), $step);
        }
    }

    public function test_nothing_is_sent_when_a_load_is_rejected()
    {
        $item = $this->item(10);
        $trip = $this->createTrip([[$item, 10]]);
        Event::fake([ShipmentChanged::class]);

        $this->post(route('shipments.load.add', $trip), ['version' => 1, 'loads' => [['item_id' => $item->id, 'quantity' => 1]]])->assertSessionHasErrors('loads.0.quantity');
        $this->patch(route('shipments.load.update', $trip), ['version' => 1, 'quantities' => [$trip->allocations->sole()->id => 11]])->assertSessionHasErrors();

        Event::assertNotDispatched(ShipmentChanged::class);
    }

    public function test_a_loaded_sto_cannot_lose_what_is_loaded()
    {
        $item = $this->item(100);
        $sto = $item->dr->sto;
        $this->createTrip([[$item, 60]]);
        $planner = User::factory()->create()->assignRole('Planner');
        $payload = fn (array $line, array $changes = []): array => [
            'version' => 1, 'sto_number' => $sto->sto_number, 'source_plant_id' => $sto->source_plant_id, 'destination_id' => $sto->destination_id, 'critical_rdd' => null,
            'drs' => [['id' => $item->sto_dr_id, 'dr_number' => $item->dr->dr_number, 'items' => [$line]]], ...$changes,
        ];
        $line = ['id' => $item->id, 'product_id' => $item->product_id, 'quantity' => 60];
        $this->actingAs($planner);

        $this->put(route('stos.update', $sto), $payload([...$line, 'quantity' => 59]))->assertSessionHasErrors(['drs.0.items.0.quantity' => '60 is already loaded in containers.']);
        $this->put(route('stos.update', $sto), $payload(['product_id' => $item->product_id, 'quantity' => 60]))->assertSessionHasErrors('drs');
        $this->put(route('stos.update', $sto), $payload($line, ['destination_id' => Destination::where('name', 'MDC CDO')->sole()->id]))->assertSessionHasErrors('destination_id');
        $this->delete(route('stos.destroy', $sto))->assertSessionHasErrors('sto');
        $this->assertSame(100, $item->fresh()->quantity);

        $this->put(route('stos.update', $sto), $payload($line, ['destination_id' => Destination::where('name', 'PFC CEBU')->sole()->id]))->assertSessionHasNoErrors();
        $this->assertSame(60, $item->fresh()->quantity);
    }

    // Dates and statuses

    public function test_the_statuses_follow_the_dates()
    {
        $shipment = $this->createTrip([[$this->item(10), 10]]);
        $admin = User::factory()->create()->assignRole('admin');

        $this->change($shipment, ['warehouse_status_id' => WarehouseStatus::where('code', 'ONSITE')->sole()->id]);
        $this->assertSame(['ONSITE', null, 'FOR_DISPATCH'], $this->statuses($shipment));

        foreach ([
            'date_dispatched' => ['DISPATCHED', 'AT_PORT_OF_ORIGIN', 'AT_ORIGIN_PORT'],
            'atd' => ['DISPATCHED', 'IN_TRANSIT', 'IN_TRANSIT'],
            'ata_port' => ['DISPATCHED', 'AT_DESTINATION_PORT', 'AT_DESTINATION_PORT'],
            'discharged_date' => ['DISPATCHED', 'DISCHARGED', 'DISCHARGED'],
            'delivered_date' => ['DISPATCHED', 'DELIVERED', 'COMPLETED'],
        ] as $field => $statuses) {
            $this->change($shipment, [$field => '2026-12-24'], $admin);
            $this->assertSame($statuses, $this->statuses($shipment), $field);
        }

        $this->change($shipment, ['delivered_date' => null, 'reason' => 'Wrong container'], $admin);
        $this->assertSame(['DISPATCHED', 'DISCHARGED', 'DISCHARGED'], $this->statuses($shipment));
    }

    public function test_a_container_is_at_the_port_of_origin_only_after_it_is_dispatched()
    {
        $shipment = $this->createTrip([[$this->item(10), 10]]);
        $name = fn (): ?string => $shipment->fresh()->overallStatus?->name;

        // The dates of the vessel do not move the container.
        $this->change($shipment, ['etd' => '2026-12-27', 'eta_port' => '2026-12-30', 'latest_etd' => '2026-12-28', 'latest_eta_port' => '2026-12-31']);
        $this->assertSame('BOOKED', $name());

        $this->change($shipment, ['date_dispatched' => '2026-12-24']);
        $this->assertSame('AT PORT OF ORIGIN', $name());

        $this->change($shipment, ['date_dispatched' => null]);
        $this->assertSame('FOR DISPATCH', $name());
    }

    #[TestWith([['atd' => '2026-12-05'], 'atd', 'Enter the date dispatched first.', []])]
    #[TestWith([['ata_port' => '2026-12-05'], 'ata_port', 'Enter the ATD first.', ['date_dispatched' => '2026-12-01']])]
    #[TestWith([['ata_port' => '2026-12-02'], 'ata_port', 'The ATA port cannot be earlier than the ATD.', ['date_dispatched' => '2026-12-01', 'atd' => '2026-12-03']])]
    #[TestWith([['discharged_date' => '2026-12-05'], 'discharged_date', 'Enter the ATA port first.', ['date_dispatched' => '2026-12-01', 'atd' => '2026-12-03']])]
    #[TestWith([['delivered_date' => '2026-12-05'], 'delivered_date', 'Enter the discharged date first.', ['date_dispatched' => '2026-12-01', 'atd' => '2026-12-03', 'ata_port' => '2026-12-04']])]
    #[TestWith([['atd' => null], 'atd', 'Clear the ATA port first.', ['date_dispatched' => '2026-12-01', 'atd' => '2026-12-03', 'ata_port' => '2026-12-04']])]
    #[TestWith([['atd' => '2026-12-05'], 'atd', 'The ATA port cannot be earlier than the ATD.', ['date_dispatched' => '2026-12-01', 'atd' => '2026-12-03', 'ata_port' => '2026-12-04']])]
    public function test_the_dates_stay_in_order(array $change, string $field, string $message, array $saved)
    {
        $shipment = $this->createTrip([[$this->item(10), 10]]);
        $shipment->update($saved);

        $this->actingAs(User::factory()->create()->assignRole('admin'))
            ->patch(route('shipments.update', $shipment), ['version' => 1, ...$change])
            ->assertSessionHasErrors([$field => $message]);

        $this->assertSame(1, $shipment->fresh()->version);
    }

    public function test_the_dispatched_status_and_date_go_together()
    {
        $shipment = $this->createTrip([[$this->item(10), 10]]);
        $status = fn (string $code): int => WarehouseStatus::where('code', $code)->sole()->id;

        foreach ([$status('DISPATCHED'), (string) $status('DISPATCHED')] as $value) {
            $this->patch(route('shipments.update', $shipment), ['version' => 1, 'warehouse_status_id' => $value])->assertSessionHasErrors('warehouse_status_id');
        }

        $this->change($shipment, ['date_dispatched' => '2026-12-20']);
        $this->change($shipment, ['warehouse_status_id' => $status('ONSITE')]);
        $this->assertNull($shipment->fresh()->date_dispatched);

        $this->change($shipment, ['date_dispatched' => '2026-12-20']);
        $this->change($shipment, ['atd' => '2026-12-21']);
        $this->patch(route('shipments.update', $shipment), ['version' => $shipment->fresh()->version, 'warehouse_status_id' => $status('ONSITE')])
            ->assertSessionHasErrors(['warehouse_status_id' => 'Clear the ATD first.']);
    }

    public function test_the_original_etd_and_eta_never_change()
    {
        $shipment = $this->createTrip([[$this->item(10), 10]]);
        $this->change($shipment, ['etd' => '2026-12-26', 'eta_port' => '2026-12-28']);

        $this->patch(route('shipments.update', $shipment), ['version' => 2, 'etd' => '2026-12-27'])->assertForbidden();
        $this->change($shipment, ['latest_etd' => '2026-12-27']);

        $this->assertSame(['2026-12-26', '2026-12-27'], [$shipment->fresh()->etd->toDateString(), $shipment->fresh()->latest_etd->toDateString()]);
        $this->assertSame('Latest ETD: Dec 27, 2026', $shipment->events()->first()->description);
    }

    // Who may do what

    public function test_a_branch_enters_its_three_dates_and_nothing_else()
    {
        $shipment = $this->createTrip([[$this->item(10), 10]]);
        $shipment->update(['date_dispatched' => '2026-12-01', 'atd' => '2026-12-03']);

        $this->change($shipment, ['ata_port' => '2026-12-05'], $this->cebuUser);
        $this->assertSame('2026-12-05', $shipment->fresh()->ata_port->toDateString());

        $this->patch(route('shipments.update', $shipment), ['version' => 2, 'vessel' => 'X'])->assertForbidden();
        $this->patch(route('shipments.load.update', $shipment), ['version' => 2, 'quantities' => [$shipment->allocations->sole()->id => 5]])->assertForbidden();
        $this->delete(route('shipments.destroy', $shipment))->assertForbidden();
        $this->get(route('shipments.create'))->assertForbidden();
        $this->post(route('shipments.store'), [])->assertForbidden();
    }

    public function test_a_branch_corrects_its_own_date_and_gives_a_reason()
    {
        $shipment = $this->createTrip([[$this->item(10), 10]]);
        $shipment->update(['date_dispatched' => '2026-12-01', 'atd' => '2026-12-03', 'ata_port' => '2026-12-05']);
        $this->patch(route('shipments.update', $shipment), ['version' => 1, 'ata_port' => '2026-12-06', 'reason' => 'Typo'])->assertForbidden();

        $this->actingAs($this->cebuUser)->patch(route('shipments.update', $shipment), ['version' => 1, 'ata_port' => '2026-12-06'])
            ->assertSessionHasErrors(['reason' => 'Say why this date is being corrected.']);
        $this->change($shipment, ['ata_port' => '2026-12-06', 'reason' => 'Wrong day typed'], $this->cebuUser);

        $changes = Activity::query()->latest('id')->firstOrFail()->fieldChanges();
        $this->assertContains(['field' => 'ATA port', 'old' => 'Dec 5, 2026', 'new' => 'Dec 6, 2026'], $changes);
        $this->assertContains(['field' => 'Correction Reason', 'new' => 'Wrong day typed'], $changes);
        $this->assertSame('ATA port changed from Dec 5, 2026 to Dec 6, 2026. Reason: Wrong day typed', $shipment->events()->first()->description);
    }

    public function test_a_delivered_trip_only_changes_with_the_permission_for_it()
    {
        $shipment = $this->deliveredTrip($this->item(10));
        $more = $this->item(5);
        $load = ['version' => 1, 'quantities' => [$shipment->allocations->sole()->id => 4]];

        foreach ([['vessel' => 'X'], ['month' => '2027-01'], ['atd' => '2026-12-01'], ['plate_number' => 'X'], ['delivered_date' => '2026-12-06', 'reason' => 'Typo']] as $change) {
            $this->patch(route('shipments.update', $shipment), ['version' => 1, ...$change])->assertForbidden();
        }

        $this->patch(route('shipments.load.update', $shipment), $load)->assertForbidden();
        $this->post(route('shipments.load.add', $shipment), ['version' => 1, 'loads' => [['item_id' => $more->id, 'quantity' => 5]]])->assertForbidden();
        $this->delete(route('shipments.destroy', $shipment))->assertForbidden();
        $this->get(route('shipments.show', $shipment))->assertInertia(fn ($page) => $page
            ->where('shipment.editable', [])->where('canManage', false)->where('isLocked', true));

        Role::findByName('Monitoring')->givePermissionTo('delivered.manage');
        $this->change($shipment, ['vessel' => 'MV Test'], $this->monitoring->fresh());
        $this->patch(route('shipments.load.update', $shipment), [...$load, 'version' => 2])->assertSessionHasNoErrors();
        $this->assertSame(['MV Test', 4], [$shipment->fresh()->vessel, $shipment->allocations()->sole()->quantity]);
    }

    public function test_a_branch_only_corrects_its_dates_on_a_delivered_trip()
    {
        $shipment = $this->deliveredTrip($this->item(10));

        $this->change($shipment, ['delivered_date' => '2026-12-07', 'reason' => 'Wrong day typed'], $this->cebuUser);
        $this->patch(route('shipments.update', $shipment), ['version' => 2, 'vessel' => 'X'])->assertForbidden();

        $this->get(route('shipments.show', $shipment))->assertInertia(fn ($page) => $page
            ->where('shipment.fields.delivered_date.value', '2026-12-07')
            ->where('shipment.editable', ['ata_port', 'discharged_date', 'delivered_date']));
    }

    public function test_someone_saving_while_the_delivery_is_confirmed_is_told_about_it()
    {
        $shipment = $this->deliveredTrip($this->item(10));
        $shipment->forceFill(['version' => 2])->save();

        $this->patch(route('shipments.update', $shipment), ['version' => 1, 'vessel' => 'X'])->assertSessionHasErrors('version');

        $this->assertNull($shipment->fresh()->vessel);
    }

    public function test_a_branch_never_reaches_a_container_of_another_branch()
    {
        $own = $this->createTrip([[$this->item(10), 10]]);
        $other = $this->createTrip([[$this->item(10, destination: 'MDC CDO'), 10]]);
        $this->actingAs($this->cebuUser);

        $this->assertSame([$own->id], $this->listed());
        $this->assertCount(1, $this->get(route('shipments.table'))->assertOk()->inertiaProps('rows.data'));
        $this->get(route('shipments.show', $own))->assertOk();
        $this->get(route('shipments.show', $other))->assertNotFound();
        $this->patch(route('shipments.update', $other), ['version' => 1, 'ata_port' => '2026-12-05'])->assertNotFound();
    }

    public function test_viewing_needs_permission_and_viewers_change_nothing()
    {
        $shipment = $this->createTrip([[$this->item(10), 10]]);

        $this->actingAs(User::factory()->create());
        $this->get(route('shipments.index'))->assertForbidden();
        $this->get(route('shipments.table'))->assertForbidden();
        $this->get(route('shipments.show', $shipment))->assertNotFound();

        $this->actingAs(User::factory()->create()->assignRole('Viewer'));
        $this->get(route('shipments.show', $shipment))->assertOk()->assertInertia(fn ($page) => $page->where('shipment.editable', [])->where('canManage', false));
        $this->patch(route('shipments.update', $shipment), ['version' => 1, 'vessel' => 'X'])->assertForbidden();
    }

    public function test_an_old_page_cannot_overwrite_a_newer_save()
    {
        $shipment = $this->createTrip([[$this->item(10), 5]]);
        $this->change($shipment, ['vessel' => 'First']);

        $this->patch(route('shipments.update', $shipment), ['version' => 1, 'vessel' => 'Second'])->assertSessionHasErrors('version');
        $this->patch(route('shipments.load.update', $shipment), ['version' => 1, 'quantities' => [$shipment->allocations->sole()->id => 1]])->assertSessionHasErrors('version');

        $this->assertSame('First', $shipment->fresh()->vessel);
        $this->assertSame(5, $shipment->allocations()->sole()->quantity);
    }

    public function test_saving_the_same_value_changes_nothing()
    {
        $shipment = $this->createTrip([[$this->item(10), 5]]);
        $this->change($shipment, ['vessel' => 'MCC Cebu', 'etd' => '2026-12-26']);
        $entries = Activity::count();

        $this->change($shipment, ['vessel' => 'MCC Cebu']);

        $this->assertSame([2, $entries], [$shipment->fresh()->version, Activity::count()]);
    }

    // The same CV twice in one month

    public function test_the_same_cv_in_one_month_is_saved_with_a_warning_until_it_is_approved()
    {
        $first = $this->createTrip([[$this->item(10, 'STO-A'), 10]], ['cv_ref' => 'SUDU 09833-9']);
        $second = $this->createTrip([[$this->item(10, 'STO-B', 'ILOILO'), 10]], ['cv_ref' => 'SUDU098339']);
        $first->update(['date_dispatched' => '2026-12-01']);
        $review = fn (Shipment $shipment): ?array => $this->get(route('shipments.show', $shipment))->assertOk()->inertiaProps('sameCv');
        $warned = fn (): array => array_column(array_filter($this->get(route('shipments.index'))->inertiaProps('shipments.data'), fn (array $row): bool => $row['cvToReview']), 'id');

        $this->assertSame([
            'toReview' => true, 'month' => 'December 2026',
            'containers' => [['id' => $second->id, 'status' => 'BOOKED', 'stos' => ['STO-B']]],
        ], $review($first));
        $this->assertSame([$second->id, $first->id], $warned());
        $this->assertSame([$second->id, $first->id], $this->listed(['tab' => 'action']));

        $this->approveCv($second, [$first, $second])->assertSessionHasNoErrors();

        $this->assertSame([false, false], [$review($first)['toReview'], $review($second)['toReview']]);
        $this->assertSame([], $warned());
        $this->assertSame([$second->id], $this->listed(['tab' => 'action']));
        $this->assertSame("Same CV as Trip {$second->id} reviewed and approved", $first->events()->first()->description);
        $this->assertContains('Same CV approved', array_column(Activity::query()->latest('id')->firstOrFail()->fieldChanges(), 'field'));

        // Another container with this CV was not part of that review.
        $third = $this->createTrip([[$this->item(10), 10]], ['cv_ref' => 'SUDU 098339']);
        $this->assertCount(3, $warned());
        $this->approveCv($first, [$first, $second])->assertSessionHasErrors('containers');
        $this->assertNull($third->fresh()->cv_approved_at);

        $this->change($third, ['cv_ref' => 'OTHER 1']);
        $this->assertNull($review($third));
        $this->assertSame([], $warned());
    }

    public function test_a_changed_cv_or_month_needs_a_new_review()
    {
        $first = $this->createTrip([[$this->item(10), 10]], ['cv_ref' => 'SUDU1']);
        $second = $this->createTrip([[$this->item(10), 10]], ['cv_ref' => 'SUDU1']);
        $this->approveCv($first, [$first, $second])->assertSessionHasNoErrors();

        $this->change($second, ['vessel' => 'MCC Cebu', 'cv_ref' => 'SUDU-1']);
        $this->assertNotNull($second->fresh()->cv_approved_at);

        $this->change($second, ['month' => '2026-11']);
        $this->assertNull($this->get(route('shipments.show', $first))->inertiaProps('sameCv'));

        $this->change($second, ['month' => '2026-12']);
        $this->assertTrue($this->get(route('shipments.show', $first))->inertiaProps('sameCv.toReview'));
    }

    public function test_only_luzon_reviews_the_same_cv()
    {
        $first = $this->createTrip([[$this->item(10), 10]], ['cv_ref' => 'SUDU1']);
        $second = $this->createTrip([[$this->item(10), 10]], ['cv_ref' => 'SUDU1']);

        $this->actingAs($this->cebuUser);
        $this->assertNull($this->get(route('shipments.show', $first))->inertiaProps('sameCv'));
        $this->assertSame([false, false], array_column($this->get(route('shipments.index'))->inertiaProps('shipments.data'), 'cvToReview'));
        $this->approveCv($first, [$first, $second])->assertForbidden();

        $this->actingAs(User::factory()->create()->assignRole('Viewer'));
        $this->assertTrue($this->get(route('shipments.show', $first))->inertiaProps('sameCv.toReview'));
        $this->approveCv($first, [$first, $second])->assertForbidden();

        $this->assertSame(0, Shipment::query()->whereNotNull('cv_approved_at')->count());
    }

    // Lists

    #[TestWith(['CICU8073036'])]
    #[TestWith(['cicu 807303-6'])]
    #[TestWith(['CICU-807303'])]
    #[TestWith(['STO-A'])]
    #[TestWith(['DR-9'])]
    #[TestWith(['000123'])]
    public function test_a_container_is_found_by_cv_sto_dr_or_item(string $search)
    {
        $item = $this->item(10, 'STO-A');
        $item->dr->update(['dr_number' => 'DR-9']);
        $item->product->update(['item_code' => '000123']);
        $shipment = $this->createTrip([[$item, 10]], ['cv_ref' => 'CICU 807303-6']);
        $this->createTrip([[$this->item(10), 10]], ['cv_ref' => 'SMPU 100240-1']);

        $this->assertSame([$shipment->id], $this->listed(['search' => $search]));
        $this->assertSame(['CICU 807303-6'], collect($this->get(route('shipments.table', ['search' => $search]))->inertiaProps('rows.data'))->pluck('values.cv')->all());
    }

    public function test_the_tabs_split_the_containers_and_count_them()
    {
        $dates = ['date_dispatched' => '2026-12-01', 'atd' => '2026-12-02', 'ata_port' => '2026-12-03', 'discharged_date' => '2026-12-04', 'delivered_date' => '2026-12-05'];
        $ids = [];

        foreach ([0, 1, 2, 3, 4, 5] as $steps) {
            $shipment = $this->createTrip([[$this->item(10), 10]]);
            $shipment->update(array_slice($dates, 0, $steps));
            $ids[] = $shipment->id;
        }
        $toFollow = $this->item(10);
        $toFollow->dr->update(['dr_number' => null]);
        $late = $this->createTrip([[$toFollow, 10]]);
        $late->update($dates);

        $this->assertSame([$late->id, $ids[4], $ids[3], $ids[0]], $this->listed(['tab' => 'action']));
        $this->assertSame([$ids[1]], $this->listed(['tab' => 'at_origin_port']));
        $this->assertSame([$ids[2]], $this->listed(['tab' => 'in_transit']));
        $this->assertSame([$ids[4], $ids[3]], $this->listed(['tab' => 'at_destination_port']));
        $this->assertSame([$late->id, $ids[5]], $this->listed(['tab' => 'delivered']));

        $props = $this->get(route('shipments.index'))->inertiaProps();
        $this->assertSame(['' => 7, 'action' => 4, 'at_origin_port' => 1, 'in_transit' => 1, 'at_destination_port' => 2, 'delivered' => 2], $props['counts']);
        $this->assertCount(4, array_filter(array_column($props['shipments']['data'], 'action')));

        $this->actingAs($this->cebuUser);
        $this->assertSame([$ids[4], $ids[3]], $this->listed(['tab' => 'action']));
        $this->assertCount(2, array_filter(array_column($this->get(route('shipments.index'))->inertiaProps('shipments.data'), 'action')));
    }

    public function test_the_list_gives_the_status_code_after_the_admin_renamed_the_status()
    {
        $shipment = $this->createTrip([[$this->item(10), 10]]);
        $this->patch(route('shipments.update', $shipment), ['version' => 1, 'date_dispatched' => today()->toDateString(), 'atd' => today()->toDateString()])->assertSessionHasNoErrors();
        OverallStatus::where('code', 'IN_TRANSIT')->update(['name' => 'AT SEA']);

        $row = $this->get(route('shipments.index', ['month' => 'all']))->assertOk()->inertiaProps('shipments.data.0');
        $this->assertSame(['AT SEA', 'IN_TRANSIT'], [$row['status'], $row['statusCode']]);
    }

    public function test_the_list_shows_the_plant_and_destination_of_each_sto_and_its_drs_on_the_container()
    {
        $first = $this->item(10, 'STO-A');
        $first->dr->update(['dr_number' => '8001']);
        $sameSto = StoItem::factory()->for(StoDr::factory()->for($first->dr->sto)->create(['dr_number' => '8002']), 'dr')->create(['quantity' => 10]);
        StoItem::factory()->for(StoDr::factory()->for($first->dr->sto)->create(['dr_number' => '8003']), 'dr')->create(['quantity' => 10]);
        $toFollow = $this->item(10, 'STO-B', destination: 'PFC CEBU', plant: 'TFAC');
        $toFollow->dr->update(['dr_number' => null]);
        $this->createTrip([[$first, 10], [$sameSto, 10], [$toFollow, 10]]);

        $this->assertSame([
            ['number' => 'STO-A', 'plant' => 'Kalawaan (DM01)', 'destination' => 'ADSIA CEBU', 'drs' => ['8001', '8002']],
            ['number' => 'STO-B', 'plant' => 'TFAC', 'destination' => 'PFC CEBU', 'drs' => [null]],
        ], $this->get(route('shipments.index'))->inertiaProps('shipments.data.0.stos'));
    }

    public function test_the_list_and_its_tabs_are_filtered_by_destination()
    {
        $adsia = $this->createTrip([[$this->item(10), 10]]);
        $both = $this->createTrip([[$this->item(10), 10], [$this->item(10, destination: 'PFC CEBU'), 10]]);
        $iloilo = $this->createTrip([[$this->item(10, destination: 'ILOILO'), 10]]);
        $id = fn (string $name): string => (string) Destination::where('name', $name)->sole()->id;

        $page = $this->get(route('shipments.index', ['destination' => $id('PFC CEBU')]))->assertOk();
        $this->assertSame([$both->id], array_column($page->inertiaProps('shipments.data'), 'id'));
        $this->assertSame(['' => 1, 'action' => 1], array_slice($page->inertiaProps('counts'), 0, 2, true));
        $this->assertSame([$both->id, $adsia->id], $this->listed(['destination' => $id('ADSIA CEBU')]));
        $this->assertSame([$iloilo->id], $this->listed(['destination' => $id('ILOILO')]));
        $this->assertSame([$iloilo->id, $both->id, $adsia->id], $this->listed());
        $this->assertSame(['ADSIA CEBU', 'ILOILO', 'MDC CDO', 'PFC CEBU'], array_column($page->inertiaProps('destinations'), 'label'));

        $this->actingAs(User::factory()->create(['branch_id' => $adsia->branch_id])->assignRole('Branch'));
        $page = $this->get(route('shipments.index', ['destination' => $id('ILOILO')]))->assertOk();
        $this->assertSame([], $page->inertiaProps('shipments.data'));
        $this->assertSame(['ADSIA CEBU', 'PFC CEBU'], array_column($page->inertiaProps('destinations'), 'label'));
    }

    public function test_the_list_and_its_tabs_are_filtered_by_source_plant()
    {
        $kalawaan = $this->createTrip([[$this->item(10), 10]]);
        $both = $this->createTrip([[$this->item(10), 10], [$this->item(10, destination: 'PFC CEBU', plant: 'Marilao'), 10]]);
        $id = fn (string $name): string => (string) SourcePlant::where('name', $name)->sole()->id;
        $cebu = (string) Destination::where('name', 'ADSIA CEBU')->sole()->id;

        $page = $this->get(route('shipments.index', ['plant' => $id('Marilao')]))->assertOk();
        $this->assertSame([$both->id], array_column($page->inertiaProps('shipments.data'), 'id'));
        $this->assertSame(1, $page->inertiaProps('counts')['']);
        $this->assertSame($id('Marilao'), $page->inertiaProps('filters.plant'));
        $this->assertContains('Marilao (NL01)', array_column($page->inertiaProps('plants'), 'label'));
        $this->assertSame([$both->id, $kalawaan->id], $this->listed(['plant' => $id('Kalawaan')]));
        $this->assertSame([], $this->listed(['plant' => $id('TFAC')]));
        // One STO has to match both filters.
        $this->assertSame([], $this->listed(['plant' => $id('Marilao'), 'destination' => $cebu]));
    }

    public function test_the_list_shows_the_vessel_of_a_container_and_leaves_it_blank_without_one()
    {
        $this->change($this->createTrip([[$this->item(10), 10]]), ['vessel' => 'MCC Cebu']);
        $this->createTrip([[$this->item(10), 10]]);

        $this->assertSame([null, 'MCC Cebu'], array_column($this->get(route('shipments.index'))->inertiaProps('shipments.data'), 'vessel'));
    }

    public function test_a_month_lists_only_its_own_trips_and_tells_which_are_carried_over()
    {
        $dates = ['date_dispatched' => '2026-10-20', 'atd' => '2026-10-21', 'ata_port' => '2026-10-25', 'discharged_date' => '2026-10-26'];
        $open = $this->createTrip([[$this->item(10), 10]], ['month' => '2026-10']);
        $done = $this->createTrip([[$this->item(10), 10]], ['month' => '2026-10']);
        $done->update([...$dates, 'delivered_date' => '2026-11-02']);

        $this->assertSame([$done->id, $open->id], $this->listed(['month' => '2026-10']));
        $carriedOver = fn (string $month): array => [
            $this->listed(['month' => $month]),
            $this->listed(['month' => $month, 'figure' => 'carried_over']),
            $this->get(route('shipments.index', ['month' => $month]))->inertiaProps('carriedOver'),
        ];
        $this->assertSame([[], [$done->id, $open->id], 2], $carriedOver('2026-11'));
        $this->assertSame([[], [$open->id], 1], $carriedOver('2026-12'));
        $this->assertSame([[], [], 0], $carriedOver('2026-09'));
        $this->assertSame([$done->id, $open->id], $this->listed(['month' => 'all']));
        $this->assertSame('October 2026', $this->get(route('shipments.index', ['figure' => 'carried_over']))->inertiaProps('shipments.data.0.carriedFrom'));
        $this->assertSame(2, Shipment::count());
    }

    public function test_the_full_table_has_one_row_per_loaded_item_and_shows_items_without_a_trip()
    {
        $item = $this->item(1000, 'STO-A');
        $this->item(7, 'STO-WAITING');
        $first = $this->createTrip([[$item, 600]]);
        $second = $this->createTrip([[$item, 400]]);
        $first->update(['booking_date' => '2026-12-02']);

        $rows = $this->get(route('shipments.table'))->assertOk()->inertiaProps('rows.data');

        $this->assertSame([[$second->id, 'STO-A', '400'], [$first->id, 'STO-A', '600'], [null, 'STO-WAITING', '7']], array_map(
            fn (array $row): array => [$row['shipmentId'], $row['values']['sto'], $row['values']['quantity']],
            $rows,
        ));
        $this->assertSame('Dec 2, 2026', $rows[1]['values']['booking']);
        $this->assertCount(36, $rows[0]['values']);
    }

    public function test_the_remarks_of_a_container_are_shown_on_each_of_its_rows_in_the_full_table()
    {
        $trip = $this->createTrip([[$this->item(10, 'STO-A'), 10], [$this->item(20, 'STO-B'), 20]]);
        $this->item(7, 'STO-WAITING');

        $this->change($trip, ['remarks' => 'Late loading at Marilao']);

        $page = $this->get(route('shipments.table'))->assertOk();
        $this->assertSame('Remarks', $page->inertiaProps('labels.remarks'));
        $this->assertSame(
            ['STO-A' => 'Late loading at Marilao', 'STO-B' => 'Late loading at Marilao', 'STO-WAITING' => null],
            array_column(array_column($page->inertiaProps('rows.data'), 'values'), 'remarks', 'sto'),
        );
    }

    public function test_the_remarks_are_hidden_from_users_without_the_permission()
    {
        $trip = $this->createTrip([[$this->item(10), 10]]);
        $this->change($trip, ['remarks' => 'Vessel down', 'dispatch_remarks' => 'Earliest sailing', 'dispatch_schedule' => '2026-12-24']);
        $this->change($trip, ['remarks' => 'Truck breakdown']);
        $pages = fn (User $user): array => [
            'container' => $this->actingAs($user)->get(route('shipments.show', $trip))->assertOk(),
            'plan' => $this->get(route('dispatch.index'))->assertOk(),
            'table' => $this->get(route('shipments.table'))->assertOk(),
        ];
        // May change the dispatch plan, but not see the remarks.
        $planner = User::factory()->create()->assignRole('Planner')->givePermissionTo('dispatch.manage');

        foreach ($pages($this->monitoring) as $name => $page) {
            $page->assertSee('Truck breakdown');
            $this->assertSame('Truck breakdown', $page->inertiaProps(['container' => 'shipment.fields.remarks.text', 'plan' => 'trips.data.0.fields.remarks.text', 'table' => 'rows.data.0.values.remarks'][$name]), $name);
        }
        foreach ($pages($planner) as $page) {
            $page->assertDontSee('Truck breakdown')->assertDontSee('Vessel down')->assertDontSee('Earliest sailing');
        }

        $page = $this->get(route('shipments.show', $trip));
        $this->assertContains('plate_number', $page->inertiaProps('shipment.editable'));
        $this->assertNotContains('remarks', $page->inertiaProps('shipment.editable'));
        $this->assertSame([['Dispatch Schedule']], array_map(fn (array $entry): array => array_column($entry['changes'], 'field'), $page->inertiaProps('history')));

        $this->get(route('shipments.table', ['sort' => 'remarks']))->assertSessionHasErrors('sort');
        $this->patch(route('shipments.update', $trip), ['version' => $trip->fresh()->version, 'remarks' => 'Mine'])->assertForbidden();
        $this->assertSame('Truck breakdown', $trip->fresh()->remarks);
    }

    public function test_only_items_with_quantity_left_are_offered_for_loading()
    {
        $partly = $this->item(10, 'STO-A');
        $fully = $this->item(10, 'STO-B');
        $this->item(10, 'STO-C', 'MDC CDO');
        $shipment = $this->createTrip([[$partly, 4], [$fully, 10]]);

        $stos = $this->get(route('shipments.load.edit', $shipment))->assertOk()->inertiaProps('stos');

        $this->assertSame(['STO-A'], array_column($stos, 'number'));
        $this->assertSame(6, $stos[0]['items'][0]['remaining']);
        $this->assertSame(['STO-C', 'STO-A'], array_column($this->get(route('shipments.create'))->inertiaProps('stos'), 'number'));
    }

    public function test_the_lists_do_not_need_more_queries_for_more_rows()
    {
        $this->createTrip([[$this->item(10), 10]]);
        $count = function (string $url): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get($url)->assertOk();

            return count(DB::getQueryLog());
        };
        $urls = [route('shipments.index'), route('shipments.table'), route('shipments.show', Shipment::sole())];
        array_map($count, $urls);
        $before = array_map($count, $urls);

        $this->post(route('shipments.load.add', Shipment::sole()), ['version' => 1, 'loads' => [['item_id' => $this->item(5)->id, 'quantity' => 5]]]);
        $this->createTrip([[$this->item(10), 10], [$this->item(10), 5]]);

        $this->assertSame($before, array_map($count, $urls));
    }

    // Details of the STOs, changed in the container page

    public function test_sto_details_and_the_dr_number_change_in_place_and_are_in_the_history()
    {
        $item = $this->item(10, 'STO-A');
        $shipment = $this->createTrip([[$item, 10]]);
        $sto = $item->dr->sto;
        $sto->drs()->update(['dr_number' => null]);
        $save = fn (int $version, array $change): TestResponse => $this->patch(route('stos.details', $sto), ['version' => $version, ...$change]);

        $save(1, ['critical_rdd' => ' Earliest ETA '])->assertSessionHasNoErrors();
        $save(2, ['transmittal_date' => '2026-12-05'])->assertSessionHasNoErrors();
        $save(3, ['dr' => ['id' => $item->sto_dr_id, 'dr_number' => '82900001']])->assertSessionHasNoErrors();

        $sto->refresh();
        $this->assertSame([' Earliest ETA ', '2026-12-05', '82900001', 4], [
            $sto->critical_rdd, $sto->transmittal_date->format('Y-m-d'), $sto->drs()->sole()->dr_number, $sto->version,
        ]);
        $this->assertSame([10, 10], [$item->fresh()->quantity, $shipment->allocations()->sole()->quantity]);

        $page = $this->get(route('shipments.show', $shipment))->assertOk();
        $this->assertSame(['value' => '2026-12-05', 'text' => 'Dec 5, 2026'], $page->inertiaProps('shipment.stos.0.fields.transmittal_date'));
        $this->assertSame([['id' => $item->sto_dr_id, 'number' => '82900001']], $page->inertiaProps('shipment.stos.0.drs'));
        $this->assertSame(
            [['DR #', '82900001'], ['Transmittal Date', 'Dec 5, 2026'], ['CRITICAL-RDD', ' Earliest ETA ']],
            array_map(fn (array $entry): array => [$entry['changes'][0]['field'], $entry['changes'][0]['new']], $page->inertiaProps('history')),
        );
    }

    public function test_a_wrong_or_outdated_sto_detail_is_not_saved()
    {
        $item = $this->item(10, 'STO-A');
        $other = $this->item(10, 'STO-B');
        $other->dr->update(['dr_number' => '82900002']);
        $this->actingAs($this->monitoring);
        $save = fn (array $change): TestResponse => $this->patch(route('stos.details', $item->dr->sto), ['version' => 1, ...$change]);

        $save(['sto_date' => 'soon'])->assertSessionHasErrors('sto_date');
        $save(['version' => 9, 'weeks_cover' => '2'])->assertSessionHasErrors('version');
        $save(['dr' => ['id' => $item->sto_dr_id, 'dr_number' => '82900002']])->assertSessionHasErrors(['drs.0.dr_number' => 'This DR # is already on another STO.']);
        $save(['dr' => ['id' => $other->sto_dr_id, 'dr_number' => '1']])->assertSessionHasErrors('dr');

        $twin = $item->dr->sto->drs()->create(['dr_number' => '82900003']);
        $save(['dr' => ['id' => $item->sto_dr_id, 'dr_number' => '82900003']])->assertSessionHasErrors(['dr' => 'This DR # is on this STO twice.']);
        $this->assertSame('82900003', $twin->fresh()->dr_number);
        $this->assertSame(1, $item->dr->sto->fresh()->version);
    }

    public function test_branch_users_see_the_sto_details_but_cannot_change_them()
    {
        $item = $this->item(10, 'STO-A');
        $shipment = $this->createTrip([[$item, 10]]);
        $elsewhere = $this->item(10, 'STO-C', 'MDC CDO');

        $this->actingAs($this->cebuUser)->patch(route('stos.details', $item->dr->sto), ['version' => 1, 'weeks_cover' => '2'])->assertForbidden();
        $this->patch(route('stos.details', $elsewhere->dr->sto), ['version' => 1, 'weeks_cover' => '2'])->assertNotFound();
        $this->assertSame([], $this->get(route('shipments.show', $shipment))->inertiaProps('shipment.editableSto'));
        $this->assertNull($item->dr->sto->fresh()->weeks_cover);
    }

    // Dashboard

    public function test_the_dashboard_counts_each_trip_once_under_its_primary_sto()
    {
        $line = $this->createTrip([[$main = $this->item(100, plant: 'Marilao'), 60], [$this->item(50, plant: 'Kalawaan'), 50]]);
        $line->update(['date_dispatched' => '2026-12-01', 'atd' => '2026-12-02', 'ata_port' => '2026-12-03', 'discharged_date' => '2026-12-04']);
        $this->createTrip([[$main, 40]]);
        $onsite = $this->createTrip([[$this->item(8, plant: 'Marilao'), 8]]);
        $this->change($onsite, ['warehouse_status_id' => WarehouseStatus::where('code', 'ONSITE')->sole()->id]);
        $this->createTrip([[$this->item(5), 5]], ['month' => '2026-11']);

        $report = $this->get(route('dashboard'))->assertOk()->inertiaProps('report');

        $this->assertSame([[
            'plantId' => SourcePlant::where('name', 'Marilao')->sole()->id,
            'destinationId' => Destination::where('name', 'ADSIA CEBU')->sole()->id,
            'dispatched' => 1, 'dispatchedQuantity' => 110,
            'forDispatch' => 1, 'forDispatchQuantity' => 8,
            'newlyBooked' => 1, 'newlyBookedQuantity' => 40,
            'atOriginPort' => 0, 'inTransit' => 0, 'atDestinationPort' => 1, 'delivered' => 0,
        ]], $report['trips']);
        $this->assertSame(1, $report['carriedOver']);
        $this->assertSame(['2026-12', '2026-11'], array_column($report['months'], 'value'));
    }

    public function test_each_number_of_the_dashboard_opens_the_trips_behind_it()
    {
        $marilao = SourcePlant::where('name', 'Marilao')->sole()->id;
        $kalawaan = SourcePlant::where('name', 'Kalawaan')->sole()->id;
        $dates = ['date_dispatched' => '2026-12-01', 'atd' => '2026-12-02', 'ata_port' => '2026-12-03', 'discharged_date' => '2026-12-04', 'delivered_date' => '2026-12-05'];

        // A co-load from Kalawaan counts under Marilao, the plant of its primary STO.
        $this->createTrip([[$this->item(100, plant: 'Marilao'), 100], [$this->item(50), 50]])->update(array_slice($dates, 0, 1));

        foreach ([0, 2, 3, 4, 5] as $steps) {
            $this->createTrip([[$this->item(10 + $steps), 10 + $steps]])->update(array_slice($dates, 0, $steps));
        }
        $this->createTrip([[$this->item(7, destination: 'ILOILO', plant: 'TFAC'), 7]]);
        $this->change($this->createTrip([[$this->item(8), 8]]), ['warehouse_status_id' => WarehouseStatus::where('code', 'ONSITE')->sole()->id]);
        $carried = $this->createTrip([[$this->item(5), 5]], ['month' => '2026-11']);

        $lines = $this->get(route('dashboard'))->inertiaProps('report.trips');
        $figures = ['dispatched' => 'dispatched', 'for_dispatch' => 'forDispatch', 'newly_booked' => 'newlyBooked', 'at_origin_port' => 'atOriginPort', 'in_transit' => 'inTransit', 'at_destination_port' => 'atDestinationPort', 'delivered' => 'delivered'];
        $open = fn (array $query): ?array => $this->get(route('shipments.index', ['month' => '2026-12', ...$query]))->assertOk()->inertiaProps('report');

        $this->assertCount(3, $lines);
        foreach ($figures as $figure => $key) {
            foreach ($lines as $line) {
                $report = $open(['figure' => $figure, 'plants' => [$line['plantId']], 'destinations' => [$line['destinationId']]]);
                $this->assertSame($line[$key], $report['trips'], $figure);
                $this->assertSame($line["{$key}Quantity"] ?? $report['quantity'], $report['quantity'], $figure);
            }

            $this->assertSame(array_sum(array_column($lines, $key)), $open(['figure' => $figure, 'plants' => [$marilao, $kalawaan, $lines[2]['plantId']]])['trips'], $figure);
            $this->assertSame(array_sum(array_column($lines, $key)), $open(['figure' => $figure])['trips'], $figure);
        }

        $this->assertSame([
            'figure' => 'Dispatched', 'plants' => 'Marilao (NL01)', 'destinations' => 'ADSIA CEBU', 'trips' => 1, 'quantity' => 150,
        ], $open(['figure' => 'dispatched', 'plants' => [$marilao], 'destinations' => [$lines[0]['destinationId']]]));
        $this->assertSame([$carried->id], $this->listed(['month' => '2026-12', 'figure' => 'carried_over']));
        $this->assertCount(1, $this->listed(['month' => '2026-12', 'figure' => 'dispatched', 'tab' => 'delivered']));
        $this->assertNull($open([]));
    }

    public function test_a_branch_only_opens_its_own_trips_from_the_dashboard()
    {
        $cebu = $this->createTrip([[$this->item(10), 10]]);
        $this->createTrip([[$this->item(20, destination: 'ILOILO'), 20]]);
        $iloilo = Destination::where('name', 'ILOILO')->sole()->id;
        $this->actingAs($this->cebuUser);

        $this->assertSame([$cebu->id], $this->listed(['figure' => 'newly_booked']));
        $report = $this->get(route('shipments.index', ['figure' => 'newly_booked', 'destinations' => [$iloilo]]))->inertiaProps('report');
        $this->assertSame(['', 0, 0], [$report['destinations'], $report['trips'], $report['quantity']]);
    }

    public function test_an_unknown_number_of_the_dashboard_is_rejected()
    {
        $this->actingAs($this->monitoring)
            ->get(route('shipments.index', ['figure' => 'lost', 'plants' => ['x']]))
            ->assertSessionHasErrors(['figure', 'plants.0']);
    }

    public function test_a_container_uses_the_shipment_modes_of_master_data()
    {
        $modes = fn (): array => collect($this->actingAs($this->monitoring)->get(route('dispatch.index'))->inertiaProps('choices.shipment_mode_id'))
            ->map(fn (array $choice): array => [$choice['label'], $choice['active']])->all();
        $shipment = $this->createTrip([[$this->item(10), 10]]);
        $this->assertSame([['Door to Door', true], ['Door to Pier', true], ['Pier to Door', true], ['Pier to Pier', true]], $modes());

        $mode = ShipmentMode::where('name', 'Door to Pier')->sole();
        $this->change($shipment, ['shipment_mode_id' => $mode->id]);
        $this->assertSame(
            [['field' => 'Shipment mode', 'old' => null, 'new' => 'Door to Pier']],
            Activity::query()->whereMorphedTo('subject', $shipment)->latest('id')->firstOrFail()->fieldChanges(),
        );

        $mode->update(['name' => 'Door to Port', 'is_active' => false]);
        $this->assertSame(['Door to Port', false], $modes()[1]);
        $this->get(route('shipments.show', $shipment))->assertInertia(fn ($page) => $page
            ->where('shipment.fields.shipment_mode_id.text', 'Door to Port'));
        $other = $this->createTrip([[$this->item(10), 10]]);
        $this->patch(route('shipments.update', $other), ['version' => 1, 'shipment_mode_id' => $mode->id])
            ->assertSessionHasErrors(['shipment_mode_id' => 'The selected shipment mode is invalid.']);
    }

    public function test_master_data_used_by_a_container_cannot_be_deleted()
    {
        $line = ShippingLine::where('name', 'MCC')->sole();
        $this->createTrip([[$this->item(10), 10]], ['shipping_line_id' => $line->id]);

        $this->actingAs(User::factory()->create()->assignRole('admin'))
            ->delete(route('admin.master-data.destroy', ['shipping-lines', $line]))
            ->assertSessionHasErrors(['record' => 'This is still used by 1 container. Deactivate it instead.']);
    }

    private function item(int $quantity, ?string $sto = null, string $destination = 'ADSIA CEBU', string $plant = 'Kalawaan'): StoItem
    {
        $order = Sto::factory()->create([
            ...($sto === null ? [] : ['sto_number' => $sto]),
            'source_plant_id' => SourcePlant::where('name', $plant)->sole()->id,
            'destination_id' => Destination::where('name', $destination)->sole()->id,
        ]);

        return StoItem::factory()
            ->for(StoDr::factory()->for($order), 'dr')
            ->for(Product::factory())
            ->create(['quantity' => $quantity]);
    }

    /**
     * @param  list<array{StoItem, int}>  $loads
     * @param  array<string, mixed>  $details
     * @return array<string, mixed>
     */
    private function tripPayload(array $loads, array $details = []): array
    {
        return [
            'month' => '2026-12',
            ...$details,
            'loads' => array_map(fn (array $load): array => ['item_id' => $load[0]->id, 'quantity' => $load[1]], $loads),
        ];
    }

    /**
     * @param  list<array{StoItem, int}>  $loads
     * @param  array<string, mixed>  $details
     */
    private function createTrip(array $loads, array $details = []): Shipment
    {
        $this->actingAs($this->monitoring)
            ->post(route('shipments.store'), $this->tripPayload($loads, $details))
            ->assertSessionHasNoErrors();

        return Shipment::query()->latest('id')->firstOrFail();
    }

    private function deliveredTrip(StoItem $item): Shipment
    {
        $shipment = $this->createTrip([[$item, $item->quantity]]);
        $shipment->update([
            'date_dispatched' => '2026-12-01', 'atd' => '2026-12-02', 'ata_port' => '2026-12-03',
            'discharged_date' => '2026-12-04', 'delivered_date' => '2026-12-05',
        ]);

        return $shipment;
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function change(Shipment $shipment, array $changes, ?User $user = null): TestResponse
    {
        return $this->actingAs($user ?? $this->monitoring)
            ->patch(route('shipments.update', $shipment), ['version' => $shipment->fresh()->version, ...$changes])
            ->assertSessionHasNoErrors()
            ->assertRedirect();
    }

    /**
     * @param  list<Shipment>  $reviewed
     */
    private function approveCv(Shipment $shipment, array $reviewed): TestResponse
    {
        return $this->post(route('shipments.cv.approve', $shipment), ['containers' => array_column($reviewed, 'id')]);
    }

    /**
     * @return list<array{int, int, LoadType}>
     */
    private function loads(Shipment $shipment): array
    {
        return $shipment->allocations()->get()
            ->map(fn (ShipmentAllocation $allocation): array => [$allocation->sto_item_id, $allocation->quantity, $allocation->load_type])
            ->all();
    }

    /**
     * @return array{string|null, string|null, string|null}
     */
    private function statuses(Shipment $shipment): array
    {
        $shipment = $shipment->fresh(['warehouseStatus', 'pierStatus', 'overallStatus']);

        return [$shipment->warehouseStatus->code, $shipment->pierStatus?->code, $shipment->overallStatus->code];
    }

    /**
     * @param  array<string, string>  $filters
     * @return list<int>
     */
    private function listed(array $filters = []): array
    {
        return array_column($this->get(route('shipments.index', $filters))->assertOk()->inertiaProps('shipments.data'), 'id');
    }
}
