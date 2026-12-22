<?php

namespace App\Http\Controllers;

use App\Approval\DisputeDesk;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class DisputeController extends Controller
{
    public function index(DisputeDesk $desk): View
    {
        Gate::authorize('settle-disputes');

        return view('disputes.index', ['open' => $desk->open(), 'settled' => $desk->settled()]);
    }

    public function settle(Request $request, DisputeDesk $desk): RedirectResponse
    {
        Gate::authorize('settle-disputes');
        $data = $request->validate(['passport_no' => ['required', 'string'], 'office_id' => ['required', 'integer']]);
        $desk->settle($data['passport_no'], (int) $data['office_id'], $request->user(), $this->reason($request));

        return back()->with('message', __('Your decision was recorded and both lists were updated.'));
    }
}
