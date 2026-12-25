<?php

namespace App\Console\Commands;

use App\Enums\IssueCode;
use App\Enums\ListStage;
use App\Importing\ListReconciler;
use App\Importing\RowCleaner;
use App\Models\ImportRecord;
use App\Models\ManifestImport;
use App\Models\RecordIssue;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ApplyPassportRule extends Command
{
    protected $signature = 'manifests:apply-passport-rule';

    protected $description = 'Check the passports on the current lists again after the rule about their validity has changed';

    /** Everything else stays: what people corrected, their decisions and the stage. An approved list is locked, so it is only named. */
    public function handle(ListReconciler $reconciler): int
    {
        $lists = ManifestImport::with('office')->where('is_current', true)->orderBy('office_id')->get();

        DB::transaction(function () use ($lists, $reconciler) {
            foreach ($lists as $list) {
                $tooSoon = $list->records()->with('group')->whereNotNull('group_id')->whereNotNull('passport_expires')->get()
                    ->filter(fn (ImportRecord $record) => $record->passport_expires < $record->group->passportValidUntil());

                if ($list->stage === ListStage::Approved) {
                    $this->warn("{$list->office->code}: approved, so nothing was changed. Confirmed people the rule would refuse: ".$tooSoon->filter(fn (ImportRecord $record) => $record->status->isConfirmed())->count());

                    continue;
                }

                RecordIssue::where('code', IssueCode::PassportExpired)->whereIn('import_record_id', $list->records()->select('id'))->delete();
                foreach ($tooSoon as $record) {
                    $record->issues()->create(['scope' => RecordIssue::RECORD] + RowCleaner::expiresTooSoon($record->group, $record->passport_expires));
                }
                $this->line("{$list->office->code}: {$tooSoon->count()} passports are not valid long enough.");
            }

            $lists->isEmpty() || $reconciler->run($lists->first(), everyOffice: true);
        });

        return self::SUCCESS;
    }
}
