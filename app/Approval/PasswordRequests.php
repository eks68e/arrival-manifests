<?php

namespace App\Approval;

use App\Enums\DecisionAction;
use App\Enums\Role;
use App\Models\PasswordRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use SensitiveParameter;

/** A forgotten password: anyone may ask, and an administrator checks who it is and sets a new one. */
class PasswordRequests
{
    public function __construct(
        private readonly UserAccounts $accounts,
        private readonly DecisionLog $log,
        private readonly Notifier $notify,
    ) {}

    /** Save the request and tell the administrators. The same request twice stays one. */
    public function ask(string $name, Role $role, ?int $officeNumber): void
    {
        $asked = ['name' => $name, 'role' => $role, 'office_number' => $role->belongsToOffice() ? $officeNumber : null];

        DB::transaction(function () use ($asked, $name) {
            if (PasswordRequest::where($asked)->where('status', PasswordRequest::OPEN)->exists()) {
                return;
            }

            PasswordRequest::create($asked + ['created_at' => now()]);
            $this->notify->tell($this->notify->everyone(Role::Administrator), ':name forgot the password and asks for a new one.', ['name' => $name], route('password-requests.index', absolute: false));
        });
    }

    /** Set a new password for the account the administrator chose. */
    public function setPassword(PasswordRequest $request, User $user, #[SensitiveParameter] string $password, User $by, string $reason): void
    {
        DB::transaction(function () use ($request, $user, $password, $by, $reason) {
            $this->answer($request, PasswordRequest::DONE, $by, $reason, $user);
            $this->accounts->setPassword($user, $password, $by, $reason);
        });
    }

    /** Refuse, for example when nobody at the center knows about the request. */
    public function decline(PasswordRequest $request, User $by, string $reason): void
    {
        DB::transaction(function () use ($request, $by, $reason) {
            $this->answer($request, PasswordRequest::DECLINED, $by, $reason);
            $this->log->record(DecisionAction::PasswordRequestDeclined, $by, $reason, details: [['field' => 'user_name', 'old' => null, 'new' => $request->name]]);
        });
    }

    /** Only if no other administrator answered in the meantime. */
    private function answer(PasswordRequest $request, string $status, User $by, string $reason, ?User $user = null): void
    {
        $values = ['status' => $status, 'user_id' => $user?->id, 'handled_by' => $by->id, 'answer_reason' => $reason, 'handled_at' => now()];

        if (PasswordRequest::whereKey($request->id)->where('status', PasswordRequest::OPEN)->update($values) !== 1) {
            throw new NotAllowedNow(__('This request was already answered.'));
        }
    }
}
