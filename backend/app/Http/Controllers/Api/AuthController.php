<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ForgotPasswordRequest;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Http\Requests\ResendCodeRequest;
use App\Http\Requests\ResetPasswordRequest;
use App\Http\Requests\VerifyEmailRequest;
use App\Models\Role;
use App\Models\Turf;
use App\Models\User;
use App\Services\TrackedMail;
use App\Services\GoogleIdentity;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    // Wrong guesses allowed per code, counted per account so new IP addresses gain nothing.
    private const MAX_CODE_ATTEMPTS = 5;

    private const MAX_CODE_EMAILS_PER_HOUR = 5;

    public function googleNonce(Request $request, GoogleIdentity $google): JsonResponse
    {
        return response()->json(['nonce' => $google->nonce($request)]);
    }

    public function google(Request $request, GoogleIdentity $google): JsonResponse
    {
        $claims = $google->verify($request);
        $user = DB::transaction(function () use ($claims) {
            $hash = GoogleIdentity::subjectHash($claims['sub']);
            $user = User::with('role')->where('google_subject_hash', $hash)->lockForUpdate()->first();
            if ($user) return $user;

            $user = User::with('role')->whereEmail($claims['email'])->lockForUpdate()->first();
            if (! $user) return null;
            abort_unless($user->email_verified_at, 403, 'Verify your SportEvo email before signing in.');
            abort_unless($claims['email_authoritative'], 409, 'Sign in with your password, then connect Google from My Profile.');
            abort_if($user->google_subject_hash, 409, 'This account is already connected to a different Google account. Sign in with your password.');
            $user->forceFill(['google_subject' => $claims['sub'], 'google_subject_hash' => $hash])->save();
            \App\Services\ActivityLog::record('auth.google_automatically_connected', ['user_id' => $user->id]);
            return $user;
        });
        if ($user) {
            abort_unless($user->email_verified_at, 403, 'Verify your SportEvo email before signing in.');
            $request->session()->forget('google_registration');
            $this->startStatefulSession($request, $user);
            return response()->json(['user' => $this->userPayload($user), ...$this->sessionPayload($request)]);
        }
        $request->session()->put('google_registration', Crypt::encryptString(json_encode($claims + ['expires' => time() + 600], JSON_THROW_ON_ERROR)));
        return response()->json(['requires_registration' => true, 'email' => $claims['email'], 'name' => $claims['name']]);
    }

    public function googleRegister(Request $request): JsonResponse
    {
        $data = $request->validate(['phone' => ['required', 'string', 'min:7', 'max:20'], 'role' => ['required', 'in:user,turf']]);
        try {
            $sealed = $request->hasSession() ? $request->session()->get('google_registration') : null;
            $claims = $sealed ? json_decode(Crypt::decryptString($sealed), true, 8, JSON_THROW_ON_ERROR) : null;
        } catch (\Throwable $e) {
            $claims = null;
        }
        abort_unless($claims && $claims['expires'] > time(), 422, 'Google registration expired. Please sign in with Google again.');
        $user = DB::transaction(function () use ($claims, $data) {
            abort_if(User::whereEmail($claims['email'])->exists() || User::where('google_subject_hash', GoogleIdentity::subjectHash($claims['sub']))->exists(), 409, 'This account already exists. Please sign in.');
            $user = User::create(['name' => $claims['name'], 'email' => $claims['email'], 'phone' => $data['phone'],
                'password' => Hash::make(Str::random(64)), 'role_id' => Role::where('name', $data['role'])->firstOrFail()->id, 'email_verified_at' => now()]);
            $user->forceFill(['google_subject' => $claims['sub'], 'google_subject_hash' => GoogleIdentity::subjectHash($claims['sub'])])->save();
            return $user->fresh('role');
        });
        $request->session()->forget('google_registration');
        $this->startStatefulSession($request, $user);
        return response()->json(['user' => $this->userPayload($user), ...$this->sessionPayload($request)], 201);
    }

    public function googleLink(Request $request, GoogleIdentity $google): JsonResponse
    {
        $claims = $google->verify($request);
        $user = DB::transaction(function () use ($request, $claims) {
            $user = User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            abort_unless($user->email_verified_at && hash_equals(User::emailHash($user->email), User::emailHash($claims['email'])), 422, 'Choose the Google account matching your verified SportEvo email.');
            $hash = GoogleIdentity::subjectHash($claims['sub']);
            abort_if(($user->google_subject_hash && $user->google_subject_hash !== $hash) || User::where('google_subject_hash', $hash)->whereKeyNot($user->id)->exists(), 409, 'This Google account is already connected.');
            $user->forceFill(['google_subject' => $claims['sub'], 'google_subject_hash' => $hash])->save();
            return $user->load('role');
        });
        return response()->json(['message' => 'Google account connected.', 'user' => $this->userPayload($user)]);
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:255'],
            'phone' => ['required', 'string', 'min:7', 'max:20'],
        ]);
        $user = $request->user();
        $user->update($data);

        return response()->json(['message' => 'Profile updated.', 'user' => $this->userPayload($user->fresh('role'))]);
    }

    public function register(RegisterRequest $request): JsonResponse
    {
        $roleName = $request->input('role', 'user');
        $role = in_array($roleName, ['turf', 'user'])
            ? Role::where('name', $roleName)->first()
            : Role::where('name', 'user')->first();

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'phone' => $request->phone,
            'password' => Hash::make($request->password),
            'role_id' => $role?->id,
        ]);

        $this->issueVerificationCode($user);

        return response()->json([
            'message' => 'Registration successful. A 6-digit verification code was sent to your email.',
            'user' => $this->userPayload($user),
        ], 201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $user = User::with('role')->whereEmail($request->email)->first();

        if (! $user || ! Hash::check($request->password, $user->password)) {
            return response()->json(['message' => 'Invalid credentials.'], 401);
        }

        if (! $user->email_verified_at) {
            return response()->json([
                'message' => 'Please verify your email first. A verification code was sent to your email.',
                'email' => $user->email,
                'email_verified' => false,
            ], 403);
        }

        $token = $user->createToken('auth_token', [$user->role?->name], now()->addMinutes(45))->plainTextToken;

        $this->startStatefulSession($request, $user);

        return response()->json([
            'message' => 'Login successful.',
            'user' => $this->userPayload($user),
            'token' => $token,
            ...$this->sessionPayload($request),
        ]);
    }

    public function verifyEmail(VerifyEmailRequest $request): JsonResponse
    {
        // Returns the user or an error message: aborting inside the transaction would roll back the wrong-guess count.
        $result = DB::transaction(function () use ($request) {
            $user = User::with('role')->whereEmail($request->email)->lockForUpdate()->first();
            if (! $user || $user->email_verified_at || ! $user->verification_code ||
                ! $user->verification_code_expires_at || $user->verification_code_expires_at->isPast()) {
                return 'Invalid or expired verification code.';
            }
            if (! Hash::check($request->code, $user->verification_code)) {
                $attempts = $user->verification_code_attempts + 1;
                // The final wrong guess cancels the code; the customer must request a new one.
                $user->forceFill(['verification_code_attempts' => $attempts] + ($attempts >= self::MAX_CODE_ATTEMPTS
                    ? ['verification_code' => null, 'verification_code_expires_at' => null] : []))->save();

                return $attempts >= self::MAX_CODE_ATTEMPTS ? 'Too many wrong codes. Request a new verification code.' : 'Invalid or expired verification code.';
            }
            $user->update(['email_verified_at' => now(), 'verification_code' => null, 'verification_code_expires_at' => null, 'verification_code_attempts' => 0]);

            return $user;
        });
        abort_if(is_string($result), 422, $result);
        $user = $result;

        $token = $user->createToken('auth_token', [$user->role?->name], now()->addMinutes(45))->plainTextToken;

        $this->startStatefulSession($request, $user);

        return response()->json([
            'message' => 'Email verified successfully.',
            'user' => $this->userPayload($user),
            'token' => $token,
            ...$this->sessionPayload($request),
        ]);
    }

    public function resendCode(ResendCodeRequest $request): JsonResponse
    {
        $user = User::whereEmail($request->email)->first();

        if (! $user) {
            return response()->json(['message' => 'If that email exists, a code has been sent.'], 200);
        }

        if ($user->email_verified_at) {
            return response()->json(['message' => 'This email is already verified. You can sign in.'], 200);
        }

        $this->issueVerificationCode($user);

        return response()->json(['message' => 'A new 6-digit verification code was sent to your email.']);
    }

    public function forgotPassword(ForgotPasswordRequest $request): JsonResponse
    {
        $user = User::whereEmail($request->email)->first();

        if (! $user) {
            return response()->json(['message' => 'If that email exists, a reset code has been sent.'], 200);
        }

        $this->limitCodeEmails('reset', $user);
        $code = $this->generateCode();

        $user->update([
            'password_reset_code' => Hash::make($code),
            'password_reset_code_expires_at' => now()->addMinutes(10),
            'password_reset_code_attempts' => 0,
        ]);

        $this->sendMail(
            $user->email,
            'Your Password Reset Code',
            'Hello '.e($user->name).",<br><br>Use the code below to reset your SportEvo password. It expires in 10 minutes.<br><br><strong>{$code}</strong>",
            $code
        );

        return response()->json(['message' => 'A 6-digit reset code was sent to your email.']);
    }

    public function resetPassword(ResetPasswordRequest $request): JsonResponse
    {
        $error = DB::transaction(function () use ($request) {
            $user = User::whereEmail($request->email)->lockForUpdate()->first();
            if (! $user || ! $user->password_reset_code || ! $user->password_reset_code_expires_at || $user->password_reset_code_expires_at->isPast()) {
                return 'Invalid or expired reset code.';
            }
            if (! Hash::check($request->code, $user->password_reset_code)) {
                $attempts = $user->password_reset_code_attempts + 1;
                $user->forceFill(['password_reset_code_attempts' => $attempts] + ($attempts >= self::MAX_CODE_ATTEMPTS
                    ? ['password_reset_code' => null, 'password_reset_code_expires_at' => null] : []))->save();

                return $attempts >= self::MAX_CODE_ATTEMPTS ? 'Too many wrong codes. Request a new reset code.' : 'Invalid or expired reset code.';
            }
            $user->update([
                'password_reset_code_attempts' => 0,
                'password' => Hash::make($request->password),
                'password_reset_code' => null,
                'password_reset_code_expires_at' => null,
                'remember_token' => Str::random(60),
                'auth_version' => (int) $user->auth_version + 1,
            ]);
            $user->tokens()->delete();
            if (config('session.driver') === 'database') {
                DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
            }
            TrackedMail::send($user->email, 'SportEvo password changed', '<p>Your password was changed. All previous sessions have been revoked.</p>');

            return null;
        });
        abort_if($error !== null, 422, $error);
        if ($request->hasSession()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->json(['message' => 'Password reset successfully. You can now sign in.']);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['user' => $this->userPayload($request->user()), ...$this->sessionPayload($request)]);
    }

    /**
     * Owners must use the admin-managed complex deletion workflow.
     */
    public function destroyProfile(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_if(Turf::withTrashed()->where('turf_manager_id', $user->id)->exists(), 409, 'Complex owner accounts must be managed by an admin. Request complex deletion from your profile page.');

        if ($request->hasSession()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        $user->tokens()->delete();
        $user->delete();

        return response()->json(['message' => 'Your account has been deleted.']);
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($request->hasSession()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        $accessToken = $user?->currentAccessToken();
        if ($accessToken instanceof PersonalAccessToken) {
            $accessToken->delete();
        }

        return response()->json(['message' => 'Logged out successfully.']);
    }

    /**
     * Log the user into the session guard so SPA requests can be authenticated
     * through an HttpOnly session cookie (Sanctum stateful mode) instead of a
     * token readable by JavaScript.
     */
    private function startStatefulSession(Request $request, User $user): void
    {
        if (! $request->hasSession()) {
            return;
        }

        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        $request->session()->put('auth_version', (int) $user->auth_version);
        $request->session()->put('auth_last_activity_at', now()->timestamp);
        // First sign-in ever? Remembered for this session so a page refresh keeps the same greeting.
        $request->session()->put('first_login', $user->last_login_at === null);
        $user->forceFill(['last_login_at' => now()])->saveQuietly();
    }

    private function sessionPayload(Request $request): array
    {
        if (! $request->hasSession() || ! Auth::guard('web')->check()) {
            return [];
        }

        $expires = (int) $request->session()->get('auth_last_activity_at', now()->timestamp) + 45 * 60;

        return [
            'session_expires_at' => CarbonImmutable::createFromTimestampUTC($expires)->toIso8601String(),
            'session_idle_seconds_remaining' => max(0, $expires - now()->timestamp),
            'first_login' => (bool) $request->session()->get('first_login', false),
        ];
    }

    private function userPayload(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'role' => $user->role?->name,
            'role_id' => $user->role_id,
            'email_verified_at' => $user->email_verified_at,
            'google_connected' => (bool) $user->google_subject_hash,
            'needs_complex_registration' => $user->hasRole('turf') && ! Turf::withTrashed()->where('turf_manager_id', $user->id)->exists(),
        ];
    }

    private function generateCode(): string
    {
        return (string) random_int(100000, 999999);
    }

    /**
     * At most 5 code emails per account per hour, so an attacker cannot keep requesting
     * fresh codes (and fresh guesses) or flood the customer's inbox.
     */
    private function limitCodeEmails(string $type, User $user): void
    {
        $key = 'code-emails:'.$type.':'.$user->id;
        if (RateLimiter::tooManyAttempts($key, self::MAX_CODE_EMAILS_PER_HOUR)) {
            abort(429, 'Too many codes requested. Try again in '.max(1, (int) ceil(RateLimiter::availableIn($key) / 60)).' minutes.');
        }
        RateLimiter::hit($key, 3600);
    }

    private function issueVerificationCode(User $user): void
    {
        $this->limitCodeEmails('verify', $user);
        $code = $this->generateCode();

        $user->update([
            'verification_code' => Hash::make($code),
            'verification_code_expires_at' => now()->addMinutes(15),
            'verification_code_attempts' => 0,
        ]);

        $this->sendMail(
            $user->email,
            'Verify Your SportEvo Email',
            'Hello '.e($user->name).",<br><br>Your SportEvo verification code is:<br><br><strong style='font-size:24px'>{$code}</strong><br><br>This code expires in 15 minutes. If you didn't create this account, you can ignore this email.",
            $code
        );
    }

    private function sendMail(string $to, string $subject, string $body, ?string $devCode = null): void
    {
        TrackedMail::send($to, $subject, '<div style="font-family:Arial;padding:24px"><h2>SportEvo</h2><p>'.$body.'</p></div>');
    }
}
