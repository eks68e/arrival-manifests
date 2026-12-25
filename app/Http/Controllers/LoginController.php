<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LoginController extends Controller
{
    private const MAX_ATTEMPTS = 5;

    /** The login page. */
    public function show(): View
    {
        return view('login');
    }

    /** Log in. Five wrong tries lock the name for a minute, and the message never says which part was wrong. */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['username' => ['required', 'string', 'max:200'], 'password' => ['required', 'string']]);
        $key = 'login:'.mb_strtolower($data['username']).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            throw ValidationException::withMessages(['username' => __('Too many attempts. Try again in :seconds seconds.', ['seconds' => RateLimiter::availableIn($key)])]);
        }

        // Older accounts can still use their email.
        $field = str_contains($data['username'], '@') ? 'email' : 'username';

        if (! Auth::attempt([$field => mb_strtolower(trim($data['username'])), 'password' => $data['password'], 'is_active' => true])) {
            RateLimiter::hit($key);
            throw ValidationException::withMessages(['username' => __('The username or password is not right.')]);
        }

        RateLimiter::clear($key);
        $request->session()->regenerate();
        $request->session()->flash('just_logged_in', true); // shows what is new, once

        return redirect()->intended('/');
    }

    /** Log out, and keep only the chosen language. */
    public function destroy(Request $request): RedirectResponse
    {
        $locale = $request->session()->get('locale');
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        $request->session()->put('locale', $locale);

        return redirect()->route('welcome');
    }
}
