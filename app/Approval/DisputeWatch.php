<?php

namespace App\Approval;

use App\Enums\ChangeKind;
use App\Enums\Role;
use App\Models\ChangeRequest;
use App\Models\ImportRecord;
use App\Models\OpenDispute;
use Illuminate\Support\Collection;

/** Notices when a pilgrim appears on the lists of two offices, tells everyone once, and tidies up when it is over. */
class DisputeWatch
{
    public function __construct(private readonly Notifier $notify) {}

    /**
     * Called by ListReconciler each time it has compared lists.
     *
     * @param  Collection<int, ImportRecord>  $rows  the rows it compared whose passport two offices list and nobody has decided
     * @param  Collection<int, string>  $over  passports that two offices listed until now
     */
    public function update(Collection $rows, Collection $over): void
    {
        if (($new = $rows->pluck('passport_no')->unique()->diff(OpenDispute::pluck('passport_no')))->isNotEmpty()) {
            OpenDispute::insert($new->map(fn (string $passport) => ['passport_no' => $passport, 'opened_at' => now()])->values()->all());
            $this->tellEveryone($rows->whereIn('passport_no', $new));
        }

        if ($over->isNotEmpty()) {
            OpenDispute::whereIn('passport_no', $over)->delete();
            $this->closeRequests($over);
        }
    }

    /**
     * An office learns that another office is involved, never which one.
     *
     * @param  Collection<int, ImportRecord>  $rows
     */
    private function tellEveryone(Collection $rows): void
    {
        $url = route('disputes.index', absolute: false);

        foreach ($rows->groupBy('office_id') as $officeId => $own) {
            $this->notify->tell($this->notify->office($officeId), 'Pilgrims on your list that another office also lists: :count. Check their details and send your request to operations.', ['count' => (string) $own->pluck('passport_no')->unique()->count()], $url);
        }

        $this->notify->tell($this->notify->everyone(Role::Reviewer), 'Pilgrims listed by two offices: :count. They wait until an office sends its request.', ['count' => (string) $rows->pluck('passport_no')->unique()->count()], $url);
    }

    /**
     * One office took the person off, or the passport number was corrected. There is nothing left to decide.
     *
     * @param  Collection<int, string>  $passports
     */
    private function closeRequests(Collection $passports): void
    {
        $open = ChangeRequest::where('kind', ChangeKind::Claim)->whereIn('status', ChangeRequest::UNANSWERED)->whereIn('changes->passport_no', $passports)->get();

        foreach ($open as $request) {
            $keeps = ImportRecord::where('office_id', $request->office_id)->where('passport_no', $request->changes['passport_no'])
                ->whereNull('removed_reason')->whereRelation('import', 'is_current', true)->exists();
            $request->forceFill([
                'status' => $keeps ? ChangeRequest::AGREED : ChangeRequest::DECLINED,
                'answer_reason' => 'This passport is no longer listed by two offices.', 'answered_at' => now(),
            ])->save();
        }
    }
}
