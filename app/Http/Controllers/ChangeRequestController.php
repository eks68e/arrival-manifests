<?php

namespace App\Http\Controllers;

use App\Approval\ChangeRequests;
use App\Approval\RecordCorrector;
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
                ->with(['office', 'record.group', 'requester', 'answerer'])
                ->orderByRaw("status = 'open' desc")->latest('id')->paginate(20),
        ]);
    }

    public function agree(Request $request, ChangeRequest $changeRequest, ChangeRequests $requests): RedirectResponse
    {
        Gate::authorize('answer-change-requests');
        $requests->agree($changeRequest, $request->user(), $this->reason($request));

        return back()->with('message', __('You agreed, and the change was made.'));
    }

    public function decline(Request $request, ChangeRequest $changeRequest, ChangeRequests $requests): RedirectResponse
    {
        Gate::authorize('answer-change-requests');
        $requests->decline($changeRequest, $request->user(), $this->reason($request));

        return back()->with('message', __('You declined. Nothing in the list was changed.'));
    }
}
