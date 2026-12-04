<?php

namespace App\Http\Controllers;

use App\Http\Requests\LoginRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;

class LoginController extends Controller
{
    /* Guessing is slowed down: 5 wrong tries for a name lock that name, 20 from one address lock
       that address, each for 15 minutes. The answer never says which of these happened. */
    private const NAME_LIMIT = 5;

    private const ADDRESS_LIMIT = 20;

    private const SECONDS = 15 * 60;

    private const WRONG = 'Wrong username or password.';

    public function show(): View
    {
        return view('admin.login', ['error' => null]);
    }

    public function store(LoginRequest $request): RedirectResponse|Response
    {
        $name = $request->validated('username');
        $nameKey = "login:name:$name";
        $addressKey = "login:address:{$request->ip()}";

        if (RateLimiter::attempts("$nameKey:locked") || RateLimiter::attempts("$addressKey:locked")) {
            return $this->refuse('locked', $request);
        }

        /* Only a name cms:user could have made is looked up. The database also treats full-width,
           accented and invisible characters as the plain name, and each such spelling would get
           its own five tries. */
        $possible = preg_match(User::NAME_PATTERN, $name) === 1;

        if ($possible && Auth::attempt(['username' => $name, 'password' => $request->validated('password')])) {
            RateLimiter::clear($nameKey);
            $request->session()->regenerate();

            return redirect()->intended('/admin');
        }

        $this->count($addressKey, self::ADDRESS_LIMIT);
        // Only names that exist are counted, so nobody can fill the cache with made-up ones.
        if ($possible && Auth::getProvider()->retrieveByCredentials(['username' => $name])) {
            $this->count($nameKey, self::NAME_LIMIT);
        }

        return $this->refuse('wrong', $request);
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/admin/login');
    }

    private function count(string $key, int $limit): void
    {
        if (RateLimiter::hit($key, self::SECONDS) >= $limit) {
            RateLimiter::hit("$key:locked", self::SECONDS); // the full time, from the last wrong guess
            RateLimiter::clear($key);
        }
    }

    private function refuse(string $why, Request $request): Response
    {
        Log::warning('CMS sign-in refused', ['reason' => $why, 'address' => $request->ip()]);

        return response()->view('admin.login', ['error' => self::WRONG], 401);
    }
}
