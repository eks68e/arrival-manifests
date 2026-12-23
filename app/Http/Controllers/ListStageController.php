<?php

namespace App\Http\Controllers;

use App\Approval\ChangeRequests;
use App\Approval\ListWorkflow;
use App\Enums\Role;
use App\Models\ManifestImport;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** One action for each step of a list. The policy says who, the workflow says when. */
class ListStageController extends Controller
{
    public function __construct(private readonly ListWorkflow $workflow) {}

    /** Data entry: to the supervisor. */
    public function submit(Request $request, ManifestImport $import): RedirectResponse
    {
        Gate::authorize('submit', $import);
        $this->workflow->submit($import, $request->user(), $this->reason($request, required: false));

        return back()->with('message', __('The list is now with the supervisor.'));
    }

    /** Supervisor: to operations. */
    public function send(Request $request, ManifestImport $import): RedirectResponse
    {
        Gate::authorize('send', $import);
        $this->workflow->send($import, $request->user(), $this->reason($request, required: false));

        return back()->with('message', __('The list is now with operations.'));
    }

    /** Supervisor: back to data entry, if wanted to one person. */
    public function returnToDataEntry(Request $request, ManifestImport $import): RedirectResponse
    {
        Gate::authorize('returnToDataEntry', $import);
        $data = $request->validate(['assigned_to' => ['nullable', Rule::exists('users', 'id')->where('office_id', $import->office_id)->where('role', Role::DataEntry->value)->where('is_active', true)]]);
        $this->workflow->returnToDataEntry($import, $request->user(), $this->reason($request), User::find($data['assigned_to'] ?? null));

        return back()->with('message', __('The list was returned.'));
    }

    /** Operations: back to the supervisor. */
    public function returnToOffice(Request $request, ManifestImport $import): RedirectResponse
    {
        Gate::authorize('returnToOffice', $import);
        $this->workflow->returnToOffice($import, $request->user(), $this->reason($request));

        return back()->with('message', __('The list was returned.'));
    }

    /** Operations: approve and lock. */
    public function approve(Request $request, ManifestImport $import): RedirectResponse
    {
        Gate::authorize('approve', $import);
        $this->workflow->approve($import, $request->user(), $this->reason($request));

        return back()->with('message', __('The list is approved and locked.'));
    }

    /** Data entry, after approval: ask to open the list again. */
    public function requestReopen(Request $request, ManifestImport $import, ChangeRequests $requests): RedirectResponse
    {
        Gate::authorize('requestChange', $import);
        $requests->askToReopen($import, $request->user(), $this->reason($request));

        return back()->with('message', __('Your request was sent to your supervisor.'));
    }
}
