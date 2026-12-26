<?php

namespace Tests\Feature\Admin;

use App\Enums\MasterDataList;
use App\Models\Activity;
use App\Models\Branch;
use App\Models\Destination;
use App\Models\PierStatus;
use App\Models\Product;
use App\Models\Role;
use App\Models\SourcePlant;
use App\Models\Sto;
use App\Models\Trucker;
use App\Models\User;
use App\Models\WarehouseStatus;
use Database\Seeders\BranchSeeder;
use Database\Seeders\MasterDataSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class MasterDataTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RolesAndPermissionsSeeder::class, BranchSeeder::class, MasterDataSeeder::class]);

        $this->admin = User::factory()->create()->assignRole(User::ADMIN_ROLE);
    }

    public function test_guests_are_redirected_to_the_login_page()
    {
        $this->get(route('admin.master-data.index'))->assertRedirect(route('login'));
    }

    public function test_users_without_the_permission_cannot_manage_master_data()
    {
        $everythingElse = Role::findByName(User::ADMIN_ROLE)->permissions->where('name', '!=', 'master_data.manage');
        $role = Role::create(['name' => 'Almost admin'])->syncPermissions($everythingElse);
        $trucker = Trucker::factory()->create(['name' => 'Old name']);
        $status = WarehouseStatus::where('code', 'ONSITE')->sole();
        $this->actingAs(User::factory()->create()->assignRole($role));

        $this->get(route('admin.master-data.index', 'truckers'))->assertForbidden();
        $this->post(route('admin.master-data.store', 'truckers'), $this->payload(['name' => 'New']))->assertForbidden();
        $this->put(route('admin.master-data.update', ['truckers', $trucker]), $this->payload(['name' => 'New']))->assertForbidden();
        $this->put(route('admin.master-data.move', ['warehouse-statuses', $status]), ['direction' => 'up'])->assertForbidden();
        $this->delete(route('admin.master-data.destroy', ['truckers', $trucker]))->assertForbidden();

        $this->assertSame(['Old name'], Trucker::pluck('name')->all());
        $this->assertSame(2, $status->fresh()->sort_order);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    #[DataProvider('everyList')]
    public function test_every_list_can_be_added_to_and_the_change_is_in_the_history(string $list, array $values)
    {
        $model = MasterDataList::from($list)->model();

        $this->actingAs($this->admin)
            ->post(route('admin.master-data.store', $list), $this->payload($values))
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $record = $model::query()->latest('id')->firstOrFail();
        $entry = Activity::query()->latest('id')->firstOrFail();
        $this->assertDatabaseHas($record->getTable(), ['id' => $record->id, 'is_active' => true, ...$values]);
        $this->assertTrue($entry->subject->is($record));
        $this->assertSame('created', $entry->event);
        $this->assertSame($this->admin->id, $entry->causer_id);

        $this->get(route('admin.master-data.index', $list))
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/master-data/index')
                ->where('list.key', $list)
                ->where('records.data', fn ($records) => $records->contains('id', $record->id)));
    }

    /**
     * @return array<string, array{string, array<string, mixed>}>
     */
    public static function everyList(): array
    {
        return [
            'source plants' => ['source-plants', ['name' => 'Brand new', 'code' => 'XX01', 'plant_group' => 'toller']],
            'destinations' => ['destinations', ['name' => 'Brand new', 'branch_id' => 2]],
            'branches' => ['branches', ['name' => 'Brand new']],
            'products' => ['products', ['item_code' => '000123', 'description' => 'Brand new']],
            'shipping lines' => ['shipping-lines', ['name' => 'Brand new']],
            'truckers' => ['truckers', ['name' => 'Brand new']],
            'shipment modes' => ['shipment-modes', ['name' => 'Brand new']],
            'warehouse statuses' => ['warehouse-statuses', ['name' => 'Brand new', 'code' => null, 'sort_order' => 4]],
            'pier statuses' => ['pier-statuses', ['name' => 'Brand new', 'code' => null, 'sort_order' => 6]],
            'overall statuses' => ['overall-statuses', ['name' => 'Brand new', 'code' => null, 'sort_order' => 11]],
        ];
    }

    public function test_the_page_opens_on_source_plants_and_unknown_lists_do_not_exist()
    {
        $this->actingAs($this->admin);

        $this->get(route('admin.master-data.index'))->assertInertia(fn (Assert $page) => $page
            ->where('list.key', 'source-plants')
            ->has('lists', 10)
            ->has('records.data', 6)
            ->where('records.data.1.values', ['name' => 'Innopack', 'code' => '', 'plant_group' => 'toller'])
            ->where('records.data.2.values', ['name' => 'Kalawaan', 'code' => 'DM01', 'plant_group' => 'kalawaan_marilao']));
        $this->get('/admin/master-data/users')->assertNotFound();
        $this->put(route('admin.master-data.update', ['truckers', 999]), $this->payload(['name' => 'New']))->assertNotFound();
    }

    public function test_renaming_and_deactivating_a_record_is_in_the_history()
    {
        $trucker = Trucker::factory()->create(['name' => 'Fast Haul']);

        $this->actingAs($this->admin)
            ->put(route('admin.master-data.update', ['truckers', $trucker]), ['name' => 'Faster Haul', 'is_active' => false])
            ->assertSessionHasNoErrors();

        $this->assertSame([
            ['field' => 'Name', 'old' => 'Fast Haul', 'new' => 'Faster Haul'],
            ['field' => 'Active', 'old' => 'Yes', 'new' => 'No'],
        ], Activity::query()->latest('id')->firstOrFail()->fieldChanges());
    }

    public function test_the_history_shows_choices_by_their_label()
    {
        $this->actingAs($this->admin);
        $destination = Destination::where('name', 'MDC CDO')->sole();
        $plant = SourcePlant::where('name', 'IPIC')->sole();

        $this->put(route('admin.master-data.update', ['destinations', $destination]), $this->payload(['name' => 'MDC CDO', 'branch_id' => Branch::where('name', 'Iloilo')->sole()->id]));
        $this->put(route('admin.master-data.update', ['source-plants', $plant]), $this->payload(['name' => 'IPIC', 'plant_group' => 'kalawaan_marilao']));

        [$plantEntry, $destinationEntry] = Activity::query()->latest('id')->limit(2)->get()->all();
        $this->assertSame([['field' => 'Branch', 'old' => 'Cagayan', 'new' => 'Iloilo']], $destinationEntry->fieldChanges());
        $this->assertSame([['field' => 'Dashboard group', 'old' => 'Toller', 'new' => 'Kalawaan and Marilao']], $plantEntry->fieldChanges());
    }

    #[TestWith(['source-plants', ['name' => 'KALAWAAN', 'plant_group' => 'toller'], 'name', 'This name is already used by another source plant.'])]
    #[TestWith(['source-plants', ['name' => 'New', 'code' => 'dm01', 'plant_group' => 'toller'], 'code', 'This plant code is already used by another source plant.'])]
    #[TestWith(['source-plants', ['name' => 'New', 'plant_group' => 'other'], 'plant_group', 'The selected dashboard group is invalid.'])]
    #[TestWith(['source-plants', ['name' => 'New'], 'plant_group', 'The dashboard group field is required.'])]
    #[TestWith(['destinations', ['name' => ' pfc   cebu ', 'branch_id' => 1], 'name', 'This name is already used by another destination.'])]
    #[TestWith(['destinations', ['name' => 'New'], 'branch_id', 'The branch field is required.'])]
    #[TestWith(['destinations', ['name' => 'New', 'branch_id' => 999], 'branch_id', 'The selected branch is invalid.'])]
    #[TestWith(['products', ['description' => 'New'], 'item_code', 'The item code field is required.'])]
    #[TestWith(['truckers', ['name' => ''], 'name', 'The name field is required.'])]
    public function test_invalid_values_are_rejected(string $list, array $values, string $field, string $message)
    {
        $count = MasterDataList::from($list)->model()::query()->count();

        $this->actingAs($this->admin)
            ->post(route('admin.master-data.store', $list), $this->payload($values))
            ->assertSessionHasErrors([$field => $message]);

        $this->assertSame($count, MasterDataList::from($list)->model()::query()->count());
    }

    public function test_item_codes_are_unique_but_descriptions_may_repeat()
    {
        Product::factory()->create(['item_code' => 'A-1', 'description' => 'Corned beef']);
        $this->actingAs($this->admin);

        $this->post(route('admin.master-data.store', 'products'), $this->payload(['item_code' => 'a-1', 'description' => 'Corned beef']))
            ->assertSessionHasErrors('item_code');
        $this->post(route('admin.master-data.store', 'products'), $this->payload(['item_code' => 'A-2', 'description' => 'Corned beef']))
            ->assertSessionHasNoErrors();

        $this->assertSame(['A-1', 'A-2'], Product::orderBy('id')->pluck('item_code')->all());
    }

    public function test_several_plants_can_have_no_code_and_a_record_can_keep_its_own_name()
    {
        $plant = SourcePlant::where('name', 'TFAC')->sole();

        $this->actingAs($this->admin)
            ->put(route('admin.master-data.update', ['source-plants', $plant]), $this->payload(['name' => 'TFAC', 'code' => '', 'plant_group' => 'toller']))
            ->assertSessionHasNoErrors();

        $this->assertNull($plant->fresh()->code);
    }

    public function test_products_are_searched_by_code_and_description_and_split_into_pages()
    {
        Product::factory()->count(30)->sequence(fn ($sequence) => ['item_code' => sprintf('P%03d', $sequence->index)])->create(['description' => 'Tuna']);
        Product::factory()->create(['item_code' => 'X1', 'description' => 'Corned beef']);
        $this->actingAs($this->admin);

        $search = fn (string $term) => collect($this->get(route('admin.master-data.index', ['products', 'search' => $term]))->inertiaProps('records.data'))->pluck('values.item_code')->all();

        $this->assertSame(['X1'], $search('corned'));
        $this->assertSame(['P007'], $search('p007'));
        $this->get(route('admin.master-data.index', ['products', 'page' => 2]))
            ->assertInertia(fn (Assert $page) => $page->has('records.data', 6)->where('records.total', 31));
        $this->get(route('admin.master-data.index', ['products', 'page' => 9]))
            ->assertRedirect(route('admin.master-data.index', ['products', 'page' => 2]));
    }

    public function test_a_record_in_use_cannot_be_deleted()
    {
        $cebu = Branch::where('name', 'Cebu')->sole();
        User::factory()->for($cebu)->create();
        $this->actingAs($this->admin);

        $this->delete(route('admin.master-data.destroy', ['branches', $cebu]))
            ->assertSessionHasErrors(['record' => 'This is still used by 1 user and 2 destinations. Deactivate it instead.']);

        $this->assertModelExists($cebu);
        $this->get(route('admin.master-data.index', 'branches'))
            ->assertInertia(fn (Assert $page) => $page->where('records.data.1.usage', '1 user and 2 destinations'));
    }

    public function test_a_destination_with_stos_stays_in_its_branch()
    {
        $destination = Destination::where('name', 'ADSIA CEBU')->sole();
        $iloilo = Branch::where('name', 'Iloilo')->sole();
        $values = ['code' => $destination->code, 'name' => 'ADSIA CEBU 2', 'is_active' => true];
        $update = route('admin.master-data.update', ['destinations', $destination]);
        $this->actingAs($this->admin);

        $this->put($update, [...$values, 'branch_id' => $iloilo->id])->assertSessionHasNoErrors();
        Sto::factory()->for($destination)->create();
        $this->put($update, [...$values, 'branch_id' => Branch::where('name', 'Cebu')->sole()->id])
            ->assertSessionHasErrors(['branch_id' => 'This destination already has STOs, so its branch cannot change. Add a new destination instead.']);
        $this->put($update, [...$values, 'name' => 'ADSIA ILOILO', 'branch_id' => $iloilo->id])->assertSessionHasNoErrors();

        $this->assertSame(['ADSIA ILOILO', $iloilo->id], array_values($destination->refresh()->only(['name', 'branch_id'])));
    }

    public function test_an_unused_record_can_be_deleted()
    {
        $trucker = Trucker::factory()->create();

        $this->actingAs($this->admin)
            ->delete(route('admin.master-data.destroy', ['truckers', $trucker]))
            ->assertSessionHasNoErrors();

        $this->assertModelMissing($trucker);
        $this->assertSame('deleted', Activity::query()->latest('id')->firstOrFail()->event);
    }

    public function test_an_inactive_branch_is_only_kept_by_records_that_have_it()
    {
        $cebu = Branch::where('name', 'Cebu')->sole();
        $cebu->update(['is_active' => false]);
        $destination = Destination::where('name', 'PFC CEBU')->sole();
        $user = User::factory()->for($cebu)->create();
        $this->actingAs($this->admin);

        $this->post(route('admin.master-data.store', 'destinations'), $this->payload(['name' => 'New', 'branch_id' => $cebu->id]))
            ->assertSessionHasErrors('branch_id');
        $this->put(route('admin.master-data.update', ['destinations', $destination]), $this->payload(['name' => 'PFC', 'branch_id' => $cebu->id]))
            ->assertSessionHasNoErrors();

        $userPayload = ['name' => 'Maria', 'email' => $user->email, 'branch_id' => $cebu->id, 'is_active' => true];
        $this->put(route('admin.users.update', $user), $userPayload)->assertSessionHasNoErrors();
        $this->put(route('admin.users.update', $this->admin), [...$userPayload, 'email' => $this->admin->email, 'roles' => ['admin']])
            ->assertSessionHasErrors('branch_id');
    }

    public function test_a_built_in_status_can_be_renamed_but_not_deleted_or_deactivated()
    {
        $status = PierStatus::where('code', 'IN_TRANSIT')->sole();
        $this->actingAs($this->admin);

        $this->delete(route('admin.master-data.destroy', ['pier-statuses', $status]))->assertSessionHasErrors('record');
        $this->put(route('admin.master-data.update', ['pier-statuses', $status]), ['name' => 'SAILING', 'is_active' => false])
            ->assertSessionHasErrors(['is_active' => 'A built-in status cannot be deactivated.']);
        $this->put(route('admin.master-data.update', ['pier-statuses', $status]), $this->payload(['name' => 'SAILING', 'code' => 'CHANGED']))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('pier_statuses', ['id' => $status->id, 'code' => 'IN_TRANSIT', 'name' => 'SAILING', 'is_active' => true]);
    }

    public function test_statuses_can_be_moved_and_stop_at_the_ends()
    {
        $this->actingAs($this->admin);
        $move = fn (string $code, string $direction) => $this->put(
            route('admin.master-data.move', ['warehouse-statuses', WarehouseStatus::where('code', $code)->sole()]),
            ['direction' => $direction],
        )->assertSessionHasNoErrors();
        $order = fn () => WarehouseStatus::orderBy('sort_order')->pluck('code')->all();

        $move('DISPATCHED', 'up');
        $this->assertSame(['NEWLY_BOOKED', 'DISPATCHED', 'ONSITE'], $order());

        $move('ONSITE', 'down');
        $move('NEWLY_BOOKED', 'up');
        $this->assertSame(['NEWLY_BOOKED', 'DISPATCHED', 'ONSITE'], $order());

        $move('NEWLY_BOOKED', 'down');
        $this->assertSame(['DISPATCHED', 'NEWLY_BOOKED', 'ONSITE'], $order());
    }

    public function test_only_statuses_can_be_moved()
    {
        $trucker = Trucker::factory()->create();

        $this->actingAs($this->admin)
            ->put(route('admin.master-data.move', ['truckers', $trucker]), ['direction' => 'up'])
            ->assertNotFound();
    }

    public function test_seeding_again_keeps_what_the_admin_changed()
    {
        PierStatus::where('code', 'DELIVERED')->sole()->update(['name' => 'RECEIVED']);
        SourcePlant::where('name', 'IPIC')->sole()->delete();

        $this->seed(MasterDataSeeder::class);

        $this->assertSame(
            ['AT PORT OF ORIGIN', 'IN TRANSIT', 'AT DESTINATION PORT', 'DISCHARGED', 'RECEIVED'],
            PierStatus::orderBy('sort_order')->pluck('name')->all(),
        );
        $this->assertSame(5, SourcePlant::count());
        $this->assertSame(['Cebu', 'Cebu', 'Iloilo', 'Cagayan'], Destination::with('branch')->orderBy('id')->get()->pluck('branch.name')->all());
    }

    public function test_more_rows_do_not_need_more_queries()
    {
        $this->actingAs($this->admin);
        $countQueries = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get(route('admin.master-data.index', 'branches'))->assertOk();

            return count(DB::getQueryLog());
        };

        $countQueries();
        $before = $countQueries();
        Branch::factory()->count(10)->create();

        $this->assertSame($before, $countQueries());
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function payload(array $values): array
    {
        return ['is_active' => true, ...$values];
    }
}
