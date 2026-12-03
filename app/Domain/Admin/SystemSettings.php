<?php

namespace App\Domain\Admin;

use App\Domain\Audit\Audit;
use App\Domain\Audit\AuditEvent;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * "System settings" (CLAUDE.md §7 M9). Each form saves one group; every change is written to the
 * activity log as event `setting` with the old and new values. The rest of the app reads the
 * values through the helpers below, so a saved change applies at once.
 */
final class SystemSettings
{
    /** @return array<string, array<string, mixed>> group => [setting key => rules] */
    public static function rules(): array
    {
        return [
            'thresholds' => [
                'duplicate' => ['required', 'numeric', 'between:0.5,0.99'],
                'review' => ['required', 'numeric', 'between:0.2,0.95', 'lt:duplicate'],
            ],
            'schedule' => [
                'every' => ['required', 'in:semester,month,manual'],
                'after_new_records' => ['required', 'integer', 'between:0,5000'],
            ],
            'llm' => [
                'enabled' => ['boolean'],
                'timeout' => ['required', 'integer', 'between:2,30'],
                'rate_per_minute' => ['required', 'integer', 'between:1,600'],
                'model' => ['nullable', 'string', 'regex:/^[a-z0-9][a-z0-9.\-]{1,60}$/'],
                'dpo_approved_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            ],
            'files' => [
                'max_mb' => ['required', 'integer', 'between:1,100'],
                'abstract_word_limit' => ['required', 'integer', 'between:100,1000'],
            ],
            'signin' => [
                'idle_minutes' => ['required', 'integer', 'between:5,480'],
                'login_max_attempts' => ['required', 'integer', 'between:3,20'],
            ],
            'recovery' => [
                'recovery_email' => ['boolean'],
                'sms' => ['boolean'],
            ],
            'retention' => [
                'years' => ['required', 'integer', 'between:1,10'],
            ],
        ];
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return [
            'review.lt' => 'The review threshold must be lower than the duplicate threshold.',
            'model.regex' => 'Enter a model name like gpt-4o-mini.',
            'dpo_approved_on.before_or_equal' => 'The approval date cannot be in the future.',
        ];
    }

    public const TITLES = [
        'thresholds' => 'Similarity thresholds', 'schedule' => 'Clustering schedule', 'llm' => 'LLM suggestions',
        'files' => 'File settings', 'signin' => 'Sign-in settings', 'recovery' => 'Recovery channels',
        'retention' => 'Activity log retention',
    ];

    /**
     * The stored value of each group, as the form shows it.
     *
     * @return array<string, mixed>
     */
    public static function current(string $group): array
    {
        return match ($group) {
            'thresholds' => (array) Setting::valueOf('screening.thresholds', ['duplicate' => config('tua.screening.duplicate_threshold'), 'review' => config('tua.screening.review_threshold')]),
            'schedule' => (array) Setting::valueOf('clustering.schedule', ['every' => config('tua.clustering.schedule'), 'after_new_records' => config('tua.clustering.refit_after_records')]),
            'llm' => ['enabled' => (bool) Setting::valueOf('llm.enabled', true), 'timeout' => self::llmTimeout(), 'rate_per_minute' => self::llmRate(),
                'model' => LlmCredentials::model(), 'dpo_approved_on' => LlmCredentials::dpoApprovedOn()],
            'files' => ['max_mb' => (int) Setting::valueOf('files.max_mb', config('tua.repository.max_file_mb')),
                'abstract_word_limit' => (int) Setting::valueOf('repository.abstract_word_limit', config('tua.repository.abstract_word_limit'))],
            'signin' => ['idle_minutes' => self::idleMinutes(), 'login_max_attempts' => self::loginMaxAttempts()],
            'recovery' => ['tua_email' => true] + array_intersect_key((array) Setting::valueOf('recovery.channels', []), ['recovery_email' => 1, 'sms' => 1])
                + ['recovery_email' => (bool) config('tua.features.recovery_email'), 'sms' => (bool) config('tua.features.recovery_sms')],
            'retention' => ['years' => self::logRetentionYears()],
            default => [],
        };
    }

    /**
     * The value of each group when nothing has been changed: config/tua.php and the server's .env,
     * the same values the settings seeder starts with. The DPO approval date is a record, not a
     * preference, so a reset keeps it. The LLM API key is not part of any group.
     *
     * @return array<string, mixed>
     */
    public static function defaults(string $group): array
    {
        return match ($group) {
            'thresholds' => ['duplicate' => round((float) config('tua.screening.duplicate_threshold'), 2), 'review' => round((float) config('tua.screening.review_threshold'), 2)],
            'schedule' => ['every' => (string) config('tua.clustering.schedule'), 'after_new_records' => (int) config('tua.clustering.refit_after_records')],
            'llm' => ['enabled' => true, 'timeout' => (int) config('tua.llm.timeout'), 'rate_per_minute' => (int) config('tua.llm.rate_per_minute'),
                'model' => (string) (config('tua.llm.model') ?: LlmCredentials::DEFAULT_MODEL), 'dpo_approved_on' => LlmCredentials::dpoApprovedOn()],
            'files' => ['max_mb' => (int) config('tua.repository.max_file_mb'), 'abstract_word_limit' => (int) config('tua.repository.abstract_word_limit')],
            'signin' => ['idle_minutes' => (int) config('tua.auth.idle_minutes'), 'login_max_attempts' => (int) config('tua.auth.login_max_attempts')],
            'recovery' => ['tua_email' => true, 'recovery_email' => (bool) config('tua.features.recovery_email'), 'sms' => (bool) config('tua.features.recovery_sms')],
            'retention' => ['years' => max(1, intdiv((int) config('activitylog.delete_records_older_than_days'), 365))],
            default => throw new \InvalidArgumentException("Unknown settings group {$group}"),
        };
    }

    /** True when every value of the group equals its default. */
    public static function isDefault(string $group): bool
    {
        $current = self::current($group);

        return collect(self::defaults($group))->every(fn ($v, $k) => ($current[$k] ?? null) == $v);
    }

    /** The defaults in words, for the "Default:" line under each form. */
    public static function defaultsText(string $group): string
    {
        $d = self::defaults($group);
        $onOff = fn (bool $on) => $on ? 'on' : 'off';

        return match ($group) {
            'thresholds' => sprintf('probable duplicate at %.2f, needs review at %.2f', $d['duplicate'], $d['review']),
            'schedule' => ['semester' => 'every semester', 'month' => 'every month', 'manual' => 'manual only'][$d['every']] ?? $d['every'],
            'llm' => "suggestions on, {$d['timeout']} s timeout, {$d['rate_per_minute']} requests per minute, model {$d['model']}",
            'files' => "{$d['max_mb']} MB per file, {$d['abstract_word_limit']}-word abstracts",
            'signin' => "{$d['idle_minutes']} minutes idle, {$d['login_max_attempts']} failed sign-ins",
            'recovery' => 'recovery email '.$onOff($d['recovery_email']).', text message '.$onOff($d['sms']),
            'retention' => $d['years'].' '.($d['years'] === 1 ? 'year' : 'years'),
            default => '',
        };
    }

    /**
     * Puts a group back to its defaults. Logged like any change, as "reset to default".
     *
     * @return array<string, array{old: mixed, new: mixed}>
     */
    public static function reset(string $group, User $by): array
    {
        return self::save($group, self::defaults($group), $by, 'reset to default');
    }

    /**
     * Puts every group back to its defaults. Returns the titles of the groups that changed.
     *
     * @return list<string>
     */
    public static function resetAll(User $by): array
    {
        $changed = [];
        foreach (array_keys(self::TITLES) as $group) {
            if (self::reset($group, $by) !== []) {
                $changed[] = self::TITLES[$group];
            }
        }

        return $changed;
    }

    /**
     * Saves a validated group and logs what changed. Returns the changed fields.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, array{old: mixed, new: mixed}>
     */
    public static function save(string $group, array $data, User $by, string $verb = 'changed'): array
    {
        $old = self::current($group);
        $new = match ($group) {
            'thresholds' => ['duplicate' => round((float) $data['duplicate'], 2), 'review' => round((float) $data['review'], 2)],
            'schedule' => ['every' => (string) $data['every'], 'after_new_records' => (int) $data['after_new_records']],
            'llm' => ['enabled' => (bool) ($data['enabled'] ?? false), 'timeout' => (int) $data['timeout'], 'rate_per_minute' => (int) $data['rate_per_minute'],
                'model' => ($data['model'] ?? null) ?: $old['model'],
                'dpo_approved_on' => array_key_exists('dpo_approved_on', $data) ? ($data['dpo_approved_on'] ?: null) : $old['dpo_approved_on']],
            'files' => ['max_mb' => (int) $data['max_mb'], 'abstract_word_limit' => (int) $data['abstract_word_limit']],
            'signin' => ['idle_minutes' => (int) $data['idle_minutes'], 'login_max_attempts' => (int) $data['login_max_attempts']],
            'recovery' => ['tua_email' => true, 'recovery_email' => (bool) ($data['recovery_email'] ?? false), 'sms' => (bool) ($data['sms'] ?? false)],
            'retention' => ['years' => (int) $data['years']],
            default => throw new \InvalidArgumentException("Unknown settings group {$group}"),
        };

        $changes = [];
        foreach ($new as $k => $v) {
            if (($old[$k] ?? null) != $v) {
                $changes[$k] = ['old' => $old[$k] ?? null, 'new' => $v];
            }
        }
        if ($changes === []) {
            return [];
        }

        DB::transaction(function () use ($group, $new): void {
            $rows = match ($group) {
                'thresholds' => ['screening.thresholds' => $new],
                'schedule' => ['clustering.schedule' => $new],
                'llm' => ['llm.enabled' => $new['enabled'], 'llm.timeout' => $new['timeout'], 'llm.rate_per_minute' => $new['rate_per_minute'],
                    'llm.model' => $new['model'], 'llm.dpo_approved_on' => $new['dpo_approved_on']],
                'files' => ['files.max_mb' => $new['max_mb'], 'repository.abstract_word_limit' => $new['abstract_word_limit']],
                'signin' => ['session.idle_minutes' => $new['idle_minutes'], 'auth.login_max_attempts' => $new['login_max_attempts']],
                'recovery' => ['recovery.channels' => $new],
                'retention' => ['audit.retention_years' => $new['years']],
            };
            foreach ($rows as $key => $value) {
                // An emptied optional field (e.g. no DPO date yet) removes the row.
                $value === null
                    ? Setting::query()->whereKey($key)->delete()
                    : Setting::updateOrCreate(['key' => $key], ['value' => $value]);
            }
        });

        Audit::record(AuditEvent::SETTING, self::TITLES[$group]." {$verb}: ".implode(', ', array_keys($changes)), null, ['group' => $group], $by,
            old: array_map(fn ($c) => $c['old'], $changes), new: array_map(fn ($c) => $c['new'], $changes));

        return $changes;
    }

    public static function idleMinutes(): int
    {
        return (int) Setting::valueOf('session.idle_minutes', config('tua.auth.idle_minutes'));
    }

    public static function loginMaxAttempts(): int
    {
        return (int) Setting::valueOf('auth.login_max_attempts', config('tua.auth.login_max_attempts'));
    }

    public static function llmTimeout(): int
    {
        return (int) Setting::valueOf('llm.timeout', config('tua.llm.timeout'));
    }

    public static function llmRate(): int
    {
        return (int) Setting::valueOf('llm.rate_per_minute', config('tua.llm.rate_per_minute'));
    }

    /**
     * How many years activity-log entries are kept (CLAUDE.md §7 M8). The default comes from
     * ACTIVITY_LOG_RETENTION_DAYS (1,825 days = 5 years). `audit:prune` removes older entries nightly.
     */
    public static function logRetentionYears(): int
    {
        return (int) Setting::valueOf('audit.retention_years', max(1, intdiv((int) config('activitylog.delete_records_older_than_days'), 365)));
    }

    /** A recovery channel is offered only when the feature is built in (config) and switched on here. */
    public static function recoveryEnabled(string $channel): bool
    {
        $built = match ($channel) {
            'recovery_email' => (bool) config('tua.features.recovery_email'),
            'sms' => (bool) config('tua.features.recovery_sms'),
            default => true,
        };

        return $built && (bool) (self::current('recovery')[$channel] ?? false);
    }
}
