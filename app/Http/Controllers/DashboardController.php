<?php

namespace App\Http\Controllers;

use App\Approval\DisputeDesk;
use App\Enums\DecisionAction;
use App\Enums\ListStage;
use App\Enums\Role;
use App\Models\Decision;
use App\Models\ManifestImport;
use App\Models\Office;
use App\Models\User;
use App\Reports\OfficeSummary;
use App\Support\Navigation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class DashboardController extends Controller
{
    /** What is finished: approvals, answered requests and settled passports. */
    private const FINISHED = [DecisionAction::ListApproved, DecisionAction::ChangeAgreed, DecisionAction::ChangeDeclined, DecisionAction::DisputeSettled];

    public function index(Request $request, DisputeDesk $disputes): View
    {
        $user = $request->user();

        return match ($user->role) {
            Role::DataEntry, Role::Supervisor => $this->office($user),
            Role::Reviewer => $this->operations($user, $disputes),
            Role::Administrator => $this->administrator($user),
            default => abort(403),
        };
    }

    /** Everything about one center, for operations. */
    public function center(Request $request, Office $office): View
    {
        Gate::authorize('view-centers');
        $decisions = fn () => Decision::visibleTo($request->user())->with(['record', 'office'])->where('office_id', $office->id)->latest('id');

        return view('dashboard.center', [
            'summary' => new OfficeSummary($office),
            'finished' => $decisions()->whereIn('action', self::FINISHED)->limit(15)->get(),
            'latest' => $decisions()->limit(10)->get(),
            'staff' => User::where('office_id', $office->id)->where('is_active', true)->orderByDesc('role')->get(),
            'files' => ManifestImport::where('office_id', $office->id)->withCount('records')->latest('id')->limit(10)->get(),
        ]);
    }

    private function office(User $user): View
    {
        return view('dashboard.office', [
            'summary' => new OfficeSummary($user->office),
            'latest' => Decision::visibleTo($user)->with('record')->latest('id')->limit(8)->get(),
            'requests' => Navigation::requestsWaitingFor($user),
        ]);
    }

    private function operations(User $user, DisputeDesk $disputes): View
    {
        $centers = Office::orderBy('number')->get()->map(fn (Office $office) => new OfficeSummary($office));

        return view('dashboard.operations', [
            'centers' => $centers,
            'waiting' => $centers->filter(fn ($center) => $center->list?->stage === ListStage::OperationsReview),
            'approved' => $centers->filter(fn ($center) => $center->list?->stage === ListStage::Approved)->count(),
            'disputes' => $disputes->open()->count(),
            'requests' => Navigation::requestsWaitingFor($user),
            'arrivals' => $centers->flatMap->groups->groupBy(fn ($group) => $group->arrivalDate())->map(fn ($groups) => $groups->sum('confirmed'))->sortKeys(),
            'finished' => Decision::visibleTo($user)->with(['record', 'office'])->whereNotNull('office_id')->whereIn('action', self::FINISHED)->latest('id')->limit(8)->get(),
        ]);
    }

    private function administrator(User $user): View
    {
        return view('dashboard.administrator', [
            'users' => User::with('office')->get(),
            'offices' => Office::orderBy('number')->get(),
            'latest' => Decision::visibleTo($user)->latest('id')->limit(8)->get(),
        ]);
    }
}
