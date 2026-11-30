<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\StoreSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    private const MAX_ATTEMPTS = 5;

    public function __construct(private readonly AuditLogger $audit, private readonly StoreSettings $settings) {}

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email', 'max:150'],
            'password' => ['required', 'string', 'max:200'],
        ]);

        $key = 'login:'.Str::lower($credentials['email']).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            return response()->json([
                'message' => 'Too many sign-in attempts. Try again in '.RateLimiter::availableIn($key).' seconds.',
            ], 429);
        }

        if (! Auth::guard('web')->attempt($credentials + ['is_active' => true], $request->boolean('remember'))) {
            RateLimiter::hit($key, 60);
            $this->audit->log('auth.failed', "Failed sign-in for {$credentials['email']}");

            throw ValidationException::withMessages(['email' => 'These credentials do not match an active account.']);
        }

        RateLimiter::clear($key);

        if ($request->hasSession()) {
            // Prevents session fixation.
            $request->session()->regenerate();
        }

        /** @var User $user */
        $user = Auth::guard('web')->user();
        $user->forceFill(['last_login_at' => now()])->saveQuietly();
        $this->audit->log('auth.login', "{$user->name} signed in", $user, userId: $user->id);

        return response()->json($this->payload($user));
    }

    public function me(Request $request)
    {
        return response()->json($this->payload($request->user()));
    }

    public function logout(Request $request)
    {
        $user = $request->user();
        $this->audit->log('auth.logout', "{$user->name} signed out", $user);

        Auth::guard('web')->logout();

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->noContent();
    }

    public function updatePassword(Request $request)
    {
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'confirmed', 'different:current_password', Password::defaults()],
        ]);

        $user = $request->user();

        if (! Hash::check($data['current_password'], $user->password)) {
            throw ValidationException::withMessages(['current_password' => 'The current password is incorrect.']);
        }

        $user->update(['password' => $data['password']]);

        if ($request->hasSession()) {
            DB::table('sessions')->where('user_id', $user->id)->where('id', '!=', $request->session()->getId())->delete();
            $request->session()->regenerate();
        }

        $this->audit->log('user.password_changed', "{$user->name} changed their password", $user);

        return response()->json(['message' => 'Password updated.']);
    }

    private function payload(User $user): array
    {
        $user->loadMissing('role');

        return [
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role->only(['name', 'slug']),
                'max_discount_percent' => $user->isAdmin() ? 100 : (float) $user->role->max_discount_percent,
                'permissions' => $user->permissionSlugs(),
            ],
            'settings' => $this->settings->all(),
            'options' => ['id_types' => config('vshop.id_types'), 'timezone' => config('app.timezone')],
        ];
    }
}
