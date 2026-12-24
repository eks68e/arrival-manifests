<?php

namespace App\Http\Controllers;

use App\Approval\ChangeRequests;
use App\Enums\ChangeKind;
use App\Enums\IssueCode;
use App\Enums\ListStage;
use App\Enums\RecordStatus;
use App\Enums\Role;
use App\Importing\GroupList;
use App\Models\ChangeRequest;
use App\Models\Group;
use App\Models\ImportRecord;
use App\Models\Office;
use App\Reports\OfficeSummary;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** The flights of each center and who travels on them. */
class FlightController extends Controller
{
    /** Refused, removed and repeated rows do not travel. */
    private const TRAVELLERS = [RecordStatus::Accepted, RecordStatus::Fixed, RecordStatus::Waiting];

    /** The flights of each center, without mixing the centers. */
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Group::class);
        $user = $request->user();
        $offices = Office::orderBy('number')->when(! $user->hasRole(Role::Reviewer), fn ($query) => $query->whereKey($user->office_id))->get();

        return view('flights.index', ['centers' => $offices->map(fn (Office $office) => new OfficeSummary($office))]);
    }

    /** The people on one flight of one center. */
    public function show(Request $request, Group $group): View
    {
        Gate::authorize('view', $group);
        $filters = $request->validate([
            'state' => ['nullable', Rule::in(['confirmed', 'waiting'])],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $travellers = fn () => ImportRecord::visibleTo($request->user())->where('group_id', $group->id)
            ->whereRelation('import', 'is_current', true)->whereIn('status', self::TRAVELLERS);
        $count = fn (string $column) => $travellers()->toBase()->whereNotNull($column)->selectRaw("{$column} as value, count(*) as total")->groupBy($column)->orderByDesc('total')->pluck('total', 'value');
        $states = $count('status');

        return view('flights.show', [
            'group' => $group->load('office'),
            'list' => $list = $group->office->currentImport,
            'closed' => $list?->stage === ListStage::Approved && $group->changesAreClosed(),
            'confirmed' => ($states['accepted'] ?? 0) + ($states['fixed'] ?? 0),
            'waiting' => $states['waiting'] ?? 0,
            'heldBack' => $travellers()->whereRelation('issues', 'code', IssueCode::GroupOverCapacity)->count(),
            'asked' => ChangeRequest::where('group_id', $group->id)->where('kind', ChangeKind::Places)->whereIn('status', ChangeRequest::UNANSWERED)->latest('id')->first(),
            'sexes' => $count('sex'),
            'nationalities' => $count('nationality'),
            'filters' => $filters,
            'travellers' => $travellers()->with('issues')
                ->when($filters['state'] ?? null, fn ($query, $state) => $query->where('status', $state === 'waiting' ? '=' : '!=', RecordStatus::Waiting))
                ->when($filters['q'] ?? null, fn ($query, $q) => $query->where(fn ($w) => $w->whereLike('name', "%{$q}%")->orWhereLike('name_ar', "%{$q}%")->orWhereLike('passport_no', "%{$q}%")))
                ->orderByRaw('lower(name)')->orderBy('id')->paginate(50)->withQueryString(),
        ]);
    }

    /** Data entry asks for more places. The supervisor passes it on, and operations answers. */
    public function requestPlaces(Request $request, Group $group, ChangeRequests $requests): RedirectResponse
    {
        Gate::authorize('requestPlaces', $group);
        $places = $request->validate(['capacity' => ['required', 'integer', 'min:'.($group->capacity + 1), 'max:'.GroupList::MOST_PLACES]])['capacity'];
        $requests->askForPlaces($group, (int) $places, $request->user(), $this->reason($request));

        return back()->with('message', __('Your request was sent to the supervisor.'));
    }
}
