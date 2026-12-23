<?php

namespace App\Approval;

use App\Enums\DecisionAction;
use App\Enums\IssueCode;
use App\Enums\RecordStatus;
use App\Importing\ListReconciler;
use App\Models\ImportRecord;
use App\Models\PassportRuling;
use App\Models\RecordIssue;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection as Rows;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Passports that more than one office lists. Only operations sees both sides and decides. */
class DisputeDesk
{
    public function __construct(private readonly ListReconciler $reconciler, private readonly DecisionLog $log, private readonly Notifier $notify) {}

    /** @return Collection<array-key, Rows<int, ImportRecord>> the rows of all sides, by passport */
    public function open(): Collection
    {
        return $this->rows(RecordIssue::where('code', IssueCode::TwoOffices)
            ->join('import_records', 'import_records.id', '=', 'record_issues.import_record_id')
            ->join('manifest_imports', 'manifest_imports.id', '=', 'import_records.manifest_import_id')
            ->where('manifest_imports.is_current', true)->distinct()->pluck('passport_no'));
    }

    /** @return Collection<array-key, Rows<int, ImportRecord>> */
    public function settled(): Collection
    {
        return $this->rows(PassportRuling::distinct()->pluck('passport_no'))->diffKeys($this->open());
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

            PassportRuling::where('passport_no', $passport)->update(['travels' => false]);
            foreach ($rows->unique('office_id') as $row) {
                PassportRuling::updateOrCreate(['passport_no' => $passport, 'office_id' => $row->office_id], ['travels' => $row->office_id === $officeId]);
            }

            $this->reconciler->run($chosen->import);

            // Operations' reason may name both offices, so it is kept in a decision no office can see.
            $this->log->record(DecisionAction::DisputeSettled, $by, $reason, details: [['field' => 'passport_no', 'old' => $passport, 'new' => $chosen->office->code]]);
            foreach ($rows as $row) {
                $result = $row->office_id === $officeId
                    ? 'Operations decided that the pilgrim travels with this office.'
                    : 'Operations decided that the pilgrim travels with another office.';
                $this->log->record(DecisionAction::DisputeSettled, $by, $result, $row->import, $row);
                $this->notify->tell($this->notify->office($row->office_id), ':by settled a passport that another office also listed.', ['by' => $by->username], route('records.show', $row, absolute: false), $result);
            }
        });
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
            ->whereNotIn('status', [RecordStatus::Duplicate, RecordStatus::Removed])
            ->with(['office', 'group', 'import', 'issues'])->orderBy('office_id')->get()->groupBy('passport_no');
    }
}
