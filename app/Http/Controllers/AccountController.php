<?php

namespace App\Http\Controllers;

use App\Approval\UserAccounts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** People see their own account here, but can change only the password. */
class AccountController extends Controller
{
    /** Your own account. Everything except the password is only shown. */
    public function edit(Request $request): View
    {
        return view('account', ['user' => $request->user()->load('office')]);
    }

    /** Change your own password, after giving the current one. */
    public function update(Request $request, UserAccounts $accounts): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'string', 'confirmed', 'different:current_password', UserAccounts::passwordRule()],
        ]);
        $accounts->changeOwnPassword($request->user(), $data['password'], $request->session()->getId());

        return back()->with('message', __('Your password was changed. Other devices were logged out.'));
    }
}
