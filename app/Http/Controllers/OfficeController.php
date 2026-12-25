<?php

namespace App\Http\Controllers;

use App\Approval\DecisionLog;
use App\Enums\DecisionAction;
use App\Models\Office;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** Operations adds a new office. Its groups, people and file follow after that. */
class OfficeController extends Controller
{
    public function index(): View
    {
        Gate::authorize('manage-offices');

        return view('offices', ['offices' => Office::withCount(['groups', 'staff'])->orderBy('number')->get()]);
    }

    public function store(Request $request, DecisionLog $log): RedirectResponse
    {
        Gate::authorize('manage-offices');
        $request->merge(['code' => mb_strtoupper(trim((string) $request->string('code'))), 'dial_code' => ltrim((string) $request->string('dial_code'), '+0')]);
        $data = $request->validate([
            'code' => ['required', 'string', 'regex:/^[A-Z]{2,6}$/', 'unique:offices,code'],
            'name' => ['required', 'string', 'min:3', 'max:100', 'unique:offices,name'],
            'dial_code' => ['required', 'string', 'regex:/^[1-9]\d{0,3}$/'],
        ], ['regex' => __('":input" is not a valid value for :attribute.')]);

        DB::transaction(function () use ($data, $request, $log) {
            $office = (new Office($data))->forceFill(['number' => (int) Office::orderByDesc('number')->lockForUpdate()->value('number') + 1]);
            $office->save();
            $log->record(DecisionAction::OfficeCreated, $request->user(), details: [['field' => 'office', 'old' => null, 'new' => "{$office->number} - {$office->name} ({$office->code})"]]);
        });

        return redirect()->route('offices.index')->with('message', __('The office was added. Now add its groups, and an administrator adds its data entry person and supervisor.'));
    }
}
