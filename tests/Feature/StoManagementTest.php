<?php

namespace Tests\Feature;

use App\Enums\DrStatus;
use App\Models\Activity;
use App\Models\Branch;
use App\Models\Destination;
use App\Models\OverallStatus;
use App\Models\Product;
use App\Models\Role;
use App\Models\Shipment;
use App\Models\ShipmentAllocation;
use App\Models\SourcePlant;
use App\Models\Sto;
use App\Models\StoDr;
use App\Models\StoItem;
use App\Models\User;
use Database\Seeders\MasterDataSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class StoManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $planner;

    private SourcePlant $plant;

    private Destination $cebu;

    private Destination $iloilo;

    private Product $tuna;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

        $this->planner = User::factory()->create()->assignRole('Planner');
        $this->plant = SourcePlant::factory()->create(['name' => 'Kalawaan']);
        $this->cebu = Destination::factory()->for(Branch::factory()->state(['name' => 'Cebu']))->create(['name' => 'ADSIA CEBU']);
        $this->iloilo = Destination::factory()->for(Branch::factory()->state(['name' => 'Iloilo']))->create(['name' => 'ILOILO DC']);
        $this->tuna = Product::factory()->create(['item_code' => '000123', 'description' => 'Tuna']);
    }

    public function test_guests_are_redirected_to_the_login_page()
    {
        $this->get(route('stos.index'))->assertRedirect(route('login'));
    }

    public function test_an_sto_can_have_a_to_follow_dr_and_the_same_item_twice()
    {
        $this->actingAs($this->planner)
            ->post(route('stos.store'), $this->payload([
                'sto_date' => '2026-12-24',
                'weeks_cover' => '2.5',
                'str_ref' => 'STR-1',
                'drs' => [$this->dr(null, [100, 250])],
            ]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('stos.show', Sto::sole()));

        $sto = Sto::sole();
        $dr = $sto->drs->sole();
        $this->assertSame(['0045', 'Kalawaan', 'ADSIA CEBU', '2.5', 'STR-1'], [$sto->sto_number, $sto->sourcePlant->name, $sto->destination->name, $sto->weeks_cover, $sto->str_ref]);
        $this->assertSame('2026-12-24', $sto->sto_date->toDateString());
        $this->assertSame(DrStatus::ToFollow, $dr->status());
        $this->assertSame([[1, $this->tuna->id, 100], [2, $this->tuna->id, 250]], $this->lines($dr));
    }

    public function test_entering_the_number_makes_a_to_follow_dr_available()
    {
        $sto = $this->existingSto(drNumber: null);
        $dr = $sto->drs->sole();

        $this->save($sto, ['drs' => [$this->existingDr($dr, ['dr_number' => ' 0080 '])]]);

        $this->assertSame('0080', $dr->fresh()->dr_number);
        $this->assertSame(DrStatus::Available, $dr->fresh()->status());
        $entry = Activity::query()->latest('id')->firstOrFail();
        $this->assertSame([['field' => 'DR #', 'old' => null, 'new' => '0080']], $entry->fieldChanges());
        $this->assertSame('STO 0045, DR 0080', $entry->subject_label);
    }

    public function test_sto_and_dr_numbers_are_unique_but_many_drs_may_be_to_follow()
    {
        $this->existingSto(drNumber: 'DR-1');
        $this->actingAs($this->planner);

        $this->post(route('stos.store'), $this->payload())
            ->assertSessionHasErrors(['sto_number' => 'This STO # is already in the system.']);
        $this->post(route('stos.store'), $this->payload(['sto_number' => '46', 'drs' => [$this->dr('DR-2'), $this->dr('DR-1')]]))
            ->assertSessionHasErrors(['drs.1.dr_number' => 'This DR # is already on another STO.'])
            ->assertSessionDoesntHaveErrors('drs.0.dr_number');
        $this->post(route('stos.store'), $this->payload(['sto_number' => '46', 'drs' => [$this->dr('DR-2'), $this->dr('dr-2')]]))
            ->assertSessionHasErrors(['drs.0.dr_number' => 'This DR # is on this STO twice.']);
        $this->assertSame(1, Sto::count());

        $this->post(route('stos.store'), $this->payload(['sto_number' => '46', 'drs' => [$this->dr(null), $this->dr('')]]))
            ->assertSessionHasNoErrors();
        $this->assertSame(2, StoDr::whereNull('dr_number')->count());
    }

    #[TestWith([0, 'The quantity must be more than zero.'])]
    #[TestWith([-5, 'The quantity must be more than zero.'])]
    #[TestWith(['1.5', 'Use a whole number.'])]
    #[TestWith([null, 'The quantity field is required.'])]
    public function test_quantities_are_whole_numbers_above_zero(mixed $quantity, string $message)
    {
        $this->actingAs($this->planner)
            ->post(route('stos.store'), $this->payload(['drs' => [$this->dr(null, [5, $quantity])]]))
            ->assertSessionHasErrors(['drs.0.items.1.quantity' => $message]);

        $this->assertSame(0, Sto::count());
    }

    public function test_the_required_parts_of_an_sto()
    {
        $this->actingAs($this->planner)
            ->post(route('stos.store'), ['drs' => [], 'critical_rdd' => null])
            ->assertSessionHasErrors(['sto_number', 'source_plant_id', 'destination_id', 'drs']);

        $this->post(route('stos.store'), $this->payload(['drs' => [['dr_number' => null, 'items' => []]]]))
            ->assertSessionHasErrors(['drs.0.items' => 'Add at least one item to this DR.']);
        $this->post(route('stos.store'), $this->payload(['drs' => [['dr_number' => null, 'items' => [['product_id' => 999, 'quantity' => 1]]]]]))
            ->assertSessionHasErrors(['drs.0.items.0.product_id' => 'Choose a product from the list.']);
    }

    public function test_critical_rdd_is_saved_exactly_as_typed()
    {
        $words = "  ASAP – before 12/25!!\n  RDD:  wk 52 ";

        $this->actingAs($this->planner)
            ->post(route('stos.store'), $this->payload(['critical_rdd' => $words, 'notes' => ' General note ']))
            ->assertSessionHasNoErrors();

        $this->assertSame($words, Sto::sole()->critical_rdd);
        $this->assertSame('General note', Sto::sole()->notes);
    }

    public function test_critical_rdd_and_the_rest_each_need_their_own_permission()
    {
        $sto = $this->existingSto(['critical_rdd' => 'Old words', 'notes' => 'Old note']);
        $change = ['critical_rdd' => 'New words', 'notes' => 'New note'];

        $this->save($sto, $change, $this->userWith(['shipments.view', 'branches.view_all', 'stos.manage']));
        $this->assertSame(['Old words', 'New note'], [$sto->fresh()->critical_rdd, $sto->fresh()->notes]);

        $this->save($sto, [...$change, 'notes' => 'Other note', 'drs' => []], $this->userWith(['shipments.view', 'branches.view_all', 'critical_rdd.edit']));
        $this->assertSame(['New words', 'New note'], [$sto->fresh()->critical_rdd, $sto->fresh()->notes]);
        $this->assertCount(1, $sto->fresh()->drs);
    }

    public function test_viewers_can_open_an_sto_but_not_change_it()
    {
        $sto = $this->existingSto();
        $this->actingAs(User::factory()->create()->assignRole('Viewer'));

        $this->get(route('stos.index'))->assertInertia(fn (Assert $page) => $page->has('stos.data', 1)->where('canCreate', false));
        $this->get(route('stos.show', $sto))->assertInertia(fn (Assert $page) => $page->where('can', ['update' => false, 'delete' => false]));
        $this->get(route('stos.create'))->assertForbidden();
        $this->post(route('stos.store'), $this->payload(['sto_number' => '46']))->assertForbidden();
        $this->get(route('stos.edit', $sto))->assertForbidden();
        $this->put(route('stos.update', $sto), $this->payload(['version' => 1]))->assertForbidden();
        $this->delete(route('stos.destroy', $sto))->assertForbidden();
        $this->get(route('stos.products'))->assertForbidden();

        $this->assertSame(1, Sto::count());
    }

    public function test_users_who_may_not_view_shipments_see_no_stos()
    {
        $sto = $this->existingSto();
        $this->actingAs($this->userWith(['stos.manage', 'branches.view_all']));

        $this->get(route('stos.index'))->assertForbidden();
        $this->get(route('stos.show', $sto))->assertNotFound();
    }

    public function test_a_branch_user_only_reaches_stos_going_to_their_branch()
    {
        $own = $this->existingSto(['sto_number' => 'SAME-1']);
        $other = $this->existingSto(['sto_number' => 'SAME-2', 'destination_id' => $this->iloilo->id], 'DR-2');
        $user = $this->userWith(['shipments.view', 'stos.manage', 'critical_rdd.edit'], $this->cebu->branch_id);
        $this->actingAs($user);

        $this->assertSame(['SAME-1'], $this->listed());
        $this->assertSame(['SAME-1'], $this->listed('SAME'));
        $this->assertSame([], $this->listed('DR-2'));
        $this->get(route('stos.show', $own))->assertOk();

        $this->get(route('stos.show', $other))->assertNotFound();
        $this->get(route('stos.edit', $other))->assertNotFound();
        $this->put(route('stos.update', $other), $this->payload(['version' => 1]))->assertNotFound();
        $this->delete(route('stos.destroy', $other))->assertNotFound();
        $this->assertModelExists($other);
    }

    public function test_a_branch_user_can_only_choose_destinations_of_their_branch()
    {
        $user = $this->userWith(['shipments.view', 'stos.manage'], $this->cebu->branch_id);
        $this->actingAs($user);

        $this->get(route('stos.create'))->assertInertia(fn (Assert $page) => $page
            ->has('destinations', 1)
            ->where('destinations.0.label', 'ADSIA CEBU'));
        $this->post(route('stos.store'), $this->payload(['destination_id' => $this->iloilo->id]))
            ->assertSessionHasErrors(['destination_id' => 'Choose a destination of your own branch.']);
        $this->post(route('stos.store'), $this->payload())->assertSessionHasNoErrors();
    }

    public function test_a_user_without_a_branch_or_view_all_sees_no_stos()
    {
        $this->existingSto();
        $this->actingAs($this->userWith(['shipments.view']));

        $this->assertSame([], $this->listed());
    }

    public function test_stos_can_be_searched_by_sto_dr_and_item_code()
    {
        $this->existingSto(['sto_number' => 'STO-A'], 'DR-7');
        $second = $this->existingSto(['sto_number' => 'STO-B'], null);
        $second->drs->sole()->items()->create(['line_number' => 2, 'product_id' => Product::factory()->create(['item_code' => 'XYZ9'])->id, 'quantity' => 1]);
        $this->actingAs($this->planner);

        $this->assertSame(['STO-B', 'STO-A'], $this->listed());
        $this->assertSame(['STO-A'], $this->listed('sto-a'));
        $this->assertSame(['STO-A'], $this->listed('DR-7'));
        $this->assertSame(['STO-B'], $this->listed('xyz'));
        $this->assertSame([], $this->listed('nothing'));
    }

    public function test_an_sto_is_new_until_it_is_in_a_container()
    {
        $this->seed(MasterDataSeeder::class);
        $sto = $this->existingSto(quantities: [100, 50]);
        $this->actingAs($this->planner);
        $statuses = fn (): array => [
            $this->get(route('stos.index'))->assertOk()->inertiaProps('stos.data.0.statuses'),
            $this->get(route('stos.show', $sto))->assertOk()->inertiaProps('sto.statuses'),
        ];

        $this->assertSame([['NEW'], ['NEW']], $statuses());

        foreach (['IN_TRANSIT', 'BOOKED', 'BOOKED'] as $code) {
            ShipmentAllocation::factory()
                ->for($sto->drs->first()->items->first(), 'item')
                ->for(Shipment::factory()->create(['branch_id' => $this->cebu->branch_id, 'overall_status_id' => OverallStatus::where('code', $code)->sole()->id]))
                ->create(['quantity' => 10]);
        }

        $names = OverallStatus::whereIn('code', ['BOOKED', 'IN_TRANSIT'])->orderBy('sort_order')->pluck('name')->all();
        $this->assertSame([$names, $names], $statuses());
    }

    public function test_the_list_does_not_need_more_queries_for_more_rows()
    {
        $this->actingAs($this->planner);
        $countQueries = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get(route('stos.index'))->assertOk();

            return count(DB::getQueryLog());
        };
        $this->existingSto();
        $countQueries();
        $before = $countQueries();

        foreach (range(1, 5) as $number) {
            $this->existingSto(['sto_number' => "N{$number}"], "D{$number}");
        }

        $this->assertSame($before, $countQueries());
    }

    public function test_changing_lines_keeps_the_numbers_of_the_others()
    {
        $sto = $this->existingSto(quantities: [10, 20, 30]);
        $dr = $sto->drs->sole();
        [$first, , $third] = $dr->items->all();

        $this->save($sto, ['drs' => [['id' => $dr->id, 'dr_number' => $dr->dr_number, 'items' => [
            ['id' => $first->id, 'product_id' => $this->tuna->id, 'quantity' => 10],
            ['id' => $third->id, 'product_id' => $this->tuna->id, 'quantity' => 35],
            ['product_id' => $this->tuna->id, 'quantity' => 40],
        ]]]]);

        $this->assertSame([[1, $this->tuna->id, 10], [3, $this->tuna->id, 35], [4, $this->tuna->id, 40]], $this->lines($dr->fresh()));
        $this->assertSame(['deleted', 'updated', 'created'], Activity::query()->where('subject_type', StoItem::class)->latest('id')->limit(3)->pluck('event')->reverse()->values()->all());
        $this->assertDatabaseHas('activity_log', ['subject_label' => 'STO 0045, DR DR-1, line 2', 'event' => 'deleted']);
    }

    public function test_the_product_of_a_delivered_item_only_changes_with_the_permission_for_it()
    {
        $this->seed(MasterDataSeeder::class);
        $sto = $this->existingSto(quantities: [10, 20]);
        $dr = $sto->drs->sole();
        [$delivered, $open] = $dr->items->all();
        ShipmentAllocation::factory()->for(Shipment::factory()->create(['delivered_date' => '2026-12-05']))->for($delivered, 'item')->create(['quantity' => 10]);
        ShipmentAllocation::factory()->for(Shipment::factory()->create())->for($open, 'item')->create(['quantity' => 20]);
        $salmon = Product::factory()->create();
        $withProducts = fn (Product $first, Product $second): array => ['drs' => [$this->existingDr($dr, ['items' => [
            ['id' => $delivered->id, 'product_id' => $first->id, 'quantity' => 10],
            ['id' => $open->id, 'product_id' => $second->id, 'quantity' => 20],
        ]])]];

        $this->actingAs($this->planner)
            ->put(route('stos.update', $sto), $this->payload(['version' => $sto->version, ...$withProducts($salmon, $salmon)]))
            ->assertSessionHasErrors(['drs.0.items.0.product_id' => 'This item is already delivered, so its product cannot change. Ask an admin.'])
            ->assertSessionDoesntHaveErrors('drs.0.items.1.product_id');
        $this->get(route('stos.edit', $sto))->assertInertia(fn (Assert $page) => $page->where('sto.lockedItems', [$delivered->id]));

        $this->save($sto, $withProducts($this->tuna, $salmon));
        $this->assertSame([$this->tuna->id, $salmon->id], $dr->items()->pluck('product_id')->all());

        $this->save($sto, $withProducts($salmon, $salmon), User::factory()->create()->assignRole('admin'));
        $this->assertSame($salmon->id, $delivered->fresh()->product_id);
    }

    public function test_two_drs_of_one_sto_can_trade_numbers()
    {
        $sto = $this->existingSto(drNumber: 'DR-1');
        $first = $sto->drs->sole();
        $second = StoDr::factory()->for($sto)->create(['dr_number' => 'DR-2']);
        StoItem::factory()->for($second, 'dr')->create(['product_id' => $this->tuna->id]);

        $this->save($sto, ['drs' => [
            $this->existingDr($first, ['dr_number' => 'DR-2']),
            $this->existingDr($second->load('items'), ['dr_number' => 'DR-1']),
        ]]);

        $this->assertSame(['DR-2', 'DR-1'], [$first->fresh()->dr_number, $second->fresh()->dr_number]);
    }

    public function test_an_item_moves_to_a_new_dr_with_what_is_loaded_from_it()
    {
        $this->seed(MasterDataSeeder::class);
        $sto = $this->existingSto(drNumber: null, quantities: [780, 10]);
        $dr = $sto->drs->sole();
        [$stays, $moves] = $dr->items->all();
        $moves->update(['weeks_cover' => '2.5']);
        $load = ShipmentAllocation::factory()->for(Shipment::factory()->create())->for($moves, 'item')->create(['quantity' => 10]);

        $this->save($sto, ['drs' => [
            ['id' => $dr->id, 'dr_number' => 'DR-1', 'items' => [$stays->only(['id', 'product_id', 'quantity'])]],
            ['dr_number' => 'DR-2', 'items' => [$moves->only(['id', 'product_id', 'quantity'])]],
        ]]);

        $new = $sto->drs()->where('dr_number', 'DR-2')->sole();
        $this->assertSame([$stays->id], $dr->items()->pluck('id')->all());
        $this->assertSame([[$moves->id, 1, '2.50']], $new->items->map(fn (StoItem $item): array => [$item->id, $item->line_number, $item->weeks_cover])->all());
        $this->assertSame([$moves->id, 10], [$load->fresh()->sto_item_id, $load->fresh()->quantity]);
        $entry = Activity::query()->where('subject_type', StoItem::class)->latest('id')->firstOrFail();
        $this->assertSame([['field' => 'DR #', 'old' => 'DR-1', 'new' => 'DR-2']], $entry->fieldChanges());
        $this->assertSame('STO 0045, DR DR-2, line 1', $entry->subject_label);
    }

    public function test_the_items_of_a_removed_dr_can_move_to_another_one()
    {
        $sto = $this->existingSto(drNumber: 'DR-1', quantities: [10]);
        $first = $sto->drs->sole();
        $second = StoDr::factory()->for($sto)->create(['dr_number' => 'DR-2']);
        $item = StoItem::factory()->for($second, 'dr')->create(['line_number' => 1, 'product_id' => $this->tuna->id, 'quantity' => 20]);

        $this->save($sto, ['drs' => [$this->existingDr($first, ['items' => [
            ...$first->items->map->only(['id', 'product_id', 'quantity'])->all(),
            $item->only(['id', 'product_id', 'quantity']),
        ]])]]);

        $this->assertSame([[1, $this->tuna->id, 10], [2, $this->tuna->id, 20]], $this->lines($first->fresh()));
        $this->assertModelMissing($second);
        $this->assertSame([['field' => 'DR #', 'old' => 'DR-2', 'new' => 'DR-1']], Activity::query()->where('subject_type', StoItem::class)->latest('id')->firstOrFail()->fieldChanges());
    }

    public function test_an_item_cannot_be_in_two_drs()
    {
        $sto = $this->existingSto();
        $dr = $sto->drs->sole();

        $this->actingAs($this->planner)
            ->put(route('stos.update', $sto), $this->payload(['version' => $sto->version, 'drs' => [
                $this->existingDr($dr),
                ['dr_number' => 'DR-2', 'items' => $dr->items->map->only(['id', 'product_id', 'quantity'])->all()],
            ]]))
            ->assertSessionHasErrors('drs.1.items.0.id');

        $this->assertDatabaseMissing('sto_drs', ['dr_number' => 'DR-2']);
    }

    public function test_an_item_of_another_sto_cannot_be_moved_here()
    {
        $sto = $this->existingSto();
        $other = $this->existingSto(['sto_number' => '46'], 'DR-2')->drs->sole();

        $this->actingAs($this->planner)
            ->put(route('stos.update', $sto), $this->payload(['version' => $sto->version, 'drs' => [
                $this->existingDr($sto->drs->sole(), ['items' => $other->items->map->only(['id', 'product_id', 'quantity'])->all()]),
            ]]))
            ->assertNotFound();

        $this->assertSame(1, $other->items()->count());
        $this->assertSame(1, $sto->items()->count());
    }

    public function test_saving_without_a_change_keeps_everything_and_adds_no_history()
    {
        $sto = $this->existingSto(['sto_date' => '2026-12-24']);
        $entries = Activity::count();

        $this->save($sto, ['sto_date' => '2026-12-24', 'drs' => [$this->existingDr($sto->drs->sole())]]);

        $this->assertSame($entries, Activity::count());
        $this->assertSame('DR-1', $sto->drs()->sole()->dr_number);
    }

    public function test_an_old_form_cannot_undo_a_newer_save()
    {
        $sto = $this->existingSto();
        $this->save($sto, ['notes' => 'First save']);

        $this->put(route('stos.update', $sto), $this->payload(['version' => 1, 'notes' => 'Old form', 'drs' => [$this->dr('DR-9')]]))
            ->assertSessionHasErrors('version');

        $this->assertSame('First save', $sto->fresh()->notes);
        $this->assertDatabaseMissing('sto_drs', ['dr_number' => 'DR-9']);
    }

    public function test_lines_of_another_sto_cannot_be_taken_over()
    {
        $sto = $this->existingSto();
        $other = $this->existingSto(['sto_number' => '46'], 'DR-2');

        $this->actingAs($this->planner)
            ->put(route('stos.update', $sto), $this->payload(['version' => 1, 'drs' => [['id' => $other->drs->sole()->id, 'dr_number' => 'DR-3', 'items' => [['product_id' => $this->tuna->id, 'quantity' => 1]]]]]))
            ->assertNotFound();

        $this->assertSame('DR-2', $other->drs()->sole()->dr_number);
        $this->assertSame('DR-1', $sto->drs()->sole()->dr_number);
    }

    public function test_sto_changes_are_in_the_history_with_readable_names()
    {
        $sto = $this->existingSto(['sto_date' => '2026-12-24']);

        $this->save($sto, ['destination_id' => $this->iloilo->id, 'sto_date' => '2026-12-26', 'critical_rdd' => 'ASAP', 'drs' => [$this->existingDr($sto->drs->sole())]]);

        $entry = Activity::query()->latest('id')->firstOrFail();
        $this->assertSame($this->planner->id, $entry->causer_id);
        $this->assertSame('STO', Activity::typeLabel($entry->subject_type));
        $this->assertSame([
            ['field' => 'Destination', 'old' => 'ADSIA CEBU', 'new' => 'ILOILO DC'],
            ['field' => 'STO date', 'old' => 'Dec 24, 2026', 'new' => 'Dec 26, 2026'],
            ['field' => 'CRITICAL-RDD', 'old' => null, 'new' => 'ASAP'],
        ], $entry->fieldChanges());
    }

    public function test_an_sto_can_be_deleted_with_its_lines_and_history_remains()
    {
        $sto = $this->existingSto();

        $this->actingAs($this->planner)->delete(route('stos.destroy', $sto))->assertRedirect(route('stos.index'));

        $this->assertSame([0, 0, 0], [Sto::count(), StoDr::count(), StoItem::count()]);
        $this->assertSame(3, Activity::query()->where('event', 'deleted')->count());
    }

    public function test_the_product_field_finds_active_products_by_code_or_description()
    {
        Product::factory()->create(['item_code' => '000999', 'description' => 'Tuna, old', 'is_active' => false]);
        Product::factory()->create(['item_code' => '000500', 'description' => 'Corned beef']);
        $this->actingAs($this->planner);

        $this->getJson(route('stos.products', ['search' => 'tuna']))
            ->assertExactJson(['products' => [['id' => $this->tuna->id, 'code' => '000123', 'description' => 'Tuna']]]);
        $this->getJson(route('stos.products', ['search' => '0005']))->assertJsonPath('products.*.description', ['Corned beef']);
    }

    public function test_a_deactivated_product_stays_on_its_sto_but_not_on_new_ones()
    {
        $sto = $this->existingSto();
        $this->tuna->update(['is_active' => false]);

        $this->save($sto, ['drs' => [$this->existingDr($sto->drs->sole())]]);
        $this->post(route('stos.store'), $this->payload(['sto_number' => '46']))->assertSessionHasErrors('drs.0.items.0.product_id');
    }

    public function test_master_data_used_by_an_sto_cannot_be_deleted()
    {
        $this->existingSto(quantities: [1, 2]);
        $this->actingAs(User::factory()->create()->assignRole('admin'));

        $this->delete(route('admin.master-data.destroy', ['products', $this->tuna]))
            ->assertSessionHasErrors(['record' => 'This is still used by 2 STO items. Deactivate it instead.']);
        $this->delete(route('admin.master-data.destroy', ['source-plants', $this->plant]))
            ->assertSessionHasErrors(['record' => 'This is still used by 1 STO. Deactivate it instead.']);
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<int>  $quantities
     */
    private function existingSto(array $attributes = [], ?string $drNumber = 'DR-1', array $quantities = [100]): Sto
    {
        $sto = Sto::factory()->create(['sto_number' => '0045', 'source_plant_id' => $this->plant->id, 'destination_id' => $this->cebu->id, ...$attributes]);
        $dr = StoDr::factory()->for($sto)->create(['dr_number' => $drNumber]);

        foreach ($quantities as $index => $quantity) {
            StoItem::factory()->for($dr, 'dr')->create(['line_number' => $index + 1, 'product_id' => $this->tuna->id, 'quantity' => $quantity]);
        }

        return $sto->fresh(['drs.items']);
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function save(Sto $sto, array $changes, ?User $user = null): void
    {
        $this->actingAs($user ?? $this->planner)
            ->put(route('stos.update', $sto), $this->payload([
                'sto_number' => $sto->sto_number,
                'version' => $sto->fresh()->version,
                'drs' => [$this->existingDr($sto->drs->first())],
                ...$changes,
            ]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('stos.show', $sto));
    }

    /**
     * @param  list<string>  $permissions
     */
    private function userWith(array $permissions, ?int $branchId = null): User
    {
        $role = Role::create(['name' => 'Role '.Role::count()])->givePermissionTo($permissions);

        return User::factory()->create(['branch_id' => $branchId])->assignRole($role);
    }

    /**
     * @return list<string>
     */
    private function listed(string $search = ''): array
    {
        return collect($this->get(route('stos.index', array_filter(['search' => $search])))->assertOk()->inertiaProps('stos.data'))
            ->pluck('number')
            ->all();
    }

    /**
     * @return list<array{int, int, int}>
     */
    private function lines(StoDr $dr): array
    {
        return $dr->items->map(fn (StoItem $item): array => [$item->line_number, $item->product_id, $item->quantity])->all();
    }

    /**
     * @param  list<mixed>  $quantities
     * @return array<string, mixed>
     */
    private function dr(?string $number, array $quantities = [100]): array
    {
        return [
            'dr_number' => $number,
            'items' => array_map(fn (mixed $quantity): array => ['product_id' => $this->tuna->id, 'quantity' => $quantity], $quantities),
        ];
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function existingDr(StoDr $dr, array $changes = []): array
    {
        return [
            ...$dr->only(['id', 'dr_number']),
            'items' => $dr->items->map->only(['id', 'product_id', 'quantity'])->all(),
            ...$changes,
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return [
            'sto_number' => '0045',
            'source_plant_id' => $this->plant->id,
            'destination_id' => $this->cebu->id,
            'critical_rdd' => null,
            'drs' => [$this->dr('DR-NEW')],
            ...$overrides,
        ];
    }
}
