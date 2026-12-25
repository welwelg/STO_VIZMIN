<?php

namespace Tests\Feature;

use App\Enums\SapImportStatus;
use App\Enums\SapMatchResult;
use App\Jobs\ReadSapFile;
use App\Models\Activity;
use App\Models\MonitoringPeriod;
use App\Models\SapImport;
use App\Models\SapImportRow;
use App\Models\Shipment;
use App\Models\ShipmentAllocation;
use App\Models\Sto;
use App\Models\StoDr;
use App\Models\StoItem;
use App\Models\User;
use Database\Seeders\BranchSeeder;
use Database\Seeders\MasterDataSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SapImportTest extends TestCase
{
    use RefreshDatabase;

    private const array TITLES = ['STO #', 'DR #', 'CV Ref.', 'SD Ref.', 'Material', 'Quantity'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-15 09:00:00');
        Storage::fake('local');
        $this->seed([BranchSeeder::class, MasterDataSeeder::class, RolesAndPermissionsSeeder::class]);
        $this->actingAs(User::factory()->create()->assignRole('Monitoring'));
    }

    public function test_one_cv_for_the_sto_is_matched_without_changing_the_trip()
    {
        $dr = $this->dr('4700000001', '80000001');
        $trip = $this->trip([$dr]);

        $import = $this->upload([['4700000001', '80000001', 'CICU 807303-6', 'SD-9', '9DCN55505', 10]]);

        $row = $import->rows()->sole();
        $this->assertSame([SapMatchResult::Matched, false, $trip->id, $dr->id], [$row->result, $row->asks_trip, $row->shipment_id, $row->sto_dr_id]);
        $this->assertSame(['cv_ref' => null, 'sd_ref' => null, 'dr_number' => '80000001'], $row->old_values);
        $this->assertSame(['cv_ref' => 'CICU 807303-6', 'sd_ref' => 'SD-9', 'dr_number' => null], $row->new_values);
        $this->assertSame([2, '9DCN55505', '10'], [$row->line, $row->item_code, $row->quantity]);
        $this->assertSame([null, null, 1], [$trip->fresh()->cv_ref, $trip->fresh()->sd_ref, $trip->fresh()->version]);
    }

    public function test_several_cvs_are_matched_by_dr()
    {
        $first = $this->trip([$this->dr('4700000001', '80000001')]);
        $second = $this->trip([$this->dr('4700000001', '80000002')]);

        $import = $this->upload([
            ['4700000001', '80000002', 'CVAA2'],
            ['4700000001', '80000001', 'CVAA1'],
        ]);

        $this->assertSame([
            [SapMatchResult::Matched, $second->id, false],
            [SapMatchResult::Matched, $first->id, false],
        ], $import->rows->map(fn (SapImportRow $row): array => [$row->result, $row->shipment_id, $row->asks_trip])->all());
    }

    public function test_several_cvs_for_the_same_sto_and_dr_ask_for_the_quantities()
    {
        $dr = $this->dr('4700000001', '80000001');
        $trip = $this->trip([$dr]);
        $rows = [['4700000001', '80000001', 'CVAA1'], ['4700000001', '80000001', 'CVAA2']];

        $import = $this->upload($rows);
        $this->assertResults([SapMatchResult::MultipleMatch, SapMatchResult::MultipleMatch], $import);
        $this->assertSame('SAP has 2 CVs for this STO and DR. Enter the quantity for each container.', $import->rows[0]->reason);

        // Once both containers are in the system, there is nothing left to ask.
        $trip->update(['cv_ref' => 'CVAA1']);
        $this->trip([$dr], ['cv_ref' => 'CVAA2']);
        $this->assertResults([SapMatchResult::NoChange, SapMatchResult::NoChange], $this->upload([...$rows, []]));
    }

    public function test_a_different_saved_value_is_a_conflict()
    {
        $this->trip([$this->dr('4700000001', '80000001')], ['cv_ref' => 'CVOLD', 'sd_ref' => 'SD-1']);
        $this->trip([$this->dr('4700000002', '80000002')], ['cv_ref' => 'CVSAME', 'sd_ref' => 'SD-2']);

        $import = $this->upload([
            ['4700000001', '80000001', 'CVNEW', 'SD-1'],
            ['4700000002', '80000002', 'CVSAME', 'SD-3'],
        ]);

        $this->assertResults([SapMatchResult::Conflict, SapMatchResult::Conflict], $import);
        $this->assertSame(['CVOLD', 'CVNEW'], [$import->rows[0]->old_values['cv_ref'], $import->rows[0]->new_values['cv_ref']]);
        $this->assertSame(['The saved CV Ref. is different.', 'The saved SD Ref. is different.'], $import->rows->pluck('reason')->all());
    }

    #[TestWith(['CICU8073036'])]
    #[TestWith(['CICU 807303-6'])]
    #[TestWith(['cicu-807303-6 '])]
    public function test_the_same_cv_written_differently_is_no_change(string $written)
    {
        $this->trip([$this->dr('4700000001', '80000001')], ['cv_ref' => 'CICU 807303-6']);

        $this->assertResults([SapMatchResult::NoChange], $this->upload([['4700000001', '80000001', $written]]));
    }

    public function test_an_unknown_sto_and_a_missing_cv_are_not_matched()
    {
        $this->trip([$this->dr('4700000001', '80000001')]);

        $import = $this->upload([
            ['4799999999', '80000009', 'CVAA1'],
            ['4700000001', '80000001', ''],
            ['4700000001', '80000001', 'TO FOLLOW'],
            ['', '80000001', 'CVAA1'],
        ]);

        $this->assertResults(array_fill(0, 4, SapMatchResult::Unmatched), $import);
        $this->assertSame(
            ['This STO is not in the system.', 'SAP has no CV for this row yet.', 'SAP has no CV for this row yet.', 'The STO # is blank.'],
            $import->rows->pluck('reason')->all(),
        );
    }

    public function test_one_dr_found_resolves_the_dr_to_follow()
    {
        $dr = $this->dr('4700000001', null);
        $trip = $this->trip([$dr]);

        $row = $this->upload([['4700000001', '0080000001', 'CVAA1']])->rows()->sole();

        $this->assertSame([SapMatchResult::ToFollowResolved, $dr->id, $trip->id], [$row->result, $row->sto_dr_id, $row->shipment_id]);
        $this->assertSame([null, '0080000001'], [$row->old_values['dr_number'], $row->new_values['dr_number']]);
        $this->assertNull($dr->fresh()->dr_number);
    }

    public function test_several_drs_found_for_the_dr_to_follow_are_left_to_the_user()
    {
        $this->trip([$this->dr('4700000001', null)]);
        $this->trip([$this->dr('4700000002', null), $this->dr('4700000002', null)]);

        $import = $this->upload([
            ['4700000001', '80000001', 'CVAA1'],
            ['4700000001', '80000002', 'CVAA1'],
            ['4700000002', '80000003', 'CVAA2'],
        ]);

        $this->assertResults(array_fill(0, 3, SapMatchResult::MultipleMatch), $import);
        $this->assertSame([
            'SAP has 2 new DRs for this STO. Choose the one for the DR to follow.',
            'This STO has 2 DRs to follow. Choose which one gets this number.',
        ], $import->rows->pluck('reason')->unique()->values()->all());
        $this->assertSame([null, null, null], $import->rows->pluck('sto_dr_id')->all());
    }

    public function test_a_dr_that_is_not_under_the_sto_is_never_saved_on_it()
    {
        $this->trip([$this->dr('4700000001', null)]);
        $this->dr('4700000002', '80000002');
        $this->trip([$this->dr('4700000003', '80000003')]);

        $import = $this->upload([
            ['4700000001', '80000002', 'CVAA1'],
            ['4700000003', '80000007', 'CVAA3'],
            ['4700000003', '80000003', 'CVAA4'],
        ]);

        $this->assertResults([SapMatchResult::Matched, SapMatchResult::Unmatched, SapMatchResult::Matched], $import);
        $this->assertSame('Matched by STO # only, because DR 80000002 is not under this STO in the system.', $import->rows[0]->reason);
        $this->assertSame([null, null, null], $import->rows->pluck('new_values.dr_number')->all());
    }

    public function test_one_cv_for_an_sto_on_two_trips_is_left_to_the_user()
    {
        $dr = $this->dr('4700000001', '80000001');
        $this->trip([$dr]);
        $second = $this->trip([$dr]);

        $row = $this->upload([['4700000001', '', 'CVAA1']])->rows()->sole();
        $this->assertSame([SapMatchResult::MultipleMatch, null], [$row->result, $row->shipment_id]);

        $second->update(['cv_ref' => 'CVAA1']);
        $this->assertResults([SapMatchResult::NoChange], $this->upload([['4700000001', '', 'CVAA1'], []]));
    }

    public function test_one_trip_never_gets_two_cvs_as_clear_matches()
    {
        $trip = $this->trip([$this->dr('4700000001', '80000001'), $this->dr('4700000002', '80000002')]);

        $import = $this->upload([['4700000001', '80000001', 'CVAA1'], ['4700000002', '80000002', 'CVAA2']]);

        $this->assertResults([SapMatchResult::MultipleMatch, SapMatchResult::MultipleMatch], $import);
        $this->assertSame("SAP has several CVs for container {$trip->id}.", $import->rows[0]->reason);
    }

    public function test_a_co_loaded_trip_gets_its_cv_from_every_sto_inside()
    {
        $trip = $this->trip([$this->dr('4700000001', '80000001'), $this->dr('4700000002', '80000002')]);

        $import = $this->upload([['4700000001', '80000001', 'CVAA1'], ['4700000002', '80000002', 'CVAA1']]);

        $this->assertResults([SapMatchResult::Matched, SapMatchResult::Matched], $import);
        $this->assertSame([[$trip->id, false], [$trip->id, false]], $import->rows->map(fn (SapImportRow $row): array => [$row->shipment_id, $row->asks_trip])->all());
    }

    public function test_a_cv_on_an_open_trip_of_an_earlier_month_asks_which_trip_it_is()
    {
        $open = $this->trip([$this->dr('4600000001', '70000001')], ['cv_ref' => 'CVAA 1'], '2026-11');
        $this->trip([$this->dr('4600000002', '70000002')], ['cv_ref' => 'CVAA2', 'delivered_date' => '2026-11-20'], '2026-11');
        $this->trip([$this->dr('4700000001', '80000001')]);
        $this->trip([$this->dr('4700000002', '80000002')]);

        $import = $this->upload([['4700000001', '80000001', 'CVAA1'], ['4700000002', '80000002', 'CVAA2']]);

        $this->assertResults([SapMatchResult::Matched, SapMatchResult::Matched], $import);
        $this->assertSame([[true, $open->id], [false, null]], $import->rows->map(fn (SapImportRow $row): array => [$row->asks_trip, $row->other_shipment_id])->all());
    }

    public function test_a_cv_shared_by_two_trips_or_without_a_trip_asks_which_trip_it_is()
    {
        $first = $this->trip([$this->dr('4700000001', '80000001')]);
        $second = $this->trip([$this->dr('4700000002', '80000002')]);
        $this->dr('4700000003', '80000003');

        $import = $this->upload([
            ['4700000001', '80000001', 'CVAA1'],
            ['4700000002', '80000002', 'CVAA1'],
            ['4700000003', '80000003', 'CVAA3'],
        ]);

        $this->assertSame([[true, $second->id], [true, $first->id], [true, null]], $import->rows->map(
            fn (SapImportRow $row): array => [$row->asks_trip, $row->other_shipment_id],
        )->all());
    }

    public function test_zeros_at_the_front_are_kept_and_long_numbers_stay_whole()
    {
        $this->trip([$this->dr('0047000001', '0080000001')]);
        $this->trip([$this->dr('47000001', '80000001')]);

        // Text, then a number that Excel only shows with zeros, then a plain one.
        $import = $this->upload([
            ['0047000001', '0080000001', 'CVAA1'],
            [47000001, 80000001, 'CVAA1'],
            [47000001, 80000001, 'CVAA2'],
        ], zeroFormatLine: 3);

        $this->assertSame([['0047000001', '0080000001'], ['0047000001', '0080000001'], ['47000001', '80000001']], $import->rows->map(
            fn (SapImportRow $row): array => [$row->sto_number, $row->dr_number],
        )->all());
        $this->assertSame(2, $import->rows->pluck('sto_id')->unique()->count());
    }

    public function test_blank_lines_and_totals_are_left_out_but_hidden_rows_are_read()
    {
        $this->trip([$this->dr('4700000001', '80000001')]);

        $import = $this->upload([
            ['4700000001', '80000001', 'CVAA1'],
            [],
            ['4700000001', '80000001', 'CVAA2'],
            ['', '', '', '', '', 500],
        ], hiddenLine: 4);

        $this->assertSame([2, 4], $import->rows->pluck('line')->all());
        $this->assertResults([SapMatchResult::MultipleMatch, SapMatchResult::MultipleMatch], $import);
    }

    public function test_unknown_column_titles_are_asked_once_and_then_remembered()
    {
        $this->trip([$this->dr('4700000001', '80000001')]);
        $titles = ['Order', 'Delivery', 'Van', 'Container'];
        $row = ['4700000001', '80000001', 'CVAA1', 'Large'];

        $import = $this->upload([$row], titles: $titles);
        $this->assertSame([SapImportStatus::NeedsColumns, 0], [$import->status, $import->rows()->count()]);
        $this->get(route('sap.show', $import))->assertOk()->assertInertia(fn ($page) => $page
            ->component('sap/show')
            ->where('rows', null)
            ->where('columns.0', ['value' => 'A', 'label' => 'A: Order'])
            ->where('mapping', ['dr' => 'B', 'cv' => 'D']));

        $this->put(route('sap.update', $import), ['sto' => 'A', 'dr' => 'B', 'cv' => 'C'])
            ->assertSessionHasNoErrors()->assertRedirect(route('sap.show', $import));
        $this->assertResults([SapMatchResult::Matched], $import->fresh());
        $this->assertSame('CVAA1', $import->rows()->sole()->cv_ref);

        // The order of the columns does not matter, and "Container" is not used again.
        $next = $this->upload([['Small', 'CVAA2', '80000001', '4700000001']], titles: ['Container', 'van', 'DELIVERY', 'order']);
        $this->assertSame([SapImportStatus::Ready, 'CVAA2'], [$next->status, $next->rows()->sole()->cv_ref]);
    }

    public function test_two_columns_for_the_same_field_are_not_guessed()
    {
        $import = $this->upload([['1', '2', 'CV1', 'CV2']], titles: ['STO #', 'DR', 'CV Ref.', 'Container No.']);

        $this->assertSame(SapImportStatus::NeedsColumns, $import->status);
    }

    /**
     * @param  array<string, string>  $change
     */
    #[TestWith([['cv' => ''], 'cv', 'Choose a column for the CV Ref., or upload a file that has one.'])]
    #[TestWith([['cv' => 'Z'], 'cv', 'This column is not in the file.'])]
    #[TestWith([['cv' => 'A'], 'cv', 'The same column is chosen twice.'])]
    public function test_wrong_columns_are_rejected(array $change, string $field, string $message)
    {
        $import = $this->upload([['1', '2', '3']], titles: ['A1', 'B1', 'C1']);

        $this->put(route('sap.update', $import), ['sto' => 'A', 'dr' => 'B', 'cv' => 'C', ...$change])
            ->assertSessionHasErrors([$field => $message]);
        $this->assertSame(SapImportStatus::NeedsColumns, $import->fresh()->status);
    }

    public function test_the_same_file_twice_is_compared_again_and_not_added_twice()
    {
        $file = $this->file([['4700000001', '80000001', 'CVAA1']]);
        $this->post(route('sap.store'), ['file' => $this->copyOf($file)])->assertSessionHasNoErrors();
        $import = SapImport::sole();
        $this->assertResults([SapMatchResult::Unmatched], $import);

        $this->trip([$this->dr('4700000001', '80000001')]);
        $this->post(route('sap.store'), ['file' => $this->copyOf($file)])->assertRedirect(route('sap.show', $import));

        $this->assertSame([1, 1], [SapImport::count(), SapImportRow::count()]);
        $this->assertResults([SapMatchResult::Matched], $import->fresh());
        $this->assertCount(1, Storage::disk('local')->files('sap'));
    }

    public function test_a_file_is_read_in_the_queue_and_never_by_two_jobs()
    {
        Queue::fake([ReadSapFile::class]);
        $file = $this->file([['4700000001', '80000001', 'CVAA1']]);

        $this->post(route('sap.store'), ['file' => $this->copyOf($file)])->assertSessionHasNoErrors();
        $this->post(route('sap.store'), ['file' => $this->copyOf($file)])->assertSessionHasNoErrors();

        Queue::assertPushedTimes(ReadSapFile::class, 1);
        $this->get(route('sap.show', SapImport::sole()))->assertOk()->assertInertia(fn ($page) => $page
            ->where('upload.status', 'QUEUED')->where('upload.isInProgress', true)->where('rows', null));
    }

    public function test_a_job_that_stops_shows_a_failure()
    {
        $import = SapImport::factory()->create(['status' => SapImportStatus::Reading]);

        (new ReadSapFile($import))->failed(new RuntimeException('secret path'));

        $error = $this->get(route('sap.show', $import))->assertOk()->inertiaProps('upload.error');
        $this->assertStringStartsWith('This file could not be read.', $error);
    }

    public function test_files_that_cannot_be_used_are_explained()
    {
        $this->post(route('sap.store'), ['file' => UploadedFile::fake()->create('sap.csv', 5)])
            ->assertSessionHasErrors(['file' => 'Upload an .xlsx file. Open other files in Excel and save them as .xlsx first.']);
        $this->post(route('sap.store'), ['file' => UploadedFile::fake()->create('sap.xlsx', 10241)])
            ->assertSessionHasErrors(['file' => 'The file can be at most 10 MB.']);
        $this->assertSame(0, SapImport::count());

        $this->post(route('sap.store'), ['file' => UploadedFile::fake()->createWithContent('sap.xlsx', 'not excel')])->assertSessionHasNoErrors();
        $this->assertSame(SapImportStatus::Failed, SapImport::sole()->status);

        $this->assertSame('No rows with an STO #, DR # or CV Ref. were found below the titles.', $this->upload([])->error);
        $this->assertSame('This file is empty.', $this->upload([], titles: [])->error);
    }

    public function test_hidden_sheets_are_ignored_and_other_visible_sheets_are_reported()
    {
        $import = $this->upload([['1', '2', 'CVAA1']], moreSheets: ['Notes' => [['Call the pier']], '-Old' => [self::TITLES, ['9', '9', 'CVOLD']]]);

        $this->assertSame(['Worksheet', ['Notes']], [$import->sheet, $import->other_sheets]);
        $this->assertSame(['CVAA1'], $import->rows->pluck('cv_ref')->all());
    }

    public function test_the_page_shows_old_and_new_values_with_the_count_of_each_result()
    {
        $trip = $this->trip([$this->dr('4700000001', '80000001')], ['cv_ref' => 'CVOLD']);
        $import = $this->upload([['4700000001', '80000001', 'CVNEW'], ['4799999999', '', 'CVAA1']]);

        $page = $this->get(route('sap.show', $import))->assertOk();

        $this->assertSame(
            ['MATCHED' => 0, 'TO_FOLLOW_RESOLVED' => 0, 'MULTIPLE_MATCH' => 0, 'CONFLICT' => 1, 'NO_CHANGE' => 0, 'UNMATCHED' => 1],
            array_column($page->inertiaProps('counts'), 'total', 'result'),
        );
        $this->assertSame(['CVOLD', 'CVNEW', ['id' => $trip->id, 'month' => 'December 2026']], [
            $page->inertiaProps('rows.data.0.old.cv_ref'), $page->inertiaProps('rows.data.0.new.cv_ref'), $page->inertiaProps('rows.data.0.trip'),
        ]);
    }

    public function test_an_upload_can_be_removed_and_the_history_keeps_who_did_it()
    {
        $import = $this->upload([['1', '2', 'CVAA1']]);

        $this->delete(route('sap.destroy', $import))->assertRedirect(route('sap.index'));

        $this->assertSame([0, 0], [SapImport::count(), SapImportRow::count()]);
        Storage::disk('local')->assertMissing($import->path);
        $this->assertSame(['created', 'deleted'], Activity::query()->where('subject_type', $import->getMorphClass())
            ->where('causer_id', auth()->id())->where('subject_label', 'sap.xlsx')->orderBy('id')->pluck('event')->all());
    }

    #[TestWith(['Planner'])]
    #[TestWith(['Branch'])]
    #[TestWith(['Viewer'])]
    #[TestWith(['SAP of one branch'])]
    public function test_other_roles_cannot_use_the_sap_upload(string $role)
    {
        Role::findOrCreate('SAP of one branch')->givePermissionTo('sap.import');
        $import = $this->upload([['1', '2', 'CVAA1']]);
        $this->actingAs(User::factory()->create()->assignRole($role));

        $this->get(route('sap.index'))->assertForbidden();
        $this->get(route('sap.show', $import))->assertForbidden();
        $this->post(route('sap.store'))->assertForbidden();
        $this->put(route('sap.update', $import))->assertForbidden();
        $this->delete(route('sap.destroy', $import))->assertForbidden();
        $this->assertModelExists($import);
    }

    /**
     * @param  list<SapMatchResult>  $results
     */
    private function assertResults(array $results, SapImport $import): void
    {
        $this->assertNull($import->error);
        $this->assertSame($results, $import->rows()->get()->pluck('result')->all());
    }

    private function dr(string $stoNumber, ?string $drNumber): StoDr
    {
        $sto = Sto::firstWhere('sto_number', $stoNumber) ?? Sto::factory()->create(['sto_number' => $stoNumber]);
        $dr = StoDr::factory()->for($sto)->create(['dr_number' => $drNumber]);
        StoItem::factory()->for($dr, 'dr')->create(['quantity' => 1000]);

        return $dr;
    }

    /**
     * @param  list<StoDr>  $drs
     * @param  array<string, mixed>  $attributes
     */
    private function trip(array $drs, array $attributes = [], string $month = '2026-12'): Shipment
    {
        $trip = Shipment::factory()->create([...$attributes, 'monitoring_period_id' => MonitoringPeriod::forMonth($month)->id]);

        foreach ($drs as $dr) {
            ShipmentAllocation::factory()->for($trip)->for($dr->items()->firstOrFail(), 'item')->create();
        }

        return $trip->refresh();
    }

    /**
     * @param  list<list<mixed>>  $rows
     * @param  list<string>  $titles
     * @param  array<string, list<list<mixed>>>  $moreSheets  A name that starts with "-" is a hidden sheet.
     */
    private function upload(array $rows, array $titles = self::TITLES, ?int $hiddenLine = null, ?int $zeroFormatLine = null, array $moreSheets = []): SapImport
    {
        $path = $this->file($rows, $titles, $hiddenLine, $zeroFormatLine, $moreSheets);
        $this->post(route('sap.store'), ['file' => $this->copyOf($path)])->assertSessionHasNoErrors();

        return SapImport::latest('id')->firstOrFail();
    }

    private function copyOf(string $path): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('sap.xlsx', Storage::disk('local')->get($path));
    }

    /**
     * Text stays text and numbers stay numbers, as in a real file.
     *
     * @param  list<list<mixed>>  $rows
     * @param  list<string>  $titles
     * @param  array<string, list<list<mixed>>>  $moreSheets
     */
    private function file(array $rows, array $titles = self::TITLES, ?int $hiddenLine = null, ?int $zeroFormatLine = null, array $moreSheets = []): string
    {
        $workbook = new Spreadsheet;
        $this->write($workbook->getActiveSheet(), [$titles, ...$rows]);

        if ($hiddenLine !== null) {
            $workbook->getActiveSheet()->getRowDimension($hiddenLine)->setVisible(false);
        }

        if ($zeroFormatLine !== null) {
            $workbook->getActiveSheet()->getStyle("A{$zeroFormatLine}:B{$zeroFormatLine}")->getNumberFormat()->setFormatCode('0000000000');
        }

        foreach ($moreSheets as $name => $sheetRows) {
            $sheet = $workbook->createSheet()->setTitle(ltrim($name, '-'));
            $sheet->setSheetState(str_starts_with($name, '-') ? Worksheet::SHEETSTATE_HIDDEN : Worksheet::SHEETSTATE_VISIBLE);
            $this->write($sheet, $sheetRows);
        }

        Storage::disk('local')->makeDirectory('test-files');
        $path = 'test-files/'.fake()->uuid().'.xlsx';
        (new Xlsx($workbook))->save(Storage::disk('local')->path($path));

        return $path;
    }

    /**
     * @param  list<list<mixed>>  $rows
     */
    private function write(Worksheet $sheet, array $rows): void
    {
        foreach ($rows as $row => $values) {
            foreach ($values as $column => $value) {
                if ($value !== '') {
                    $sheet->setCellValueExplicit([$column + 1, $row + 1], $value, is_string($value) ? DataType::TYPE_STRING : DataType::TYPE_NUMERIC);
                }
            }
        }
    }
}
