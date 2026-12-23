<?php

namespace App\Http\Controllers;

use App\Approval\PasswordRequests;
use App\Approval\UserAccounts;
use App\Enums\Role;
use App\Models\PasswordRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PasswordRequestController extends Controller
{
    /** The form for somebody who cannot log in. */
    public function create(): View
    {
        return view('forgot-password', ['roles' => Role::cases()]);
    }

    /** The answer is always the same, so a stranger cannot find out which accounts or centers exist. */
    public function store(Request $request, PasswordRequests $requests): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'role' => ['required', Rule::enum(Role::class)],
            'office_number' => ['nullable', 'integer', 'min:1', 'max:99999', Rule::requiredIf(fn () => Role::tryFrom((string) $request->string('role'))?->belongsToOffice() === true)],
        ]);
        $requests->ask(trim($data['name']), Role::from($data['role']), isset($data['office_number']) ? (int) $data['office_number'] : null);

        return redirect()->route('login')->with('message', __('Your request was sent to the administrator, who will contact you with a new password.'));
    }

    /** For administrators: the requests that wait, then the answered ones. */
    public function index(): View
    {
        Gate::authorize('manage-users');

        return view('password-requests', [
            'open' => PasswordRequest::with('office')->where('status', PasswordRequest::OPEN)->oldest('id')->get(),
            'answered' => PasswordRequest::with(['office', 'user', 'handler'])->where('status', '!=', PasswordRequest::OPEN)->latest('handled_at')->limit(20)->get(),
        ]);
    }

    /** Set the new password. Only an account with the role and center of the request can be chosen. */
    public function update(Request $request, PasswordRequest $passwordRequest, PasswordRequests $requests): RedirectResponse
    {
        Gate::authorize('manage-users');
        $data = $request->validate(['user_id' => ['required', 'integer'], 'password' => ['required', 'string', UserAccounts::passwordRule()]]);
        $user = $passwordRequest->accounts()->find($data['user_id'])
            ?? throw ValidationException::withMessages(['user_id' => __('This account does not have the role and center of the request.')]);
        $requests->setPassword($passwordRequest, $user, $data['password'], $request->user(), $this->reason($request));

        return back()->with('message', __('The new password of :user works now. Give it to the person yourself, for example by phone.', ['user' => $user->username]));
    }

    /** Close a request without changing anything. */
    public function decline(Request $request, PasswordRequest $passwordRequest, PasswordRequests $requests): RedirectResponse
    {
        Gate::authorize('manage-users');
        $requests->decline($passwordRequest, $request->user(), $this->reason($request));

        return back()->with('message', __('The request was declined. No password was changed.'));
    }
}
