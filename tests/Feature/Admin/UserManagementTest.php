<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

        $this->admin = User::factory()->create(['name' => 'Admin', 'email' => 'admin@example.com']);
        $this->admin->assignRole('admin');
    }

    public function test_guests_are_redirected_to_the_login_page()
    {
        $this->get(route('admin.users.index'))->assertRedirect(route('login'));
    }

    public function test_non_admins_cannot_manage_users()
    {
        $user = User::factory()->create();
        $target = User::factory()->create();
        $this->actingAs($user);

        $this->get(route('admin.users.index'))->assertForbidden();
        $this->post(route('admin.users.store'), $this->payload())->assertForbidden();
        $this->put(route('admin.users.update', $target), $this->payload())->assertForbidden();
        $this->put(route('admin.users.update', $user), $this->payload(['roles' => ['admin']]))->assertForbidden();
        $this->delete(route('admin.users.destroy', $target))->assertForbidden();

        $this->assertModelExists($target);
        $this->assertFalse($user->fresh()->hasRole('admin'));
        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('auth.isAdmin', false));
    }

    public function test_admin_sees_users_with_only_the_needed_fields()
    {
        User::factory()->unverified()->create(['name' => 'Zed', 'email' => 'zed@example.com']);

        $this->actingAs($this->admin)
            ->get(route('admin.users.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/users/index')
                ->where('auth.isAdmin', true)
                ->missing('auth.user.roles')
                ->where('roles', ['admin'])
                ->has('users.data', 2)
                ->where('users.data.0.roles', ['admin'])
                ->has('users.data.1', fn (Assert $user) => $user
                    ->where('name', 'Zed')
                    ->where('email', 'zed@example.com')
                    ->where('verified', false)
                    ->where('roles', [])
                    ->hasAll(['id', 'joined'])));
    }

    public function test_users_can_be_searched_by_name_or_email()
    {
        User::factory()->create(['name' => 'Maria Santos', 'email' => 'maria@example.com']);
        User::factory()->create(['name' => 'Someone Else', 'email' => 'santos@example.com']);

        $this->actingAs($this->admin)
            ->get(route('admin.users.index', ['search' => 'santos']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('users.data', 2)
                ->where('filters.search', 'santos'));
    }

    public function test_a_page_past_the_end_redirects_to_the_last_page()
    {
        User::factory()->count(10)->create();

        $this->actingAs($this->admin)
            ->get(route('admin.users.index', ['page' => 3]))
            ->assertRedirect(route('admin.users.index', ['page' => 2]));
    }

    public function test_admin_can_create_a_user()
    {
        $this->actingAs($this->admin)
            ->from(route('admin.users.index'))
            ->post(route('admin.users.store'), $this->payload(['roles' => ['admin']]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.users.index'));

        $user = User::where('email', 'new@example.com')->sole();

        $this->assertTrue(Hash::check('new-password', $user->password));
        $this->assertTrue($user->hasVerifiedEmail());
        $this->assertTrue($user->hasRole('admin'));
    }

    public function test_invalid_input_is_rejected()
    {
        $this->actingAs($this->admin)
            ->post(route('admin.users.store'), [
                'name' => '',
                'email' => $this->admin->email,
                'password' => 'new-password',
                'password_confirmation' => 'different',
                'roles' => ['no-such-role'],
            ])
            ->assertSessionHasErrors(['name', 'email', 'password', 'roles.0']);

        $this->assertSame(1, User::count());
    }

    public function test_updating_without_a_password_keeps_the_current_one()
    {
        $user = User::factory()->create();
        $user->assignRole('admin');

        $this->actingAs($this->admin)
            ->put(route('admin.users.update', $user), $this->payload([
                'password' => '',
                'password_confirmation' => '',
            ]))
            ->assertSessionHasNoErrors();

        $user = $user->fresh();
        $this->assertSame('New User', $user->name);
        $this->assertSame('new@example.com', $user->email);
        $this->assertTrue(Hash::check('password', $user->password));
        $this->assertFalse($user->hasRole('admin'));
    }

    public function test_admin_can_set_a_new_password_for_a_user()
    {
        $user = User::factory()->create();

        $this->actingAs($this->admin)
            ->put(route('admin.users.update', $user), $this->payload())
            ->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check('new-password', $user->fresh()->password));
    }

    public function test_admin_can_delete_another_user()
    {
        $user = User::factory()->create();

        $this->actingAs($this->admin)->delete(route('admin.users.destroy', $user))->assertRedirect();

        $this->assertModelMissing($user);
    }

    public function test_admin_cannot_lock_themselves_out()
    {
        $this->actingAs($this->admin);

        $this->put(route('admin.users.update', $this->admin), $this->payload())->assertSessionHasErrors('roles');
        $this->delete(route('admin.users.destroy', $this->admin))->assertForbidden();

        $this->assertTrue($this->admin->fresh()->hasRole('admin'));
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return [
            'name' => 'New User',
            'email' => 'new@example.com',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
            ...$overrides,
        ];
    }
}
