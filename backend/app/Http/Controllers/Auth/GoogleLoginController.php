<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use GuzzleHttp\Exception\ClientException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;

class GoogleLoginController extends Controller
{
    public function redirect(): RedirectResponse
    {
        return Socialite::driver('google')->redirect();
    }

    public function callback(Request $request): RedirectResponse
    {
        if ($request->has('error') || ! is_string($request->query('code')) || $request->query('code') === '') {
            $request->session()->forget('state');
            abort(403);
        }

        try {
            $googleUser = Socialite::driver('google')->user();
        } catch (InvalidStateException) {
            abort(403);
        } catch (ClientException $exception) {
            $response = $exception->getResponse();
            $error = json_decode((string) $response->getBody(), true);
            // User authorization failures are 403; configuration and upstream failures still propagate.
            if (in_array($response->getStatusCode(), [400, 401, 403], true)
                && in_array($error['error'] ?? null, ['invalid_grant', 'invalid_token', 'access_denied'], true)) {
                abort(403);
            }

            throw $exception;
        }

        $sub = $googleUser->getId();
        abort_unless(is_string($sub) && $sub !== '', 403);

        $user = User::query()->where('google_sub', $sub)->first();
        if ($user === null) {
            try {
                $user = DB::transaction(function () use ($sub) {
                    $now = now()->startOfSecond();
                    $user = User::query()->create([
                        'google_sub' => $sub,
                        'created_at' => $now,
                        'last_sync_time' => $now,
                    ]);
                    $user->homeState()->create(['slot1' => null, 'slot2' => null, 'slot3' => null, 'slot4' => null]);

                    return $user;
                });
            } catch (UniqueConstraintViolationException $exception) {
                // Locking read sees a concurrently committed registration even under REPEATABLE READ.
                // Only a duplicate users insert can be the google_sub registration race.
                if (! str_starts_with(strtolower($exception->getSql()), 'insert into `users`')
                    || ! str_contains($exception->errorInfo[2] ?? '', 'users_google_sub_unique')) {
                    throw $exception;
                }
                $user = User::query()->where('google_sub', $sub)->lockForUpdate()->first();
                if ($user === null) {
                    throw $exception;
                }
            }
        }

        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        return redirect()->away(rtrim(config('cors.allowed_origins')[0], '/').'/');
    }
}
