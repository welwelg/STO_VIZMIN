<?php

namespace App\Console\Commands;

use App\Actions\OldData\CompareOldData;
use App\Actions\OldData\ImportOldGroup;
use App\Actions\OldData\PlanOldData;
use App\Enums\OldDataResult;
use App\Enums\PermissionName;
use App\Exports\OldDataReport;
use App\Models\MonitoringPeriod;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;
use Spatie\Activitylog\Facades\Activity;

/**
 * @phpstan-import-type OldDataPlan from PlanOldData
 * @phpstan-import-type ComparedTotal from CompareOldData
 */
class ImportOldDataCommand extends Command
{
    /** In the private storage of the computer that runs this, not online. */
    private const string FOLDER = 'old-data';

    /** What the import does, so the user must be allowed to do all of it. */
    private const array PERMISSIONS = [
        PermissionName::ManageStos, PermissionName::EditCriticalRdd, PermissionName::ManageShipments,
        PermissionName::ManageDispatch, PermissionName::UpdateArrivals, PermissionName::ViewAllBranches,
    ];

    /** More problems than this are only in the report. */
    private const int PROBLEMS_SHOWN = 25;

    /**
     * @var string
     */
    protected $signature = 'old-data:import
        {--user= : The email of the user who imports, for the change history}
        {--save : Save to the database. Without it, nothing is saved}';

    /**
     * @var string
     */
    protected $description = 'Check the old monthly Excel files in storage/app/private/old-data, and import them with --save';

    public function handle(PlanOldData $planOldData, CompareOldData $compareOldData, ImportOldGroup $importGroup): int
    {
        $user = $this->importer();
        $paths = $this->paths();

        if ($user === null || $paths === []) {
            return self::FAILURE;
        }

        $this->components->info(__('Reading :count files. Nothing is saved yet.', ['count' => count($paths)]));
        $plan = $planOldData->handle($paths);
        $this->showPlan($plan);

        $isSaving = $this->option('save') && $this->mayStart($plan);

        if ($isSaving) {
            // Open screens would reload for every single container.
            Broadcast::setDefaultDriver('null');
            $plan = Activity::defaultCauser($user, fn (): array => $this->save($plan, $importGroup, $user));
        }

        $totals = $compareOldData->handle($plan, $user, withPlanned: ! $isSaving);
        $this->showTotals($totals, $isSaving);

        $report = self::FOLDER.'/reports/'.now()->format('Y-m-d His').($isSaving ? ' import' : ' dry run').'.xlsx';
        Excel::store(new OldDataReport($plan, $totals), $report, 'local');
        $this->components->info(__('Full report: :path', ['path' => Storage::disk('local')->path($report)]));

        if (! $isSaving) {
            $this->components->warn(__('Nothing was saved.').($this->option('save') ? '' : ' '.__('Run it again with --save to import.')));
        }

        $isStopped = $this->option('save') && ! $isSaving && ($plan['stops'] !== [] || $plan['groups'] !== []);

        return $isStopped ? self::FAILURE : self::SUCCESS;
    }

    private function importer(): ?User
    {
        $email = $this->option('user');
        $user = is_string($email) ? User::query()->where('email', $email)->where('is_active', true)->first() : null;

        if ($user === null) {
            $this->components->error(__('Say who imports, with the email of an active user: --user=name@example.com'));

            return null;
        }

        $missing = array_filter(self::PERMISSIONS, fn (PermissionName $permission): bool => ! $user->can($permission));

        if ($missing !== []) {
            $this->components->error(__('This user may not import old data. Missing permissions: :permissions.', [
                'permissions' => implode(', ', array_column($missing, 'value')),
            ]));

            return null;
        }

        return $user;
    }

    /**
     * @return list<string>
     */
    private function paths(): array
    {
        $disk = Storage::disk('local');
        $disk->makeDirectory(self::FOLDER);

        // Excel makes a hidden "~$" file next to one that is open.
        $files = array_filter($disk->files(self::FOLDER), fn (string $file): bool => ! Str::startsWith(basename($file), ['~$', '.']));
        $excel = array_filter($files, fn (string $file): bool => in_array(Str::lower(pathinfo($file, PATHINFO_EXTENSION)), ['xlsx', 'xlsm'], true));

        foreach (array_diff($files, $excel) as $file) {
            $this->components->warn(__(':file is not read. Open it in Excel and save it as .xlsx.', ['file' => basename($file)]));
        }

        if ($excel === []) {
            $this->components->error(__('There are no .xlsx files in :folder', ['folder' => $disk->path(self::FOLDER)]));
        }

        return array_values(array_map($disk->path(...), $excel));
    }

