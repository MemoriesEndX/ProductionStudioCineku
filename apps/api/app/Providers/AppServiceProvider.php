<?php

namespace App\Providers;

use App\Http\Middleware\Eligible;
use App\Services\TenantContext;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(TenantContext::class);
    }

    public function boot(): void
    {
        $local = $this->app->environment('local', 'testing');
        config(['session.http_only' => true, 'session.same_site' => 'lax', 'session.domain' => null, 'session.secure' => ! $local || str_starts_with(config('app.url'), 'https://'),
            'hashing.driver' => 'argon2id', 'mail.default' => config('studio.mailer'), 'mail.mailers.smtp.host' => config('studio.host'), 'mail.mailers.smtp.port' => config('studio.port'), 'mail.from.address' => config('studio.from')]);
        if (! $local && (! str_starts_with(config('app.url'), 'https://') || config('mail.default') !== 'smtp' || config('app.debug'))) {
            throw new \LogicException('Configure HTTPS, SMTP and disable debug');
        }
        URL::forceRootUrl(config('app.url'));
        URL::forceScheme(parse_url(config('app.url'), PHP_URL_SCHEME));
        ResetPassword::createUrlUsing(fn ($user, $token) => config('app.url').'/reset-password#'.http_build_query(['token' => $token, 'email' => $user->email]));
        RateLimiter::for('identity', function ($r) {
            $key = $r->route()->getActionMethod().':'.$r->ip();
            $identity = is_string($r->email) ? strtolower(trim($r->email)) : '';

            if ($r->user()) {
                $identity = (string) $r->user()->id;
            }

            return [Limit::perMinute(30)->by($key), Limit::perMinute(5)->by($key.':'.hash('sha256', $identity))];
        });
        RateLimiter::for('mail', fn ($r) => Limit::perMinute(3)->by($r->user()->id.':'.$r->route()->getActionName()));
        Broadcast::routes(['middleware' => ['web', 'auth:sanctum', Eligible::class, 'verified']]);
    }
}
