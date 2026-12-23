<?php

namespace App\Http\Controllers;

use App\Approval\ChangeRequests;
use App\Approval\RecordCorrector;
use App\Models\ChangeRequest;
use App\Models\Decision;
use App\Models\ImportRecord;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class RecordController extends Controller
{
    /** One person: what arrived, what was changed and what can be done now. */
    public function show(Request $request, ImportRecord $record, RecordCorrector $corrector): View
    {
        Gate::authorize('view', $record);

        return view('records.show', [
            'record' => $record->load(['import.office', 'office.groups', 'group', 'changes', 'issues', 'duplicateOf', 'duplicates', 'statusChanges']),
            'request' => ChangeRequest::where('import_record_id', $record->id)->whereIn('status', ChangeRequest::UNANSWERED)->with('requester')->first(),
            'current' => $corrector->current($record),
            'decisions' => Decision::visibleTo($request->user())->with(['record', 'office'])->where('import_record_id', $record->id)->latest('id')->get(),
        ]);
    }

    /** Before approval: change the values directly. */
    public function correct(Request $request, ImportRecord $record, RecordCorrector $corrector): RedirectResponse
    {
        Gate::authorize('correct', $record);
        $corrector->correct($record, $this->values($request, $record), $request->user(), $this->reason($request));

        return back()->with('message', __('The record was corrected.'));
    }

    /** Before approval: take the person off the list. */
    public function remove(Request $request, ImportRecord $record, RecordCorrector $corrector): RedirectResponse
    {
        Gate::authorize('correct', $record);
        $corrector->remove($record, $request->user(), $this->reason($request));

        return back()->with('message', __('The person was taken off the list.'));
    }

    /** Before approval: put the person back. */
    public function restore(Request $request, ImportRecord $record, RecordCorrector $corrector): RedirectResponse
    {
        Gate::authorize('correct', $record);
        $corrector->restore($record, $request->user(), $this->reason($request));

        return back()->with('message', __('The person is back on the list.'));
    }

    /** For an approved list or a refused person: ask for other values. */
    public function requestCorrection(Request $request, ImportRecord $record, ChangeRequests $requests): RedirectResponse
    {
        Gate::authorize('requestChange', $record);
        $requests->askToCorrect($record, $this->values($request, $record), $request->user(), $this->reason($request));

        return back()->with('message', __('Your request was sent to your supervisor.'));
    }

    /** For an approved list or a refused person: ask to take the person off. */
    public function requestRemoval(Request $request, ImportRecord $record, ChangeRequests $requests): RedirectResponse
    {
        Gate::authorize('requestChange', $record);
        $requests->askToRemove($record, $request->user(), $this->reason($request));

        return back()->with('message', __('Your request was sent to your supervisor.'));
    }

    /**
     * The form of each value is checked here. The rules of the data itself are checked by RecordCorrector.
     *
     * @return array<string, ?string>
     */
    private function values(Request $request, ImportRecord $record): array
    {
        return $request->validate([
            'passport_no' => ['nullable', 'string', 'max:20'],
            'passport_expires' => ['nullable', 'date_format:Y-m-d'],
            'name' => ['nullable', 'string', 'max:200'],
            'name_ar' => ['nullable', 'string', 'max:200'],
            'sex' => ['nullable', Rule::in(['M', 'F'])],
            'birth_date' => ['nullable', 'date_format:Y-m-d'],
            'nationality' => ['nullable', Rule::in(['IDN', 'PAK', 'TUR'])],
            'mobile' => ['nullable', 'string', 'max:30'],
            'group' => ['nullable', Rule::exists('groups', 'code')->where('office_id', $record->office_id)],
        ]);
    }
}
