<?php

namespace Tests\Feature;

use App\Actions\Shipments\SetShipmentStatus;
use App\Events\ShipmentChanged;
use App\Models\Activity;
use App\Models\Branch;
use App\Models\Destination;
use App\Models\Shipment;
use App\Models\ShipmentAllocation;
use App\Models\Sto;
use App\Models\StoDr;
use App\Models\StoItem;
use App\Models\User;
use Closure;
use Database\Seeders\BranchSeeder;
use Database\Seeders\MasterDataSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class ArrivalTest extends TestCase
{
    use RefreshDatabase;

    private const array LEFT_PORT = ['date_dispatched' => '2026-12-01', 'atd' => '2026-12-02'];

    private const array ARRIVED = [...self::LEFT_PORT, 'ata_port' => '2026-12-05'];

    private const array DISCHARGED = [...self::ARRIVED, 'discharged_date' => '2026-12-06'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-24 09:00:00');
        $this->seed([BranchSeeder::class, MasterDataSeeder::class, RolesAndPermissionsSeeder::class]);
    }

    // The page

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $this->get(route('arrivals.index'))->assertRedirect(route('login'));
    }

    #[TestWith(['Monitoring', 403])]
    #[TestWith(['Planner', 403])]
    #[TestWith(['Viewer', 403])]
    #[TestWith(['Branch', 200])]
    #[TestWith(['admin', 200])]
    public function test_only_users_who_enter_arrival_dates_open_the_page(string $role, int $status): void
    {
        $this->actingAs(User::factory()->create()->assignRole($role))->get(route('arrivals.index'))->assertStatus($status);
    }

    public function test_the_page_lists_own_trips_that_need_a_date_with_the_next_one(): void
    {
        $this->trip(['date_dispatched' => '2026-12-01']);
        $this->trip([...self::DISCHARGED, 'delivered_date' => '2026-12-07']);
        $this->trip(self::LEFT_PORT, 'MDC CDO');
        $noEta = $this->trip(self::LEFT_PORT);
        $moved = $this->trip([...self::LEFT_PORT, 'eta_port' => '2026-12-04', 'latest_eta_port' => '2026-12-28']);
        $discharged = $this->trip([...self::DISCHARGED, 'eta_port' => '2026-12-06'], 'PFC CEBU');
        $arrived = $this->trip([...self::ARRIVED, 'eta_port' => '2026-12-05']);
        $this->actingAs($this->branchUser('Cebu'));

        $trips = $this->get(route('arrivals.index'))->assertOk()->inertiaProps('trips.data');

        $this->assertSame([
            [$arrived->id, 'discharged_date'],
            [$discharged->id, 'delivered_date'],
            [$moved->id, 'ata_port'],
            [$noEta->id, 'ata_port'],
        ], array_map(fn (array $trip): array => [$trip['id'], $trip['next']], $trips));
        $this->assertSame(['value' => '2026-12-05', 'text' => 'Dec 5, 2026'], $trips[0]['fields']['ata_port']);
        $this->assertSame(['PFC CEBU'], $trips[1]['destinations']);
    }

    public function test_the_tabs_and_the_search_find_trips_by_the_date_they_need(): void
    {
        $left = $this->trip([...self::LEFT_PORT, 'cv_ref' => 'CICU 807303-6']);
        $arrived = $this->trip(self::ARRIVED);
        $discharged = $this->trip(self::DISCHARGED);
        $this->actingAs($this->branchUser('Cebu'));

        foreach (['ata_port' => $left, 'discharged_date' => $arrived, 'delivered_date' => $discharged] as $tab => $trip) {
            $this->assertSame([$trip->id], $this->listed(['tab' => $tab]), $tab);
        }

        $this->assertSame(['' => 3, 'ata_port' => 1, 'discharged_date' => 1, 'delivered_date' => 1], $this->get(route('arrivals.index'))->inertiaProps('counts'));
        $this->assertSame([$left->id], $this->listed(['search' => 'cicu807303']));
    }

    public function test_the_trips_are_filtered_by_destination(): void
    {
        $this->trip(self::LEFT_PORT);
        $pfc = $this->trip(self::ARRIVED, 'PFC CEBU');
        $iloilo = $this->trip(self::LEFT_PORT, 'ILOILO');
        $id = fn (string $name): string => (string) Destination::where('name', $name)->sole()->id;
        $this->actingAs($this->branchUser('Cebu'));

        $page = $this->get(route('arrivals.index', ['destination' => $id('PFC CEBU')]))->assertOk();
        $this->assertSame([$pfc->id], array_column($page->inertiaProps('trips.data'), 'id'));
        $this->assertSame(['' => 1, 'ata_port' => 0, 'discharged_date' => 1, 'delivered_date' => 0], $page->inertiaProps('counts'));
        $this->assertSame(['ADSIA CEBU', 'PFC CEBU'], array_column($page->inertiaProps('destinations'), 'label'));
        $this->assertSame([], $this->listed(['destination' => $id('ILOILO')]));

        $this->actingAs($this->branchUser(null, 'admin'));
        $this->assertSame([$iloilo->id], $this->listed(['destination' => $id('ILOILO')]));
        $this->assertSame(['ADSIA CEBU', 'ILOILO', 'MDC CDO', 'PFC CEBU'], array_column($this->get(route('arrivals.index'))->inertiaProps('destinations'), 'label'));
    }

    public function test_a_branch_user_without_a_branch_sees_no_trips(): void
    {
        $this->trip(self::LEFT_PORT);

        $this->actingAs(User::factory()->create()->assignRole('Branch'));

        $this->assertSame([], $this->listed());
    }

    public function test_the_page_does_not_need_more_queries_for_more_trips(): void
    {
        $this->actingAs($this->branchUser('Cebu'));
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get(route('arrivals.index'))->assertOk();

            return count(DB::getQueryLog());
        };
        $this->trip(self::LEFT_PORT);
        $count();
        $before = $count();

        $this->trip(self::ARRIVED);
        $this->trip(self::DISCHARGED, 'PFC CEBU');

        $this->assertSame($before, $count());
    }

    // Saving

    public function test_a_branch_enters_the_three_dates_one_after_another(): void
    {
        $trip = $this->trip(self::LEFT_PORT);
        $this->actingAs($this->branchUser('Cebu'));

        foreach (['ata_port' => 'AT_DESTINATION_PORT', 'discharged_date' => 'DISCHARGED', 'delivered_date' => 'COMPLETED'] as $field => $status) {
            $next = $this->get(route('arrivals.index'))->inertiaProps('trips.data.0');
            $this->assertSame([$field, $trip->fresh()->overallStatus->code], [$next['next'], $next['statusCode']]);

            $this->save($trip, $next['version'], [$field => '2026-12-10'])->assertSessionHasNoErrors();
            $this->assertSame($status, $trip->fresh()->overallStatus->code);
        }

        $this->assertSame([], $this->listed());
    }

    #[TestWith(['ata_port', self::LEFT_PORT, 'The ATA port cannot be in the future.'])]
    #[TestWith(['discharged_date', self::ARRIVED, 'The discharged date cannot be in the future.'])]
    #[TestWith(['delivered_date', self::DISCHARGED, 'The delivered date cannot be in the future.'])]
    public function test_an_arrival_date_can_be_today_but_not_later(string $field, array $dates, string $message): void
    {
        $trip = $this->trip($dates);
        $this->actingAs($this->branchUser('Cebu'));

        $this->save($trip, 1, [$field => '2026-12-25'])->assertSessionHasErrors([$field => $message]);
        $this->assertNull($trip->fresh()->getAttribute($field));

        $this->save($trip, 1, [$field => '2026-12-24'])->assertSessionHasNoErrors();
        $this->assertSame('2026-12-24', $trip->fresh()->getAttribute($field)->toDateString());
    }

    #[TestWith(['date_dispatched', [], 'The date dispatched cannot be in the future.'])]
    #[TestWith(['atd', ['date_dispatched' => '2026-12-01'], 'The ATD cannot be in the future.'])]
    public function test_a_departure_date_can_be_today_but_not_later(string $field, array $dates, string $message): void
    {
        $trip = $this->trip($dates);
        $this->actingAs(User::factory()->create()->assignRole('Monitoring'));

        $this->save($trip, 1, [$field => '2026-12-25'])->assertSessionHasErrors([$field => $message]);
        $this->assertNull($trip->fresh()->getAttribute($field));

        $this->save($trip, 1, [$field => '2026-12-24'])->assertSessionHasNoErrors();
        $this->assertSame('2026-12-24', $trip->fresh()->getAttribute($field)->toDateString());
    }

    public function test_an_admin_cannot_correct_a_date_to_the_future_but_an_eta_can_be_ahead(): void
    {
        $trip = $this->trip(self::ARRIVED);
        $this->actingAs(User::factory()->create()->assignRole('admin'));

        $this->save($trip, 1, ['ata_port' => '2026-12-25', 'reason' => 'Typo'])->assertSessionHasErrors('ata_port');
        $this->save($trip, 1, ['latest_eta_port' => '2027-01-15'])->assertSessionHasNoErrors();

        $this->assertSame(['2026-12-05', '2027-01-15'], [$trip->fresh()->ata_port->toDateString(), $trip->fresh()->latest_eta_port->toDateString()]);
    }

    public function test_a_date_someone_just_saved_is_reported_as_changed_and_kept(): void
    {
        $trip = $this->trip(self::DISCHARGED);
        $message = ['version' => 'Someone else changed this container first. The page now shows the latest version. Check it, then save again.'];
        [$first, $second] = [$this->branchUser('Cebu'), $this->branchUser('Cebu')];
        $this->actingAs($first)->save($trip, 1, ['delivered_date' => '2026-12-10'])->assertSessionHasNoErrors();
        $entries = Activity::count();

        $this->actingAs($second);
        $this->save($trip, 1, ['delivered_date' => '2026-12-11'])->assertSessionHasErrors($message);
        $this->save($trip, 1, ['vessel' => 'X'])->assertSessionHasErrors($message);
        $this->save($trip, 3, ['delivered_date' => '2026-12-11', 'reason' => 'Typo'])->assertSessionHasErrors($message);

        $this->assertSame(['2026-12-10', null, $entries], [$trip->fresh()->delivered_date->toDateString(), $trip->fresh()->vessel, Activity::count()]);
    }

    public function test_an_old_page_of_another_branch_still_finds_nothing(): void
    {
        $trip = $this->trip(self::LEFT_PORT, 'MDC CDO');
        $trip->forceFill(['version' => 5])->save();

        $this->actingAs($this->branchUser('Cebu'));

        $this->save($trip, 1, ['ata_port' => '2026-12-10'])->assertNotFound();
        $this->assertNull($trip->fresh()->ata_port);
    }

    // Live updates

    public function test_a_saved_date_is_sent_to_luzon_and_the_own_branch_with_only_the_trip_number(): void
    {
        $trip = $this->trip(self::LEFT_PORT);
        $branch = Branch::where('name', 'Cebu')->sole();
        Event::fake([ShipmentChanged::class]);

        $this->actingAs($this->branchUser('Cebu'))->withHeader('X-Socket-ID', '123.456');
        $this->save($trip, 1, ['ata_port' => '2026-12-05'])->assertSessionHasNoErrors();

        Event::assertDispatchedOnce(ShipmentChanged::class);
        Event::assertDispatched(ShipmentChanged::class, fn (ShipmentChanged $event): bool => array_map(strval(...), $event->broadcastOn()) === ['private-shipments', "private-shipments.branch.{$branch->id}"]
            && $event->broadcastWith() === ['ids' => [$trip->id]]
            && $event->socket === '123.456');
    }

    public function test_nothing_is_sent_when_nothing_is_saved(): void
    {
        $trip = $this->trip(self::ARRIVED);
        Event::fake([ShipmentChanged::class]);

        $this->actingAs(User::factory()->create()->assignRole('admin'));
        $this->save($trip, 1, ['discharged_date' => '2026-12-04'])->assertSessionHasErrors('discharged_date');
        $this->save($trip, 1, ['vessel' => ''])->assertSessionHasNoErrors();

        Event::assertNotDispatched(ShipmentChanged::class);
    }

    public function test_a_live_reload_leaves_the_error_for_the_page_that_saved(): void
    {
        config(['session.driver' => 'database']);
        $trip = $this->trip(self::DISCHARGED);
        $trip->forceFill(['version' => 2])->save();
        $this->actingAs($this->branchUser('Cebu'));
        // Every request of a real server starts with a new session object.
        $visit = function (Closure $request): TestResponse {
            app('session')->forgetDrivers();
            app()->forgetInstance('session.store');
            app()->forgetInstance('redirect');

            return $request();
        };

        $saved = $visit(fn (): TestResponse => $this->save($trip, 1, ['delivered_date' => '2026-12-10']));
        $this->withCookie(config('session.cookie'), $saved->getCookie(config('session.cookie'))->getValue());

        $visit(fn (): TestResponse => $this->get(route('arrivals.index'), ['X-Live-Update' => 'true']))->assertOk();
        $page = $visit(fn (): TestResponse => $this->get(route('arrivals.index')));

        $this->assertStringStartsWith('Someone else changed this container first.', $page->inertiaProps('errors.version'));
    }

    public function test_a_date_is_saved_when_the_live_connection_is_down(): void
    {
        $trip = $this->trip(self::LEFT_PORT);
        Exceptions::fake();
        Broadcast::extend('down', fn () => throw new ConnectionException('Reverb is down.'));
        config(['broadcasting.default' => 'down', 'broadcasting.connections.down' => ['driver' => 'down']]);

        $this->actingAs($this->branchUser('Cebu'));
        $this->save($trip, 1, ['ata_port' => '2026-12-05'])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame('2026-12-05', $trip->fresh()->ata_port->toDateString());
        Exceptions::assertReported(ConnectionException::class);
    }

    #[TestWith(['Branch', 'Cebu', 'Cebu', true])]
    #[TestWith(['Branch', 'Cebu', 'Iloilo', false])]
    #[TestWith(['Branch', 'Cebu', null, false])]
    #[TestWith(['Branch', null, 'Cebu', false])]
    #[TestWith(['Monitoring', null, null, true])]
    #[TestWith(['Viewer', null, null, true])]
    #[TestWith([null, 'Cebu', 'Cebu', false])]
    #[TestWith([null, null, null, false])]
    public function test_users_only_listen_to_what_they_may_see(?string $role, ?string $ownBranch, ?string $channel, bool $allowed): void
    {
        $this->useReverb();
        $user = $this->branchUser($ownBranch, $role);

        $this->actingAs($user);

        $this->listen($channel)->assertStatus($allowed ? 200 : 403);
    }

    public function test_guests_and_deactivated_users_cannot_listen(): void
    {
        $this->useReverb();

        $this->listen('Cebu')->assertForbidden();

        $this->actingAs($this->branchUser('Cebu')->forceFill(['is_active' => false]));
        $this->listen('Cebu')->assertUnauthorized();
    }

    /**
     * The driver of the other tests lets everyone in, so the real one is needed
     * to check the channels. It signs the answer without calling Reverb.
     */
    private function useReverb(): void
    {
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'key',
            'broadcasting.connections.reverb.secret' => 'secret',
            'broadcasting.connections.reverb.app_id' => 'id',
        ]);

        require base_path('routes/channels.php');
    }

    /**
     * @param  string|null  $branch  Null is the channel for all branches.
     */
    private function listen(?string $branch): TestResponse
    {
        $channel = $branch === null ? '' : '.branch.'.Branch::where('name', $branch)->sole()->id;

        return $this->postJson('/broadcasting/auth', ['socket_id' => '123.456', 'channel_name' => "private-shipments{$channel}"]);
    }

    private function branchUser(?string $branch, ?string $role = 'Branch'): User
    {
        $user = User::factory()->create(['branch_id' => $branch === null ? null : Branch::where('name', $branch)->sole()->id]);

        return $role === null ? $user : $user->assignRole($role);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function trip(array $attributes, string $destination = 'ADSIA CEBU'): Shipment
    {
        $destination = Destination::where('name', $destination)->sole();
        $shipment = Shipment::factory()->make([...$attributes, 'branch_id' => $destination->branch_id]);
        app(SetShipmentStatus::class)->handle($shipment);
        $shipment->save();

        $sto = Sto::factory()->create(['destination_id' => $destination->id]);
        $item = StoItem::factory()->for(StoDr::factory()->for($sto), 'dr')->create();
        ShipmentAllocation::factory()->for($shipment)->for($item, 'item')->create();

        return $shipment;
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function save(Shipment $trip, int $version, array $changes): TestResponse
    {
        return $this->patch(route('shipments.update', $trip), ['version' => $version, ...$changes]);
    }

    /**
     * @param  array<string, string>  $filters
     * @return list<int>
     */
    private function listed(array $filters = []): array
    {
        return array_column($this->get(route('arrivals.index', $filters))->assertOk()->inertiaProps('trips.data'), 'id');
    }
}
