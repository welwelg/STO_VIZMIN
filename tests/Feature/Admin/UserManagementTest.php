<?php

namespace Tests\Feature\Admin;

use App\Models\Branch;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\TestWith;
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
        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('auth.permissions', []));
    }

    public function test_admin_sees_users_with_only_the_needed_fields()
    {
        User::factory()->unverified()->create(['name' => 'Zed', 'email' => 'zed@example.com']);

        $this->actingAs($this->admin)
            ->get(route('admin.users.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/users/index')
                ->where('canAssignRoles', true)
                ->where('auth.permissions', fn ($permissions) => $permissions->contains('users.manage'))
                ->missing('auth.user.roles')
                ->where('roles', ['Branch', 'Monitoring', 'Planner', 'Viewer', 'admin'])
                ->has('users.data', 2)
                ->where('users.data.0.roles', ['admin'])
                ->has('users.data.1', fn (Assert $user) => $user
                    ->where('name', 'Zed')
                    ->where('email', 'zed@example.com')
                    ->where('verified', false)
                    ->where('roles', [])
                    ->where('branch', null)
                    ->where('active', true)
                    ->where('can', ['update' => true, 'delete' => true])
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

    public function test_a_user_with_an_unverified_email_can_continue_after_an_admin_saves_it()
    {
        $user = User::factory()->unverified()->create();
        $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('verification.notice'));

        $this->actingAs($this->admin)->put(route('admin.users.update', $user), $this->payload())->assertSessionHasNoErrors();

        $this->actingAs($user->fresh())->get(route('dashboard'))->assertOk();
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

    public function test_a_user_with_two_roles_gets_the_permissions_of_both()
    {
        $branch = Branch::factory()->create();

        $this->actingAs($this->admin)
            ->post(route('admin.users.store'), $this->payload([
                'roles' => ['Planner', 'Branch'],
                'branch_id' => $branch->id,
            ]))
            ->assertSessionHasNoErrors();

        $user = User::where('email', 'new@example.com')->sole();

        $this->assertTrue($user->branch->is($branch));
        $this->assertTrue($user->can('stos.manage'));
        $this->assertTrue($user->can('arrivals.update'));
        $this->assertFalse($user->can('dispatch.manage'));
    }

    public function test_a_role_that_updates_arrivals_needs_a_branch()
    {
        $user = $this->userWithRole('Branch', ['branch_id' => Branch::factory()->create()->id]);
        $this->actingAs($this->admin);

        $this->post(route('admin.users.store'), $this->payload(['roles' => ['Branch']]))
            ->assertSessionHasErrors(['branch_id' => 'Choose a branch. The Branch role enters arrival dates for one branch.']);
        $this->put(route('admin.users.update', $user), $this->payload(['roles' => ['Branch'], 'branch_id' => '']))
            ->assertSessionHasErrors('branch_id');

        $this->assertDatabaseMissing('users', ['email' => 'new@example.com']);
        $this->assertNotNull($user->fresh()->branch_id);
    }

    public function test_an_unknown_branch_is_rejected()
    {
        $this->actingAs($this->admin)
            ->post(route('admin.users.store'), $this->payload(['branch_id' => 999]))
            ->assertSessionHasErrors('branch_id');
    }

    public function test_admin_can_deactivate_and_reactivate_a_user()
    {
        $user = User::factory()->create();
        $this->actingAs($this->admin);

        $this->put(route('admin.users.update', $user), $this->payload(['is_active' => false]))->assertSessionHasNoErrors();
        $this->assertFalse($user->fresh()->is_active);

        $this->put(route('admin.users.update', $user), $this->payload(['is_active' => true]))->assertSessionHasNoErrors();
        $this->assertTrue($user->fresh()->is_active);
    }

    public function test_admin_cannot_deactivate_themselves()
    {
        $this->userWithRole('admin');

        $this->actingAs($this->admin)
            ->put(route('admin.users.update', $this->admin), $this->payload(['roles' => ['admin'], 'is_active' => false]))
            ->assertSessionHasErrors(['is_active' => 'You cannot deactivate your own account.']);

        $this->assertTrue($this->admin->fresh()->is_active);
    }

    public function test_a_user_manager_who_cannot_manage_roles_cannot_assign_them()
    {
        $manager = $this->userWithPermissions('users.manage');
        $target = $this->userWithRole('Planner');
        $this->actingAs($manager);

        $this->post(route('admin.users.store'), $this->payload(['roles' => ['admin']]))
            ->assertSessionHasErrors(['roles' => 'You are not allowed to assign roles.']);
        $this->put(route('admin.users.update', $manager), $this->payload(['roles' => ['admin']]))
            ->assertSessionHasErrors('roles');

        $this->assertDatabaseMissing('users', ['email' => 'new@example.com']);
        $this->assertFalse($manager->fresh()->isAdmin());

        $this->put(route('admin.users.update', $target), $this->payload())->assertSessionHasNoErrors();

        $this->assertSame('New User', $target->fresh()->name);
        $this->assertSame(['Planner'], $target->fresh()->getRoleNames()->all());
    }

    #[TestWith(['admin'])]
    #[TestWith(['Role manager'])]
    public function test_a_user_manager_who_cannot_manage_roles_cannot_touch_accounts_that_can(string $role)
    {
        Role::create(['name' => 'Role manager'])->givePermissionTo('roles.manage');
        $target = $this->userWithRole($role);
        $this->actingAs($this->userWithPermissions('users.manage'));

        $this->put(route('admin.users.update', $target), $this->payload())->assertForbidden();
        $this->put(route('admin.users.update', $target), $this->payload(['is_active' => false]))->assertForbidden();
        $this->delete(route('admin.users.destroy', $target))->assertForbidden();

        $this->assertModelExists($target);
        $this->assertTrue($target->fresh()->is_active);
        $this->assertTrue(Hash::check('password', $target->fresh()->password));
        $this->get(route('admin.users.index', ['search' => $target->email]))->assertInertia(fn (Assert $page) => $page
            ->where('canAssignRoles', false)
            ->where('roles', [])
            ->where('users.data.0.can', ['update' => false, 'delete' => false]));
    }

    public function test_the_last_active_admin_cannot_be_deleted_deactivated_or_demoted()
    {
        $this->userWithRole('admin', ['is_active' => false]);
        $this->actingAs($this->userWithPermissions('users.manage', 'roles.manage'));
        $update = route('admin.users.update', $this->admin);

        $this->delete(route('admin.users.destroy', $this->admin))->assertSessionHasErrors('user');
        $this->put($update, $this->payload(['roles' => ['admin'], 'is_active' => false]))->assertSessionHasErrors('is_active');
        $this->put($update, $this->payload(['roles' => ['Planner']]))->assertSessionHasErrors('roles');

        $admin = $this->admin->fresh();
        $this->assertTrue($admin->is_active);
        $this->assertTrue($admin->isAdmin());
        $this->assertSame('Admin', $admin->name);
    }

    public function test_an_admin_can_be_removed_while_another_active_admin_remains()
    {
        $other = $this->userWithRole('admin');

        $this->actingAs($this->admin)
            ->delete(route('admin.users.destroy', $other))
            ->assertSessionHasNoErrors();

        $this->assertModelMissing($other);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function userWithRole(string $role, array $attributes = []): User
    {
        return User::factory()->create($attributes)->assignRole($role);
    }

    private function userWithPermissions(string ...$permissions): User
    {
        return $this->userWithRole(Role::create(['name' => 'Custom role'])->givePermissionTo($permissions)->name);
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
            'is_active' => true,
            ...$overrides,
        ];
    }
}
