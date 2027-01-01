<?php

namespace App\Http\Controllers;

use App\Http\Requests\AccountRequest;
use App\Http\Resources\AccountResource;
use App\Models\User;
use App\Services\SecurityAudit;
use Illuminate\Auth\Events\Verified;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AccountController
{
    private function start(Request $r, User $user): AccountResource
    {
        $r->session()->invalidate();
        Auth::guard('web')->login($user);
        $r->session()->regenerate();
        $r->session()->put('version', $user->session_version);

        return new AccountResource($user);
    }

    public function register(AccountRequest $r)
    {
        try {
            $user = DB::transaction(function () use ($r) {
                $user = new User($r->only('name', 'email'));
                $user->password = Hash::make($r->password);
                $user->save();
                $user->profile()->create(['display_name' => $user->name]);
                SecurityAudit::account('registered', $user->id);

                return $user->refresh();
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => ['Alamat email tidak tersedia.']]);
        }
        $user->sendEmailVerificationNotification();

        return $this->start($r, $user)->response()->setStatusCode(201);
    }

    private function matches(User $user, string $password): bool
    {
        if (str_starts_with($user->password, '$2y$')) {
            return strlen($password) <= 72 && Hash::driver('bcrypt')->check($password, $user->password);
        }

        return str_starts_with($user->password, '$argon2id$') && Hash::check($password, $user->password);
    }

    private function byEmail(string $email)
    {
        return User::whereRaw('lower(btrim(email)) = ?', [$email]);
    }

    public function login(AccountRequest $r)
    {
        $user = $this->byEmail($r->email)->first();
        if (! $user) {
            Hash::make($r->password);
        }
        if (! $user || ! $this->matches($user, $r->password) || $user->status !== 'active') {
            SecurityAudit::account('login_failed', null);
            throw ValidationException::withMessages(['email' => ['Email atau kata sandi salah.']]);
        }
        SecurityAudit::account('login', $user->id);

        return $this->start($r, $user);
    }

    public function logout(Request $r)
    {
        SecurityAudit::account('logout', $r->user()->id);
        Auth::guard('web')->logout();
        $r->session()->invalidate();
        $r->session()->regenerateToken();

        return response()->noContent();
    }

    public function me(Request $r)
    {
        return new AccountResource($r->user());
    }

    public function resend(Request $r)
    {
        if (! $r->user()->hasVerifiedEmail()) {
            $r->user()->sendEmailVerificationNotification();
        }

        return response()->noContent();
    }

    public function verify(Request $r, string $id, string $hash)
    {
        $user = $r->user();
        abort_unless((string) $user->id === $id && hash_equals(sha1($user->getEmailForVerification()), $hash), 403);
        if (User::whereKey($id)->whereNull('email_verified_at')->update(['email_verified_at' => now()])) {
            SecurityAudit::account('verified', $user->id);
            event(new Verified($user->refresh()));
        }

        return redirect('/workspaces');
    }

    public function forgot(AccountRequest $r)
    {
        $user = $this->byEmail($r->email)->where('status', 'active')->first();
        Password::sendResetLink(['email' => $user?->email ?? $r->email, 'status' => 'active']);

        return response()->noContent();
    }

    private function rotate(User $user, string $password, string $action): void
    {
        $user->password = Hash::make($password);
        $user->session_version++;
        $user->remember_token = Str::random(60);
        $user->save();
        SecurityAudit::account($action, $user->id);
    }

    public function reset(AccountRequest $r)
    {
        DB::transaction(function () use ($r) {
            $user = $this->byEmail($r->email)->lockForUpdate()->first();
            $data = $r->validated();
            $data['email'] = $user?->email ?? $r->email;
            $status = Password::reset($data + ['status' => 'active'], function ($user, $password) {
                $this->rotate($user, $password, 'password_reset');
            });
            if ($status !== Password::PASSWORD_RESET) {
                throw ValidationException::withMessages(['token' => ['Tautan tidak berlaku.']]);
            }
        });

        return response()->noContent();
    }

    public function confirm(AccountRequest $r)
    {
        abort_unless($this->matches($r->user(), $r->password), 403);
        $r->session()->passwordConfirmed();

        return response()->noContent();
    }

    public function change(AccountRequest $r)
    {
        $user = DB::transaction(function () use ($r) {
            $user = User::lockForUpdate()->findOrFail($r->user()->id);
            abort_unless($this->matches($user, $r->current_password), 403);
            $this->rotate($user, $r->password, 'password_changed');
            Password::deleteToken($user);

            return $user;
        });

        return $this->start($r, $user);
    }

    public function update(AccountRequest $r)
    {
        $user = $r->user();
        DB::transaction(function () use ($r, $user) {
            $user->update($r->safe()->only('name'));
            $user->profile()->updateOrCreate([], ['display_name' => $user->name] + $r->safe()->only(['bio', 'locale', 'timezone']));
            SecurityAudit::account('profile_updated', $user->id);
        });

        return new AccountResource($user->refresh());
    }
}
