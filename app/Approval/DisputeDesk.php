<?php

namespace App\Approval;

use App\Enums\ChangeKind;
use App\Enums\DecisionAction;
use App\Enums\IssueCode;
use App\Enums\ListStage;
use App\Enums\RecordStatus;
use App\Importing\ListReconciler;
use App\Models\ChangeRequest;
use App\Models\Group;
use App\Models\ImportRecord;
use App\Models\OpenDispute;
use App\Models\PassportRuling;
use App\Models\RecordIssue;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection as Rows;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/** Passports that more than one office lists. Operations sees both sides and decides, once an office has sent its request. */
class DisputeDesk
{
    public function __construct(private readonly ListReconciler $reconciler, private readonly DecisionLog $log, private readonly Notifier $notify, private readonly PilgrimClaims $claims) {}

    /** @return Collection<array-key, Rows<int, ImportRecord>> the rows of all sides, by passport */
    public function open(): Collection
    {
        return $this->rows(RecordIssue::where('code', IssueCode::TwoOffices)
            ->join('import_records', 'import_records.id', '=', 'record_issues.import_record_id')
            ->join('manifest_imports', 'manifest_imports.id', '=', 'import_records.manifest_import_id')
            ->where('manifest_imports.is_current', true)->distinct()->pluck('passport_no'));
    }

    /** How many passports open() would show, counted by the database. */
    public function openCount(): int
    {
        return ImportRecord::whereHas('issues', fn ($issue) => $issue->where('code', IssueCode::TwoOffices))
            ->whereRelation('import', 'is_current', true)->whereNotIn('status', RecordStatus::NOT_COUNTED)->distinct()->count('passport_no');
    }

    /**
     * Open passports that operations can decide now, because the request of an office has arrived.
     * The menu of every page shows this number, so the database counts and no request is loaded. The same rule as PilgrimClaims::received().
     */
    public function decidable(): int
    {
        return OpenDispute::whereExists(ChangeRequest::where('kind', ChangeKind::Claim)->where('status', ChangeRequest::OPEN)->whereNotNull('forwarded_at')
            ->whereColumn('changes->passport_no', 'open_disputes.passport_no')->whereColumn('created_at', '>=', 'opened_at'))->count();
    }

    /** @return Collection<array-key, Rows<int, ImportRecord>> */
    public function settled(): Collection
    {
        return $this->rows(PassportRuling::distinct()->pluck('passport_no'))->diffKeys($this->open());
    }

    /**
     * What one office may see: its own rows, and nothing about the other side.
     *
     * @return Rows<int, ImportRecord>
     */
    public function ofOffice(int $officeId): Rows
    {
        return ImportRecord::where('office_id', $officeId)->whereIn('passport_no', OpenDispute::select('passport_no'))
            ->whereRelation('import', 'is_current', true)->whereNotIn('status', RecordStatus::NOT_COUNTED)
            ->with(['group', 'import'])->orderBy('position')->get();
    }

    /** Operations chooses the office a pilgrim travels with. The decision is kept, so later files follow it too. */
    public function settle(string $passport, int $officeId, User $by, string $reason): void
    {
        DB::transaction(function () use ($passport, $officeId, $by, $reason) {
            $rows = $this->rows(collect([$passport]))->get($passport, collect());
            $chosen = $rows->firstWhere('office_id', $officeId);

            if (! $chosen || ($rows->pluck('office_id')->unique()->count() < 2 && PassportRuling::where('passport_no', $passport)->doesntExist())) {
                throw new NotAllowedNow(__('This passport is no longer listed by two offices.'));
            }

            $requests = $this->claims->received(collect([$passport]));
            if (! $requests->contains('office_id', $officeId)) {
                throw new NotAllowedNow(__('This office has not sent a request for the pilgrim yet. The person waits until it does.'));
            }
            $this->assertInTime($rows, $officeId);

            PassportRuling::where('passport_no', $passport)->update(['travels' => false]);
            foreach ($rows->unique('office_id') as $row) {
                PassportRuling::updateOrCreate(['passport_no' => $passport, 'office_id' => $row->office_id], ['travels' => $row->office_id === $officeId]);
            }

            foreach ($this->claims->about(collect([$passport]))->whereIn('status', ChangeRequest::UNANSWERED) as $request) {
                $request->forceFill(['status' => $request->office_id === $officeId ? ChangeRequest::AGREED : ChangeRequest::DECLINED, 'answered_by' => $by->id, 'answered_at' => now(), 'answer_reason' => $this->result($request->office_id === $officeId)])->save();
            }

            $this->reconciler->run($chosen->import);

            Log::info('A pilgrim of two offices was settled.', ['offices' => $rows->pluck('office_id')->unique()->values()->all()]);

            // Operations' reason may name both offices, so it is kept in a decision no office can see.
            $this->log->record(DecisionAction::DisputeSettled, $by, $reason, details: [['field' => 'passport_no', 'old' => $passport, 'new' => $chosen->office->code]]);
            foreach ($rows as $row) {
                $result = $this->result($row->office_id === $officeId);
                $this->log->record(DecisionAction::DisputeSettled, $by, $result, $row->import, $row);
                $this->notify->tell($this->notify->office($row->office_id), ':by settled a passport that another office also listed.', ['by' => $by->username], route('records.show', $row, absolute: false), $result);
            }
        });
    }

    /** What an office learns: the result, not the reason or the other office. */
    private function result(bool $isChosen): string
    {
        return $isChosen ? 'Operations decided that the pilgrim travels with this office.' : 'Operations decided that the pilgrim travels with another office.';
    }

    /**
     * A decision may not take somebody off an approved list, or put somebody on it, in the last 24 hours before the flight.
     *
     * @param  Rows<int, ImportRecord>  $rows
     */
    private function assertInTime(Rows $rows, int $chosenOffice): void
    {
        foreach ($rows as $row) {
            $changes = $row->status->isConfirmed() !== ($row->office_id === $chosenOffice);

            if ($changes && $row->import->stage === ListStage::Approved && $row->group?->changesAreClosed()) {
                throw new NotAllowedNow(__('The pilgrim is on an approved list and the flight is less than :hours hours away, so this list can no longer change.', ['hours' => Group::CHANGES_CLOSE_HOURS]));
            }
        }
    }

    /**
     * The counted rows of these passports in the current lists of all offices.
     *
     * @param  Collection<int, string>  $passports
     * @return Collection<array-key, Rows<int, ImportRecord>>
     */
    private function rows(Collection $passports): Collection
    {
        return ImportRecord::whereIn('passport_no', $passports)
            ->whereRelation('import', 'is_current', true)
            ->whereNotIn('status', RecordStatus::NOT_COUNTED)
            ->with(['office', 'group', 'import', 'issues'])->orderBy('office_id')->get()->groupBy('passport_no');
    }
}
