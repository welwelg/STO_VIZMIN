<?php

namespace App\Http\Controllers\Admin;

use App\Actions\MasterData\DeleteMasterRecord;
use App\Actions\MasterData\MoveStatus;
use App\Actions\MasterData\SaveMasterRecord;
use App\Enums\MasterDataList;
use App\Enums\PlantGroup;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveMasterRecordRequest;
use App\Models\Branch;
use App\Models\MasterRecord;
use App\Models\Status;
use BackedEnum;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class MasterDataController extends Controller
{
    /**
     * Show one list, optionally filtered by its text fields.
     */
    public function index(Request $request, MasterDataList $list = MasterDataList::SourcePlants): Response|RedirectResponse
    {
        $search = $request->string('search')->trim()->toString();
        $fields = $list->fields();
        $textFields = array_column(array_filter($fields, fn (array $field): bool => ! isset($field['choices'])), 'name');

        $records = $list->model()::query()
            ->withUsage()
            ->when($search !== '', fn (Builder $query) => $query->whereAny(
                $textFields,
                'like',
                '%'.addcslashes($search, '%_\\').'%',
            ))
            ->orderBy($list->isOrdered() ? 'sort_order' : $fields[0]['name'])
            ->orderBy('id')
            ->paginate(25)
            ->withQueryString();

        // Deleting the last record on a page would otherwise leave an empty page.
        if ($records->currentPage() > $records->lastPage()) {
            return redirect($records->url($records->lastPage()));
        }

        return Inertia::render('admin/master-data/index', [
            'list' => [
                'key' => $list->value,
                'title' => $list->title(),
                'singular' => $list->singular(),
                'description' => $list->description(),
                'isOrdered' => $list->isOrdered(),
            ],
            'lists' => array_map(
                fn (MasterDataList $list): array => ['key' => $list->value, 'title' => $list->title()],
                MasterDataList::cases(),
            ),
            'fields' => array_map(fn (array $field): array => [
                'name' => $field['name'],
                'label' => $field['label'],
                'max' => $field['max'] ?? null,
                'required' => ! ($field['optional'] ?? false),
                'choices' => $this->choices($field['choices'] ?? null),
            ], $fields),
            'records' => $records->through(fn (MasterRecord $record): array => [
                'id' => $record->id,
                'values' => array_map(
                    $this->formValue(...),
                    $record->only(array_column($fields, 'name')),
                ),
                'active' => $record->is_active,
                'builtIn' => $record->isBuiltIn(),
                'usage' => $record->usage(),
            ]),
            'filters' => ['search' => $search],
        ]);
    }

    public function store(SaveMasterRecordRequest $request, MasterDataList $list, SaveMasterRecord $saveMasterRecord): RedirectResponse
    {
        $saveMasterRecord->handle($request->record(), $request->validated());

        return $this->backWithToast($list, 'added');
    }

    public function update(SaveMasterRecordRequest $request, MasterDataList $list, int $record, SaveMasterRecord $saveMasterRecord): RedirectResponse
    {
        $saveMasterRecord->handle($request->record(), $request->validated());

        return $this->backWithToast($list, 'updated');
    }

    /**
     * Move a status one place up or down.
     */
    public function move(Request $request, MasterDataList $list, int $record, MoveStatus $moveStatus): RedirectResponse
    {
        $status = $list->model()::query()->findOrFail($record);

        abort_unless($status instanceof Status, 404);

        $request->validate(['direction' => ['required', 'in:up,down']]);

        $moveStatus->handle($status, $request->string('direction')->toString() === 'up' ? 'up' : 'down');

        return back();
    }

    public function destroy(MasterDataList $list, int $record, DeleteMasterRecord $deleteMasterRecord): RedirectResponse
    {
        $deleteMasterRecord->handle($list->model()::query()->findOrFail($record));

        return $this->backWithToast($list, 'deleted');
    }

    private function backWithToast(MasterDataList $list, string $event): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => Str::ucfirst($list->singular())." {$event}."]);

        return back();
    }

    /**
     * What a field can be set to, or null when it is free text.
     *
     * @return list<array{value: string, label: string, active: bool}>|null
     */
    private function choices(?string $choices): ?array
    {
        return match ($choices) {
            'branches' => Branch::choices(Branch::query()),
            'plant_groups' => array_map(fn (PlantGroup $group): array => [
                'value' => $group->value,
                'label' => $group->label(),
                'active' => true,
            ], PlantGroup::cases()),
            default => null,
        };
    }

    private function formValue(mixed $value): string
    {
        return (string) ($value instanceof BackedEnum ? $value->value : $value);
    }
}
