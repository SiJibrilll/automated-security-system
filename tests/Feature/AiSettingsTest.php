<?php

use App\Facades\Ai;
use App\Models\AiSetting;
use App\Models\User;
use App\Services\Ai\AiSettingsService;
use App\Services\Ai\DTOs\AiPrompt;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

uses(RefreshDatabase::class);

test('guests are redirected to login from ai settings page', function () {
    $this->get(route('ai-settings.index'))->assertRedirect(route('login'));
});

test('authenticated user can view ai settings page without exposing raw api keys', function () {
    config()->set('ai.default', 'gemini');
    config()->set('ai.providers.gemini.api_key', 'AIzaSySecretEnvKey9876543210');

    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('ai-settings.index'))
        ->assertOk()
        ->assertSee('Pengaturan AI &amp; Model', false)
        ->assertSee('AIza••••••••3210')
        ->assertDontSee('AIzaSySecretEnvKey9876543210');
});

test('saving ai settings encrypts api keys and immediately overrides ai manager at runtime', function () {
    config()->set('ai.default', 'gemini');
    config()->set('ai.providers.openai.api_key', 'env-old-openai-key');
    config()->set('ai.providers.openai.model', 'gpt-4o-mini');

    $user = User::factory()->create();
    $this->actingAs($user);

    // Resolve manager before saving to verify cached drivers are refreshed on the fly.
    expect(Ai::getDefaultDriver())->toBe('gemini');

    Livewire::test('ai-settings')
        ->set('defaultProvider', 'openai')
        ->set('openaiApiKey', 'sk-live-runtime-secret-token-9999')
        ->set('openaiModel', 'gpt-4.1')
        ->set('requestTimeout', 120)
        ->set('connectTimeout', 20)
        ->set('pollingEnabled', false)
        ->set('pollingInterval', 15)
        ->set('pollingBatchLimit', 25)
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('openaiApiKey', '');

    $rawRow = DB::table('ai_settings')->first();
    expect($rawRow)->not->toBeNull()
        ->and($rawRow->openai_api_key)->not->toBe('sk-live-runtime-secret-token-9999')
        ->and($rawRow->default_provider)->toBe('openai');

    $record = AiSetting::query()->first();
    expect($record)->not->toBeNull()
        ->and($record->openai_api_key)->toBe('sk-live-runtime-secret-token-9999')
        ->and($record->openai_model)->toBe('gpt-4.1');

    // Verify AiManager immediately uses the DB-configured default driver, model, and API key.
    expect(Ai::getDefaultDriver())->toBe('openai');

    Http::fake([
        'api.openai.com/*' => Http::response([
            'choices' => [
                ['message' => ['content' => 'OK']],
            ],
            'usage' => ['total_tokens' => 12],
        ], 200),
    ]);

    $response = Ai::analyze(new AiPrompt('Ping'));

    expect($response->isSuccessful())->toBeTrue()
        ->and($response->provider)->toBe('openai')
        ->and($response->model)->toBe('gpt-4.1');

    Http::assertSent(function ($request) {
        return $request->header('Authorization')[0] === 'Bearer sk-live-runtime-secret-token-9999'
            && $request['model'] === 'gpt-4.1';
    });

    $polling = app(AiSettingsService::class)->getPollingConfig();
    expect($polling)->toBe([
        'enabled' => false,
        'interval' => 15,
        'batch_limit' => 25,
    ]);
});

test('leaving api key blank on save preserves existing database api key', function () {
    AiSetting::factory()->create([
        'default_provider' => 'gemini',
        'gemini_api_key' => 'AIzaSyPersistedKey123456',
        'gemini_model' => 'gemini-3.8-flash',
    ]);

    $this->actingAs(User::factory()->create());

    Livewire::test('ai-settings')
        ->set('geminiModel', 'gemini-2.5-pro')
        ->set('geminiApiKey', '')
        ->call('save')
        ->assertHasNoErrors();

    $record = AiSetting::query()->firstOrFail();

    expect($record->gemini_api_key)->toBe('AIzaSyPersistedKey123456')
        ->and($record->gemini_model)->toBe('gemini-2.5-pro');
});

test('user can clear a provider database api key and fall back to env', function () {
    config()->set('ai.providers.anthropic.api_key', 'sk-ant-env-fallback-1111');

    AiSetting::factory()->create([
        'anthropic_api_key' => 'sk-ant-db-override-9999',
    ]);

    $this->actingAs(User::factory()->create());

    Livewire::test('ai-settings')
        ->call('clearProviderKey', 'anthropic')
        ->assertHasNoErrors();

    $record = AiSetting::query()->firstOrFail();
    expect($record->anthropic_api_key)->toBeNull();

    $resolved = app(AiSettingsService::class)->getProviderConfig('anthropic');
    expect($resolved['api_key'])->toBe('sk-ant-env-fallback-1111');
});

