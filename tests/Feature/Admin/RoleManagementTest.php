<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\TestWith;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RoleManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

        $this->admin = User::factory()->create()->assignRole('admin');
    }

    public function test_guests_are_redirected_to_the_login_page()
    {
        $this->get(route('admin.roles.index'))->assertRedirect(route('login'));
    }

    public function test_users_without_the_permission_cannot_manage_roles()
    {
        $user = User::factory()->create()->assignRole(
            Role::create(['name' => 'User manager'])->givePermissionTo('users.manage'),
        );
        $viewer = Role::findByName('Viewer');
        $this->actingAs($user);

        $this->get(route('admin.roles.index'))->assertForbidden();
        $this->post(route('admin.roles.store'), ['name' => 'New'])->assertForbidden();
        $this->put(route('admin.roles.update', $viewer), ['name' => 'Changed'])->assertForbidden();
        $this->delete(route('admin.roles.destroy', $viewer))->assertForbidden();

        $this->assertSame('Viewer', $viewer->fresh()->name);
        $this->assertDatabaseMissing('roles', ['name' => 'New']);
    }

    public function test_the_page_lists_roles_with_their_permissions_and_user_counts()
    {
        User::factory()->count(2)->create()->each->assignRole('Viewer');

        $this->actingAs($this->admin)
            ->get(route('admin.roles.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/roles/index')
                ->has('roles', 5)
                ->where('roles.0.name', 'admin')
                ->where('roles.0.isAdmin', true)
                ->has('roles.0.permissions', 15)
                ->where('roles.4.name', 'Viewer')
                ->where('roles.4.isAdmin', false)
                ->where('roles.4.usersCount', 2)
                ->has('roles.4.permissions', 4)
                ->has('permissionGroups', 5)
                ->where('permissionGroups.0.label', 'Shipments')
                ->where('permissionGroups.0.permissions.0', ['name' => 'shipments.view', 'label' => 'View shipments']));
    }

    public function test_admin_can_create_a_role()
    {
        $this->actingAs($this->admin)
            ->post(route('admin.roles.store'), [
                'name' => 'Senior planner',
                'permissions' => ['shipments.view', 'stos.manage'],
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertEqualsCanonicalizing(
            ['shipments.view', 'stos.manage'],
            Role::findByName('Senior planner')->permissions->pluck('name')->all(),
        );
    }

    public function test_changing_a_role_changes_what_its_users_can_do()
    {
        $user = User::factory()->create()->assignRole('Viewer');
        $this->assertTrue($user->can('reports.view'));

        $this->actingAs($this->admin)
            ->put(route('admin.roles.update', Role::findByName('Viewer')), [
                'name' => 'Checker',
                'permissions' => ['activity.view'],
            ])
            ->assertSessionHasNoErrors();

        $user = $user->fresh();
        $this->assertTrue($user->hasRole('Checker'));
        $this->assertTrue($user->can('activity.view'));
        $this->assertFalse($user->can('reports.view'));
    }

    public function test_a_role_can_be_saved_without_changing_its_name()
    {
        $this->actingAs($this->admin)
            ->put(route('admin.roles.update', Role::findByName('Viewer')), ['name' => 'Viewer'])
            ->assertSessionHasNoErrors();

        $this->assertCount(0, Role::findByName('Viewer')->permissions);
    }

    #[TestWith(['planner'])]
    #[TestWith(['Admin'])]
    public function test_a_name_that_differs_only_in_case_is_taken(string $name)
    {
        $this->actingAs($this->admin)
            ->post(route('admin.roles.store'), ['name' => $name])
            ->assertSessionHasErrors(['name' => 'There is already a role with this name.']);

        $this->assertSame(5, Role::count());
    }

    public function test_permissions_outside_the_fixed_list_are_rejected()
    {
        $this->actingAs($this->admin)
            ->post(route('admin.roles.store'), ['name' => '', 'permissions' => ['everything.manage']])
            ->assertSessionHasErrors(['name', 'permissions.0']);

        $this->assertDatabaseMissing('permissions', ['name' => 'everything.manage']);
    }

    public function test_the_admin_role_cannot_be_changed_or_deleted()
    {
        $role = Role::findByName('admin');
        $this->actingAs($this->admin);

        $this->put(route('admin.roles.update', $role), ['name' => 'admin', 'permissions' => ['shipments.view']])->assertForbidden();
        $this->put(route('admin.roles.update', $role), ['name' => 'Boss'])->assertForbidden();
        $this->delete(route('admin.roles.destroy', $role))->assertForbidden();

        $this->assertSame('admin', $role->fresh()->name);
        $this->assertCount(15, $role->fresh()->permissions);
    }

    public function test_a_role_that_still_has_users_cannot_be_deleted()
    {
        User::factory()->count(2)->create()->each->assignRole('Viewer');
        $role = Role::findByName('Viewer');

        $this->actingAs($this->admin)
            ->delete(route('admin.roles.destroy', $role))
            ->assertSessionHasErrors(['role' => '2 users still have this role. Remove it from them first.']);

        $this->assertModelExists($role);
    }

    public function test_a_role_without_users_can_be_deleted()
    {
        $role = Role::findByName('Viewer');

        $this->actingAs($this->admin)
            ->delete(route('admin.roles.destroy', $role))
            ->assertSessionHasNoErrors();

        $this->assertModelMissing($role);
    }

    public function test_a_role_cannot_gain_arrival_updates_while_its_users_have_no_branch()
    {
        User::factory()->create()->assignRole('Viewer');
        $role = Role::findByName('Viewer');

        $this->actingAs($this->admin)
            ->put(route('admin.roles.update', $role), ['name' => 'Viewer', 'permissions' => ['arrivals.update']])
            ->assertSessionHasErrors('permissions');

        $this->assertFalse($role->fresh()->hasPermissionTo('arrivals.update'));
    }
}
