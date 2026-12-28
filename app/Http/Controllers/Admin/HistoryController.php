<?php

namespace App\Http\Controllers\Admin;

use App\Actions\History\LogActivity;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\FilterHistoryRequest;
use App\Models\Activity;
use App\Models\Shipment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

class HistoryController extends Controller
{
    /**
     * Show the change history, newest first. There is no way to change it.
     */
    public function index(FilterHistoryRequest $request): Response|RedirectResponse
    {
        $user = $request->validated('user');
        $type = $request->validated('type');
        $from = $request->validated('from');
        $to = $request->validated('to');

        $subjectTypes = $this->subjectTypes();
        $hidden = Shipment::hiddenFields($request->user());

        $entries = Activity::query()
            ->when($user, fn (Builder $query) => $query->where('causer_id', $user))
            ->when($type, fn (Builder $query) => $query->where('subject_type', $subjectTypes->get($type)))
            ->when($from, fn (Builder $query) => $query->where('created_at', '>=', Carbon::parse($from)->startOfDay()))
            ->when($to, fn (Builder $query) => $query->where('created_at', '<', Carbon::parse($to)->addDay()->startOfDay()))
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        if ($entries->currentPage() > $entries->lastPage()) {
            return redirect($entries->url($entries->lastPage()));
        }

        return Inertia::render('admin/history/index', [
            'entries' => $entries->through(fn (Activity $entry): array => [
                'id' => $entry->id,
                'date' => $entry->created_at?->format('M j, Y g:i A'),
                'user' => $entry->causer_name,
                'branch' => $entry->causer_branch,
                'event' => $entry->event,
                'type' => $entry->subject_type ? Activity::typeLabel($entry->subject_type) : null,
                'record' => $entry->subject_label,
                'isOldData' => $entry->log_name === LogActivity::OLD_DATA,
                'changes' => $entry->fieldChanges($hidden),
            ]),
            'filters' => [
                'user' => $user === null ? '' : (string) $user,
                'type' => $type ?? '',
                'from' => $from ?? '',
                'to' => $to ?? '',
            ],
            'users' => fn (): Collection => $this->usersWithChanges(),
            'types' => $subjectTypes
                ->map(fn (string $subjectType, string $key): array => ['value' => $key, 'label' => Activity::typeLabel($subjectType)])
                ->values(),
        ]);
    }

    /**
     * The kinds of record in the history, by their short name.
     *
     * @return Collection<string, string>
     */
    private function subjectTypes(): Collection
    {
        return Activity::query()
            ->whereNotNull('subject_type')
            ->distinct()
            ->orderBy('subject_type')
            ->pluck('subject_type')
            ->mapWithKeys(fn (string $subjectType): array => [Activity::typeKey($subjectType) => $subjectType]);
    }

    /**
     * Everyone who made a change, deleted users included, by their latest name.
     *
     * @return Collection<int, array{value: string, label: string}>
     */
    private function usersWithChanges(): Collection
    {
        return Activity::query()
            // Read first, because the database would compare every change with it.
            ->whereKey(Activity::query()->selectRaw('max(id) as id')->whereNotNull('causer_id')->groupBy('causer_id')->pluck('id'))
            ->orderBy('causer_name')
            ->get(['causer_id', 'causer_name'])
            ->map(fn (Activity $entry): array => [
                'value' => (string) $entry->causer_id,
                'label' => $entry->causer_name ?? "#{$entry->causer_id}",
            ])
            ->toBase();
    }
}
