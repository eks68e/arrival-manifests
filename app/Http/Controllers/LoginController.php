<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use SensitiveParameter;

class LoginController extends Controller
{
    private const MAX_ATTEMPTS = 5;

    /** One address may try many names, because an office shares one. This stops it from trying one password on all of them. */
    private const MAX_FROM_ONE_ADDRESS = 30;

    /** The login page. */
    public function show(): View
    {
        return view('login');
    }

    /** Log in. Five wrong tries lock the name for a minute, and the message never says which part was wrong. */
    public function store(#[SensitiveParameter] Request $request): RedirectResponse
    {
        $data = $request->validate(['username' => ['required', 'string', 'max:200'], 'password' => ['required', 'string']]);
        $key = 'login:'.mb_strtolower($data['username']).'|'.$request->ip();

        $address = 'login-from:'.$request->ip();

        foreach ([$key => self::MAX_ATTEMPTS, $address => self::MAX_FROM_ONE_ADDRESS] as $limit => $most) {
            if (RateLimiter::tooManyAttempts($limit, $most)) {
                Log::warning('Login locked.', ['ip' => $request->ip(), 'whole_address' => $limit === $address]);
                throw ValidationException::withMessages(['username' => __('Too many attempts. Try again in :seconds seconds.', ['seconds' => RateLimiter::availableIn($limit)])]);
            }
        }

        // Older accounts can still use their email.
        $field = str_contains($data['username'], '@') ? 'email' : 'username';

        if (! Auth::attempt([$field => mb_strtolower(trim($data['username'])), 'password' => $data['password'], 'is_active' => true])) {
            RateLimiter::hit($key);
            RateLimiter::hit($address);
            // Never what was typed: people type their password in the wrong box.
            Log::warning('Login failed.', ['ip' => $request->ip(), 'account' => User::where($field, mb_strtolower(trim($data['username'])))->value('id')]);
            throw ValidationException::withMessages(['username' => __('The username or password is not right.')]);
        }

        RateLimiter::clear($key);
        $request->session()->regenerate();
        Log::info('Logged in.', ['account' => Auth::id(), 'ip' => $request->ip()]);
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
