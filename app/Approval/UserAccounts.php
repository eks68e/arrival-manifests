<?php

namespace App\Approval;

use App\Enums\DecisionAction;
use App\Enums\Role;
use App\Models\Office;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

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
    public function create(#[SensitiveParameter] array $values, User $by, string $reason): User
    {
        return DB::transaction(function () use ($values, $by, $reason) {
            $user = (new User)->forceFill($this->withUsername($values));
            $user->save();
            $this->log->record(DecisionAction::UserCreated, $by, $reason, details: $this->compare([], $this->describe($user)));
            $this->tellAdministrators(':by created the account :user.', $user, $by, $reason);

            return $user;
        });
    }

    /**
     * Change an account, except your own. An empty password keeps the old one.
     *
     * @param  array<string, mixed>  $values
     */
    public function change(User $user, #[SensitiveParameter] array $values, User $by, string $reason): void
    {
        if ($user->is($by)) {
            throw new NotAllowedNow(__('You cannot change your own account here. Ask another administrator.'));
        }

        DB::transaction(function () use ($user, $values, $by, $reason) {
            $before = $this->describe($user);
            $newPassword = ! empty($values['password']);
            $user->forceFill(array_diff_key($this->withUsername($values, $user), $newPassword ? [] : ['password' => 1]))->save();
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

    /** A new password for somebody who forgot it. Nothing else about the account changes. */
    public function setPassword(User $user, #[SensitiveParameter] string $password, User $by, string $reason): void
    {
        if ($user->is($by)) {
            throw new NotAllowedNow(__('You cannot change your own account here. Ask another administrator.'));
        }

        DB::transaction(function () use ($user, $password, $by, $reason) {
            $user->update(['password' => $password]);
            $this->endOtherSessions($user);
            $this->log->record(DecisionAction::UserChanged, $by, $reason, details: [['field' => 'user', 'old' => null, 'new' => $user->username], ['field' => 'password', 'old' => null, 'new' => 'changed']]);
            $this->tellAdministrators(':by changed the account :user.', $user, $by, $reason);
        });
    }

    /** The only thing people may change on their own account. */
    public function changeOwnPassword(User $user, #[SensitiveParameter] string $password, string $currentSession): void
    {
        DB::transaction(function () use ($user, $password, $currentSession) {
            $user->update(['password' => $password]);
            $this->endOtherSessions($user, $currentSession);
            $this->log->record(DecisionAction::PasswordChanged, $user);
        });
    }

    /**
     * Build the username from the role, name and center. Two people can never have the same one.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function withUsername(array $values, ?User $user = null): array
    {
        $username = self::username($values['role'], $values['handle'], Office::find($values['office_id']));

        if (User::where('username', $username)->whereKeyNot($user?->id)->exists()) {
            throw ValidationException::withMessages(['handle' => __('The username :username is already used. Choose another name.', ['username' => $username])]);
        }

        return ['username' => $username] + array_diff_key($values, ['handle' => 1]);
    }

    /** Someone who knew the old password must not stay logged in. This works at once for sessions in the database, AuthenticateSession for all others. */
    private function endOtherSessions(User $user, ?string $except = null): void
    {
        if (config('session.driver') === 'database') {
            DB::table(config('session.table'))->where('user_id', $user->id)->when($except, fn ($query) => $query->where('id', '!=', $except))->delete();
        }
    }

    /** The other administrators see every change to an account. */
    private function tellAdministrators(string $title, User $user, User $by, string $reason): void
    {
        $others = $this->notify->everyone(Role::Administrator)->reject(fn (User $admin) => $admin->is($by));
        $this->notify->tell($others, $title, ['by' => $by->username, 'user' => $user->username], route('users.index', absolute: false), $reason);
    }

    /**
     * The account as it is written in the decisions. The password is never part of it.
     *
     * @return array<string, ?string>
     */
    private function describe(User $user): array
    {
        return ['username' => $user->username, 'user_name' => $user->name, 'role' => $user->role->value, 'office' => $user->office?->code, 'account' => $user->is_active ? 'active' : 'stopped'];
    }

    /**
     * Only what is different.
     *
     * @param  array<string, ?string>  $before
     * @param  array<string, ?string>  $after
     * @return list<array{field: string, old: ?string, new: ?string}>
     */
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
