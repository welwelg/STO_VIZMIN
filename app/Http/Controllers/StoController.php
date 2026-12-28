<?php

namespace App\Http\Controllers;

use App\Actions\Stos\DeleteSto;
use App\Actions\Stos\ListStoMonths;
use App\Actions\Stos\SaveSto;
use App\Enums\PermissionName;
use App\Http\Requests\FilterStosRequest;
use App\Http\Requests\SaveStoRequest;
use App\Models\Destination;
use App\Models\Product;
use App\Models\SourcePlant;
use App\Models\Sto;
use App\Models\StoDr;
use App\Models\StoItem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class StoController extends Controller
{
    /**
     * List the STOs, newest first. The search looks at STO #, DR # and item code.
     */
    public function index(FilterStosRequest $request, ListStoMonths $listStoMonths): Response|RedirectResponse
    {
        Gate::authorize('viewAny', Sto::class);

        $filters = $request->filters();
        $search = $filters['search'];
        $pattern = '%'.addcslashes($search, '%_\\').'%';

        $stos = Sto::query()
            ->visibleTo($request->user())
            ->with(['sourcePlant:id,name,code', 'destination:id,name', 'drs:id,sto_id,dr_number', 'items.allocations.shipment.overallStatus'])
            ->withCount('items')
            ->withSum('items', 'quantity')
            ->when($filters['month'] !== '', fn (Builder $query) => $query->inMonth($filters['month']))
            ->when($filters['plant'] !== '', fn (Builder $query) => $query->where('source_plant_id', $filters['plant']))
            ->when($filters['destination'] !== '', fn (Builder $query) => $query->where('destination_id', $filters['destination']))
            ->when($filters['dr'] !== '', fn (Builder $query) => $query->whereHas('drs', fn (Builder $query) => $query->whereNull('dr_number')))
            // Lists put together, because one OR looks into every STO. See Shipment::scopeSearch().
            ->when($search !== '', fn (Builder $query) => $query->whereIn('id', DB::query()->select('id')->fromSub(
                Sto::query()->select('id')->whereLike('sto_number', $pattern)
                    ->union(StoDr::query()->select('sto_id')->whereLike('dr_number', $pattern))
                    ->union(StoDr::query()->select('sto_id')->whereIn('id', StoItem::query()->select('sto_dr_id')
                        ->whereIn('product_id', Product::query()->select('id')->whereLike('item_code', $pattern)))),
                'found_stos',
            )))
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        // Deleting the last STO on a page would otherwise leave an empty page.
        if ($stos->currentPage() > $stos->lastPage()) {
            return redirect($stos->url($stos->lastPage()));
        }

        return Inertia::render('stos/index', [
            'stos' => $stos->through(fn (Sto $sto): array => [
                'id' => $sto->id,
                'number' => $sto->sto_number,
                'sourcePlant' => $sto->sourcePlant?->label(),
                'destination' => $sto->destination?->name,
                'date' => $sto->sto_date?->format('M j, Y'),
                'drs' => $sto->drs->map(fn (StoDr $dr): ?string => $dr->dr_number),
                'statuses' => Sto::statusesOf($sto->items),
                'itemsCount' => (int) $sto->getAttribute('items_count'),
                'quantity' => (int) $sto->getAttribute('items_sum_quantity'),
            ]),
            'filters' => $filters,
            'months' => $listStoMonths->handle($request->user(), $filters['month']),
            'sourcePlants' => SourcePlant::choices(SourcePlant::query()),
            'destinations' => Destination::choices(Destination::query()->visibleTo($request->user())),
            'canCreate' => $request->user()->can('create', Sto::class),
        ]);
    }

    public function show(Request $request, Sto $sto): Response
    {
        Gate::authorize('view', $sto);

        $sto->load(['sourcePlant:id,name,code', 'destination:id,name,branch_id', 'destination.branch:id,name', 'items.allocations.shipment.overallStatus']);

        return Inertia::render('stos/show', [
            'sto' => [
                ...$this->details($sto),
                'sourcePlant' => $sto->sourcePlant?->label(),
                'destination' => $sto->destination?->name,
                'branch' => $sto->destination?->branch?->name,
                'weeksCover' => $sto->weeks_cover ?? StoItem::weeksCoverOf($sto->drs->flatMap->items),
                'statuses' => Sto::statusesOf($sto->items),
                'stoDate' => $sto->sto_date?->format('M j, Y'),
                'transmittalDate' => $sto->transmittal_date?->format('M j, Y'),
            ],
            'can' => [
                'update' => $request->user()->can('update', $sto),
                'delete' => $request->user()->can('delete', $sto),
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('create', Sto::class);

        return Inertia::render('stos/form', [
            'sto' => null,
            ...$this->formOptions($request),
        ]);
    }

    public function store(SaveStoRequest $request, SaveSto $saveSto): RedirectResponse
    {
        $sto = $saveSto->handle($request->sto(), $request->stoAttributes(), $request->drs());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('STO added.')]);

        return to_route('stos.show', $sto);
    }

    public function edit(Request $request, Sto $sto): Response
    {
        Gate::authorize('update', $sto);

        return Inertia::render('stos/form', [
            'sto' => [
                ...$this->details($sto),
                'version' => $sto->version,
                'sourcePlantId' => (string) $sto->source_plant_id,
                'destinationId' => (string) $sto->destination_id,
                'stoDate' => $sto->sto_date?->format('Y-m-d'),
                'transmittalDate' => $sto->transmittal_date?->format('Y-m-d'),
                'lockedItems' => $sto->lockedProductsFor($request->user())->keys(),
            ],
            ...$this->formOptions($request),
        ]);
    }

    public function update(SaveStoRequest $request, Sto $sto, SaveSto $saveSto): RedirectResponse
    {
        $saveSto->handle($sto, $request->stoAttributes(), $request->drs(), $request->integer('version'));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('STO updated.')]);

        return to_route('stos.show', $sto);
    }

    public function destroy(Sto $sto, DeleteSto $deleteSto): RedirectResponse
    {
        Gate::authorize('delete', $sto);

        $deleteSto->handle($sto);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('STO deleted.')]);

        return to_route('stos.index');
    }

    /**
     * The first active products that match, for the product field of the form.
     */
    public function products(Request $request): JsonResponse
    {
        Gate::authorize('create', Sto::class);

        $search = $request->string('search')->trim()->toString();

        $products = Product::query()
            ->where('is_active', true)
            ->when($search !== '', fn (Builder $query) => $query->whereAny(
                ['item_code', 'description'],
                'like',
                '%'.addcslashes($search, '%_\\').'%',
            ))
            ->orderBy('item_code')
            ->limit(20)
            ->get();

        return response()->json(['products' => $products->map($this->productOption(...))]);
    }

    /**
     * @return array<string, mixed>
     */
    private function details(Sto $sto): array
    {
        $sto->load(['drs.items.product:id,item_code,description']);

        return [
            'id' => $sto->id,
            'number' => $sto->sto_number,
            'sourceArea' => $sto->source_area,
            'planToDispatchTransmittal' => $sto->plan_to_dispatch_transmittal,
            'weeksCover' => $sto->weeks_cover,
            'strRef' => $sto->str_ref,
            'criticalRdd' => $sto->critical_rdd,
            'notes' => $sto->notes,
            'drs' => $sto->drs->map(fn (StoDr $dr): array => [
                'id' => $dr->id,
                'number' => $dr->dr_number,
                'status' => $dr->status(),
                'items' => $dr->items->map(fn (StoItem $item): array => [
                    'id' => $item->id,
                    'line' => $item->line_number,
                    'product' => $item->product ? $this->productOption($item->product) : null,
                    'quantity' => $item->quantity,
                    'weeksCover' => $item->weeks_cover,
                ]),
            ]),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formOptions(Request $request): array
    {
        return [
            'sourcePlants' => SourcePlant::choices(SourcePlant::query()),
            'destinations' => Destination::choices(Destination::query()->visibleTo($request->user())),
            'can' => [
                'manage' => $request->user()->can(PermissionName::ManageStos),
                'editCriticalRdd' => $request->user()->can(PermissionName::EditCriticalRdd),
            ],
        ];
    }

    /**
     * @return array{id: int, code: string, description: string}
     */
    private function productOption(Product $product): array
    {
        return [
            'id' => $product->id,
            'code' => $product->item_code,
            'description' => $product->description,
        ];
    }
}
