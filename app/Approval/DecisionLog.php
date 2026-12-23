<?php

namespace App\Approval;

use App\Enums\DecisionAction;
use App\Models\Decision;
use App\Models\ImportRecord;
use App\Models\ManifestImport;
use App\Models\User;

/** The one place that writes decisions. Call it inside the transaction that makes the change. */
class DecisionLog
{
    /** @param list<array{field: string, old: mixed, new: mixed}> $details */
    public function record(DecisionAction $action, ?User $by, ?string $reason = null, ?ManifestImport $list = null, ?ImportRecord $record = null, array $details = [], ?int $officeId = null): Decision
    {
        return Decision::create([
            'user_id' => $by?->id,
            'user_name' => $by->username ?? 'Command line',
            'user_role' => $by?->role,
            'action' => $action,
            'office_id' => $officeId ?? $list?->office_id,
            'manifest_import_id' => $list?->id,
            'import_record_id' => $record?->id,
            'reason' => $reason,
            'details' => $details ?: null,
            'created_at' => now(),
        ]);
    }
}
