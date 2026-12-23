<?php

namespace App\Approval;

use App\Enums\DecisionAction;
use App\Enums\Role;
use App\Models\Office;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class UserAccounts
{
    public function __construct(private readonly DecisionLog $log, private readonly Notifier $notify) {}

    /** The same rule for everyone, whoever sets the password. */
    public static function passwordRule(): Password
    {
        return Password::min(10)->letters()->numbers();
    }

    /** op-eyad, sp-eyad-1, de-elyas-2: the role, the name and the number of the center. */
    public static function username(Role $role, string $handle, ?Office $office): string
    {
        return implode('-', array_filter([$role->prefix(), $handle, $role->belongsToOffice() ? $office?->number : null]));
    }

    /** @param array{name: string, handle: string, role: Role, office_id: ?int, password: ?string, is_active: bool} $values */
    public function create(array $values, User $by, string $reason): User
    {
        return DB::transaction(function () use ($values, $by, $reason) {
            $user = User::create($this->withUsername($values));
            $this->log->record(DecisionAction::UserCreated, $by, $reason, details: $this->compare([], $this->describe($user)));
            $this->tellAdministrators(':by created the account :user.', $user, $by, $reason);

            return $user;
        });
    }

    public function change(User $user, array $values, User $by, string $reason): void
    {
        if ($user->is($by)) {
            throw new NotAllowedNow(__('You cannot change your own account here. Ask another administrator.'));
        }

        DB::transaction(function () use ($user, $values, $by, $reason) {
            $before = $this->describe($user);
            $newPassword = ! empty($values['password']);
            $user->fill(array_diff_key($this->withUsername($values, $user), $newPassword ? [] : ['password' => 1]))->save();
            $user->unsetRelation('office');
            $details = $this->compare($before, $this->describe($user));

            // The password itself is never recorded, only that it was changed.
            if ($newPassword) {
                $details[] = ['field' => 'password', 'old' => null, 'new' => 'changed'];
                $this->endOtherSessions($user);
            }

            array_unshift($details, ['field' => 'user', 'old' => null, 'new' => $user->username]);
            $this->log->record(DecisionAction::UserChanged, $by, $reason, details: $details);
            $this->tellAdministrators(':by changed the account :user.', $user, $by, $reason);
        });
    }

    /** The only thing people may change on their own account. */
    public function changeOwnPassword(User $user, string $password, string $currentSession): void
    {
        DB::transaction(function () use ($user, $password, $currentSession) {
            $user->update(['password' => $password]);
            $this->endOtherSessions($user, $currentSession);
            $this->log->record(DecisionAction::PasswordChanged, $user);
        });
    }

    private function withUsername(array $values, ?User $user = null): array
    {
        $username = self::username($values['role'], $values['handle'], Office::find($values['office_id']));

        if (User::where('username', $username)->whereKeyNot($user?->id)->exists()) {
            throw ValidationException::withMessages(['handle' => __('The username :username is already used. Choose another name.', ['username' => $username])]);
        }

        return ['username' => $username] + array_diff_key($values, ['handle' => 1]);
    }

    /** Someone who knew the old password must not stay logged in. */
    private function endOtherSessions(User $user, ?string $except = null): void
    {
        if (config('session.driver') === 'database') {
            DB::table(config('session.table'))->where('user_id', $user->id)->when($except, fn ($query) => $query->where('id', '!=', $except))->delete();
        }
    }

    private function tellAdministrators(string $title, User $user, User $by, string $reason): void
    {
        $others = $this->notify->everyone(Role::Administrator)->reject(fn (User $admin) => $admin->is($by));
        $this->notify->tell($others, $title, ['by' => $by->username, 'user' => $user->username], route('users.index', absolute: false), $reason);
    }

    private function describe(User $user): array
    {
        return ['username' => $user->username, 'user_name' => $user->name, 'role' => $user->role->value, 'office' => $user->office?->code, 'account' => $user->is_active ? 'active' : 'stopped'];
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
