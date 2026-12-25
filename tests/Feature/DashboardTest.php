<?php

namespace Tests\Feature;

use App\Enums\PermissionName;
use App\Enums\PlantGroup;
use App\Models\Branch;
use App\Models\Destination;
use App\Models\SourcePlant;
use App\Models\Sto;
use App\Models\StoDr;
use App\Models\StoItem;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private SourcePlant $kalawaan;

    private SourcePlant $ipic;

    private Destination $cebu;

    private Destination $iloilo;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->travelTo('2026-12-24 09:00:00');

        $this->kalawaan = SourcePlant::factory()->create(['code' => 'DM01', 'name' => 'Kalawaan', 'plant_group' => PlantGroup::KalawaanMarilao]);
        $this->ipic = SourcePlant::factory()->create(['code' => null, 'name' => 'IPIC', 'plant_group' => PlantGroup::Toller]);
        $this->cebu = Destination::factory()->for(Branch::factory()->state(['name' => 'Cebu']))->create(['name' => 'ADSIA CEBU']);
        $this->iloilo = Destination::factory()->for(Branch::factory()->state(['name' => 'Iloilo']))->create(['name' => 'ILOILO']);
    }

    public function test_guests_are_redirected_to_the_login_page()
    {
        $this->get(route('dashboard'))->assertRedirect(route('login'));
    }

    public function test_a_user_who_may_not_view_reports_gets_the_page_without_the_report()
    {
        $this->sto($this->kalawaan, $this->cebu);

        $this->actingAs(User::factory()->create())
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->component('dashboard')->where('report', null));
    }

    public function test_the_numbers_open_only_for_a_user_who_may_view_containers()
    {
        $reportsOnly = User::factory()->create()->givePermissionTo(PermissionName::ViewReports, PermissionName::ViewAllBranches);

        $this->assertTrue($this->report('Viewer')['canOpenLists']);
        $this->actingAs($reportsOnly)
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('report.canOpenLists', false));
        $this->get(route('shipments.index', ['figure' => 'dispatched']))->assertForbidden();
    }

    public function test_the_report_lists_the_active_plants_and_destinations_and_no_trips_yet()
    {
        SourcePlant::factory()->create(['is_active' => false]);
        Destination::factory()->for($this->cebu->branch)->create(['is_active' => false]);

        $report = $this->report('Viewer');

        $this->assertSame([
            ['id' => $this->kalawaan->id, 'code' => 'DM01', 'name' => 'Kalawaan', 'group' => 'kalawaan_marilao'],
            ['id' => $this->ipic->id, 'code' => null, 'name' => 'IPIC', 'group' => 'toller'],
        ], $report['plants']);
        $this->assertSame([
            ['id' => $this->cebu->id, 'name' => 'ADSIA CEBU', 'branch' => 'Cebu'],
            ['id' => $this->iloilo->id, 'name' => 'ILOILO', 'branch' => 'Iloilo'],
        ], $report['destinations']);
        $this->assertSame([], $report['trips']);
    }

    public function test_an_sto_with_many_drs_and_lines_counts_once()
    {
        $this->sto($this->kalawaan, $this->cebu, drs: ['DR-1' => [600, 400], 'DR-2' => [50]]);
        $this->sto($this->ipic, $this->iloilo, drs: ['' => [7]]);

        $this->assertSame(['count' => 2, 'quantity' => 1057], $this->report('Viewer')['stos']);
    }

    public function test_the_report_opens_on_this_month_and_can_show_another()
    {
        $this->sto($this->kalawaan, $this->cebu, '2026-11-30', ['A' => [1]]);
        $this->sto($this->kalawaan, $this->cebu, '2026-12-01', ['B' => [10]]);
        $this->sto($this->kalawaan, $this->cebu, '2026-12-31', ['C' => [100]]);
        $this->sto($this->kalawaan, $this->cebu, '2027-01-01', ['D' => [1000]]);
        $this->sto($this->kalawaan, $this->cebu, null, ['E' => [10000]]);

        $report = $this->report('Viewer');
        $this->assertSame('2026-12', $report['month']);
        $this->assertSame(['count' => 2, 'quantity' => 110], $report['stos']);
        $this->assertSame([
            ['value' => '2027-01', 'label' => 'January 2027'],
            ['value' => '2026-12', 'label' => 'December 2026'],
            ['value' => '2026-11', 'label' => 'November 2026'],
        ], $report['months']);

        $this->assertSame(['count' => 1, 'quantity' => 1], $this->report('Viewer', '2026-11')['stos']);
        $this->assertSame(['count' => 0, 'quantity' => 0], $this->report('Viewer', '2025-01')['stos']);
    }

    #[TestWith(['december'])]
    #[TestWith(['none'])]
    public function test_an_invalid_month_is_rejected(string $month)
    {
        $this->actingAs(User::factory()->create()->assignRole('Viewer'))
            ->get(route('dashboard', ['month' => $month]))
            ->assertSessionHasErrors('month');
    }

    public function test_a_branch_user_only_sees_their_own_branch()
    {
        $this->sto($this->kalawaan, $this->cebu);
        $this->sto($this->kalawaan, $this->iloilo, '2026-10-01');
        $this->sto($this->ipic, $this->iloilo);

        $report = $this->report('Branch', branchId: $this->cebu->branch_id);

        $this->assertSame(['ADSIA CEBU'], array_column($report['destinations'], 'name'));
        $this->assertSame(1, $report['stos']['count']);
        $this->assertCount(1, $report['months']);
    }

    public function test_the_sto_list_can_be_filtered_by_month_plant_destination_and_dr()
    {
        $toFollow = $this->sto($this->kalawaan, $this->cebu, drs: ['' => [1]]);
        $numbered = $this->sto($this->kalawaan, $this->cebu, drs: ['DR-1' => [1]]);
        $undated = $this->sto($this->kalawaan, $this->cebu, null);
        $this->sto($this->kalawaan, $this->cebu, '2026-11-01');
        $this->sto($this->ipic, $this->cebu);
        $this->sto($this->kalawaan, $this->iloilo);
        $this->actingAs(User::factory()->create()->assignRole('Viewer'));

        $listed = fn (array $filters) => collect($this->get(route('stos.index', [
            'month' => '2026-12', 'plant' => $this->kalawaan->id, 'destination' => $this->cebu->id, ...$filters,
        ]))->assertOk()->inertiaProps('stos.data'))->pluck('id')->all();

        $this->assertSame([$numbered->id, $toFollow->id], $listed([]));
        $this->assertSame([$toFollow->id], $listed(['dr' => 'to_follow']));
        $this->assertSame([$undated->id], $listed(['month' => 'none']));
    }

    /**
     * @param  array<string, list<int>>|null  $drs  Quantities by DR #. A blank DR # is to follow.
     */
    private function sto(SourcePlant $plant, Destination $destination, ?string $date = '2026-12-15', ?array $drs = null): Sto
    {
        $sto = Sto::factory()->create(['source_plant_id' => $plant->id, 'destination_id' => $destination->id, 'sto_date' => $date]);

        foreach ($drs ?? [fake()->unique()->numerify('DR-####') => [1]] as $number => $quantities) {
            $dr = StoDr::factory()->for($sto)->create(['dr_number' => $number ?: null]);

            foreach ($quantities as $index => $quantity) {
                StoItem::factory()->for($dr, 'dr')->create(['line_number' => $index + 1, 'quantity' => $quantity]);
            }
        }

        return $sto;
    }

    /**
     * @return array<string, mixed>
     */
    private function report(string $role, ?string $month = null, ?int $branchId = null): array
    {
        return $this->actingAs(User::factory()->create(['branch_id' => $branchId])->assignRole($role))
            ->get(route('dashboard', array_filter(['month' => $month])))
            ->assertOk()
            ->inertiaProps('report');
    }
}
