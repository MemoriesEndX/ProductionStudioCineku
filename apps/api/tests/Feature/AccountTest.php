<?php

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;

uses(DatabaseTransactions::class);
beforeEach(function () {
    Notification::fake();
    $this->password = 'Testing accounts 2027!';
    $this->data = ['email' => 'visitor@example.invalid', 'password' => $this->password];
    $this->registration = $this->data + ['name' => 'Visitor', 'password_confirmation' => $this->password];
});
it('registers a normalized account and profile without privileges', function () {
    $this->postJson('/api/v1/auth/register', ['email' => strtoupper($this->data['email']), 'status' => 'disabled', 'email_verified_at' => now()] + $this->registration)->assertCreated()->assertJsonPath('data.verified', false)->assertJsonMissingPath('data.password');
    $u = User::whereEmail($this->data['email'])->sole();
    expect($u->memberships()->count())->toBe(0)->and($u->profile->display_name)->toBe('Visitor')->and(Hash::check($this->password, $u->password))->toBeTrue();
    Notification::assertSentTo($u, VerifyEmail::class);
    $this->getJson('/api/v1/workspaces')->assertForbidden();
    $this->postJson('/api/v1/auth/register', $this->registration)->assertUnprocessable()->assertJsonValidationErrors('email');
});
it('rejects invalid signups', function () {
    $this->postJson('/api/v1/auth/register', ['password' => 'x', 'email' => 'bad'])->assertJsonValidationErrors(['password', 'email', 'name']);
});
it('blocks guest requests', function () {
    $this->getJson('/api/v1/auth/me')->assertUnauthorized();
    $this->getJson('/api/v1/workspaces')->assertUnauthorized();
});
it('regenerates login and logout sessions', function () {
    User::factory()->create($this->data);
    $this->postJson('/api/v1/auth/login', ['password' => 'wrong'] + $this->data)->assertUnprocessable();
    $old = session()->getId();
    $this->postJson('/api/v1/auth/login', $this->data)->assertOk();
    $now = session()->getId();
    expect($now)->not->toBe($old);
    $this->getJson('/api/v1/auth/me')->assertOk();
    $this->postJson('/api/v1/auth/logout')->assertNoContent();
    expect(session()->getId())->not->toBe($now);
    auth()->forgetGuards();
    $this->getJson('/api/v1/auth/me')->assertUnauthorized();
});
it('limits repeated sign-ins', function () {
    for ($n = 0; $n < 5; $n++) {
        $this->postJson('/api/v1/auth/login', $this->data)->assertUnprocessable();
    }
    $this->postJson('/api/v1/auth/login', $this->data)->assertStatus(429);
});
it('rejects disabled accounts and revoked sessions', function () {
    $u = User::factory()->create($this->data + ['status' => 'disabled']);
    $this->postJson('/api/v1/auth/login', $this->data)->assertUnprocessable();
    $u->forceFill(['status' => 'active'])->save();
    $this->actingAs($u->refresh(), 'web')->withSession(['version' => 0])->getJson('/api/v1/auth/me')->assertUnauthorized();
});
it('verifies valid links once and rejects expired and altered signatures', function () {
    $u = User::factory()->create()->refresh();
    $this->actingAs($u, 'web')->withSession(['version' => 1]);
    $args = [$u->id, sha1($u->email)];
    $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), $args);
    $this->getJson($url.'x')->assertForbidden();
    $this->getJson(URL::temporarySignedRoute('verification.verify', now()->subHour(), $args))->assertForbidden();
    $this->getJson($url)->assertRedirect('/workspaces');
    $this->getJson($url)->assertRedirect('/workspaces');
    expect(DB::table('account_events')->where(['user_id' => $u->id, 'action' => 'verified'])->count())->toBe(1);
});
it('throttles verification email resend', function () {
    $this->postJson('/api/v1/auth/register', $this->registration)->assertCreated();
    for ($i = 0; $i < 3; $i++) {
        $this->postJson('/api/v1/auth/email/resend')->assertNoContent();
    }
    $this->postJson('/api/v1/auth/email/resend')->assertStatus(429);
});
it('uses single use password broker tokens and revokes old sessions', function () {
    $u = User::factory()->create($this->data);
    $this->postJson('/api/v1/auth/forgot-password', ['email' => 'missing@example.invalid'])->assertNoContent();
    $this->postJson('/api/v1/auth/forgot-password', $this->data)->assertNoContent();
    $notification = Notification::sent($u, ResetPassword::class)->sole();
    $url = '/api/v1/auth/reset-password';
    $new = 'New passphrase for 2027';
    $payload = ['email' => $u->email, 'token' => $notification->token, 'password' => $new, 'password_confirmation' => $new];
    $this->postJson($url, ['token' => 'invalid'] + $payload)->assertUnprocessable();
    $this->travel(2)->hours();
    $this->postJson($url, $payload)->assertUnprocessable();
    $this->travelBack();
    $this->postJson($url, $payload)->assertNoContent();
    $this->postJson($url, $payload)->assertUnprocessable();
    expect($u->refresh()->session_version)->toBe(2)->and(Hash::check($new, $u->password))->toBeTrue();
    $this->actingAs($u, 'web')->withSession(['version' => 1])->getJson('/api/v1/profile')->assertUnauthorized();
});
it('protects profile attributes and checks current password', function () {
    $u = User::factory()->create(['email_verified_at' => now()] + $this->data)->refresh();
    $this->actingAs($u, 'web')->withSession(['version' => 1]);
    $this->patchJson('/api/v1/profile', ['name' => 'New', 'status' => 'disabled', 'email' => 'new@example.invalid', 'timezone' => 'Asia/Jakarta', 'locale' => 'en-US'])->assertOk()->assertJsonPath('data.email', $u->email)->assertJsonPath('data.profile.locale', 'en-US');
    $this->patchJson('/api/v1/profile', ['timezone' => 'invalid'])->assertUnprocessable();
    $body = ['password' => 'Changed passphrase 2027', 'password_confirmation' => 'Changed passphrase 2027'];
    $this->putJson('/api/v1/profile/password', ['current_password' => 'wrong'] + $body)->assertForbidden();
    $this->putJson('/api/v1/profile/password', ['current_password' => $this->password] + $body)->assertOk();
    expect($u->refresh()->session_version)->toBe(2);
});

it('refuses credentialed writes from unrelated origins', function () {
    $this->withHeader('Origin', 'https://untrusted.invalid')->postJson('/api/v1/auth/login', $this->data)->assertForbidden();
});
