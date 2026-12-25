<?php

namespace App\Approval;

use App\Enums\ChangeKind;
use App\Enums\DecisionAction;
use App\Enums\IssueCode;
use App\Enums\RecordStatus;
use App\Enums\Role;
use App\Models\ChangeRequest;
use App\Models\ImportRecord;
use App\Models\OpenDispute;
use App\Models\User;
use App\Support\PrivateFiles;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * A pilgrim is on the lists of two offices. Each office checks the details and sends a request with its proof:
 * data entry writes it, the supervisor passes it on, and operations decides in DisputeDesk.
 */
class PilgrimClaims
{
    public function __construct(private readonly DecisionLog $log, private readonly Notifier $notify) {}

    /** While the passport is open, and afterwards for the office that lost, so it can bring new proof. */
    public function isPossible(ImportRecord $record): bool
    {
        return $record->passport_no !== null && $record->import->is_current
            && ! in_array($record->status, RecordStatus::NOT_COUNTED, true)
            && (OpenDispute::whereKey($record->passport_no)->exists() || $record->issues->contains('code', IssueCode::OtherOfficeChosen));
    }

    /** The request of this office that nobody has answered yet. */
    public function waiting(ImportRecord $record): ?ChangeRequest
    {
        return $this->about(collect([$record->passport_no]))->where('office_id', $record->office_id)->whereIn('status', ChangeRequest::UNANSWERED)->last();
    }

    /** Data entry says why the pilgrim travels with this office, if possible with a document. */
    public function ask(ImportRecord $record, User $by, string $reason, ?UploadedFile $document = null): ChangeRequest
    {
        $path = $document ? "claims/{$record->office_id}/".Str::uuid() : null;

        return DB::transaction(function () use ($record, $by, $reason, $document, $path) {
            $record->import()->lockForUpdate()->first();

            if (! $this->isPossible($record->refresh()->load('import', 'issues'))) {
                throw new NotAllowedNow(__('This passport is no longer listed by two offices.'));
            }
            if ($this->waiting($record)) {
                throw new NotAllowedNow(__('A request about this is already waiting for an answer.'));
            }

            $request = $record->import->changeRequests()->create([
                'office_id' => $record->office_id, 'import_record_id' => $record->id, 'kind' => ChangeKind::Claim,
                'changes' => ['passport_no' => $record->passport_no], 'reason' => $reason,
                'status' => ChangeRequest::WITH_SUPERVISOR, 'requested_by' => $by->id,
                'document_path' => $path,
                'document_name' => $document ? mb_substr($document->getClientOriginalName(), -150) : null,
            ]);
            $document && PrivateFiles::put($path, $document->getContent());
            $this->log->record(DecisionAction::ChangeRequested, $by, $reason, $record->import, $record);
            $this->notify->tell($this->notify->office($record->office_id, Role::Supervisor), ':by asks to keep a pilgrim that another office also lists.', ['by' => $by->username], route('change-requests.index', absolute: false), $reason);

            return $request;
        });
    }

    /**
     * The requests of all offices about these passports. Those from before a dispute was opened again do not count.
     *
     * @param  Collection<array-key, string>  $passports
     * @return Collection<int, ChangeRequest>
     */
    public function about(Collection $passports): Collection
    {
        $opened = OpenDispute::whereIn('passport_no', $passports)->pluck('opened_at', 'passport_no');

        return ChangeRequest::where('kind', ChangeKind::Claim)->whereIn('changes->passport_no', $passports)
            ->with(['requester', 'forwarder', 'answerer', 'import'])->orderBy('id')->get()
            ->filter(fn (ChangeRequest $request) => $request->created_at->toDateTimeString() >= ($opened[$request->changes['passport_no']] ?? ''))->values();
    }

    /**
     * What the supervisors have passed on. Until then a request stays inside its office.
     *
     * @param  Collection<array-key, string>  $passports
     * @return Collection<int, ChangeRequest>
     */
    public function received(Collection $passports): Collection
    {
        return $this->about($passports)->whereNotNull('forwarded_at')->values();
    }
}