test('user can test connection for mock and configured http providers', function () {
    $this->actingAs(User::factory()->create());

    Livewire::test('ai-settings')
        ->call('testConnection', 'mock')
        ->assertSet('testResult.success', true)
        ->assertSet('testResult.provider', 'mock');

    AiSetting::factory()->create([
        'default_provider' => 'gemini',
        'gemini_api_key' => 'AIzaSyTestConnectionKey',
        'gemini_model' => 'gemini-2.5-flash',
    ]);

    Http::fake([
        'generativelanguage.googleapis.com/*' => Http::response([
            'outputs' => [
                ['type' => 'text', 'text' => 'OK'],
            ],
            'usage' => ['total_tokens' => 8],
        ], 200),
    ]);

    Livewire::test('ai-settings')
        ->call('testConnection', 'gemini')
        ->assertSet('testResult.success', true)
        ->assertSet('testResult.provider', 'gemini')
        ->assertSet('testResult.model', 'gemini-2.5-flash')
        ->assertSet('testResult.tokens_used', 8);
});

test('user can reset all ai settings back to env defaults', function () {
    config()->set('ai.default', 'gemini');
    config()->set('ai.providers.gemini.model', 'gemini-3.8-flash');

    AiSetting::factory()->create([
        'default_provider' => 'openai',
        'openai_api_key' => 'sk-temp-key',
        'gemini_model' => 'gemini-2.5-pro',
    ]);

    $this->actingAs(User::factory()->create());

    Livewire::test('ai-settings')
        ->call('resetToDefaults')
        ->assertHasNoErrors()
        ->assertSet('defaultProvider', 'gemini')
        ->assertSet('geminiModel', 'gemini-3.8-flash');

    expect(AiSetting::query()->count())->toBe(0)
        ->and(Ai::getDefaultDriver())->toBe('gemini');
});

test('ai settings survive database cache serialization when serializable classes are disabled', function () {
    config()->set('cache.default', 'database');
    config()->set('cache.serializable_classes', false);
    config()->set('ai.providers.gemini.model', 'gemini-3.8-flash');

    $service = app(AiSettingsService::class);
    $service->update([
        'default_provider' => 'gemini',
        'gemini_api_key' => 'AIzaSyDatabaseCacheKey7777',
        'gemini_model' => 'gemini-3.5-flash',
    ]);

    // First call populates the database cache; second call reads and deserializes from it.
    $first = $service->getProviderConfig('gemini');
    $second = $service->getProviderConfig('gemini');

    expect($first['model'])->toBe('gemini-3.5-flash')
        ->and($second['model'])->toBe('gemini-3.5-flash')
        ->and($second['api_key'])->toBe('AIzaSyDatabaseCacheKey7777');
});

test('test connection uses currently selected form model before saving and lists gemini 3.5 flash preset', function () {
    $this->actingAs(User::factory()->create());

    $presets = app(AiSettingsService::class)->availableModels()['gemini'];
    expect($presets)->toHaveKeys(['gemini-3.8-flash', 'gemini-3.6-flash', 'gemini-3.5-flash', 'gemini-3.5-flash-lite'])
        ->not->toHaveKey('gemini-2.5-flash');

    AiSetting::factory()->create([
        'default_provider' => 'gemini',
        'gemini_api_key' => 'AIzaSyUnsavedFormTestKey',
        'gemini_model' => 'gemini-3.8-flash',
    ]);

    Http::fake([
        'generativelanguage.googleapis.com/*' => Http::response([
            'outputs' => [
                ['type' => 'text', 'text' => 'OK'],
            ],
            'usage' => ['total_tokens' => 6],
        ], 200),
    ]);

    Livewire::test('ai-settings')
        ->call('applyModelPreset', 'gemini', 'gemini-3.5-flash')
        ->call('testConnection', 'gemini')
        ->assertSet('testResult.success', true)
        ->assertSet('testResult.model', 'gemini-3.5-flash');

    Http::assertSent(fn ($request) => ($request['model'] ?? null) === 'gemini-3.5-flash');
});

test('validation rejects invalid ai settings values', function () {
    $this->actingAs(User::factory()->create());

    Livewire::test('ai-settings')
        ->set('defaultProvider', 'unknown-provider')
        ->set('geminiBaseUrl', 'not-a-valid-url')
        ->set('geminiThinkingLevel', 'ultra')
        ->set('requestTimeout', 1)
        ->set('pollingInterval', 7)
        ->set('pollingBatchLimit', 500)
        ->call('save')
        ->assertHasErrors([
            'defaultProvider',
            'geminiBaseUrl',
            'geminiThinkingLevel',
            'requestTimeout',
            'pollingInterval',
            'pollingBatchLimit',
        ]);
});
