<?php

namespace App\Http\Controllers;

use App\Approval\DisputeDesk;
use App\Approval\PilgrimClaims;
use App\Enums\Role;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class DisputeController extends Controller
{
    /** Pilgrims on the lists of two offices. Operations sees both sides, an office only its own. */
    public function index(Request $request, DisputeDesk $desk, PilgrimClaims $claims): View
    {
        Gate::authorize('view-disputes');

        if (! $request->user()->hasRole(Role::Reviewer)) {
            $rows = $desk->ofOffice($request->user()->office_id);

            return view('disputes.office', ['rows' => $rows, 'claims' => $claims->about($rows->pluck('passport_no'))->where('office_id', $request->user()->office_id)->keyBy('changes.passport_no')]);
        }

        [$open, $settled] = [$desk->open(), $desk->settled()];

        return view('disputes.index', [
            'open' => $open, 'settled' => $settled,
            'claims' => $claims->received($open->keys()->merge($settled->keys())->map(strval(...)))->groupBy('changes.passport_no'),
        ]);
    }

    /** Choose the office the pilgrim travels with. */
    public function settle(Request $request, DisputeDesk $desk): RedirectResponse
    {
        Gate::authorize('settle-disputes');
        $data = $request->validate(['passport_no' => ['required', 'string'], 'office_id' => ['required', 'integer']]);
        $desk->settle($data['passport_no'], (int) $data['office_id'], $request->user(), $this->reason($request));

        return back()->with('message', __('Your decision was recorded and both lists were updated.'));
    }
}
