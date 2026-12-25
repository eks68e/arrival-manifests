<?php

namespace App\Http\Controllers;

use App\Approval\ChangeRequests;
use App\Approval\RecordCorrector;
use App\Enums\Role;
use App\Models\ChangeRequest;
use App\Models\ManifestImport;
use App\Support\PrivateFiles;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ChangeRequestController extends Controller
{
    /** The requests this person may see, the unanswered ones first. */
    public function index(Request $request, RecordCorrector $corrector): View
    {
        Gate::authorize('viewAny', ManifestImport::class);

        return view('change-requests.index', [
            'corrector' => $corrector,
            'requests' => ChangeRequest::visibleTo($request->user())
                // What a supervisor has not passed on, or settled alone, stays inside the office.
                ->when($request->user()->hasRole(Role::Reviewer), fn ($query) => $query->where('status', '!=', ChangeRequest::WITH_SUPERVISOR)->whereDoesntHave('answerer', fn ($q) => $q->where('role', '!=', Role::Reviewer)))
                ->with(['office', 'import', 'record.group', 'record.issues', 'group', 'requester', 'forwarder', 'answerer'])
                ->orderByRaw("status in ('open', 'with_supervisor') desc")->latest('id')->paginate(20),
        ]);
    }

    /** The document an office sent as proof. Always a download, so nothing in it runs in the browser. */
    public function document(ChangeRequest $changeRequest): StreamedResponse
    {
        Gate::authorize('readDocument', $changeRequest);

        $contents = PrivateFiles::get($changeRequest->document_path) ?? abort(404);

        return response()->streamDownload(fn () => print $contents, $changeRequest->document_name, ['Content-Type' => 'application/octet-stream', 'X-Content-Type-Options' => 'nosniff']);
    }

    /** The supervisor passes a request on to operations. */
    public function forward(Request $request, ChangeRequest $changeRequest, ChangeRequests $requests): RedirectResponse
    {
        Gate::authorize('forward', $changeRequest);
        $requests->forward($changeRequest, $request->user(), $this->reason($request));

        return back()->with('message', __('The request was sent to operations.'));
    }

    /** The supervisor agrees to change a person the system refused, and the change is made. */
    public function agreeAsSupervisor(Request $request, ChangeRequest $changeRequest, ChangeRequests $requests): RedirectResponse
    {
        Gate::authorize('forward', $changeRequest);
        $requests->agreeAsSupervisor($changeRequest, $request->user(), $this->reason($request));

        return back()->with('message', __('You agreed, and the change was made.'));
    }

    /** The supervisor stops a request before operations sees it. */
    public function declineAsSupervisor(Request $request, ChangeRequest $changeRequest, ChangeRequests $requests): RedirectResponse
    {
        Gate::authorize('forward', $changeRequest);
        $requests->declineAsSupervisor($changeRequest, $request->user(), $this->reason($request));

        return back()->with('message', __('You declined. Nothing in the list was changed.'));
    }

    /** Operations agrees, and the change is made. */
    public function agree(Request $request, ChangeRequest $changeRequest, ChangeRequests $requests): RedirectResponse
    {
        Gate::authorize('answer', $changeRequest);
        $requests->agree($changeRequest, $request->user(), $this->reason($request));

        return back()->with('message', __('You agreed, and the change was made.'));
    }

    /** Operations declines. */
    public function decline(Request $request, ChangeRequest $changeRequest, ChangeRequests $requests): RedirectResponse
    {
        Gate::authorize('answer', $changeRequest);
        $requests->decline($changeRequest, $request->user(), $this->reason($request));

        return back()->with('message', __('You declined. Nothing in the list was changed.'));
    }
}
