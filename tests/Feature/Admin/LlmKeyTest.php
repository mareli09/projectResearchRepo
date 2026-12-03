<?php

use App\Domain\Admin\LlmCredentials;
use App\Domain\Admin\SystemHealth;
use App\Domain\Audit\Activity;
use App\Models\Setting;
use App\Models\User;
use App\Services\LlmClient\LlmClient;
use App\Services\LlmClient\NullLlmClient;
use App\Services\LlmClient\OpenAiLlmClient;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/*
| The LLM API key in System settings (CLAUDE.md §10, M9): only the System administrator sets it,
| with their password; it is stored encrypted, never shown again or logged, and used at once.
*/
beforeEach(function () {
    seedBasics();
    $this->admin = userWithRole(User::ROLE_SYSADMIN);
    $this->key = 'sk-proj-'.str_repeat('Ab3_', 10).'wxyz';
});

function freshLlm(): LlmClient
{
    app()->forgetInstance(LlmClient::class);

    return app(LlmClient::class);
}

it('saves the key encrypted, turns the LLM on and logs only the last 4 characters', function () {
    expect(freshLlm())->toBeInstanceOf(NullLlmClient::class);

    $this->actingAs($this->admin)->post('/admin/settings/llm-key', ['api_key' => $this->key, 'current_password' => 'password'])
        ->assertRedirect('/admin/settings#llm')->assertSessionHasNoErrors();

    $raw = (string) DB::table('settings')->where('key', 'llm.api_key')->value('value');
    expect($raw)->not->toContain('Ab3_')
        ->and(LlmCredentials::apiKey())->toBe($this->key)
        ->and(LlmCredentials::source())->toBe('settings')
        ->and(LlmCredentials::hint())->toBe('…wxyz')
        ->and(SystemHealth::llmConfigured())->toBeTrue()
        ->and(freshLlm())->toBeInstanceOf(OpenAiLlmClient::class);

    $log = Activity::where('event', 'setting')->sole();
    expect($log->description)->toBe('LLM API key saved (ending wxyz)');
    expect(DB::table('activity_log')->where('description', 'like', '%Ab3_%')->orWhere('properties', 'like', '%Ab3_%')->exists())->toBeFalse();
});

it('sends the saved key and the chosen model to the provider', function () {
    Http::fake(['api.openai.com/*' => Http::response(['choices' => [['message' => ['content' => json_encode(['label' => 'Library systems'])]]]])]);
    $this->actingAs($this->admin)->post('/admin/settings/llm', ['enabled' => '1', 'timeout' => 8, 'rate_per_minute' => 60, 'model' => 'gpt-4.1-mini', 'dpo_approved_on' => '2026-11-02'])
        ->assertSessionHasNoErrors();
    LlmCredentials::store($this->key, $this->admin);

    freshLlm()->suggestThemeLabel(['library', 'catalog'], ['A test']);

    Http::assertSent(fn (HttpRequest $r) => $r->hasHeader('Authorization', 'Bearer '.$this->key) && $r['model'] === 'gpt-4.1-mini');
    expect(LlmCredentials::dpoApprovedOn())->toBe('2026-11-02');
});

it('never shows the saved key on the settings page', function () {
    LlmCredentials::store($this->key, $this->admin);

    $this->actingAs($this->admin)->get('/admin/settings')->assertOk()
        ->assertSee('…wxyz')->assertSee('Remove saved key')->assertDontSee('Ab3_');
});

it('asks for the administrator password and a key in the OpenAI format', function () {
    $this->actingAs($this->admin)->post('/admin/settings/llm-key', ['api_key' => $this->key, 'current_password' => 'wrong-password'])
        ->assertSessionHasErrorsIn('llmkey', ['current_password']);
    $this->actingAs($this->admin)->post('/admin/settings/llm-key', ['api_key' => 'not-a-key', 'current_password' => 'password'])
        ->assertSessionHasErrorsIn('llmkey', ['api_key']);

    // A rejected key is not flashed back into the session.
    expect(session()->getOldInput('api_key'))->toBeNull()
        ->and(Setting::valueOf('llm.api_key'))->toBeNull();
});

it('removes the saved key and falls back to top terms', function () {
    LlmCredentials::store($this->key, $this->admin);

    $this->actingAs($this->admin)->post('/admin/settings/llm-key/remove', ['current_password' => 'password'])
        ->assertRedirect('/admin/settings#llm');

    expect(LlmCredentials::apiKey())->toBeNull()->and(freshLlm())->toBeInstanceOf(NullLlmClient::class);
    expect(Activity::where('event', 'setting')->latest('id')->first()->description)->toBe('LLM API key removed');
});

it('lets only the System administrator set the key', function (string $role) {
    $this->actingAs(userWithRole($role))->post('/admin/settings/llm-key', ['api_key' => $this->key, 'current_password' => 'password'])
        ->assertForbidden();
    expect(Setting::valueOf('llm.api_key'))->toBeNull();
})->with([User::ROLE_URDC, User::ROLE_COORDINATOR, User::ROLE_ADVISER, User::ROLE_STUDENT]);

it('still uses a key from .env when none is saved, and a saved key replaces it', function () {
    config(['tua.llm.enabled' => true, 'tua.llm.api_key' => 'sk-env-'.str_repeat('x', 20).'9876']);
    expect(LlmCredentials::source())->toBe('env')->and(LlmCredentials::hint())->toBe('…9876');

    LlmCredentials::store($this->key, $this->admin);
    expect(LlmCredentials::source())->toBe('settings')->and(LlmCredentials::apiKey())->toBe($this->key);
});

it('reports a saved key that can no longer be decrypted', function () {
    Setting::updateOrCreate(['key' => 'llm.api_key'], ['value' => 'encrypted-with-another-app-key']);

    expect(LlmCredentials::apiKey())->toBeNull()->and(LlmCredentials::unreadable())->toBeTrue();
    $this->actingAs($this->admin)->get('/admin/settings')->assertSee('can no longer be read');
});
