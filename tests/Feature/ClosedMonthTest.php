<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\MonitoringPeriod;
use App\Models\Shipment;
use App\Models\ShipmentAllocation;
use App\Models\User;
use Database\Seeders\BranchSeeder;
use Database\Seeders\MasterDataSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class ClosedMonthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-01-10 09:00:00');
        $this->seed([BranchSeeder::class, MasterDataSeeder::class, RolesAndPermissionsSeeder::class]);
        $this->actingAs(User::factory()->create()->assignRole('Monitoring'));
    }

    public function test_guests_are_redirected_to_the_login_page()
    {
        auth()->logout();

        $this->get(route('closed-months.index'))->assertRedirect(route('login'));
    }

    public function test_a_month_is_a_folder_with_its_own_totals_only_while_it_is_closed()
    {
        $this->trip('2026-11', 5);
        $this->trip('2026-12', 7, ['date_dispatched' => '2026-12-05', 'delivered_date' => '2026-12-20']);
        $this->trip('2026-12', 3);
        $this->assertSame([], $this->folders());

        $this->close('2026-11');
        $this->close('2026-12');

        // The trip carried over from November is not one of December.
        $this->assertSame([
            ['month' => '2026-12', 'label' => 'December 2026', 'closedAt' => 'Jan 10, 2027', 'trips' => 2, 'quantity' => 10, 'undelivered' => 1],
            ['month' => '2026-11', 'label' => 'November 2026', 'closedAt' => 'Jan 10, 2027', 'trips' => 1, 'quantity' => 5, 'undelivered' => 1],
        ], $this->folders());

        $page = $this->get(route('closed-months.show', '2026-12'))->assertOk();
        $this->assertSame(['December 2026', 2, true], [
            $page->inertiaProps('folder.label'), $page->inertiaProps('folder.trips'), $page->inertiaProps('period.canClose'),
        ]);

        $this->close('2026-12', closed: false);
        $this->assertSame(['2026-11'], array_column($this->folders(), 'month'));
        $this->get(route('closed-months.show', '2026-12'))->assertNotFound();
    }

    public function test_each_month_has_only_its_own_trips_on_every_page()
    {
        $december = $this->trip('2026-12', 7, ['date_dispatched' => '2026-12-05']);
        $january = $this->trip('2027-01', 5, ['date_dispatched' => '2027-01-05']);
        $this->close('2026-12');

        foreach (['2026-12' => $december, '2027-01' => $january] as $month => $trip) {
            $page = fn (string $route): TestResponse => $this->get(route($route, ['month' => $month]))->assertOk();

            $this->assertSame([$trip->id], array_column($page('shipments.index')->inertiaProps('shipments.data'), 'id'));
            $this->assertSame([$trip->id], array_column($page('shipments.table')->inertiaProps('rows.data'), 'shipmentId'));
            $this->assertSame([1, 1], [$page('dispatch.index')->inertiaProps('counts.dispatched'), $page('dispatch.index')->inertiaProps('summary.total')]);
        }
    }

    public function test_a_closed_month_stays_in_the_filters_until_all_its_trips_are_delivered()
    {
        MonitoringPeriod::forMonth('2026-09');
        $this->trip('2026-11', 5, ['delivered_date' => '2026-11-20']);
        $december = $this->trip('2026-12', 5);
        $this->close('2026-12');
        $options = fn (string $route, array $filters = []): array => array_column($this->get(route($route, $filters))->assertOk()->inertiaProps('months'), 'label');

        foreach (['shipments.index', 'shipments.table', 'dispatch.index'] as $route) {
            // September has no trips, and January is the month in use.
            $this->assertSame(['January 2027', 'December 2026 (closed)', 'November 2026', 'All months'], $options($route), $route);
        }

        $december->update(['delivered_date' => '2027-01-08']);

        foreach (['shipments.index', 'shipments.table', 'dispatch.index'] as $route) {
            $this->assertSame(['January 2027', 'November 2026', 'All months'], $options($route), $route);
            $this->assertSame(['January 2027', 'December 2026', 'November 2026', 'All months'], $options($route, ['month' => '2026-12']), $route);
        }
    }

    public function test_only_who_closes_the_months_is_reminded_of_a_past_month_with_trips()
    {
        $this->trip('2026-11', 5);
        $this->trip('2026-12', 5);
        $this->trip('2027-01', 5);
        MonitoringPeriod::forMonth('2026-10');
        $this->close('2026-11');
        $reminders = fn (string $route): array => $this->get(route($route))->assertOk()->inertiaProps('monthsToClose');

        $december = [['value' => '2026-12', 'label' => 'December 2026']];
        $this->assertSame([$december, $december], [$reminders('shipments.index'), $reminders('closed-months.index')]);

        $this->actingAs(User::factory()->create()->assignRole('Viewer'));
        $this->assertSame([[], []], [$reminders('shipments.index'), $reminders('closed-months.index')]);
    }

    public function test_a_branch_sees_only_the_totals_of_its_own_trips()
    {
        $own = $this->trip('2026-12', 7);
        $this->trip('2026-12', 3);
        $this->close('2026-12');
        $this->actingAs(User::factory()->create(['branch_id' => $own->branch_id])->assignRole('Branch'));

        $this->assertSame([[1, 7, 1]], array_map(fn (array $folder): array => [$folder['trips'], $folder['quantity'], $folder['undelivered']], $this->folders()));
        $this->assertFalse($this->get(route('closed-months.show', '2026-12'))->inertiaProps('period.canClose'));
    }

    public function test_closed_months_need_the_permission_for_containers_or_reports()
    {
        $this->close('2026-12');

        foreach (['shipments.view', 'reports.view'] as $permission) {
            $this->actingAs(User::factory()->create()->givePermissionTo($permission));
            $this->get(route('closed-months.index'))->assertOk();
        }

        $this->actingAs(User::factory()->create());
        $this->get(route('closed-months.index'))->assertForbidden();
        $this->get(route('closed-months.show', '2026-12'))->assertForbidden();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function folders(): array
    {
        return $this->get(route('closed-months.index'))->assertOk()->inertiaProps('months');
    }

    private function close(string $month, bool $closed = true): void
    {
        MonitoringPeriod::forMonth($month);
        $this->patch(route('months.update', $month), ['closed' => $closed])->assertSessionHasNoErrors()->assertRedirect();
    }

    /**
     * A trip of its own branch, with one item.
     *
     * @param  array<string, string>  $dates
     */
    private function trip(string $month, int $quantity, array $dates = []): Shipment
    {
        $trip = Shipment::factory()->for(Branch::factory())->create(['monitoring_period_id' => MonitoringPeriod::forMonth($month)->id, ...$dates]);
        ShipmentAllocation::factory()->for($trip)->create(['quantity' => $quantity]);

        return $trip;
    }
}