    /**
     * @param  OldDataPlan  $plan
     */
    private function mayStart(array $plan): bool
    {
        // A month that is added later cannot see which trips were carried over.
        if ($plan['stops'] !== []) {
            $this->components->error(__('Correct the files first. All months must be read together.'));

            return false;
        }

        if ($plan['groups'] === []) {
            $this->components->warn(__('There is nothing to add.'));

            return false;
        }

        return $this->confirm(__('Save :count containers to the database ":database"? Make a backup first.', [
            'count' => number_format($this->plannedCounts($plan)['containers']),
            'database' => DB::connection()->getDatabaseName(),
        ]));
    }

    /**
     * @param  OldDataPlan  $plan
     * @return OldDataPlan With what could not be saved after all.
     */
    private function save(array $plan, ImportOldGroup $importGroup, User $user): array
    {
        $progress = $this->output->createProgressBar(count($plan['groups']));

        foreach ($plan['groups'] as $group) {
            try {
                $importGroup->handle($group, $plan['rows'], $user);
            } catch (ValidationException $exception) {
                $plan['notes'][] = ['result' => OldDataResult::Reject, 'message' => $exception->getMessage(), 'rows' => $group['rows']];
                $plan['results'] = array_replace($plan['results'], array_fill_keys($group['rows'], OldDataResult::Reject));
                $this->components->error(__('Not saved: :reason', ['reason' => $exception->getMessage()]));
            }

            $progress->advance();
        }

        $progress->finish();
        $this->newLine(2);

        return $plan;
    }

    /**
     * @param  OldDataPlan  $plan
     */
    private function showPlan(array $plan): void
    {
        $this->table(['File', 'Sheet', 'Month', 'Rows', 'Containers', '# of Trips in Excel'], array_map(fn (array $sheet): array => [
            $sheet['file'], $sheet['sheet'], MonitoringPeriod::label($sheet['month']), number_format($sheet['rows']),
            number_format($sheet['containers']),
            match ($sheet['trips']) {
                null => '-',
                $sheet['containers'] => number_format($sheet['trips']),
                default => number_format($sheet['trips']).' '.__('(different)'),
            },
        ], $plan['sheets']));

        foreach ($plan['stops'] as $note) {
            $this->components->error("{$note['file']}: {$note['message']}");
        }

        foreach ($plan['warnings'] as $note) {
            $this->components->warn("{$note['file']}: {$note['message']}");
        }

        foreach (array_slice($plan['notes'], 0, self::PROBLEMS_SHOWN) as $note) {
            $row = $plan['rows'][$note['rows'][0]];
            $this->line(sprintf(
                '  <options=bold>%s</> %s <fg=gray>(%s, %s, row %d%s)</>',
                $note['result']?->label() ?? 'Warning',
                $note['message'],
                $row['file'],
                $row['sheet'],
                $row['line'],
                count($note['rows']) > 1 ? __(' and :count more', ['count' => number_format(count($note['rows']) - 1)]) : '',
            ));
        }

        if (count($plan['notes']) > self::PROBLEMS_SHOWN) {
            $this->line('  '.__(':count more problems are in the report.', ['count' => count($plan['notes']) - self::PROBLEMS_SHOWN]));
        }

        $this->newLine();
        $results = array_count_values(array_column($plan['results'], 'value'));

        foreach ([
            ...$this->plannedCounts($plan),
            'rows to add' => $results[OldDataResult::Add->value] ?? 0,
            'rows skipped, already in the system' => $results[OldDataResult::Skip->value] ?? 0,
            'rows unclear, for you to decide' => $results[OldDataResult::Unclear->value] ?? 0,
            'rows rejected' => $results[OldDataResult::Reject->value] ?? 0,
        ] as $name => $count) {
            $this->components->twoColumnDetail(Str::ucfirst($name), number_format($count));
        }

        $this->newLine();
    }

    /**
     * @param  OldDataPlan  $plan
     * @return array{containers: int, STOs: int}
     */
    private function plannedCounts(array $plan): array
    {
        return [
            'containers' => array_sum(array_map(fn (array $group): int => count($group['trips']), $plan['groups'])),
            'STOs' => array_sum(array_map(fn (array $group): int => count($group['stos']), $plan['groups'])),
        ];
    }

    /**
     * @param  list<ComparedTotal>  $totals
     */
    private function showTotals(array $totals, bool $isSaved): void
    {
        $months = [];

        foreach ($totals as $total) {
            $months[$total['month']] ??= [0, 0, 0, 0];
            $months[$total['month']][0] += $total['fileTrips'];
            $months[$total['month']][1] += $total['systemTrips'];
            $months[$total['month']][2] += $total['fileQuantity'];
            $months[$total['month']][3] += $total['systemQuantity'];
        }

        $this->table(
            ['Month', 'Excel trips', $isSaved ? 'System trips' : 'System trips after', 'Excel qty', $isSaved ? 'System qty' : 'System qty after', ''],
            array_map(fn (string $month, array $sums): array => [
                MonitoringPeriod::label($month),
                ...array_map(number_format(...), $sums),
                $sums[0] === $sums[1] && $sums[2] === $sums[3] ? 'Same' : 'Different',
            ], array_keys($months), $months),
        );
    }
}
