<?php

namespace Tests\Feature;

use App\Enums\PermissionName;
use App\Models\Branch;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\BranchSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class RolesAndPermissionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['auth.admin' => [
            'name' => 'Admin',
            'email' => 'admin@example.com',
            'password' => 'secret-password',
        ]]);

        $this->seed([RolesAndPermissionsSeeder::class, AdminUserSeeder::class]);
    }

    public function test_seeded_admin_can_log_in_and_reach_the_dashboard()
    {
        $this->post(route('login.store'), [
            'email' => 'admin@example.com',
            'password' => 'secret-password',
        ])->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticated();
        $this->get(route('dashboard'))->assertOk();
    }

    public function test_admin_has_the_seeded_permissions()
    {
        $admin = User::where('email', 'admin@example.com')->sole();

        $this->assertTrue($admin->isAdmin());
        $this->assertFalse(User::factory()->create()->can('users.manage'));

        foreach (PermissionName::cases() as $permission) {
            $this->assertTrue($admin->can($permission), $permission->value);
        }
    }

    /**
     * @param  list<string>  $permissions
     */
    #[DataProvider('startingRoles')]
    public function test_starting_roles_have_the_permissions_in_the_workflow(string $role, array $permissions)
    {
        $this->assertEqualsCanonicalizing($permissions, Role::findByName($role)->permissions->pluck('name')->all());
    }

    /**
     * @return array<string, array{string, list<string>}>
     */
    public static function startingRoles(): array
    {
        return [
            'planner' => ['Planner', ['shipments.view', 'stos.manage', 'critical_rdd.edit', 'reports.view', 'reports.export', 'branches.view_all']],
            'monitoring' => ['Monitoring', ['shipments.view', 'stos.manage', 'critical_rdd.edit', 'shipments.manage', 'dispatch.manage', 'sap.import', 'reports.view', 'reports.export', 'branches.view_all', 'remarks.view']],
            'branch' => ['Branch', ['shipments.view', 'arrivals.update', 'arrivals.correct', 'reports.view', 'reports.export', 'remarks.view']],
            'viewer' => ['Viewer', ['shipments.view', 'reports.view', 'reports.export', 'branches.view_all', 'remarks.view']],
        ];
    }

    public function test_reseeding_keeps_the_admins_changes_to_roles_and_branches()
    {
        $this->seed(BranchSeeder::class);
        Role::findByName('Planner')->update(['name' => 'Planning']);
        Role::findByName('Monitoring')->syncPermissions(['shipments.view']);
        Role::findByName('Viewer')->delete();
        Branch::where('name', 'Cagayan')->sole()->update(['name' => 'Cagayan de Oro']);

        $this->seed([BranchSeeder::class, RolesAndPermissionsSeeder::class]);

        $this->assertEqualsCanonicalizing(['admin', 'Planning', 'Monitoring', 'Branch'], Role::pluck('name')->all());
        $this->assertSame(['shipments.view'], Role::findByName('Monitoring')->permissions->pluck('name')->all());
        $this->assertEqualsCanonicalizing(['Cebu', 'Iloilo', 'Cagayan de Oro'], Branch::pluck('name')->all());
    }

    public function test_everyone_but_the_planner_keeps_seeing_the_remarks_of_a_system_in_use()
    {
        Permission::findByName('remarks.view')->delete();
        Role::create(['name' => 'Coordinator'])->givePermissionTo('shipments.view');
        Role::create(['name' => 'Encoder'])->givePermissionTo('stos.manage');

        (require database_path('migrations/2026_12_26_200208_add_a_permission_for_remarks.php'))->up();

        $this->assertEqualsCanonicalizing(
            ['admin', 'Monitoring', 'Branch', 'Viewer', 'Coordinator'],
            Permission::findByName('remarks.view')->roles->pluck('name')->all(),
        );
    }

    public function test_a_new_database_can_be_seeded_and_seeded_again()
    {
        Role::query()->delete();
        Permission::query()->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->seed();
        $this->seed();

        $this->assertEqualsCanonicalizing(['admin', 'Planner', 'Monitoring', 'Branch', 'Viewer'], Role::pluck('name')->all());
        $this->assertTrue(User::where('email', 'admin@example.com')->sole()->can('users.manage'));
        $this->assertSame(1, User::count());
        $this->assertSame(3, Branch::count());
    }

    public function test_the_first_admin_needs_a_strong_password_on_a_real_server()
    {
        User::query()->delete();
        config(['auth.admin.password' => 'weak-password']);
        $this->app->detectEnvironment(fn (): string => 'production');

        $this->assertThrows(fn () => app(AdminUserSeeder::class)->run(), ValidationException::class);

        $this->assertSame(0, User::count());
    }

    public function test_reseeding_restores_the_admin_role_and_removes_unknown_permissions()
    {
        Role::findByName('admin')->revokePermissionTo('sap.import');
        Permission::create(['name' => 'manage users']);

        $this->seed(RolesAndPermissionsSeeder::class);

        $this->assertTrue(Role::findByName('admin')->hasPermissionTo('sap.import'));
        $this->assertEqualsCanonicalizing(array_column(PermissionName::cases(), 'value'), Permission::pluck('name')->all());
    }

    public function test_role_middleware_only_lets_admins_through()
    {
        Route::middleware(['web', 'auth', 'role:admin'])->get('/_admin-only', fn () => 'ok');

        $this->get('/_admin-only')->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get('/_admin-only')->assertForbidden();
        $this->actingAs(User::where('email', 'admin@example.com')->sole())->get('/_admin-only')->assertOk();
    }

    public function test_reseeding_keeps_a_changed_password()
    {
        $admin = User::where('email', 'admin@example.com')->sole();
        $admin->update(['password' => 'changed-password']);

        $this->seed([RolesAndPermissionsSeeder::class, AdminUserSeeder::class]);

        $this->assertSame(1, User::count());
        $this->assertTrue(password_verify('changed-password', $admin->refresh()->password));
    }
}
