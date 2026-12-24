<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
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

        $this->assertTrue($admin->hasRole('admin'));
        $this->assertTrue($admin->can('manage users'));
        $this->assertTrue($admin->can('manage roles'));
        $this->assertFalse(User::factory()->create()->can('manage users'));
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
