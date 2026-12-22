<?php

namespace App\Http\Controllers;

use App\Approval\ChangeRequests;
use App\Approval\ListWorkflow;
use App\Models\ManifestImport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** One action for each step of a list. The policy says who, the workflow says when. */
class ListStageController extends Controller
{
    public function __construct(private readonly ListWorkflow $workflow) {}

    public function submit(Request $request, ManifestImport $import): RedirectResponse
    {
        Gate::authorize('submit', $import);
        $this->workflow->submit($import, $request->user(), $this->reason($request, required: false));

        return back()->with('message', __('The list is now with the supervisor.'));
    }

    public function send(Request $request, ManifestImport $import): RedirectResponse
    {
        Gate::authorize('send', $import);
        $this->workflow->send($import, $request->user(), $this->reason($request, required: false));

        return back()->with('message', __('The list is now with operations.'));
    }

    public function returnToDataEntry(Request $request, ManifestImport $import): RedirectResponse
    {
        Gate::authorize('returnToDataEntry', $import);
        $this->workflow->returnToDataEntry($import, $request->user(), $this->reason($request));

        return back()->with('message', __('The list was returned.'));
    }

    public function returnToOffice(Request $request, ManifestImport $import): RedirectResponse
    {
        Gate::authorize('returnToOffice', $import);
        $this->workflow->returnToOffice($import, $request->user(), $this->reason($request));

        return back()->with('message', __('The list was returned.'));
    }

    public function approve(Request $request, ManifestImport $import): RedirectResponse
    {
        Gate::authorize('approve', $import);
        $this->workflow->approve($import, $request->user(), $this->reason($request));

        return back()->with('message', __('The list is approved and locked.'));
    }

    public function requestReopen(Request $request, ManifestImport $import, ChangeRequests $requests): RedirectResponse
    {
        Gate::authorize('requestChange', $import);
        $requests->askToReopen($import, $request->user(), $this->reason($request));

        return back()->with('message', __('Your request was sent to operations.'));
    }
}
