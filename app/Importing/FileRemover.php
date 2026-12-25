<?php

namespace App\Importing;

use App\Approval\DecisionLog;
use App\Approval\ListWorkflow;
use App\Approval\Notifier;
use App\Enums\DecisionAction;
use App\Enums\Role;
use App\Models\ManifestImport;
use App\Models\Office;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Deletes a file that was uploaded by mistake. Its people disappear from every list, flight and report.
 * The file itself is kept and marked, because the history must still say what was uploaded and by whom.
 */
class FileRemover
{
    public function __construct(
        private readonly ManifestImporter $importer,
        private readonly ListReconciler $reconciler,
        private readonly ListWorkflow $workflow,
        private readonly DecisionLog $log,
        private readonly Notifier $notify,
    ) {}

    /** @return ManifestImport|null the earlier file that is the current list again, if there is one and it was asked for */
    public function remove(ManifestImport $list, User $by, string $reason, bool $restorePrevious): ?ManifestImport
    {
        return DB::transaction(function () use ($list, $by, $reason, $restorePrevious) {
            Office::whereKey($list->office_id)->lockForUpdate()->first(); // the same order as in ManifestImporter
            $list = ManifestImport::whereKey($list->id)->lockForUpdate()->firstOrFail();
            $this->workflow->assertEditable($list);
            $this->importer->closeRequests($list, $by, 'The file of the list this request was about was deleted.');

            $previous = $restorePrevious ? $this->previous($list) : null;
            $list->forceFill(['is_current' => false, 'withdrawn_at' => now()])->save();
            $previous?->forceFill(['is_current' => true])->save();

            // The other offices and the pilgrims change too: a passport may no longer be listed twice.
            $this->reconciler->run($list);

            $this->log->record(DecisionAction::FileDeleted, $by, $reason, $list, details: [['field' => 'file', 'old' => $list->filename, 'new' => $previous?->filename]]);
            $this->notify->tell($this->notify->office($list->office_id, Role::Supervisor), ':by deleted the file :file.', ['by' => $by->username, 'file' => $list->filename], route('imports.show', $list, absolute: false), $reason);

            return $previous;
        });
    }

    /** The file this one replaced. A deleted file never comes back. */
    public function previous(ManifestImport $list): ?ManifestImport
    {
        return ManifestImport::where('office_id', $list->office_id)->where('id', '<', $list->id)->whereNull('withdrawn_at')->latest('id')->first();
    }
}
