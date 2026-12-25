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
use Illuminate\View\View;

class UserController extends Controller
{
    /** All accounts, with filters. */
    public function index(Request $request): View
    {
        Gate::authorize('manage-users');
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'role' => ['nullable', Rule::enum(Role::class)], 'office' => ['nullable', 'exists:offices,id']]);

        return view('users.index', [
            'users' => User::with('office')
                ->when($filters['q'] ?? null, fn ($query, $q) => $query->where(fn ($w) => $w->whereLike('username', "%{$q}%")->orWhereLike('name', "%{$q}%")))
                ->when($filters['role'] ?? null, fn ($query, $role) => $query->where('role', $role))
                ->when($filters['office'] ?? null, fn ($query, $office) => $query->where('office_id', $office))
                ->orderBy('office_id')->orderBy('role')->paginate(30)->withQueryString(),
            'filters' => $filters,
            'roles' => Role::cases(),
            'offices' => Office::orderBy('number')->get(),
        ]);
    }

    /** An empty form. */
    public function create(): View
    {
        Gate::authorize('manage-users');

        return $this->form(new User);
    }

    /** The form of an existing account. */
    public function edit(User $user): View
    {
        Gate::authorize('manage-users');

        return $this->form($user);
    }

    /** Create an account. There is no public registration: only an administrator can do this. */
    public function store(Request $request, UserAccounts $accounts): RedirectResponse
    {
        Gate::authorize('manage-users');
        $accounts->create($this->values($request), $request->user(), $this->reason($request));

        return redirect()->route('users.index')->with('message', __('The user was created.'));
    }

    /** Change an account. Accounts are stopped, never deleted, because decisions refer to them. */
    public function update(Request $request, User $user, UserAccounts $accounts): RedirectResponse
    {
        Gate::authorize('manage-users');
        $accounts->change($user, $this->values($request, $user), $request->user(), $this->reason($request));

        return redirect()->route('users.index')->with('message', __('The user was changed.'));
    }

    /** The same form for a new and an existing account. */
    private function form(User $user): View
    {
        return view('users.form', ['user' => $user, 'roles' => Role::cases(), 'offices' => Office::orderBy('number')->get()]);
    }

    /**
     * Check the form. Only office roles get an office.
     *
     * @return array<string, mixed>
     */
    private function values(Request $request, ?User $user = null): array
    {
        $values = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'handle' => ['required', 'string', 'regex:/^[a-z]{2,20}$/'],
            'password' => [$user ? 'nullable' : 'required', 'string', UserAccounts::passwordRule()],
            'role' => ['required', Rule::enum(Role::class)],
            'office_id' => ['nullable', 'exists:offices,id'],
        ]);
        $needsOffice = Role::from($values['role'])->belongsToOffice();

        if ($needsOffice) {
            $request->validate(['office_id' => ['required']]);
        }

        // Operations and administrators never belong to an office, whatever the form says.
        return ['role' => Role::from($values['role']), 'password' => $values['password'] ?? null, 'office_id' => $needsOffice ? (int) $values['office_id'] : null, 'is_active' => $user ? $request->boolean('is_active') : true] + $values;
    }
}
