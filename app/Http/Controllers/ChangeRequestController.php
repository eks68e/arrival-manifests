<?php

namespace App\Http\Controllers;

use App\Approval\ChangeRequests;
use App\Approval\RecordCorrector;
use App\Enums\Role;
use App\Models\ChangeRequest;
use App\Models\ManifestImport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ChangeRequestController extends Controller
{
    public function index(Request $request, RecordCorrector $corrector): View
    {
        Gate::authorize('viewAny', ManifestImport::class);

        return view('change-requests.index', [
            'corrector' => $corrector,
            'requests' => ChangeRequest::visibleTo($request->user())
                // What a supervisor has not passed on stays inside the office.
                ->when($request->user()->hasRole(Role::Reviewer), fn ($query) => $query->where('status', '!=', ChangeRequest::WITH_SUPERVISOR)->whereDoesntHave('answerer', fn ($q) => $q->where('role', Role::Supervisor)))
                ->with(['office', 'record.group', 'requester', 'forwarder', 'answerer'])
                ->orderByRaw("status in ('open', 'with_supervisor') desc")->latest('id')->paginate(20),
        ]);
    }

    public function forward(Request $request, ChangeRequest $changeRequest, ChangeRequests $requests): RedirectResponse
    {
        Gate::authorize('forward', $changeRequest);
        $requests->forward($changeRequest, $request->user(), $this->reason($request));

        return back()->with('message', __('The request was sent to operations.'));
    }

    public function declineAsSupervisor(Request $request, ChangeRequest $changeRequest, ChangeRequests $requests): RedirectResponse
    {
        Gate::authorize('forward', $changeRequest);
        $requests->declineAsSupervisor($changeRequest, $request->user(), $this->reason($request));

        return back()->with('message', __('You declined. Nothing in the list was changed.'));
    }

    public function agree(Request $request, ChangeRequest $changeRequest, ChangeRequests $requests): RedirectResponse
    {
        Gate::authorize('answer', $changeRequest);
        $requests->agree($changeRequest, $request->user(), $this->reason($request));

        return back()->with('message', __('You agreed, and the change was made.'));
    }

    public function decline(Request $request, ChangeRequest $changeRequest, ChangeRequests $requests): RedirectResponse
    {
        Gate::authorize('answer', $changeRequest);
        $requests->decline($changeRequest, $request->user(), $this->reason($request));

        return back()->with('message', __('You declined. Nothing in the list was changed.'));
    }
}
