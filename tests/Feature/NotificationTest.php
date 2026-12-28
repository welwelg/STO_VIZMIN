<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Shipment;
use App\Models\User;
use Database\Seeders\BranchSeeder;
use Database\Seeders\MasterDataSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NotificationTest extends TestCase
{
    use RefreshDatabase;

    private User $reader;

    private User $editor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-24 09:00:00');
        $this->seed([BranchSeeder::class, MasterDataSeeder::class, RolesAndPermissionsSeeder::class]);
        $this->reader = User::factory()->create()->assignRole('Monitoring');
        $this->editor = User::factory()->create(['name' => 'Ana'])->assignRole('Monitoring');
    }

    public function test_only_users_who_may_see_containers_have_notifications()
    {
        $this->getJson(route('notifications.index'))->assertUnauthorized();

        $this->actingAs(User::factory()->create());
        $this->getJson(route('notifications.index'))->assertForbidden();
        $this->patchJson(route('notifications.update'), ['latest_id' => 1])->assertForbidden();
    }

    public function test_the_latest_save_of_each_container_by_someone_else_is_listed_newest_first()
    {
        $first = $this->trip(['cv_ref' => 'CVAA 1']);
        $second = $this->trip();
        $this->change($first, ['plate_number' => 'OLD 1']);
        $this->travel(5)->minutes();
        $this->change($second, ['plate_number' => 'ABC 123']);
        $this->travel(5)->minutes();
        $this->change($first, ['dispatch_schedule' => '2026-12-26', 'plate_number' => 'NEW 1']);
        $this->travel(2)->minutes();

        $this->actingAs($this->reader)->getJson(route('notifications.index'))->assertOk()->assertExactJson([
            'unread' => 2,
            'latestId' => $first->events()->max('id'),
            'items' => [
                [
                    'shipmentId' => $first->id, 'title' => 'CVAA 1', 'user' => 'Ana', 'time' => '2 minutes ago', 'isNew' => true,
                    'changes' => ['Dispatch schedule: Dec 26, 2026', 'Plate # changed from OLD 1 to NEW 1'],
                ],
                [
                    'shipmentId' => $second->id, 'title' => "Trip {$second->id}, no CV yet", 'user' => 'Ana', 'time' => '7 minutes ago', 'isNew' => true,
                    'changes' => ['Plate #: ABC 123'],
                ],
            ],
        ]);

        // Nobody is told about their own changes.
        $this->actingAs($this->editor)->getJson(route('notifications.index'))->assertExactJson(['unread' => 0, 'latestId' => 0, 'items' => []]);
    }

    public function test_what_was_seen_is_no_longer_new_until_the_next_change()
    {
        $trip = $this->trip();
        $this->change($trip, ['plate_number' => 'ABC 123']);
        $seen = $trip->events()->max('id');
        $this->change($trip, ['plate_number' => 'ABC 456']);
        $later = $trip->events()->max('id');
        $this->actingAs($this->reader);

        // The second change came in after the list was loaded.
        $this->patchJson(route('notifications.update'), ['latest_id' => $seen])->assertOk()->assertExactJson(['unread' => 1]);
        $this->patchJson(route('notifications.update'), ['latest_id' => $later])->assertExactJson(['unread' => 0]);

        // An older tab does not make it new again.
        $this->patchJson(route('notifications.update'), ['latest_id' => $seen])->assertExactJson(['unread' => 0]);
        $this->assertSame([0, false], [$this->getJson(route('notifications.index'))->json('unread'), $this->getJson(route('notifications.index'))->json('items.0.isNew')]);

        $this->change($trip, ['plate_number' => 'ABC 789']);
        $this->actingAs($this->reader->fresh())->getJson(route('notifications.index'))->assertJsonPath('unread', 1);
    }

    public function test_only_a_step_that_exists_can_be_seen()
    {
        $this->actingAs($this->reader);

        $this->patchJson(route('notifications.update'), ['latest_id' => 999])->assertUnprocessable()->assertJsonValidationErrors('latest_id');
        $this->patchJson(route('notifications.update'), [])->assertJsonValidationErrors('latest_id');
        $this->assertSame(0, $this->reader->fresh()->seen_event_id);
    }

    public function test_a_branch_is_told_only_about_its_own_containers()
    {
        $own = $this->trip();
        $this->change($own, ['plate_number' => 'ABC 123']);
        $this->change($this->trip(), ['plate_number' => 'DEF 456']);
        $branchUser = User::factory()->create(['branch_id' => $own->branch_id])->assignRole('Branch');
        $branchUser->forceFill(['seen_event_id' => 0])->save();

        $page = $this->actingAs($branchUser)->getJson(route('notifications.index'))->assertOk();

        $this->assertSame([1, [$own->id]], [$page->json('unread'), array_column($page->json('items'), 'shipmentId')]);
    }

    public function test_a_new_account_starts_with_nothing_new()
    {
        $this->change($this->trip(), ['plate_number' => 'ABC 123']);

        $this->actingAs(User::factory()->create()->assignRole('Viewer'))->getJson(route('notifications.index'))
            ->assertJsonPath('unread', 0)
            ->assertJsonPath('items.0.isNew', false);
    }

    public function test_the_list_stops_at_fifteen_containers_but_all_are_counted()
    {
        for ($number = 0; $number < 16; $number++) {
            $this->change($this->trip(), ['plate_number' => "ABC {$number}"]);
        }

        $page = $this->actingAs($this->reader)->getJson(route('notifications.index'));

        $this->assertSame([16, 15], [$page->json('unread'), count($page->json('items'))]);
    }

    /**
     * A trip of its own branch.
     *
     * @param  array<string, string>  $details
     */
    private function trip(array $details = []): Shipment
    {
        return Shipment::factory()->for(Branch::factory())->create($details);
    }

    /**
     * @param  array<string, string>  $details
     */
    private function change(Shipment $trip, array $details): void
    {
        $this->actingAs($this->editor)
            ->patch(route('shipments.update', $trip), ['version' => $trip->fresh()->version, ...$details])
            ->assertSessionHasNoErrors();
    }
}
