<?php

namespace App\Approval;

use App\Enums\DecisionAction;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class UserAccounts
{
    public function __construct(private readonly DecisionLog $log) {}

    public function create(array $values, User $by, string $reason): User
    {
        return DB::transaction(function () use ($values, $by, $reason) {
            $user = User::create($values);
            $this->log->record(DecisionAction::UserCreated, $by, $reason, details: $this->compare([], $this->describe($user)));

            return $user;
        });
    }

    public function change(User $user, array $values, User $by, string $reason): void
    {
        if ($user->is($by)) {
            throw new NotAllowedNow(__('You cannot change your own account. Ask another administrator.'));
        }

        DB::transaction(function () use ($user, $values, $by, $reason) {
            $before = $this->describe($user);
            $user->fill(array_filter($values, fn ($value, $key) => $key !== 'password' || $value !== null, ARRAY_FILTER_USE_BOTH))->save();
            $user->unsetRelation('office');
            $details = $this->compare($before, $this->describe($user));

            // The password itself is never recorded, only that it was changed.
            if (! empty($values['password'])) {
                $details[] = ['field' => 'password', 'old' => null, 'new' => 'changed'];
            }

            array_unshift($details, ['field' => 'user', 'old' => null, 'new' => $user->name]);
            $this->log->record(DecisionAction::UserChanged, $by, $reason, details: $details);
        });
    }

    private function describe(User $user): array
    {
        return ['user_name' => $user->name, 'role' => $user->role->value, 'office' => $user->office?->code, 'account' => $user->is_active ? 'active' : 'stopped'];
    }

    private function compare(array $before, array $after): array
    {
        $details = [];
        foreach ($after as $field => $value) {
            if (($before[$field] ?? null) !== $value) {
                $details[] = ['field' => $field, 'old' => $before[$field] ?? null, 'new' => $value];
            }
        }

        return $details;
    }
}
