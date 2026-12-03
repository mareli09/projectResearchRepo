<?php

namespace App\Domain\Admin;

use App\Domain\Audit\Audit;
use App\Domain\Audit\AuditEvent;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * The LLM provider key (CLAUDE.md §10), set by the System administrator in "System settings".
 *
 * The key is stored encrypted with APP_KEY in the settings table, is write-only in the UI (only its
 * last 4 characters are ever shown) and is never logged. A key in the server's .env file
 * (LLM_ENABLED=true and LLM_API_KEY) still works and is used when none is saved here.
 */
final class LlmCredentials
{
    public const KEY = 'llm.api_key';

    public const DEFAULT_MODEL = 'gpt-4o-mini';

    /** OpenAI secret keys: "sk-" then letters, digits, "-" and "_" (e.g. sk-proj-...). */
    public const FORMAT = '/^sk-[A-Za-z0-9_\-]{20,300}$/';

    public static function apiKey(): ?string
    {
        $stored = self::stored();
        if ($stored !== null) {
            return $stored;
        }

        return config('tua.llm.enabled') && filled(config('tua.llm.api_key')) ? (string) config('tua.llm.api_key') : null;
    }

    /** Where the key in use comes from: "settings", "env" or null when there is none. */
    public static function source(): ?string
    {
        if (self::stored() !== null) {
            return 'settings';
        }

        return self::apiKey() !== null ? 'env' : null;
    }

    /** "…abcd", the only part of the key the UI shows. */
    public static function hint(): ?string
    {
        $key = self::apiKey();

        return $key === null ? null : '…'.substr($key, -4);
    }

    /** True when a key was saved here but can no longer be read (APP_KEY changed, e.g. after a restore). */
    public static function unreadable(): bool
    {
        return Setting::valueOf(self::KEY) !== null && self::stored() === null;
    }

    public static function model(): string
    {
        return (string) (Setting::valueOf('llm.model') ?: config('tua.llm.model') ?: self::DEFAULT_MODEL);
    }

    public static function dpoApprovedOn(): ?string
    {
        $date = Setting::valueOf('llm.dpo_approved_on') ?: config('tua.llm.dpo_approved_on');

        return filled($date) ? (string) $date : null;
    }

    public static function store(string $key, User $by): void
    {
        $replaced = self::stored() !== null;
        Setting::updateOrCreate(['key' => self::KEY], ['value' => Crypt::encryptString($key)]);

        // The key itself is never written to the log, only its last 4 characters.
        Audit::record(AuditEvent::SETTING, ($replaced ? 'LLM API key replaced' : 'LLM API key saved').' (ending '.substr($key, -4).')', null,
            ['group' => 'llm', 'field' => 'api_key'], $by);
    }

    public static function forget(User $by): bool
    {
        $deleted = Setting::query()->whereKey(self::KEY)->delete() > 0;
        if ($deleted) {
            Audit::record(AuditEvent::SETTING, 'LLM API key removed', null, ['group' => 'llm', 'field' => 'api_key'], $by);
        }

        return $deleted;
    }

    private static function stored(): ?string
    {
        $value = Setting::valueOf(self::KEY);
        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            return Crypt::decryptString($value);
        } catch (DecryptException) {
            return null;
        }
    }
}
