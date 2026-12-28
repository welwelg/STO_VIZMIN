<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Destination;
use App\Models\MonitoringPeriod;
use App\Models\Product;
use App\Models\Shipment;
use App\Models\Sto;
use App\Models\StoDr;
use App\Models\StoItem;
use App\Models\User;
use Database\Seeders\BranchSeeder;
use Database\Seeders\MasterDataSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class MonthTest extends TestCase
{
    use RefreshDatabase;

    private User $monitoring;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-24 09:00:00');
        $this->seed([BranchSeeder::class, MasterDataSeeder::class, RolesAndPermissionsSeeder::class]);

        $this->monitoring = User::factory()->create()->assignRole('Monitoring');
        $this->actingAs($this->monitoring);
    }

    public function test_monitoring_closes_and_reopens_a_month_by_choice()
    {
        $this->assertSame(['Active', false, true], $this->period());

        $this->close()->assertSessionHasNoErrors()->assertRedirect(route('shipments.index', ['month' => '2026-12']));
        $this->assertSame(['Closed', true, true], $this->period());
        $this->assertTrue($this->get(route('dashboard'))->inertiaProps('report.isClosed'));

        // The calendar changes nothing by itself.
        $this->travelTo('2027-02-01 09:00:00');
        $this->assertSame(['Closed', true, true], $this->period());

        $this->close(closed: false)->assertSessionHasNoErrors();
        $this->assertSame(['Active', false, true], $this->period());

        $entries = Activity::query()->where('subject_type', (new MonitoringPeriod)->getMorphClass())->orderBy('id')->get();
        $this->assertSame(
            [['updated', 'December 2026', $this->monitoring->name], ['updated', 'December 2026', $this->monitoring->name]],
            $entries->map(fn (Activity $entry): array => [$entry->event, $entry->subject_label, $entry->causer_name])->all(),
        );
        $this->assertSame([['field' => 'Closed', 'old' => null, 'new' => 'Dec 24, 2026 9:00 AM']], $entries->first()->fieldChanges());
    }

    public function test_a_closed_month_keeps_its_trips_and_quantities()
    {
        $item = $this->item(100);
        $trip = $this->trip($item, 60);
        $load = $trip->allocations()->sole();
        $this->close();

        $this->post(route('shipments.store'), $this->payload($item, 10))
            ->assertSessionHasErrors(['month' => 'December 2026 is closed. Reopen it in Closed months, or choose another month.']);
        $this->post(route('shipments.load.add', $trip), ['version' => 1, 'loads' => [['item_id' => $item->id, 'quantity' => 10]]])->assertForbidden();
        $this->patch(route('shipments.load.update', $trip), ['version' => 1, 'quantities' => [$load->id => 10]])->assertForbidden();
        $this->patch(route('shipments.update', $trip), ['version' => 1, 'month' => '2027-01'])->assertForbidden();
        $this->delete(route('shipments.destroy', $trip))->assertForbidden();

        $this->assertSame([1, 60, '2026-12', 1], [
            Shipment::count(), (int) $trip->allocations()->sum('quantity'), $trip->fresh()->period->month, $trip->fresh()->version,
        ]);
        $this->get(route('shipments.show', $trip))->assertInertia(fn ($page) => $page->where('canManage', false)->where('isMonthClosed', true));

        $this->close(closed: false);
        $this->delete(route('shipments.destroy', $trip))->assertRedirect(route('shipments.index'));
        $this->assertModelMissing($trip);
    }

    public function test_a_trip_cannot_move_into_a_closed_month()
    {
        $this->trip($this->item(5), 5, '2026-11');
        $trip = $this->trip($this->item(5), 5);
        $this->close('2026-11');

        $this->patch(route('shipments.update', $trip), ['version' => 1, 'month' => '2026-11'])->assertSessionHasErrors('month');
        $this->assertSame('2026-12', $trip->fresh()->period->month);
        $this->assertNotContains('2026-11', array_column($this->get(route('shipments.show', $trip))->inertiaProps('choices.month'), 'value'));
    }

    public function test_an_unfinished_trip_of_a_closed_month_goes_on_in_its_own_month()
    {
        $trip = $this->trip($this->item(5), 5, '2026-11');
        $this->close('2026-11');

        $this->patch(route('shipments.update', $trip), ['version' => 1, 'date_dispatched' => '2026-12-20'])->assertSessionHasNoErrors();
        $this->patch(route('shipments.update', $trip), ['version' => 2, 'cv_ref' => 'CVAA1', 'atd' => '2026-12-21'])->assertSessionHasNoErrors();

        $this->assertSame(['CVAA1', '2026-12-21'], [$trip->fresh()->cv_ref, $trip->fresh()->atd->toDateString()]);
        $this->assertSame(['2026-11', [$trip->id]], $this->opened('shipments.index', 'shipments', ['month' => '2026-11']));
        $this->assertSame(1, $this->get(route('shipments.index'))->inertiaProps('carriedOver'));
    }

    public function test_a_closed_month_is_not_a_choice_for_a_new_container()
    {
        $this->close();

        $months = array_column($this->get(route('shipments.create'))->assertOk()->inertiaProps('months'), 'value');

        $this->assertSame(['2027-02', '2027-01', '2026-11', '2026-10'], $months);
        $this->assertSame('2027-01', $this->get(route('shipments.create'))->inertiaProps('month'));
    }

    public function test_monitoring_and_the_dispatch_plan_go_to_the_next_month_together_after_closing()
    {
        $unfinished = $this->trip($this->item(5), 5);
        $left = $this->trip($this->item(5), 5);
        $left->update(['date_dispatched' => '2026-12-20', 'atd' => '2026-12-21', 'ata_port' => '2026-12-22', 'discharged_date' => '2026-12-23', 'delivered_date' => '2026-12-24']);
        $next = $this->trip($this->item(5), 5, '2027-01');

        $this->assertSame(['2026-12', [$left->id, $unfinished->id]], $this->opened('shipments.index', 'shipments'));
        $this->assertSame(['2026-12', [$unfinished->id]], $this->opened('dispatch.index', 'trips'));
        $this->assertSame(1, $this->get(route('dispatch.index'))->inertiaProps('otherMonths'));

        $this->close();

        // What did not leave yet stays in December, and both pages tell about it.
        $this->assertSame(['2027-01', [$next->id]], $this->opened('shipments.index', 'shipments'));
        $this->assertSame(1, $this->get(route('shipments.index'))->inertiaProps('carriedOver'));
        $this->assertSame(['2027-01', [$next->id]], $this->opened('dispatch.index', 'trips'));
        $this->assertSame([1, 1], [
            $this->get(route('dispatch.index'))->inertiaProps('otherMonths'), $this->get(route('dispatch.index'))->inertiaProps('summary.total'),
        ]);

        // The closed month can still be opened, and all months together too.
        $this->assertSame(['2026-12', [$unfinished->id]], $this->opened('dispatch.index', 'trips', ['month' => '2026-12']));
        $this->assertSame(['all', [$unfinished->id, $next->id]], $this->opened('dispatch.index', 'trips', ['month' => 'all']));

        $this->close(closed: false);
        $this->assertSame('2026-12', $this->opened('dispatch.index', 'trips')[0]);
    }

    public function test_a_month_that_did_not_start_or_does_not_exist_cannot_be_closed()
    {
        $this->trip($this->item(5), 5, '2027-01');

        $this->close('2027-01')->assertSessionHasErrors(['closed' => 'This month did not start yet, so it cannot be closed.']);
        $this->assertSame(['Upcoming', false, false], $this->period('2027-01'));

        $this->close('2020-01')->assertNotFound();
        $this->patch('/months/2026-13', ['closed' => true])->assertNotFound();
        $this->patch(route('months.update', '2026-12'), [])->assertSessionHasErrors('closed');
    }

    #[TestWith(['Planner'])]
    #[TestWith(['Branch'])]
    #[TestWith(['Viewer'])]
    public function test_other_roles_see_the_status_but_cannot_change_it(string $role)
    {
        $this->close();
        $this->actingAs(User::factory()->create(['branch_id' => Destination::query()->value('branch_id')])->assignRole($role));

        $this->close(closed: false)->assertForbidden();
        $this->assertSame(['Closed', true, false], $this->period());
    }

    /**
     * The month a page opens with, and its containers.
     *
     * @param  array<string, string>  $filters
     * @return array{string, list<int>}
     */
    private function opened(string $route, string $list, array $filters = []): array
    {
        $page = $this->get(route($route, $filters))->assertOk();

        return [$page->inertiaProps('filters.month'), array_column($page->inertiaProps("{$list}.data"), 'id')];
    }

    private function close(string $month = '2026-12', bool $closed = true): TestResponse
    {
        return $this->patch(route('months.update', $month), ['closed' => $closed]);
    }

    /**
     * @return array{string, bool, bool}
     */
    private function period(string $month = '2026-12'): array
    {
        $period = $this->get(route('shipments.index', ['month' => $month]))->assertOk()->inertiaProps('period');

        return [$period['status'], $period['isClosed'], $period['canClose']];
    }

    private function item(int $quantity): StoItem
    {
        $sto = Sto::factory()->create(['destination_id' => Destination::where('name', 'ADSIA CEBU')->sole()->id]);

        return StoItem::factory()->for(StoDr::factory()->for($sto), 'dr')->for(Product::factory())->create(['quantity' => $quantity]);
    }

    private function trip(StoItem $item, int $quantity, string $month = '2026-12'): Shipment
    {
        $this->post(route('shipments.store'), $this->payload($item, $quantity, $month))->assertSessionHasNoErrors();

        return Shipment::query()->latest('id')->firstOrFail();
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(StoItem $item, int $quantity, string $month = '2026-12'): array
    {
        return ['month' => $month, 'loads' => [['item_id' => $item->id, 'quantity' => $quantity]]];
    }
}
