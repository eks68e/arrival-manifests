<?php

namespace App\Http\Controllers;

use App\Approval\UserAccounts;
use App\Enums\Role;
use App\Models\Office;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(): View
    {
        Gate::authorize('manage-users');

        return view('users.index', ['users' => User::with('office')->orderBy('id')->get()]);
    }

    public function create(): View
    {
        Gate::authorize('manage-users');

        return $this->form(new User);
    }

    public function edit(User $user): View
    {
        Gate::authorize('manage-users');

        return $this->form($user);
    }

    public function store(Request $request, UserAccounts $accounts): RedirectResponse
    {
        Gate::authorize('manage-users');
        $accounts->create($this->values($request), $request->user(), $this->reason($request));

        return redirect()->route('users.index')->with('message', __('The user was created.'));
    }

    public function update(Request $request, User $user, UserAccounts $accounts): RedirectResponse
    {
        Gate::authorize('manage-users');
        $accounts->change($user, $this->values($request, $user), $request->user(), $this->reason($request));

        return redirect()->route('users.index')->with('message', __('The user was changed.'));
    }

    private function form(User $user): View
    {
        return view('users.form', ['user' => $user, 'roles' => Role::cases(), 'offices' => Office::orderBy('id')->get()]);
    }

    private function values(Request $request, ?User $user = null): array
    {
        $values = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:200', Rule::unique('users')->ignore($user)],
            'password' => [$user ? 'nullable' : 'required', 'string', Password::min(10)],
            'role' => ['required', Rule::enum(Role::class)],
            'office_id' => ['nullable', 'exists:offices,id'],
        ]);
        $needsOffice = Role::from($values['role'])->belongsToOffice();

        if ($needsOffice) {
            $request->validate(['office_id' => ['required']]);
        }

        // Operations and administrators never belong to an office, whatever the form says.
        return ['office_id' => $needsOffice ? $values['office_id'] : null, 'is_active' => $user ? $request->boolean('is_active') : true] + $values;
    }
}
