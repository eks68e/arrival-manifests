<?php

namespace App\Models;

use App\Audit\RecordAudit;
use App\Enums\DecisionAction;
use App\Enums\Role;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

#[Fillable([
    'user_id', 'user_name', 'user_role', 'action', 'office_id', 'manifest_import_id', 'import_record_id', 'reason', 'details', 'created_at',
])]
class Decision extends Model
{
    protected $casts = ['action' => DecisionAction::class, 'user_role' => Role::class, 'details' => 'array', 'created_at' => 'datetime'];

    public $timestamps = false;

    /** The history is only written, never rewritten. */
    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('A recorded decision cannot be changed.'));
        static::deleting(fn () => throw new LogicException('A recorded decision cannot be deleted.'));
    }

    /**
     * The office that can read this decision. Empty when no office may.
     *
     * @return BelongsTo<Office, $this>
     */
    public function office(): BelongsTo
    {
        return $this->belongsTo(Office::class);
    }

    /**
     * The person it was about, if it was about one.
     *
     * @return BelongsTo<ImportRecord, $this>
     */
    public function record(): BelongsTo
    {
        return $this->belongsTo(ImportRecord::class, 'import_record_id');
    }

    /**
     * The list it was about, if it was about one.
     *
     * @return BelongsTo<ManifestImport, $this>
     */
    public function import(): BelongsTo
    {
        return $this->belongsTo(ManifestImport::class, 'manifest_import_id');
    }

    /** @return list<array{label: string, old: ?string, new: ?string}> the details in the reader's language */
    public function explained(): array
    {
        $labels = RecordAudit::labels() + [
            'file' => __('File'), 'user' => __('User'), 'user_name' => __('Name'), 'username' => __('Username'), 'assigned_to' => __('Given to'), 'role' => __('Role'),
            'arrival_date' => __('Arrival day'), 'arrival_time' => __('Arrival time'), 'office' => __('Office'), 'account' => __('Account'), 'password' => __('Password'),
        ];
        $value = fn (string $field, ?string $value) => match ($field) {
            'role' => $value ? Role::from($value)->label() : null,
            'account' => $value === null ? null : ($value === 'active' ? __('Active') : __('Stopped')),
            'password' => $value ? __('Changed') : null,
            'passport_confirmed' => $value ? __('Yes') : null,
            default => $value,
        };

        return array_map(fn (array $detail) => [
            'label' => $labels[$detail['field']] ?? $detail['field'],
            'old' => $value($detail['field'], $detail['old']),
            'new' => $value($detail['field'], $detail['new']),
        ], $this->details ?? []);
    }

    /**
     * Offices see decisions about their own list, operations about all lists, administrators about users.
     * Both of the last two see a new office: operations adds it, and an administrator gives it its accounts.
     *
     * @param  Builder<Decision>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        match ($user->role) {
            Role::DataEntry, Role::Supervisor => $query->where('office_id', $user->office_id),
            Role::Reviewer => $query->whereNotIn('action', DecisionAction::ABOUT_USERS),
            Role::Administrator => $query->whereIn('action', [...DecisionAction::ABOUT_USERS, DecisionAction::OfficeCreated]),
            default => $query->whereRaw('1 = 0'),
        };
    }
}
