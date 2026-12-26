<?php

namespace App\Http\Controllers;

use App\Actions\Replens\ImportReplen;
use App\Actions\Replens\PlanReplen;
use App\Actions\Replens\ReadReplenFile;
use App\Enums\PermissionName;
use App\Http\Requests\ImportReplenRequest;
use App\Http\Requests\UploadReplenRequest;
use App\Models\MonitoringPeriod;
use App\Models\ReplenImport;
use App\Models\ShipmentMode;
use App\Models\ShippingLine;
use App\Models\Trucker;
use App\Models\WarehouseStatus;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Upload the Planner's file, check what it adds, then confirm.
 *
 * @phpstan-import-type Plan from PlanReplen
 * @phpstan-import-type ReplenRow from ReadReplenFile
 */
class ReplenController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('viewAny', ReplenImport::class);

        return Inertia::render('replens/index', [
            'uploads' => ReplenImport::query()->orderByDesc('id')->limit(20)->get()
                ->map(fn (ReplenImport $replen): array => [
                    'id' => $replen->id,
                    'fileName' => $replen->file_name,
                    'user' => $replen->user_name,
                    'date' => $replen->created_at?->format('M j, Y g:i A'),
                    'stosAdded' => $replen->stos_added,
                    'containersAdded' => $replen->containers_added,
                ]),
        ]);
    }

    public function store(UploadReplenRequest $request): RedirectResponse
    {
        $file = $request->file('file');
        $path = $file->storeAs('replens', Str::uuid().'.xlsx');

        if ($path === false) {
            throw ValidationException::withMessages(['file' => __('The server could not save this file. Ask the admin to check the file storage.')]);
        }

        $replen = ReplenImport::create([
            'user_id' => $request->user()->id,
            'user_name' => $request->user()->name,
            'file_name' => Str::limit($file->getClientOriginalName(), 250),
            'path' => $path,
        ]);

        return to_route('replens.show', $replen);
    }

    /**
     * What the file adds, checked against the system as it is now.
     */
    public function show(Request $request, ReplenImport $replen, PlanReplen $planReplen): Response|RedirectResponse
    {
        Gate::authorize('view', $replen);

        if ($replen->imported_at !== null) {
            return to_route('replens.index');
        }

        $plan = $replen->readFile($planReplen->handle(...));
        // A loading plan has no STO date, so its booking date gives the month.
        $dates = array_filter(array_column($plan['stos'], 'date'))
            ?: array_filter(array_column(array_column($plan['containers'], 'details'), 'booking_date'));
        $month = substr((string) max(['', ...$dates]), 0, 7) ?: now()->format('Y-m');

        $months = MonitoringPeriod::openOptions([$month, now()->startOfMonth()->addMonth()->format('Y-m')]);

        return Inertia::render('replens/show', [
            'replen' => ['id' => $replen->id, 'fileName' => $replen->file_name, 'sheets' => $plan['sheets'], 'bookingDate' => $replen->created_at?->format('M j, Y')],
            'errorNotes' => $plan['errors'],
            'warningNotes' => $plan['warnings'],
            'counts' => [
                'stos' => count($plan['stos']),
                'drs' => array_sum(array_map(fn (array $sto): int => count(array_filter(array_column($sto['drs'], 'number'))), $plan['stos'])),
                'containers' => count($plan['containers']),
                'newProducts' => count($plan['newProducts']),
                'existingStos' => count($plan['existingStos']),
            ],
            'containers' => $this->containers($plan, $request->user()->can(PermissionName::ViewRemarks)),
            'waiting' => $plan['waiting'] === [] ? null : $this->group($plan['waiting'], $plan),
            // A new file goes to the next month when its own is closed.
            'month' => in_array($month, array_column($months, 'value'), true) ? $month : MonitoringPeriod::working(),
            'months' => $months,
        ]);
    }

    public function import(ImportReplenRequest $request, ReplenImport $replen, ImportReplen $importReplen): RedirectResponse
    {
        $replen = $importReplen->handle($replen, $request->validated('month'), $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':stos STOs added, with :containers containers in STO monitoring and the dispatch plan.', [
            'stos' => $replen->stos_added,
            'containers' => $replen->containers_added,
        ])]);

        return to_route('shipments.index', ['month' => $request->validated('month')]);
    }

    public function destroy(ReplenImport $replen): RedirectResponse
    {
        Gate::authorize('delete', $replen);

        $replen->delete();
        Storage::disk()->delete($replen->path);

        return to_route('replens.index');
    }

    /**
     * @param  Plan  $plan
     * @return list<array<string, mixed>>
     */
    private function containers(array $plan, bool $showsRemarks): array
    {
        $lines = ShippingLine::query()->pluck('name', 'id');
        $truckers = Trucker::query()->pluck('name', 'id');
        $modes = ShipmentMode::query()->pluck('name', 'id');
        $statuses = WarehouseStatus::query()->pluck('name', 'id');
        $time = fn (?string $time): ?string => $time === null ? null : CarbonImmutable::parse($time)->format('g:i A');

        return array_map(fn (array $container): array => [
            ...$this->group($container['rows'], $plan),
            'shippingLine' => $lines->get($container['shippingLineId']),
            'requestedLine' => $container['requestedLine'],
            'schedule' => $container['schedule'] === null ? null : CarbonImmutable::parse($container['schedule'])->format('M j, Y'),
            'remarks' => $showsRemarks ? $container['remarks'] : null,
            'dispatchRemarks' => $showsRemarks ? $container['details']['dispatch_remarks'] ?? null : null,
            'bookingDate' => isset($container['details']['booking_date'])
                ? CarbonImmutable::parse($container['details']['booking_date'])->format('M j, Y')
                : null,
            'trucker' => $truckers->get($container['details']['trucker_id'] ?? null),
            'plate' => $container['details']['plate_number'] ?? null,
            'mode' => $modes->get($container['details']['shipment_mode_id'] ?? null),
            'status' => $statuses->get($container['details']['warehouse_status_id'] ?? null),
            'callTime' => implode(' to ', array_filter([
                $time($container['details']['call_time_from'] ?? null),
                $time($container['details']['call_time_to'] ?? null),
            ])) ?: null,
        ], $plan['containers']);
    }

    /**
     * Items that travel together, by STO.
     *
     * @param  list<ReplenRow>  $rows
     * @param  Plan  $plan
     * @return array<string, mixed>
     */
    private function group(array $rows, array $plan): array
    {
        $stos = array_column($plan['stos'], null, 'number');

        return [
            'line' => $rows[0]['line'],
            'quantity' => array_sum(array_column($rows, 'quantity')),
            'stos' => collect($rows)->groupBy('sto')->map(fn ($stoRows, string|int $number): array => [
                'number' => (string) $number,
                'route' => isset($stos[$number]) ? "{$stos[$number]['sourcePlant']} to {$stos[$number]['destination']}" : null,
                'date' => isset($stos[$number]['date']) ? CarbonImmutable::parse($stos[$number]['date'])->format('M j, Y') : null,
                'plannedDispatch' => $stos[$number]['plannedDispatch'] ?? null,
                'drs' => $stoRows->pluck('dr')->unique()->map(fn (string $dr): ?string => $dr === '' ? null : $dr)->values(),
                'items' => $stoRows->map(fn (array $row): array => [
                    'line' => $row['line'],
                    'code' => $row['item'],
                    'description' => $row['description'],
                    'quantity' => $row['quantity'],
                    'weeksCover' => $row['weeks'],
                    'isNew' => isset($plan['newProducts'][Str::upper($row['item'])]),
                ])->values(),
            ])->values(),
        ];
    }
}
