<?php

namespace Tests\Feature\Admin;

use App\Models\Activity;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class HistoryPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        Activity::query()->toBase()->delete();
    }

    public function test_guests_are_redirected_to_the_login_page()
    {
        $this->get(route('admin.history.index'))->assertRedirect(route('login'));
    }

    public function test_only_users_with_the_permission_see_the_history()
    {
        $role = Role::create(['name' => 'Manager'])->givePermissionTo(['users.manage', 'roles.manage']);
        $user = User::factory()->create()->assignRole($role);

        $this->actingAs($user)->get(route('admin.history.index'))->assertForbidden();

        $role->givePermissionTo('activity.view');

        $this->actingAs($user->fresh())->get(route('admin.history.index'))->assertOk();
    }

    public function test_entries_are_listed_newest_first_with_their_changes()
    {
        $admin = $this->admin();
        $this->actingAs($admin);
        $admin->update(['name' => 'Ana Cruz']);

        $this->get(route('admin.history.index'))->assertInertia(fn (Assert $page) => $page
            ->component('admin/history/index')
            ->has('entries.data', 2)
            ->has('entries.data.0', fn (Assert $entry) => $entry
                ->where('user', 'Ana Cruz')
                ->where('branch', null)
                ->where('event', 'updated')
                ->where('type', 'User')
                ->where('record', "Ana Cruz ({$admin->email})")
                ->where('isOldData', false)
                ->where('changes', [['field' => 'Name', 'old' => 'Ana Admin', 'new' => 'Ana Cruz']])
                ->hasAll(['id', 'date']))
            ->where('entries.data.1.event', 'created')
            ->where('entries.data.1.user', null)
            ->where('users', [['value' => (string) $admin->id, 'label' => 'Ana Cruz']])
            ->where('types', [['value' => 'user', 'label' => 'User']]));
    }

    public function test_entries_can_be_filtered_by_user_and_type()
    {
        $admin = $this->admin();
        $other = $this->admin('Ben Admin');
        $this->actingAs($admin);
        Role::create(['name' => 'By Ana']);
        $this->actingAs($other);
        Role::create(['name' => 'By Ben']);
        $other->update(['name' => 'Ben Cruz']);

        $this->assertSame(['Ben Cruz ('.$other->email.')', 'By Ben'], $this->records(['user' => $other->id]));
        $this->assertSame(['By Ben', 'By Ana'], $this->records(['type' => 'role']));
        $this->assertSame(['By Ben'], $this->records(['type' => 'role', 'user' => $other->id]));
        $this->assertSame([], $this->records(['type' => 'no-such-type']));
    }

    public function test_the_date_filter_includes_the_whole_first_and_last_day()
    {
        $this->actingAs($this->admin());

        foreach (['2026-12-09 23:59:59', '2026-12-10 00:00:00', '2026-12-11 23:59:59', '2026-12-12 00:00:00'] as $time) {
            $this->travelTo($time);
            Role::create(['name' => $time]);
        }

        $this->assertSame(
            ['2026-12-11 23:59:59', '2026-12-10 00:00:00'],
            $this->records(['type' => 'role', 'from' => '2026-12-10', 'to' => '2026-12-11']),
        );
    }

    /**
     * @param  array<string, string>  $filters
     */
    #[TestWith([['from' => '2026-12-11', 'to' => '2026-12-10'], 'to'])]
    #[TestWith([['from' => 'yesterday'], 'from'])]
    public function test_invalid_dates_are_rejected(array $filters, string $field)
    {
        $this->actingAs($this->admin())
            ->get(route('admin.history.index', $filters))
            ->assertSessionHasErrors($field);
    }

    public function test_the_history_can_only_be_read()
    {
        $methods = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => str_contains($route->uri(), 'history'))
            ->flatMap(fn ($route) => $route->methods())
            ->unique()
            ->values()
            ->all();

        $this->assertSame(['GET', 'HEAD'], $methods);
    }

    public function test_the_automatic_cleanup_is_not_scheduled()
    {
        $commands = collect(app(Schedule::class)->events())->pluck('command')->implode(' ');

        $this->assertStringNotContainsString('activitylog:clean', $commands);
    }

    private function admin(string $name = 'Ana Admin'): User
    {
        return User::factory()->create(['name' => $name])->assignRole(User::ADMIN_ROLE);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return list<string>
     */
    private function records(array $filters): array
    {
        return collect($this->get(route('admin.history.index', $filters))->assertOk()->inertiaProps('entries.data'))
            ->pluck('record')
            ->all();
    }
}
