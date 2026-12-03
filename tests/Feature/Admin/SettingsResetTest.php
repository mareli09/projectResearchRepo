<?php

use App\Domain\Admin\LlmCredentials;
use App\Domain\Admin\SystemSettings;
use App\Domain\Audit\Activity;
use App\Models\User;

/*
| "Reset to default" in System settings (CLAUDE.md §7 M9): a section, or all of them, goes back to the
| values in config/tua.php and .env. Each reset is logged with the old and new values. The LLM API key
| and the DPO approval date are kept.
*/
beforeEach(function () {
    seedBasics();
    $this->admin = userWithRole(User::ROLE_SYSADMIN);
});

it('starts with every section at its default', function () {
    foreach (array_keys(SystemSettings::TITLES) as $group) {
        expect(SystemSettings::isDefault($group))->toBeTrue("{$group} is not at its default");
    }
    $this->actingAs($this->admin)->get('/admin/settings')->assertOk()
        ->assertSee('Every section uses its default values.')->assertDontSee('Reset to default');
});

it('resets one section to its default and logs the old and new values', function () {
    $this->actingAs($this->admin)->post('/admin/settings/thresholds', ['duplicate' => 0.9, 'review' => 0.5]);
    expect(SystemSettings::isDefault('thresholds'))->toBeFalse();
    $this->actingAs($this->admin)->get('/admin/settings')
        ->assertSee('Reset to default')->assertSee('Reset all to default')->assertSee('id="reset-thresholds"', false);

    $this->actingAs($this->admin)->post('/admin/settings/thresholds/reset')
        ->assertRedirect('/admin/settings#thresholds')->assertSessionHas('status', 'Similarity thresholds is back to the default values. The change is in the activity log.');

    expect(SystemSettings::current('thresholds'))->toEqual(['duplicate' => 0.8, 'review' => 0.6]);
    $log = Activity::where('event', 'setting')->latest('id')->first();
    expect($log->description)->toBe('Similarity thresholds reset to default: duplicate, review')
        ->and($log->properties['old'])->toEqual(['duplicate' => 0.9, 'review' => 0.5])
        ->and($log->properties['new'])->toEqual(['duplicate' => 0.8, 'review' => 0.6]);
});

it('resets every changed section at once and leaves the others alone', function () {
    $this->actingAs($this->admin)->post('/admin/settings/files', ['max_mb' => 50, 'abstract_word_limit' => 300]);
    $this->actingAs($this->admin)->post('/admin/settings/retention', ['years' => 2]);
    $this->actingAs($this->admin)->post('/admin/settings/signin', ['idle_minutes' => 60, 'login_max_attempts' => 8]);
    $before = Activity::where('event', 'setting')->count();

    $this->actingAs($this->admin)->post('/admin/settings/reset-all')->assertRedirect('/admin/settings')
        ->assertSessionHas('status', 'Back to the default values: File settings, Sign-in settings, Activity log retention. Each change is in the activity log.');

    expect(SystemSettings::current('files'))->toBe(['max_mb' => 20, 'abstract_word_limit' => 250])
        ->and(SystemSettings::logRetentionYears())->toBe(5)
        ->and(SystemSettings::idleMinutes())->toBe((int) config('tua.auth.idle_minutes'))
        ->and(Activity::where('event', 'setting')->count())->toBe($before + 3);
    foreach (array_keys(SystemSettings::TITLES) as $group) {
        expect(SystemSettings::isDefault($group))->toBeTrue();
    }
});

it('keeps the LLM API key and the DPO approval date when the LLM section is reset', function () {
    LlmCredentials::store('sk-proj-'.str_repeat('k', 30).'1234', $this->admin);
    $this->actingAs($this->admin)->post('/admin/settings/llm', ['enabled' => '0', 'timeout' => 20, 'rate_per_minute' => 5, 'model' => 'gpt-4.1-mini', 'dpo_approved_on' => '2026-10-01']);

    $this->actingAs($this->admin)->post('/admin/settings/llm/reset');

    expect(SystemSettings::current('llm'))->toBe(['enabled' => true, 'timeout' => 8, 'rate_per_minute' => 60, 'model' => 'gpt-4o-mini', 'dpo_approved_on' => '2026-10-01'])
        ->and(LlmCredentials::hint())->toBe('…1234');
});

it('says so when a section is already at its default, and refuses unknown sections', function () {
    $this->actingAs($this->admin)->post('/admin/settings/files/reset')->assertSessionHas('status', 'File settings already uses the default values.');
    $this->actingAs($this->admin)->post('/admin/settings/nothing/reset')->assertNotFound();
    expect(Activity::where('event', 'setting')->count())->toBe(0);
});

it('lets only the System administrator reset settings', function () {
    $this->actingAs(userWithRole(User::ROLE_URDC))->post('/admin/settings/reset-all')->assertForbidden();
    $this->actingAs(userWithRole(User::ROLE_URDC))->post('/admin/settings/files/reset')->assertForbidden();
});
