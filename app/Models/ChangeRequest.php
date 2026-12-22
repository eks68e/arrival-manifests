<?php

namespace App\Models;

use App\Enums\ChangeKind;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChangeRequest extends Model
{
    use BelongsToOffice;

    public const OPEN = 'open';

    public const AGREED = 'agreed';

    public const DECLINED = 'declined';

    protected $guarded = [];

    protected $casts = ['kind' => ChangeKind::class, 'changes' => 'array', 'answered_at' => 'datetime'];

    public function import(): BelongsTo
    {
        return $this->belongsTo(ManifestImport::class, 'manifest_import_id');
    }

    public function record(): BelongsTo
    {
        return $this->belongsTo(ImportRecord::class, 'import_record_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function answerer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'answered_by');
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::AGREED => __('Agreed'),
            self::DECLINED => __('Declined'),
            default => __('Waiting for operations'),
        };
    }
}
