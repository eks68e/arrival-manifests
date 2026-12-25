<?php

namespace App\Http\Controllers;

use App\Approval\ChangeRequests;
use App\Approval\PersonAdder;
use App\Approval\PilgrimClaims;
use App\Approval\RecordCorrector;
use App\Audit\RecordAudit;
use App\Enums\ListStage;
use App\Importing\Countries;
use App\Models\ChangeRequest;
use App\Models\Decision;
use App\Models\Group;
use App\Models\ImportRecord;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class RecordController extends Controller
{
    /** One person: what arrived, what was changed and what can be done now. */
    public function show(Request $request, ImportRecord $record, RecordCorrector $corrector, PilgrimClaims $claims, RecordAudit $audit): View
    {
        Gate::authorize('view', $record);
        $waiting = $record->import->openProblems()->orderBy('position')->pluck('id');
        $place = $waiting->search($record->id);

        return view('records.show', [
            'record' => $record->load(['import.office', 'office.groups', 'group', 'changes', 'issues', 'duplicateOf', 'duplicates', 'statusChanges']),
            'claim' => $claims->waiting($record),
            'canClaim' => $claims->isPossible($record),
            'request' => ChangeRequest::aboutTheList()->where('import_record_id', $record->id)->whereIn('status', ChangeRequest::UNANSWERED)->with('requester')->first(),
            'current' => $corrector->current($record),
            'lines' => $audit->lines($record),
            // The people of this list who wait, to go from one to the next.
            'waiting' => ['total' => $waiting->count(), 'place' => $place === false ? null : $place + 1, 'previous' => $place ? $waiting[$place - 1] : null, 'next' => $waiting->get($place === false ? 0 : $place + 1)],
            'decisions' => Decision::visibleTo($request->user())->with(['record', 'office'])->where('import_record_id', $record->id)->latest('id')->get(),
        ]);
    }

    /** The form for one more person on a flight. */
    public function create(Group $group, PersonAdder $adder): View
    {
        Gate::authorize('addPeople', $group);
        $list = $group->office->currentImport;

        return view('records.create', [
            'group' => $group,
            'list' => $list,
            'approved' => $list?->stage === ListStage::Approved,
            'closed' => $list?->stage === ListStage::Approved && $group->changesAreClosed(),
            'hasPlace' => $adder->hasPlace($group),
        ]);
    }

    /** Add the person at once, or ask for it when the list is approved. */
    public function store(Request $request, Group $group, PersonAdder $adder, ChangeRequests $requests): RedirectResponse
    {
        Gate::authorize('addPeople', $group);
        $rules = array_intersect_key($this->rules($group->office_id), array_flip(PersonAdder::FIELDS));
        foreach (array_diff(PersonAdder::FIELDS, ['name_ar', 'mobile']) as $field) {
            $rules[$field][0] = 'required';
        }
        $values = $request->validate($rules + ['passport_confirmed' => ['nullable', 'boolean']], [], RecordAudit::fields()) + array_fill_keys(PersonAdder::FIELDS, null);
        $reason = $this->reason($request);

        if ($group->office->currentImport?->stage === ListStage::Approved) {
            $requests->askToAdd($group, $values, $request->user(), $reason);

            return redirect()->route('flights.show', $group)->with('message', __('Your request was sent to your supervisor.'));
        }

        $record = $adder->add($group, $values, $request->user(), $reason);

        return redirect()->route('records.show', $record)->with('message', $record->status->isConfirmed()
            ? __('The pilgrim was added and confirmed.')
            : __('The pilgrim was added, but something has to be settled first. See below.'));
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

    /** The pilgrim is on the lists of two offices: say why the person travels with this one. */
    public function claim(Request $request, ImportRecord $record, PilgrimClaims $claims): RedirectResponse
    {
        Gate::authorize('claim', $record);
        $request->validate(['document' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120']], [], ['document' => __('Document')]);
        $claims->ask($record, $request->user(), $this->reason($request), $request->file('document'));

        return back()->with('message', __('Your request was sent to your supervisor.'));
    }

    /**
     * The form of each value is checked here. The rules of the data itself are checked by RecordCorrector.
     *
     * @return array<string, ?string>
     */
    private function values(Request $request, ImportRecord $record): array
    {
        return $request->validate($this->rules($record->office_id));
    }

    /** @return array<string, list<mixed>> */
    private function rules(int $officeId): array
    {
        return [
            'passport_no' => ['nullable', 'string', 'max:20'],
            'passport_expires' => ['nullable', 'date_format:Y-m-d'],
            'name' => ['nullable', 'string', 'max:200'],
            'name_ar' => ['nullable', 'string', 'max:200'],
            'sex' => ['nullable', Rule::in(['M', 'F'])],
            'birth_date' => ['nullable', 'date_format:Y-m-d'],
            'nationality' => ['nullable', Rule::in(array_keys(Countries::names()))],
            'mobile' => ['nullable', 'string', 'max:30'],
            'passport_confirmed' => ['nullable', 'boolean'],
            'group' => ['nullable', Rule::exists('groups', 'code')->where('office_id', $officeId)],
        ];
    }
}
