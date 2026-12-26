<?php

namespace Tests\Feature;

use App\Enums\SapDecision;
use App\Enums\SapImportStatus;
use App\Enums\SapMatchResult;
use App\Jobs\SaveSapMatches;
use App\Models\Activity;
use App\Models\MonitoringPeriod;
use App\Models\SapImport;
use App\Models\SapImportRow;
use App\Models\Shipment;
use App\Models\ShipmentEvent;
use App\Models\User;
use Database\Seeders\BranchSeeder;
use Database\Seeders\MasterDataSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Spatie\Permission\Models\Role;
use Tests\BuildsSapData;
use Tests\TestCase;

class SapConfirmTest extends TestCase
{
    use BuildsSapData, RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-15 09:00:00');
        Storage::fake('local');
        $this->seed([BranchSeeder::class, MasterDataSeeder::class, RolesAndPermissionsSeeder::class]);
        $this->user = User::factory()->create()->assignRole('Monitoring');
        $this->actingAs($this->user);
    }

    public function test_one_confirm_saves_every_clear_match_and_leaves_the_rest_open()
    {
        $matched = $this->trip([$this->dr('4700000001', '80000001')]);
        $toFollow = $this->dr('4700000002', null);
        $resolved = $this->trip([$toFollow]);
        $conflict = $this->trip([$this->dr('4700000003', '80000003')], ['cv_ref' => 'CVOLD']);
        $import = $this->upload([
            ['4700000001', '80000001', 'CVAA 1', 'SD-1'],
            ['4700000002', '0080000002', 'CVAA2', ''],
            ['4700000003', '80000003', 'CVNEW', 'SD-3'],
            ['4799999999', '80000009', 'CVAA9'],
        ]);

        $this->post(route('sap.confirm', $import))->assertRedirect(route('sap.show', $import));

        $this->assertSame(['CVAA 1', 'CVAA1', 'SD-1'], array_values($matched->refresh()->only(['cv_ref', 'cv_ref_clean', 'first_leg_sd_ref'])));
        // The DR # is always entered by hand.
        $this->assertSame(['CVAA2', null, null], [$resolved->refresh()->cv_ref, $resolved->first_leg_sd_ref, $toFollow->refresh()->dr_number]);
        $this->assertSame(['CVNEW', 'SD-3'], [$conflict->refresh()->cv_ref, $conflict->first_leg_sd_ref]);
        $this->assertSame([SapDecision::Saved, SapDecision::Saved, SapDecision::Saved, null], $import->rows()->pluck('decision')->all());
        $this->assertSame([$this->user->id, $this->user->name], [$import->rows[0]->decided_by, $import->rows[0]->decided_by_name]);
        $this->assertSame([SapImportStatus::Ready, 3, 3, 0], array_values($import->refresh()->only(['status', 'rows_to_save', 'rows_done', 'rows_changed'])));
        $this->assertSame(['From SAP: CV Ref. CVAA 1, SD Ref. (1st leg) SD-1. File: sap.xlsx'], $matched->events->pluck('description')->all());
        $this->assertSame(['From SAP: CV Ref. CVAA2. File: sap.xlsx'], $resolved->events->pluck('description')->all());
        $this->assertSame(['From SAP: CV Ref. changed from CVOLD to CVNEW, SD Ref. (1st leg) SD-3. File: sap.xlsx'], $conflict->events->pluck('description')->all());
    }

    public function test_the_history_names_the_user_when_the_queue_saves()
    {
        $trip = $this->trip([$this->dr('4700000001', null)]);
        $import = $this->upload([['4700000001', '80000001', 'CVAA1']]);
        $import->update(['status' => SapImportStatus::Saving]);
        auth()->logout();
        Activity::query()->delete();

        app()->call([new SaveSapMatches($import, $this->user), 'handle']);

        $this->assertSame('CVAA1', $trip->refresh()->cv_ref);
        $this->assertSame([$this->user->id], Activity::query()->distinct()->pluck('causer_id')->all());
        $this->assertSame(1, Activity::query()->count());
    }

    public function test_a_container_with_several_stos_gets_its_values_once()
    {
        $trip = $this->trip([$this->dr('4700000001', '80000001'), $this->dr('4700000002', '80000002')]);
        $import = $this->upload([['4700000001', '80000001', 'CVAA1', 'SD-1'], ['4700000002', '80000002', 'CVAA1', 'SD-1']]);

        $this->post(route('sap.confirm', $import));

        $this->assertSame(['CVAA1', 'SD-1', 2], [$trip->refresh()->cv_ref, $trip->first_leg_sd_ref, $trip->version]);
        $this->assertCount(1, $trip->events);
        $this->assertSame(2, $import->rows()->where('decision', SapDecision::Saved)->count());
    }

    public function test_a_container_that_changed_after_the_preview_is_compared_again_and_not_overwritten()
    {
        $changed = $this->trip([$this->dr('4700000001', '80000001')]);
        $same = $this->trip([$this->dr('4700000002', '80000002')]);
        $import = $this->upload([['4700000001', '80000001', 'CVAA1'], ['4700000002', '80000002', 'CVAA2']]);
        $changed->update(['cv_ref' => 'CVNEWER']);

        $this->post(route('sap.confirm', $import));

        $this->assertSame(['CVNEWER', 'CVAA2'], [$changed->refresh()->cv_ref, $same->refresh()->cv_ref]);
        $row = $import->rows()->first();
        $this->assertSame([SapMatchResult::Conflict, null, 'CVNEWER'], [$row->result, $row->decision, $row->old_values['cv_ref']]);
        $this->assertSame(1, $import->refresh()->rows_changed);
    }

    public function test_confirming_twice_saves_once()
    {
        $trip = $this->trip([$this->dr('4700000001', '80000001')]);
        $import = $this->upload([['4700000001', '80000001', 'CVAA1']]);
        Queue::fake([SaveSapMatches::class]);

        $this->post(route('sap.confirm', $import))->assertRedirect();
        $this->actingAs(User::factory()->create()->assignRole('Monitoring'))->post(route('sap.confirm', $import))->assertRedirect();

        Queue::assertPushedTimes(SaveSapMatches::class, 1);
        $this->get(route('sap.show', $import))->assertOk()->assertInertia(fn ($page) => $page
            ->where('upload.status', 'SAVING')->where('upload.rowsToSave', 1)->where('rows', null));

        // Even a job that runs again finds nothing left to save.
        app()->call([new SaveSapMatches($import, $this->user), 'handle']);
        app()->call([new SaveSapMatches($import, $this->user), 'handle']);
        $this->assertSame([2, 1], [$trip->refresh()->version, $trip->events()->count()]);
        $this->assertSame(1, Activity::query()->whereMorphedTo('subject', $trip)->where('event', 'updated')->count());
    }

    public function test_a_long_save_goes_on_in_a_new_job()
    {
        $trips = [$this->trip([$this->dr('4700000001', '80000001')]), $this->trip([$this->dr('4700000002', '80000002')])];
        $import = $this->upload([['4700000001', '80000001', 'CVAA1'], ['4700000002', '80000002', 'CVAA2']]);
        $import->update(['status' => SapImportStatus::Saving, 'rows_to_save' => 2]);
        Queue::fake([SaveSapMatches::class]);
        ShipmentEvent::created(fn () => $this->travel(4)->minutes());

        app()->call([new SaveSapMatches($import, $this->user), 'handle']);

        $this->assertSame(['CVAA1', null], [$trips[0]->refresh()->cv_ref, $trips[1]->refresh()->cv_ref]);
        $this->assertSame([SapImportStatus::Saving, 1], [$import->refresh()->status, $import->rows_done]);
        $next = Queue::pushed(SaveSapMatches::class)->sole();
        app()->call([$next, 'handle']);
        $this->assertSame(['CVAA2', SapImportStatus::Ready, 2], [$trips[1]->refresh()->cv_ref, $import->refresh()->status, $import->rows_done]);
    }

    public function test_a_container_that_cannot_be_saved_does_not_stop_the_others()
    {
        $wrong = $this->trip([$this->dr('4700000001', '80000001')], ['atd' => '2026-12-10']);
        $right = $this->trip([$this->dr('4700000002', '80000002')]);
        $import = $this->upload([['4700000001', '80000001', 'CVAA1'], ['4700000002', '80000002', 'CVAA2']]);

        $this->post(route('sap.confirm', $import));

        $this->assertSame([null, 'CVAA2'], [$wrong->refresh()->cv_ref, $right->refresh()->cv_ref]);
        $this->assertSame("Container {$wrong->id} was not saved: Clear the ATD first.", $import->refresh()->error);
        $this->assertSame([null, SapDecision::Saved], $import->rows()->pluck('decision')->all());
    }

    public function test_a_confirm_that_stops_halfway_can_be_done_again()
    {
        $this->trip([$this->dr('4700000001', '80000001')]);
        $import = $this->upload([['4700000001', '80000001', 'CVAA1']]);
        $import->update(['status' => SapImportStatus::Saving]);

        (new SaveSapMatches($import, $this->user))->failed(new RuntimeException('secret path'));

        $this->get(route('sap.show', $import))->assertInertia(fn ($page) => $page
            ->where('upload.error', 'Saving stopped before the end. What was saved is marked as saved. Confirm again for the rest.')
            ->where('open.confirm', 1));
        $this->post(route('sap.confirm', $import));
        $this->assertSame(1, $import->rows()->where('decision', SapDecision::Saved)->count());
    }

    public function test_one_dr_is_split_over_the_containers_that_sap_gives()
    {
        $dr = $this->dr('4700000001', '80000001');
        $first = $this->trip([$dr], quantity: 1000);
        $import = $this->upload([['4700000001', '80000001', 'CVAA1', 'SD-1'], ['4700000001', '80000001', 'CVAA2', 'SD-2']]);
        [$one, $two] = $import->rows;
        $item = $dr->items()->sole()->id;

        $this->get(route('sap.rows.edit', [$import, $one]))->assertInertia(fn ($page) => $page
            ->component('sap/decide')->where('items.0.suggested', null)->where('trips.0.id', $first->id));
        $this->decide($one, ['choice' => (string) $first->id, 'quantities' => [$item => 600]])
            ->assertSessionHasNoErrors()->assertRedirect(route('sap.show', [$import, 'show' => 'decide']));
        // The first container has its final load, so nothing is taken off it.
        $this->decide($two, ['choice' => 'new', 'month' => '2026-12', 'quantities' => [$item => 401]])
            ->assertSessionHasErrors(["quantities.{$item}" => 'Only 400 is left to load.']);
        $this->decide($two, ['choice' => 'new', 'month' => '2026-12', 'quantities' => [$item => 400]])->assertSessionHasNoErrors();

        $second = Shipment::query()->latest('id')->firstOrFail();
        $this->assertSame([['CVAA1', 'SD-1', 600], ['CVAA2', 'SD-2', 400]], [$this->loaded($first), $this->loaded($second)]);
        $this->assertSame([$second->id, SapDecision::Saved], [$two->refresh()->shipment_id, $two->decision]);
    }

    public function test_the_rest_of_a_split_moves_from_the_container_without_a_cv()
    {
        $dr = $this->dr('4700000001', '80000001');
        $first = $this->trip([$dr], quantity: 1000);
        $import = $this->upload([['4700000001', '80000001', 'CVAA1'], ['4700000001', '80000001', 'CVAA2']]);
        $item = $dr->items()->sole()->id;

        $this->decide($import->rows[0], ['choice' => 'new', 'month' => '2026-12', 'quantities' => [$item => 600]])->assertSessionHasNoErrors();
        $this->assertSame([null, null, 400], $this->loaded($first));
        $this->decide($import->rows[1], ['choice' => 'new', 'month' => '2026-12', 'quantities' => [$item => 400]])->assertSessionHasNoErrors();

        // Nothing is left inside, so the first one is gone.
        $this->assertModelMissing($first);
        $this->assertSame([600, 400], Shipment::query()->orderBy('id')->get()->map(fn (Shipment $trip): int => $this->loaded($trip)[2])->all());
    }

    public function test_a_container_that_left_the_warehouse_is_not_emptied()
    {
        $dr = $this->dr('4700000001', '80000001');
        $trip = $this->trip([$dr], ['date_dispatched' => '2026-12-10'], quantity: 1000);
        $row = $this->upload([['4700000001', '80000001', 'CVAA1'], ['4700000001', '80000001', 'CVAA2']])->rows[0];

        $this->decide($row, ['choice' => 'new', 'month' => '2026-12', 'quantities' => [$dr->items()->sole()->id => 1000]])
            ->assertSessionHasErrors(['quantities' => "Container {$trip->id} already left the warehouse, so not everything can be taken off it."]);
        $this->assertSame([1, null], [Shipment::count(), $row->refresh()->decision]);
    }

    public function test_a_delivered_container_gets_its_cv_but_keeps_its_load()
    {
        $dates = ['date_dispatched' => '2026-12-01', 'atd' => '2026-12-02', 'ata_port' => '2026-12-03', 'discharged_date' => '2026-12-04', 'delivered_date' => '2026-12-05'];
        $clear = $this->trip([$this->dr('4700000001', '80000001')], $dates);
        $dr = $this->dr('4700000002', '80000002');
        $split = $this->trip([$dr], $dates, quantity: 1000);
        $import = $this->upload([['4700000001', '80000001', 'CVAA1', 'SD-1'], ['4700000002', '80000002', 'CVAA2'], ['4700000002', '80000002', 'CVAA3']]);
        $item = $dr->items()->sole()->id;
        $message = ['quantities' => "Container {$split->id} is already delivered, so you cannot change what is loaded on it."];

        $this->post(route('sap.confirm', $import));
        $this->decide($import->rows[1], ['choice' => (string) $split->id, 'quantities' => [$item => 600]])->assertSessionHasErrors($message);
        $this->decide($import->rows[1], ['choice' => 'new', 'month' => '2026-12', 'quantities' => [$item => 600]])->assertSessionHasErrors($message);

        $this->assertSame([['CVAA1', 'SD-1', 1], [null, null, 1000], 2], [$this->loaded($clear), $this->loaded($split), Shipment::count()]);
        $this->decide($import->rows[1], ['choice' => (string) $split->id, 'quantities' => [$item => 1000]])->assertSessionHasNoErrors();
        $this->assertSame(['CVAA2', null, 1000], $this->loaded($split));
    }

    public function test_the_phase_4_rules_for_quantities_apply()
    {
        $dr = $this->dr('4700000001', '80000001');
        $trip = $this->trip([$dr], quantity: 1000);
        $row = $this->upload([['4700000001', '80000001', 'CVAA1'], ['4700000001', '80000001', 'CVAA2']])->rows[0];
        $item = $dr->items()->sole()->id;

        $this->decide($row, ['choice' => (string) $trip->id, 'quantities' => [$item => 1001]])->assertSessionHasErrors(["quantities.{$item}" => 'Only 0 is left to load.']);
        $this->decide($row, ['choice' => (string) $trip->id, 'quantities' => [$item => 0]])->assertSessionHasErrors(['quantities' => 'Enter the quantity of at least one item.']);
        $this->decide($row, ['choice' => (string) $trip->id, 'quantities' => [$item => '']])->assertSessionHasErrors(["quantities.{$item}"]);
        $this->decide($row, ['choice' => (string) $trip->id, 'quantities' => [0 => 5]])->assertSessionHasErrors(['quantities']);
        $this->decide($row, ['choice' => 'new', 'quantities' => [$item => 5]])->assertSessionHasErrors(['month' => 'Choose the month.']);

        $this->assertSame([null, null, 1000], $this->loaded($trip));
        $this->assertSame([1, null], [Shipment::count(), $row->refresh()->decision]);
    }

    /**
     * @param  array<string, string>  $saved
     * @param  array{string, string|null}  $expected
     */
    #[TestWith([['cv_ref' => 'CVOLD', 'first_leg_sd_ref' => 'SD-OLD'], 'SD-NEW', ['CVNEW', 'SD-NEW']])]
    #[TestWith([['cv_ref' => 'CVNEW', 'first_leg_sd_ref' => 'SD-OLD'], 'SD-NEW', ['CVNEW', 'SD-NEW']])]
    #[TestWith([['first_leg_sd_ref' => 'SD-OLD'], 'SD-NEW', ['CVNEW', 'SD-NEW']])]
    #[TestWith([['cv_ref' => 'CVOLD', 'first_leg_sd_ref' => 'SD-OLD'], '', ['CVNEW', 'SD-OLD']])]
    public function test_sap_wins_over_a_different_saved_value(array $saved, string $sdRef, array $expected)
    {
        $trip = $this->trip([$this->dr('4700000001', '80000001')], $saved);
        $import = $this->upload([['4700000001', '80000001', 'CVNEW', $sdRef]]);
        $this->assertSame(SapMatchResult::Conflict, $import->rows()->sole()->result);

        // Nothing changes until the user confirms.
        $this->assertSame([$saved['cv_ref'] ?? null, 'SD-OLD', 1], $this->loaded($trip));
        $this->post(route('sap.confirm', $import));

        $this->assertSame([...$expected, 1], $this->loaded($trip));
        $this->assertSame(SapDecision::Saved, $import->rows()->sole()->decision);
    }

    public function test_sap_does_not_replace_the_cv_of_a_container_when_it_gives_several()
    {
        $trip = $this->trip([$this->dr('4700000001', '80000001'), $this->dr('4700000002', '80000002')], ['cv_ref' => 'CVOLD']);
        $import = $this->upload([['4700000001', '80000001', 'CVOLD'], ['4700000002', '80000002', 'CVNEW']]);

        $this->post(route('sap.confirm', $import));

        $this->assertSame('CVOLD', $trip->refresh()->cv_ref);
        $this->assertSame([[SapMatchResult::NoChange, false], [SapMatchResult::Conflict, true]], $import->rows()->get()->map(
            fn (SapImportRow $row): array => [$row->result, $row->needsDecision()],
        )->all());
    }

    public function test_a_load_on_the_wrong_container_moves_to_the_cv_of_sap()
    {
        $dr = $this->dr('4700000001', '80000001');
        $wrong = $this->trip([$dr, $this->dr('4700000002', '80000002')], ['cv_ref' => 'CVOLD'], quantity: 1000);
        $row = $this->upload([['4700000001', '80000001', 'CVNEW'], ['4700000002', '80000002', 'CVOLD']])->rows[0];

        $this->decide($row, ['choice' => 'new', 'month' => '2026-12', 'quantities' => [$dr->items()->sole()->id => 1000]])->assertSessionHasNoErrors();

        $this->assertSame([['CVOLD', null, 1000], ['CVNEW', null, 1000]], [$this->loaded($wrong), $this->loaded(Shipment::query()->latest('id')->firstOrFail())]);
    }

    public function test_several_new_drs_with_one_cv_are_confirmed_together_and_the_dr_stays_to_follow()
    {
        $dr = $this->dr('4700000001', null);
        $trip = $this->trip([$dr]);
        $import = $this->upload([['4700000001', '80000001', 'CVAA1'], ['4700000001', '80000002', 'CVAA1']]);

        $this->post(route('sap.confirm', $import));

        $this->assertSame(['CVAA1', null], [$trip->refresh()->cv_ref, $dr->refresh()->dr_number]);
        $this->assertSame([SapDecision::Saved, SapDecision::Saved], $import->rows()->pluck('decision')->all());
        $this->assertSame(['From SAP: CV Ref. CVAA1. File: sap.xlsx'], $trip->events->pluck('description')->all());
    }

    public function test_the_same_cv_is_loaded_on_the_open_container_when_it_is_the_same_trip()
    {
        $open = $this->trip([$this->dr('4600000001', '70000001')], ['cv_ref' => 'CVAA1'], '2026-11');
        $dr = $this->dr('4700000001', '80000001');
        $own = $this->trip([$dr], quantity: 1000);
        $row = $this->upload([['4700000001', '80000001', 'CVAA1']])->rows()->sole();

        $this->decide($row, ['choice' => (string) $open->id, 'quantities' => [$dr->items()->sole()->id => 1000]])->assertSessionHasNoErrors();

        $this->assertModelMissing($own);
        $this->assertSame([1, 1000], $open->allocations()->pluck('quantity')->all());
        $this->assertSame([$open->id, SapDecision::Saved], [$row->refresh()->shipment_id, $row->decision]);
    }

    public function test_a_decision_cannot_change_the_load_of_a_closed_month()
    {
        $dr = $this->dr('4700000001', '80000001');
        $trip = $this->trip([$dr], quantity: 1000);
        $import = $this->upload([['4700000001', '80000001', 'CVAA1'], ['4700000001', '80000001', 'CVAA2']]);
        $row = $import->rows[0];
        $quantities = [$dr->items()->sole()->id => 500];
        MonitoringPeriod::forMonth('2026-12')->forceFill(['closed_at' => now()])->save();

        $this->decide($row, ['choice' => 'new', 'month' => '2027-01', 'quantities' => $quantities])->assertSessionHasErrors('quantities');
        $this->decide($row, ['choice' => (string) $trip->id, 'quantities' => $quantities])->assertSessionHasErrors('quantities');
        $this->assertSame([[null, null, 1000], 1, null], [$this->loaded($trip), Shipment::count(), $row->refresh()->decision]);

        // The CV itself can still be saved, because the load stays the same.
        $this->decide($row, ['choice' => (string) $trip->id, 'quantities' => [$dr->items()->sole()->id => 1000]])->assertSessionHasNoErrors();
        $this->assertSame(['CVAA1', null, 1000], $this->loaded($trip));
    }

    public function test_a_new_trip_of_a_decision_needs_an_open_month()
    {
        $dr = $this->dr('4700000001', '80000001');
        $import = $this->upload([['4700000001', '80000001', 'CVAA1']]);
        MonitoringPeriod::forMonth('2026-12')->forceFill(['closed_at' => now()])->save();

        $this->assertSame('2027-01', $this->get(route('sap.rows.edit', [$import, $import->rows[0]]))->inertiaProps('month'));
        $this->decide($import->rows[0], ['choice' => 'new', 'month' => '2026-12', 'quantities' => [$dr->items()->sole()->id => 5]])->assertSessionHasErrors('month');
        $this->assertSame(0, Shipment::count());
    }

    public function test_a_container_that_returns_can_be_a_new_trip()
    {
        $open = $this->trip([$this->dr('4600000001', '70000001')], ['cv_ref' => 'CVAA1'], '2026-11');
        $loaded = $this->dr('4700000001', '80000001');
        $own = $this->trip([$loaded], quantity: 1000);
        $notLoaded = $this->dr('4700000002', '80000002');
        $import = $this->upload([['4700000001', '80000001', 'CVAA1'], ['4700000002', '80000002', 'CVAA2', 'SD-2']]);

        $this->decide($import->rows[0], ['choice' => (string) $own->id, 'quantities' => [$loaded->items()->sole()->id => 1000]])->assertSessionHasNoErrors();
        $this->decide($import->rows[1], ['choice' => 'new', 'month' => '2027-01', 'quantities' => [$notLoaded->items()->sole()->id => 1000]])->assertSessionHasNoErrors();

        $new = Shipment::query()->latest('id')->firstOrFail();
        $this->assertSame([['CVAA1', null, 1], ['CVAA1', null, 1000], ['CVAA2', 'SD-2', 1000]], [$this->loaded($open), $this->loaded($own), $this->loaded($new)]);
        $this->assertSame('2027-01', $new->period?->month);
    }

    public function test_an_sto_with_another_cv_leaves_the_container_it_shared()
    {
        $second = $this->dr('4700000002', '80000002');
        $first = $this->dr('4700000001', '80000001');
        $trip = $this->trip([$first, $second], quantity: 1000);
        $import = $this->upload([['4700000001', '80000001', 'CVAA1'], ['4700000002', '80000002', 'CVAA2']]);

        $this->decide($import->rows[0], ['choice' => (string) $trip->id, 'quantities' => [$first->items()->sole()->id => 1000]])->assertSessionHasNoErrors();
        $this->decide($import->rows[1], ['choice' => 'new', 'month' => '2026-12', 'quantities' => [$second->items()->sole()->id => 1000]])->assertSessionHasNoErrors();

        $this->assertSame([['CVAA1', null, 1000], ['CVAA2', null, 1000]], [$this->loaded($trip), $this->loaded(Shipment::query()->latest('id')->firstOrFail())]);
        $this->assertSame(1, $trip->allocations()->count());
    }

    public function test_rows_with_the_same_numbers_are_decided_together_and_sap_quantities_are_suggested()
    {
        $dr = $this->dr('4700000001', '80000001');
        $item = $dr->items()->with('product')->sole();
        $trip = $this->trip([$dr], quantity: 1000);
        $import = $this->upload([
            ['4700000001', '80000001', 'CVAA1', '', $item->product->item_code, 250],
            ['4700000001', '80000001', 'CVAA1', '', $item->product->item_code, 350],
            ['4700000001', '80000001', 'CVAA2', '', $item->product->item_code, 400],
        ]);

        $this->get(route('sap.rows.edit', [$import, $import->rows[0]]))->assertInertia(fn ($page) => $page
            ->where('items.0.suggested', 600)->where('row.lines', [2, 3]));
        $this->decide($import->rows[0], ['choice' => (string) $trip->id, 'quantities' => [$item->id => 600]])->assertSessionHasNoErrors();

        $this->assertSame([SapDecision::Saved, SapDecision::Saved, null], $import->rows()->pluck('decision')->all());
    }

    public function test_a_choice_made_on_an_old_page_saves_nothing_and_shows_the_latest()
    {
        $dr = $this->dr('4700000001', '80000001');
        $trip = $this->trip([$dr], quantity: 1000);
        $import = $this->upload([['4700000001', '80000001', 'CVAA1'], ['4700000001', '80000001', 'CVAA2']]);
        $row = $import->rows[0];
        $input = ['token' => $this->token($row), 'choice' => (string) $trip->id, 'quantities' => [$dr->items()->sole()->id => 600]];
        $trip->update(['cv_ref' => 'CVNEWER']);

        $this->put(route('sap.rows.update', [$import, $row]), $input)->assertSessionHasErrors('token');

        $this->assertSame(['CVNEWER', null, 1000], $this->loaded($trip));
        $this->assertSame([null, 'CVNEWER'], [$row->refresh()->decision, $row->old_values['cv_ref']]);
        $this->decide($row, ['choice' => (string) $trip->id, 'quantities' => $input['quantities']])->assertSessionHasNoErrors();
        $this->assertSame(['CVAA1', null, 600], $this->loaded($trip));
    }

    public function test_deciding_the_same_row_twice_saves_once()
    {
        $dr = $this->dr('4700000001', '80000001');
        $import = $this->upload([['4700000001', '80000001', 'CVAA1']]);
        $row = $import->rows()->sole();
        $input = ['token' => $this->token($row), 'choice' => 'new', 'month' => '2026-12', 'quantities' => [$dr->items()->sole()->id => 500]];

        $this->put(route('sap.rows.update', [$import, $row]), $input)->assertSessionHasNoErrors();
        $this->put(route('sap.rows.update', [$import, $row]), $input)->assertSessionHasErrors('token');

        $this->assertSame(1, Shipment::count());
        $this->get(route('sap.rows.edit', [$import, $row]))->assertRedirect(route('sap.show', [$import, 'show' => 'decide']));
    }

    public function test_only_the_containers_of_the_row_can_be_chosen()
    {
        $dr = $this->dr('4700000001', '80000001');
        $unrelated = $this->trip([$this->dr('4600000001', '70000001')]);
        $row = $this->upload([['4700000001', '80000001', 'CVAA1']])->rows()->sole();
        $quantities = [$dr->items()->sole()->id => 1000];

        $this->decide($row, ['choice' => (string) $unrelated->id, 'quantities' => $quantities])->assertSessionHasErrors(['choice' => 'Choose one of these.']);
        $this->decide($row, [])->assertSessionHasErrors('choice');

        $this->assertNull($unrelated->refresh()->cv_ref);
    }

    public function test_uploading_the_file_again_keeps_what_was_decided()
    {
        $this->trip([$this->dr('4700000001', '80000001')]);
        $rows = [['4700000001', '80000001', 'CVAA1'], ['4700000002', '80000002', 'CVAA2']];
        $file = $this->file($rows);
        $this->post(route('sap.store'), ['file' => $this->copyOf($file)]);
        $import = SapImport::sole();
        $this->post(route('sap.confirm', $import));
        $this->trip([$this->dr('4700000002', '80000002')]);

        $this->post(route('sap.store'), ['file' => $this->copyOf($file)])->assertRedirect(route('sap.show', $import));

        $this->assertSame([SapImportStatus::Ready, 2], [$import->refresh()->status, $import->total_rows]);
        $this->assertSame([[SapMatchResult::Matched, SapDecision::Saved], [SapMatchResult::Matched, null]], $import->rows()->get()->map(
            fn (SapImportRow $row): array => [$row->result, $row->decision],
        )->all());
        $this->put(route('sap.update', $import), ['sto' => 'A', 'dr' => 'B', 'cv' => 'C'])->assertForbidden();
        $this->delete(route('sap.destroy', $import))->assertForbidden();
    }

    /**
     * @param  list<int>  $lines
     */
    #[TestWith(['', [2, 3, 4, 5]])]
    #[TestWith(['confirm', [2, 3]])]
    #[TestWith(['decide', []])]
    #[TestWith(['done', []])]
    #[TestWith(['CONFLICT', [3]])]
    #[TestWith(['NO_CHANGE', [4]])]
    #[TestWith(['UNMATCHED', [5]])]
    public function test_rows_are_filtered_by_result_and_by_what_is_left_to_do(string $show, array $lines)
    {
        $this->trip([$this->dr('4700000001', '80000001')]);
        $this->trip([$this->dr('4700000002', '80000002')], ['cv_ref' => 'CVOLD']);
        $this->trip([$this->dr('4700000003', '80000003')], ['cv_ref' => 'CVAA3']);
        $import = $this->upload([
            ['4700000001', '80000001', 'CVAA1'], ['4700000002', '80000002', 'CVAA2'], ['4700000003', '80000003', 'CVAA3'], ['4799999999', '', 'CVAA9'],
        ]);

        $page = $this->get(route('sap.show', [$import, 'show' => $show]))->assertOk();

        $this->assertSame($lines, array_column($page->inertiaProps('rows.data'), 'line'));
        $this->assertSame(['' => 4, 'confirm' => 2, 'decide' => 0, 'done' => 0], $page->inertiaProps('open'));
        $this->assertSame(1, $page->inertiaProps('replacing'));
        $this->assertSame([0, 2, 0, 1, 1], array_column($this->get(route('sap.index'))->inertiaProps('uploads.data.0.counts'), 'total'));
    }

    #[TestWith(['Planner'])]
    #[TestWith(['Branch'])]
    #[TestWith(['Viewer'])]
    #[TestWith(['SAP without trips'])]
    #[TestWith(['SAP without STOs'])]
    public function test_other_roles_cannot_confirm_or_decide(string $role)
    {
        Role::findOrCreate('SAP without trips')->givePermissionTo('sap.import', 'branches.view_all', 'stos.manage');
        Role::findOrCreate('SAP without STOs')->givePermissionTo('sap.import', 'branches.view_all', 'shipments.manage');
        $trip = $this->trip([$this->dr('4700000001', '80000001')]);
        $import = $this->upload([['4700000001', '80000001', 'CVAA1'], ['4700000002', '80000002', 'CVAA2']]);
        $row = $import->rows[0];
        $this->actingAs(User::factory()->create()->assignRole($role));

        $this->post(route('sap.confirm', $import))->assertForbidden();
        $this->get(route('sap.rows.edit', [$import, $row]))->assertForbidden();
        $this->put(route('sap.rows.update', [$import, $row]))->assertForbidden();
        $this->assertSame([null, null], [$trip->refresh()->cv_ref, $row->refresh()->decision]);
    }

    public function test_a_row_is_only_found_under_its_own_upload()
    {
        $import = $this->upload([['4700000001', '80000001', 'CVAA1']]);
        $other = SapImport::factory()->create(['status' => SapImportStatus::Ready]);

        $this->get(route('sap.rows.edit', [$other, $import->rows()->sole()]))->assertNotFound();
    }

    /**
     * Opens the page of the row and saves this choice.
     *
     * @param  array<string, mixed>  $input
     */
    private function decide(SapImportRow $row, array $input): TestResponse
    {
        return $this->put(route('sap.rows.update', [$row->sap_import_id, $row]), ['token' => $this->token($row), ...$input]);
    }

    private function token(SapImportRow $row): string
    {
        return $this->get(route('sap.rows.edit', [$row->sap_import_id, $row]))->assertOk()->inertiaProps('row.token');
    }

    /**
     * @return array{string|null, string|null, int}
     */
    private function loaded(Shipment $trip): array
    {
        return [$trip->refresh()->cv_ref, $trip->first_leg_sd_ref, (int) $trip->allocations()->sum('quantity')];
    }
}
