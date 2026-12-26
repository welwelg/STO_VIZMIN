<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Branch;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use LogicException;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Tests\TestCase;

class HistoryTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

        $this->admin = User::factory()
            ->for(Branch::factory()->state(['name' => 'Cebu']))
            ->create(['name' => 'Ana Admin'])
            ->assignRole('admin');
    }

    public function test_changing_a_users_role_records_who_when_and_the_old_and_new_roles()
    {
        $this->travelTo('2026-12-24 09:30:00');
        $user = $this->existingUser()->assignRole(['Viewer', 'Planner']);

        $this->saveUser($user, ['roles' => ['Planner', 'Monitoring']]);

        $entry = $this->newEntries()->sole();
        $this->assertTrue($entry->causer->is($this->admin));
        $this->assertSame('Ana Admin', $entry->causer_name);
        $this->assertSame('Cebu', $entry->causer_branch);
        $this->assertTrue($entry->subject->is($user));
        $this->assertSame('Maria Santos (maria@example.com)', $entry->subject_label);
        $this->assertSame('2026-12-24 09:30:00', $entry->created_at->toDateTimeString());
        $this->assertSame([
            ['field' => 'Roles', 'old' => 'Planner, Viewer', 'new' => 'Monitoring, Planner'],
        ], $entry->fieldChanges());
    }

    public function test_the_command_that_deletes_old_history_is_stopped()
    {
        $this->travelTo('2024-01-01', fn () => $this->saveUser($this->existingUser(), ['name' => 'Maria Reyes']));
        $entries = Activity::count();

        $this->assertThrows(
            fn () => $this->artisan('activitylog:clean', ['--force' => true])->run(),
            RuntimeException::class,
            'The change history is kept forever, so nothing was deleted.',
        );

        $this->assertSame($entries, Activity::count());
    }

    public function test_only_the_fields_that_changed_are_recorded()
    {
        $user = $this->existingUser();

        $this->saveUser($user, ['name' => 'Maria Reyes', 'branch_id' => $this->admin->branch_id, 'is_active' => false]);

        $entry = $this->newEntries()->sole();
        $this->assertSame('updated', $entry->event);
        $this->assertSame([
            ['field' => 'Name', 'old' => 'Maria Santos', 'new' => 'Maria Reyes'],
            ['field' => 'Branch', 'old' => null, 'new' => 'Cebu'],
            ['field' => 'Active', 'old' => 'Yes', 'new' => 'No'],
        ], $entry->fieldChanges());
    }

    public function test_saving_without_a_change_records_nothing()
    {
        $user = $this->existingUser()->assignRole('Viewer');

        $this->saveUser($user, ['roles' => ['Viewer']]);

        $this->assertCount(0, $this->newEntries());
    }

    public function test_a_password_change_is_recorded_without_the_password()
    {
        $user = $this->existingUser();

        $this->saveUser($user, ['password' => 'very-secret-1', 'password_confirmation' => 'very-secret-1']);

        $entry = $this->newEntries()->sole();
        $this->assertSame([['field' => 'Password', 'new' => 'Changed']], $entry->fieldChanges());
        $this->assertStringNotContainsString($user->fresh()->password, $entry->toJson());
        $this->assertStringNotContainsString('very-secret-1', $entry->toJson());
    }

    public function test_users_changing_their_own_password_is_recorded()
    {
        $this->newEntries();

        $this->actingAs($this->admin)
            ->put(route('user-password.update'), [
                'current_password' => 'password',
                'password' => 'very-secret-1',
                'password_confirmation' => 'very-secret-1',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('Password', $this->newEntries()->sole()->fieldChanges()[0]['field']);
    }

    public function test_two_factor_secrets_and_tokens_are_never_recorded()
    {
        $user = $this->existingUser();

        $user->forceFill([
            'two_factor_secret' => 'the-secret',
            'two_factor_recovery_codes' => 'the-codes',
            'remember_token' => 'the-token',
        ])->save();
        $this->assertCount(0, $this->newEntries());

        $user->forceFill(['two_factor_confirmed_at' => '2026-12-24 08:00:00'])->save();

        $this->assertSame([
            ['field' => 'Two-factor login', 'old' => null, 'new' => 'Dec 24, 2026 8:00 AM'],
        ], $this->newEntries()->sole()->fieldChanges());
        $this->assertStringNotContainsString('the-', Activity::all()->toJson());
    }

    public function test_logging_in_with_an_old_password_hash_is_not_a_password_change()
    {
        $user = User::factory()->create();
        $oldHash = $user->password;
        Hash::setRounds(5);
        $this->existingUser();

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);

        $this->assertAuthenticatedAs($user);
        $this->assertNotSame($oldHash, $user->fresh()->password);
        $this->assertCount(0, $this->newEntries());
    }

    public function test_creating_and_deleting_a_user_is_recorded_and_stays_readable()
    {
        $this->newEntries();
        $this->actingAs($this->admin)
            ->post(route('admin.users.store'), $this->payload(['roles' => ['Viewer']]))
            ->assertSessionHasNoErrors();
        [$created, $rolesGiven] = $this->newEntries()->all();

        $this->delete(route('admin.users.destroy', User::where('email', 'maria@example.com')->sole()))->assertSessionHasNoErrors();
        [$rolesRemoved, $deleted] = $this->newEntries()->all();

        $this->assertSame('created', $created->event);
        $this->assertSame(['Name', 'Email', 'Active'], array_column($created->fieldChanges(), 'field'));
        $this->assertSame([['field' => 'Roles', 'old' => null, 'new' => 'Viewer']], $rolesGiven->fieldChanges());
        $this->assertSame([['field' => 'Roles', 'old' => 'Viewer', 'new' => null]], $rolesRemoved->fieldChanges());
        $this->assertSame('deleted', $deleted->event);
        $this->assertSame('Maria Santos (maria@example.com)', $deleted->subject_label);
        $this->assertSame(['field' => 'Name', 'old' => 'Maria Santos', 'new' => null], $deleted->fieldChanges()[0]);
    }

    public function test_role_and_permission_changes_are_recorded()
    {
        $role = Role::findByName('Viewer');
        $this->newEntries();

        $this->actingAs($this->admin)
            ->put(route('admin.roles.update', $role), [
                'name' => 'Checker',
                'permissions' => ['shipments.view', 'activity.view'],
            ])
            ->assertSessionHasNoErrors();
        [$renamed, $permissions] = $this->newEntries()->all();

        $this->assertSame([['field' => 'Name', 'old' => 'Viewer', 'new' => 'Checker']], $renamed->fieldChanges());
        $this->assertTrue($permissions->subject->is($role));
        $this->assertSame([[
            'field' => 'Permissions',
            'old' => 'See all branches, See remarks, Export reports, View reports, View shipments',
            'new' => 'View change history, View shipments',
        ]], $permissions->fieldChanges());

        $this->delete(route('admin.roles.destroy', $role))->assertSessionHasNoErrors();

        $this->assertSame(['updated', 'deleted'], $this->newEntries()->pluck('event')->all());
    }

    public function test_an_entry_keeps_the_name_and_branch_of_the_time()
    {
        $this->saveUser($this->existingUser(), ['name' => 'Maria Reyes']);
        $entry = $this->newEntries()->sole();

        $this->admin->update(['name' => 'Ana Cruz', 'branch_id' => Branch::factory()->create()->id]);
        $this->admin->delete();

        $entry = Activity::findOrFail($entry->id);
        $this->assertSame('Ana Admin', $entry->causer_name);
        $this->assertSame('Cebu', $entry->causer_branch);
        $this->assertSame($this->admin->id, $entry->causer_id);
    }

    public function test_history_is_undone_together_with_a_change_that_fails()
    {
        $user = $this->existingUser();

        try {
            DB::transaction(function () use ($user): void {
                $user->update(['name' => 'Maria Reyes']);
                $this->assertCount(1, $this->newEntries());

                throw new RuntimeException('Something else failed.');
            });
        } catch (RuntimeException) {
        }

        $this->assertSame('Maria Santos', $user->fresh()->name);
        $this->assertSame(0, Activity::where('subject_label', 'like', 'Maria Reyes%')->count());
    }

    public function test_a_change_is_undone_when_its_history_cannot_be_saved()
    {
        $user = $this->existingUser();
        Activity::creating(fn () => throw new RuntimeException('The history is broken.'));

        try {
            $user->update(['name' => 'Maria Reyes']);
            $this->fail('The change was saved without history.');
        } catch (RuntimeException) {
        } finally {
            Activity::flushEventListeners();
        }

        $this->assertSame('Maria Santos', $user->fresh()->name);
    }

    #[TestWith(['update'])]
    #[TestWith(['delete'])]
    public function test_an_entry_cannot_be_edited_or_deleted(string $method)
    {
        $entry = Activity::query()->firstOrFail();

        $this->expectException(LogicException::class);

        $method === 'update' ? $entry->update(['causer_name' => 'Someone else']) : $entry->delete();
    }

    private int $lastSeenId = 0;

    /**
     * The entries added since the last time this was called.
     *
     * @return Collection<int, Activity>
     */
    private function newEntries()
    {
        $entries = Activity::query()->where('id', '>', $this->lastSeenId)->orderBy('id')->get();
        $this->lastSeenId = (int) Activity::query()->max('id');

        return $entries;
    }

    /**
     * A user whose creation does not count as a new entry.
     */
    private function existingUser(): User
    {
        $user = User::factory()->create(['name' => 'Maria Santos', 'email' => 'maria@example.com']);
        $this->newEntries();

        return $user;
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function saveUser(User $user, array $overrides): void
    {
        $this->actingAs($this->admin)
            ->put(route('admin.users.update', $user), [...$this->payload(['password' => '', 'password_confirmation' => '']), ...$overrides])
            ->assertSessionHasNoErrors();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return [
            'name' => 'Maria Santos',
            'email' => 'maria@example.com',
            'password' => 'very-secret-1',
            'password_confirmation' => 'very-secret-1',
            'is_active' => true,
            ...$overrides,
        ];
    }
}
