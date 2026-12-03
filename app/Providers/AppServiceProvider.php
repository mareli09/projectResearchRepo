<?php

namespace App\Providers;

use App\Domain\Accounts\SettingsLoginRateLimiter;
use App\Domain\Admin\LlmCredentials;
use App\Domain\Admin\SystemSettings;
use App\Domain\Audit\Listeners\LogAuthEvents;
use App\Domain\Audit\Listeners\LogSentMail;
use App\Listeners\BackupEvents;
use App\Models\Setting;
use App\Models\User;
use App\Services\AnalyticsClient\AnalyticsClient;
use App\Services\AnalyticsClient\HttpAnalyticsClient;
use App\Services\LlmClient\LlmClient;
use App\Services\LlmClient\NullLlmClient;
use App\Services\LlmClient\OpenAiLlmClient;
use App\Services\SmsClient\NullSmsClient;
use App\Services\SmsClient\SmsClient;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Laravel\Fortify\LoginRateLimiter;
use Spatie\Backup\Events\BackupHasFailed;
use Spatie\Backup\Events\BackupWasSuccessful;
use Spatie\Backup\Events\CleanupHasFailed;
use Spatie\Backup\Events\UnhealthyBackupWasFound;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Swappable providers (CLAUDE.md §2, §14 Flexibility).
        $this->app->singleton(AnalyticsClient::class, fn () => new HttpAnalyticsClient(
            baseUrl: (string) config('tua.analytics_service.url'),
            secret: (string) config('tua.analytics_service.hmac_secret'),
            timeout: (int) config('tua.analytics_service.timeout'),
            retries: (int) config('tua.analytics_service.retries'),
        ));

        // LLM provider (§10): OpenAI when a key is set (by the System administrator in System settings,
        // or LLM_ENABLED=true and LLM_API_KEY in .env) and suggestions are not switched off in Settings.
        // Otherwise the null client, so the TF-IDF fallback is used.
        $this->app->singleton(LlmClient::class, function () {
            $allowed = (bool) Setting::valueOf('llm.enabled', true);
            $key = LlmCredentials::apiKey();
            if ($allowed && $key !== null && in_array(config('tua.llm.provider') ?: 'openai', ['openai'], true)) {
                return new OpenAiLlmClient(
                    apiKey: $key,
                    model: LlmCredentials::model(),
                    timeout: SystemSettings::llmTimeout(),
                    ratePerMinute: SystemSettings::llmRate(),
                );
            }

            return new NullLlmClient;
        });
        $this->app->singleton(SmsClient::class, NullSmsClient::class);
        // Sign-in attempts before the pause come from System settings (§7 M9).
        $this->app->singleton(LoginRateLimiter::class, SettingsLoginRateLimiter::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Catch lazy loading, silently discarded attributes and missing attributes during development.
        Model::shouldBeStrict(! $this->app->isProduction());

        // Activity log (CLAUDE.md §13) and mail log (§12).
        Event::listen(Login::class, [LogAuthEvents::class, 'login']);
        Event::listen(Logout::class, [LogAuthEvents::class, 'logout']);
        Event::listen(Failed::class, [LogAuthEvents::class, 'failed']);
        Event::listen(Lockout::class, [LogAuthEvents::class, 'lockout']);
        Event::listen(MessageSent::class, LogSentMail::class);

        // Backups (§7 M9): every result is logged, and failures email the System administrators.
        Event::listen(BackupWasSuccessful::class, [BackupEvents::class, 'succeeded']);
        Event::listen(BackupHasFailed::class, [BackupEvents::class, 'failed']);
        Event::listen(CleanupHasFailed::class, [BackupEvents::class, 'cleanupFailed']);
        Event::listen(UnhealthyBackupWasFound::class, [BackupEvents::class, 'unhealthy']);

        // Permissions are checked per action; the System administrator has no blanket bypass (§4).
        Gate::define('assign-role', fn (User $actor, User $target) => $actor->can('users.manage') && $actor->isNot($target));
    }
}
