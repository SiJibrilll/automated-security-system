<?php

use App\Services\Ai\AiManager;
use App\Services\Ai\AiSettingsService;
use App\Services\Ai\DTOs\AiPrompt;
use Flux\Flux;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component
{
    public string $defaultProvider = 'gemini';

    public string $activeTab = 'gemini';

    public string $geminiApiKey = '';

    public string $geminiModel = '';

    public string $geminiBaseUrl = '';

    public string $geminiThinkingLevel = 'low';

    public string $anthropicApiKey = '';

    public string $anthropicModel = '';

    public string $anthropicBaseUrl = '';

    public string $openaiApiKey = '';

    public string $openaiModel = '';

    public string $openaiBaseUrl = '';

    public string $httpProxy = '';

    public int $requestTimeout = 90;

    public int $connectTimeout = 15;

    public bool $pollingEnabled = true;

    public int $pollingInterval = 5;

    public int $pollingBatchLimit = 10;

    public bool $showResetModal = false;

    /**
     * @var array{success: bool, provider: string, model: string, message: string, latency_ms: int, tokens_used: ?int}|null
     */
    public ?array $testResult = null;

    public function mount(AiSettingsService $settings): void
    {
        $this->loadFromSettings($settings);
        $this->activeTab = $this->defaultProvider;
    }

    /**
     * Load current effective settings into component state (never hydrating raw API keys).
     */
    protected function loadFromSettings(AiSettingsService $settings): void
    {
        $this->defaultProvider = $settings->getDefaultProvider();

        $gemini = $settings->getProviderConfig('gemini');
        $anthropic = $settings->getProviderConfig('anthropic');
        $openai = $settings->getProviderConfig('openai');
        $network = $settings->getNetworkConfig();
        $polling = $settings->getPollingConfig();

        $this->geminiApiKey = '';
        $this->geminiModel = is_string($gemini['model'] ?? null) ? $gemini['model'] : 'gemini-3.8-flash';
        $this->geminiBaseUrl = is_string($gemini['base_url'] ?? null) ? $gemini['base_url'] : '';
        $this->geminiThinkingLevel = is_string($gemini['thinking_level'] ?? null) ? $gemini['thinking_level'] : 'low';

        $this->anthropicApiKey = '';
        $this->anthropicModel = is_string($anthropic['model'] ?? null) ? $anthropic['model'] : 'claude-3-5-sonnet-20241022';
        $this->anthropicBaseUrl = is_string($anthropic['base_url'] ?? null) ? $anthropic['base_url'] : '';

        $this->openaiApiKey = '';
        $this->openaiModel = is_string($openai['model'] ?? null) ? $openai['model'] : 'gpt-4o-mini';
        $this->openaiBaseUrl = is_string($openai['base_url'] ?? null) ? $openai['base_url'] : '';

        $this->httpProxy = $network['proxy'] ?? '';
        $this->requestTimeout = $network['timeout'];
        $this->connectTimeout = $network['connect_timeout'];

        $this->pollingEnabled = $polling['enabled'];
        $this->pollingInterval = $polling['interval'];
        $this->pollingBatchLimit = $polling['batch_limit'];
    }

    /**
     * Get provider status metadata without exposing raw API keys.
     *
     * @return array<string, array{configured: bool, source: string, masked_key: ?string, model: string, base_url: ?string, has_db_key: bool}>
     */
    #[Computed]
    public function providerStatuses(): array
    {
        return app(AiSettingsService::class)->getProviderStatuses();
    }

    /**
     * Get curated model presets per provider.
     *
     * @return array<string, array<string, string>>
     */
    #[Computed]
    public function availableModels(): array
    {
        return app(AiSettingsService::class)->availableModels();
    }

    /**
     * Check whether any database overrides exist.
     */
    #[Computed]
    public function hasDatabaseOverrides(): bool
    {
        return app(AiSettingsService::class)->getRecord() !== null;
    }

    /**
     * Switch the visible configuration tab.
     */
    public function selectTab(string $provider): void
    {
        if (in_array($provider, AiSettingsService::PROVIDERS, true)) {
            $this->activeTab = $provider;
        }
    }

    /**
     * Apply a preset model name to the specified provider.
     */
    public function applyModelPreset(string $provider, string $model): void
    {
        match ($provider) {
            'gemini' => $this->geminiModel = $model,
            'anthropic' => $this->anthropicModel = $model,
            'openai' => $this->openaiModel = $model,
            default => null,
        };
    }

    /**
     * Validate and persist AI settings to the database.
     */
    public function save(AiSettingsService $settings): void
    {
        $validated = $this->validate([
            'defaultProvider' => ['required', 'string', Rule::in(AiSettingsService::PROVIDERS)],
            'geminiApiKey' => ['nullable', 'string', 'max:500'],
            'geminiModel' => ['required', 'string', 'max:120'],
            'geminiBaseUrl' => ['nullable', 'url:http,https', 'max:255'],
            'geminiThinkingLevel' => ['required', 'string', Rule::in(AiSettingsService::GEMINI_THINKING_LEVELS)],
            'anthropicApiKey' => ['nullable', 'string', 'max:500'],
            'anthropicModel' => ['required', 'string', 'max:120'],
            'anthropicBaseUrl' => ['nullable', 'url:http,https', 'max:255'],
            'openaiApiKey' => ['nullable', 'string', 'max:500'],
            'openaiModel' => ['required', 'string', 'max:120'],
            'openaiBaseUrl' => ['nullable', 'url:http,https', 'max:255'],
            'httpProxy' => ['nullable', 'string', 'max:255'],
            'requestTimeout' => ['required', 'integer', 'min:5', 'max:300'],
            'connectTimeout' => ['required', 'integer', 'min:3', 'max:120'],
            'pollingEnabled' => ['required', 'boolean'],
            'pollingInterval' => ['required', 'integer', Rule::in(AiSettingsService::POLLING_INTERVALS)],
            'pollingBatchLimit' => ['required', 'integer', 'min:1', 'max:100'],
        ]);

        $settings->update([
            'default_provider' => $validated['defaultProvider'],
            'gemini_api_key' => $validated['geminiApiKey'],
            'gemini_model' => $validated['geminiModel'],
            'gemini_base_url' => $validated['geminiBaseUrl'],
            'gemini_thinking_level' => $validated['geminiThinkingLevel'],
            'anthropic_api_key' => $validated['anthropicApiKey'],
            'anthropic_model' => $validated['anthropicModel'],
            'anthropic_base_url' => $validated['anthropicBaseUrl'],
            'openai_api_key' => $validated['openaiApiKey'],
            'openai_model' => $validated['openaiModel'],
            'openai_base_url' => $validated['openaiBaseUrl'],
            'http_proxy' => $validated['httpProxy'],
            'request_timeout' => $validated['requestTimeout'],
            'connect_timeout' => $validated['connectTimeout'],
            'polling_enabled' => $validated['pollingEnabled'],
            'polling_interval' => $validated['pollingInterval'],
            'polling_batch_limit' => $validated['pollingBatchLimit'],
        ]);

        $this->geminiApiKey = '';
        $this->anthropicApiKey = '';
        $this->openaiApiKey = '';

        unset($this->providerStatuses, $this->hasDatabaseOverrides);

        Flux::toast(
            variant: 'success',
            text: __('Pengaturan AI berhasil disimpan dan langsung aktif digunakan.')
        );
    }

    /**
     * Clear the database-stored API key for a specific provider.
     */
    public function clearProviderKey(string $provider, AiSettingsService $settings): void
    {
        if (! in_array($provider, ['gemini', 'anthropic', 'openai'], true)) {
            return;
        }

        $settings->clearApiKey($provider);

        unset($this->providerStatuses, $this->hasDatabaseOverrides);

        Flux::toast(
            variant: 'success',
            text: __('Token database untuk :provider dihapus. Sistem akan menggunakan nilai .env jika tersedia.', ['provider' => strtoupper($provider)])
        );
    }

    /**
     * Test connectivity to the specified (or default) AI provider using current form values
     * merged over persisted configuration.
     */
    public function testConnection(?string $provider, AiManager $ai, AiSettingsService $settings): void
    {
        $targetProvider = ($provider !== null && in_array($provider, AiSettingsService::PROVIDERS, true))
            ? $provider
            : $this->defaultProvider;

        $config = $settings->getProviderConfig($targetProvider);
        $config['proxy'] = trim($this->httpProxy) !== '' ? trim($this->httpProxy) : ($config['proxy'] ?? null);
        $config['timeout'] = $this->requestTimeout;
        $config['connect_timeout'] = $this->connectTimeout;

        if ($targetProvider === 'gemini') {
            if (trim($this->geminiApiKey) !== '') {
                $config['api_key'] = trim($this->geminiApiKey);
            }
            if (trim($this->geminiModel) !== '') {
                $config['model'] = trim($this->geminiModel);
            }
            if (trim($this->geminiBaseUrl) !== '') {
                $config['base_url'] = trim($this->geminiBaseUrl);
            }
            $config['thinking_level'] = $this->geminiThinkingLevel;
        } elseif ($targetProvider === 'anthropic') {
            if (trim($this->anthropicApiKey) !== '') {
                $config['api_key'] = trim($this->anthropicApiKey);
            }
            if (trim($this->anthropicModel) !== '') {
                $config['model'] = trim($this->anthropicModel);
            }
            if (trim($this->anthropicBaseUrl) !== '') {
                $config['base_url'] = trim($this->anthropicBaseUrl);
            }
        } elseif ($targetProvider === 'openai') {
            if (trim($this->openaiApiKey) !== '') {
                $config['api_key'] = trim($this->openaiApiKey);
            }
            if (trim($this->openaiModel) !== '') {
                $config['model'] = trim($this->openaiModel);
            }
            if (trim($this->openaiBaseUrl) !== '') {
                $config['base_url'] = trim($this->openaiBaseUrl);
            }
        }

        $startedAt = microtime(true);

        $prompt = new AiPrompt(
            userPrompt: 'Balas hanya dengan kata: OK',
            systemPrompt: 'Jawab sesingkat mungkin.',
            temperature: 0.0,
            maxTokens: 16,
        );

        $response = $ai->makeDriverWithConfig($targetProvider, $config)->analyze($prompt);
        $latencyMs = (int) round((microtime(true) - $startedAt) * 1000);

        $this->testResult = [
            'success' => $response->isSuccessful(),
            'provider' => $response->provider,
            'model' => $response->model,
            'message' => $response->isSuccessful()
                ? __('Koneksi berhasil! Model merespons dalam :ms ms.', ['ms' => $latencyMs])
                : ($response->errorMessage ?: __('Gagal terhubung ke provider AI.')),
            'latency_ms' => $latencyMs,
            'tokens_used' => $response->tokensUsed,
        ];

        Flux::toast(
            variant: $response->isSuccessful() ? 'success' : 'danger',
            text: $response->isSuccessful()
                ? __('Tes koneksi :provider (:model) berhasil!', ['provider' => strtoupper($response->provider), 'model' => $response->model])
                : __('Tes koneksi :provider gagal: :error', ['provider' => strtoupper($response->provider), 'error' => $response->errorMessage ?? 'Unknown error'])
        );
    }

    /**
     * Reset all database overrides and revert back to .env defaults.
     */
    public function resetToDefaults(AiSettingsService $settings): void
    {
        $settings->resetToEnvironmentDefaults();
        $this->loadFromSettings($settings);
        $this->activeTab = $this->defaultProvider;
        $this->showResetModal = false;
        $this->testResult = null;

        unset($this->providerStatuses, $this->hasDatabaseOverrides);

        Flux::toast(
            variant: 'success',
            text: __('Semua pengaturan AI dikembalikan ke nilai bawaan .env.')
        );
    }
};
?>

<div class="space-y-6 pb-12">
    {{-- Header Section --}}
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <div class="flex flex-wrap items-center gap-2.5">
                <flux:heading size="xl" level="1" class="font-bold tracking-tight">
                    {{ __('Pengaturan AI & Model') }}
                </flux:heading>
                <flux:badge color="indigo" size="sm" class="font-mono">
                    {{ strtoupper($defaultProvider) }} · {{ $this->providerStatuses[$defaultProvider]['model'] ?? '-' }}
                </flux:badge>
                @if ($this->hasDatabaseOverrides)
                    <flux:badge color="emerald" size="sm">
                        {{ __('Override Database Aktif') }}
                    </flux:badge>
                @else
                    <flux:badge color="zinc" size="sm">
                        {{ __('Bawaan .env') }}
                    </flux:badge>
                @endif
            </div>
            <flux:subheading class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">
                {{ __('Kelola provider AI aktif, pilih model, dan perbarui token API secara langsung tanpa perlu mengedit file .env.') }}
            </flux:subheading>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <flux:button
                type="button"
                wire:click="testConnection('{{ $defaultProvider }}')"
                wire:loading.attr="disabled"
                icon="bolt"
                variant="subtle"
                size="sm"
            >
                <span wire:loading.remove wire:target="testConnection">{{ __('Tes Koneksi Aktif') }}</span>
                <span wire:loading wire:target="testConnection">{{ __('Menguji...') }}</span>
            </flux:button>

            @if ($this->hasDatabaseOverrides)
                <flux:button
                    type="button"
                    wire:click="$set('showResetModal', true)"
                    icon="arrow-path"
                    variant="danger"
                    size="sm"
                >
                    {{ __('Reset ke .env') }}
                </flux:button>
            @endif
        </div>
    </div>

    {{-- Connection Test Result Banner --}}
    @if ($testResult !== null)
        <flux:callout
            :variant="$testResult['success'] ? 'success' : 'danger'"
            :icon="$testResult['success'] ? 'check-circle' : 'exclamation-triangle'"
        >
            <flux:callout.heading>
                {{ $testResult['success'] ? __('Tes Koneksi Berhasil') : __('Tes Koneksi Gagal') }}
                — {{ strtoupper($testResult['provider']) }} ({{ $testResult['model'] }})
            </flux:callout.heading>
            <flux:callout.text>
                {{ $testResult['message'] }}
                @if ($testResult['tokens_used'] !== null)
                    <span class="ml-2 font-mono text-xs opacity-80">({{ $testResult['tokens_used'] }} token)</span>
                @endif
            </flux:callout.text>
        </flux:callout>
    @endif

    {{-- Provider Overview Cards --}}
    @php
        $providerMeta = [
            'gemini' => ['label' => 'Google Gemini', 'desc' => 'Gemini 3.8 / 3.6 / 3.5 Flash'],
            'anthropic' => ['label' => 'Anthropic Claude', 'desc' => 'Claude Sonnet & Haiku'],
            'openai' => ['label' => 'OpenAI', 'desc' => 'GPT-4o, GPT-4.1 & o4-mini'],
            'mock' => ['label' => 'Mock (Simulasi)', 'desc' => 'Analisis lokal tanpa token API'],
        ];
    @endphp

    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
        @foreach ($providerMeta as $key => $meta)
            @php
                $status = $this->providerStatuses[$key];
                $isActiveDefault = $defaultProvider === $key;
                $isSelectedTab = $activeTab === $key;
            @endphp
            <button
                type="button"
                wire:key="provider-card-{{ $key }}"
                wire:click="selectTab('{{ $key }}')"
                class="group flex flex-col justify-between rounded-xl border p-4 text-left transition-all {{ $isSelectedTab ? 'border-indigo-500 bg-indigo-50/50 ring-1 ring-indigo-500 dark:border-indigo-400 dark:bg-indigo-950/30 dark:ring-indigo-400' : 'border-zinc-200 bg-white hover:border-zinc-300 dark:border-zinc-800 dark:bg-zinc-900 dark:hover:border-zinc-700' }}"
            >
                <div class="flex items-start justify-between gap-2">
                    <div>
                        <div class="flex items-center gap-2">
                            <span class="text-sm font-semibold text-zinc-900 dark:text-white">{{ $meta['label'] }}</span>
                            @if ($isActiveDefault)
                                <flux:badge color="indigo" size="sm">{{ __('Aktif') }}</flux:badge>
                            @endif
                        </div>
                        <p class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">{{ $meta['desc'] }}</p>
                    </div>
                </div>

                <div class="mt-4 flex items-center justify-between gap-2 border-t border-zinc-100 pt-3 dark:border-zinc-800">
                    <span class="truncate font-mono text-xs text-zinc-600 dark:text-zinc-300" title="{{ $status['model'] }}">
                        {{ $status['model'] ?: '-' }}
                    </span>

                    @if ($status['source'] === 'database')
                        <flux:badge color="emerald" size="sm">{{ __('Token DB') }}</flux:badge>
                    @elseif ($status['source'] === 'env')
                        <flux:badge color="sky" size="sm">{{ __('Token .env') }}</flux:badge>
                    @elseif ($status['source'] === 'builtin')
                        <flux:badge color="zinc" size="sm">{{ __('Siap') }}</flux:badge>
                    @else
                        <flux:badge color="amber" size="sm">{{ __('Belum Diatur') }}</flux:badge>
                    @endif
                </div>
            </button>
        @endforeach
    </div>

    <form wire:submit="save" class="space-y-6">
        {{-- Active Provider Selection & Provider Configuration Panel --}}
        <div class="rounded-xl border border-zinc-200 bg-white shadow-xs dark:border-zinc-800 dark:bg-zinc-900">
            <div class="flex flex-col gap-4 border-b border-zinc-200 p-5 sm:flex-row sm:items-center sm:justify-between dark:border-zinc-800">
                <div>
                    <flux:heading size="lg">{{ __('Konfigurasi Provider & Model AI') }}</flux:heading>
                    <flux:text class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">
                        {{ __('Pilih provider utama yang digunakan sistem untuk analisis insiden, lalu atur token API dan model di bawah.') }}
                    </flux:text>
                </div>

                <div class="w-full sm:w-64">
                    <flux:select wire:model.live="defaultProvider" :label="__('Provider Default Aktif')" size="sm">
                        <flux:select.option value="gemini">{{ __('Google Gemini') }}</flux:select.option>
                        <flux:select.option value="anthropic">{{ __('Anthropic Claude') }}</flux:select.option>
                        <flux:select.option value="openai">{{ __('OpenAI') }}</flux:select.option>
                        <flux:select.option value="mock">{{ __('Mock (Simulasi Lokal)') }}</flux:select.option>
                    </flux:select>
                </div>
            </div>

            {{-- Provider Tabs --}}
            <div class="flex flex-wrap gap-1 border-b border-zinc-200 bg-zinc-50/70 px-5 pt-3 dark:border-zinc-800 dark:bg-zinc-950/40">
                @foreach ($providerMeta as $key => $meta)
                    <button
                        type="button"
                        wire:key="provider-tab-{{ $key }}"
                        wire:click="selectTab('{{ $key }}')"
                        class="rounded-t-lg border-b-2 px-4 py-2 text-sm font-medium transition-colors {{ $activeTab === $key ? 'border-indigo-500 text-indigo-600 dark:border-indigo-400 dark:text-indigo-400' : 'border-transparent text-zinc-500 hover:text-zinc-800 dark:text-zinc-400 dark:hover:text-zinc-200' }}"
                    >
                        {{ $meta['label'] }}
                    </button>
                @endforeach
            </div>

            {{-- Active Tab Content --}}
            <div class="p-5">
                @if ($activeTab === 'gemini')
                    @php($geminiStatus = $this->providerStatuses['gemini'])
                    <div class="space-y-5">
                        <div class="flex flex-col gap-3 rounded-lg border border-zinc-200 bg-zinc-50 p-4 sm:flex-row sm:items-center sm:justify-between dark:border-zinc-800 dark:bg-zinc-950/60">
                            <div class="space-y-1">
                                <div class="flex items-center gap-2 text-sm font-medium text-zinc-900 dark:text-white">
                                    <span>{{ __('Status Token Gemini API') }}</span>
                                    @if ($geminiStatus['source'] === 'database')
                                        <flux:badge color="emerald" size="sm">{{ __('Tersimpan di Database (Terenkripsi)') }}</flux:badge>
                                    @elseif ($geminiStatus['source'] === 'env')
                                        <flux:badge color="sky" size="sm">{{ __('Menggunakan .env') }}</flux:badge>
                                    @else
                                        <flux:badge color="amber" size="sm">{{ __('Belum Dikonfigurasi') }}</flux:badge>
                                    @endif
                                </div>
                                @if ($geminiStatus['masked_key'])
                                    <p class="font-mono text-xs text-zinc-500 dark:text-zinc-400">
                                        {{ __('Token aktif:') }} {{ $geminiStatus['masked_key'] }}
                                    </p>
                                @else
                                    <p class="text-xs text-zinc-500 dark:text-zinc-400">
                                        {{ __('Masukkan API Key Google AI Studio di bawah untuk mengaktifkan Gemini.') }}
                                    </p>
                                @endif
                            </div>

                            <div class="flex items-center gap-2">
                                <flux:button
                                    type="button"
                                    wire:click="testConnection('gemini')"
                                    wire:loading.attr="disabled"
                                    size="sm"
                                    variant="subtle"
                                    icon="bolt"
                                >
                                    {{ __('Tes Gemini') }}
                                </flux:button>
                                @if ($geminiStatus['has_db_key'])
                                    <flux:button
                                        type="button"
                                        wire:click="clearProviderKey('gemini')"
                                        size="sm"
                                        variant="danger"
                                        icon="trash"
                                    >
                                        {{ __('Hapus Token DB') }}
                                    </flux:button>
                                @endif
                            </div>
                        </div>

                        <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
                            <div class="md:col-span-2">
                                <flux:input
                                    wire:model="geminiApiKey"
                                    :label="__('Gemini API Key Baru')"
                                    type="password"
                                    viewable
                                    autocomplete="off"
                                    placeholder="{{ $geminiStatus['configured'] ? __('Kosongkan jika tidak ingin mengubah token aktif') : __('AIza...') }}"
                                    :description="__('Token disimpan dalam bentuk terenkripsi di database dan tidak pernah ditampilkan kembali secara utuh.')"
                                />
                            </div>

                            <div class="space-y-2">
                                <flux:input
                                    wire:model="geminiModel"
                                    :label="__('Model Gemini')"
                                    type="text"
                                    required
                                    placeholder="gemini-3.8-flash"
                                    :description="__('Pilih dari preset cepat di bawah atau ketik nama model Gemini lainnya.')"
                                />
                                <div class="flex flex-wrap gap-1.5">
                                    @foreach ($this->availableModels['gemini'] as $modelId => $modelLabel)
                                        <button
                                            type="button"
                                            wire:key="gemini-preset-{{ $modelId }}"
                                            wire:click="applyModelPreset('gemini', '{{ $modelId }}')"
                                            class="rounded-md border px-2 py-1 font-mono text-xs transition-colors {{ $geminiModel === $modelId ? 'border-indigo-500 bg-indigo-50 text-indigo-700 dark:border-indigo-400 dark:bg-indigo-950/60 dark:text-indigo-300' : 'border-zinc-200 bg-zinc-50 text-zinc-600 hover:border-zinc-300 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-300' }}"
                                        >
                                            {{ $modelId }}
                                        </button>
                                    @endforeach
                                </div>
                            </div>

                            <flux:select
                                wire:model="geminiThinkingLevel"
                                :label="__('Thinking Level')"
                                :description="__('Tingkat penalaran untuk model Gemini 3.x (Interactions API).')"
                            >
                                <flux:select.option value="none">{{ __('None (Tanpa Thinking)') }}</flux:select.option>
                                <flux:select.option value="minimal">{{ __('Minimal') }}</flux:select.option>
                                <flux:select.option value="low">{{ __('Low (Disarankan)') }}</flux:select.option>
                                <flux:select.option value="medium">{{ __('Medium') }}</flux:select.option>
                                <flux:select.option value="high">{{ __('High') }}</flux:select.option>
                            </flux:select>

                            <div class="md:col-span-2">
                                <flux:input
                                    wire:model="geminiBaseUrl"
                                    :label="__('Base URL (Opsional)')"
                                    type="url"
                                    placeholder="https://generativelanguage.googleapis.com/v1beta"
                                    :description="__('Biarkan default kecuali Anda menggunakan proxy gateway khusus.')"
                                />
                            </div>
                        </div>
                    </div>
                @elseif ($activeTab === 'anthropic')
                    @php($anthropicStatus = $this->providerStatuses['anthropic'])
                    <div class="space-y-5">
                        <div class="flex flex-col gap-3 rounded-lg border border-zinc-200 bg-zinc-50 p-4 sm:flex-row sm:items-center sm:justify-between dark:border-zinc-800 dark:bg-zinc-950/60">
                            <div class="space-y-1">
                                <div class="flex items-center gap-2 text-sm font-medium text-zinc-900 dark:text-white">
                                    <span>{{ __('Status Token Anthropic API') }}</span>
                                    @if ($anthropicStatus['source'] === 'database')
                                        <flux:badge color="emerald" size="sm">{{ __('Tersimpan di Database (Terenkripsi)') }}</flux:badge>
                                    @elseif ($anthropicStatus['source'] === 'env')
                                        <flux:badge color="sky" size="sm">{{ __('Menggunakan .env') }}</flux:badge>
                                    @else
                                        <flux:badge color="amber" size="sm">{{ __('Belum Dikonfigurasi') }}</flux:badge>
                                    @endif
                                </div>
                                @if ($anthropicStatus['masked_key'])
                                    <p class="font-mono text-xs text-zinc-500 dark:text-zinc-400">
                                        {{ __('Token aktif:') }} {{ $anthropicStatus['masked_key'] }}
                                    </p>
                                @else
                                    <p class="text-xs text-zinc-500 dark:text-zinc-400">
                                        {{ __('Masukkan API Key Anthropic Console di bawah untuk mengaktifkan Claude.') }}
                                    </p>
                                @endif
                            </div>

                            <div class="flex items-center gap-2">
                                <flux:button
                                    type="button"
                                    wire:click="testConnection('anthropic')"
                                    wire:loading.attr="disabled"
                                    size="sm"
                                    variant="subtle"
                                    icon="bolt"
                                >
                                    {{ __('Tes Anthropic') }}
                                </flux:button>
                                @if ($anthropicStatus['has_db_key'])
                                    <flux:button
                                        type="button"
                                        wire:click="clearProviderKey('anthropic')"
                                        size="sm"
                                        variant="danger"
                                        icon="trash"
                                    >
                                        {{ __('Hapus Token DB') }}
                                    </flux:button>
                                @endif
                            </div>
                        </div>

                        <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
                            <div class="md:col-span-2">
                                <flux:input
                                    wire:model="anthropicApiKey"
                                    :label="__('Anthropic API Key Baru')"
                                    type="password"
                                    viewable
                                    autocomplete="off"
                                    placeholder="{{ $anthropicStatus['configured'] ? __('Kosongkan jika tidak ingin mengubah token aktif') : __('sk-ant-...') }}"
                                    :description="__('Token disimpan dalam bentuk terenkripsi di database.')"
                                />
                            </div>

                            <div class="space-y-2 md:col-span-2">
                                <flux:input
                                    wire:model="anthropicModel"
                                    :label="__('Model Anthropic Claude')"
                                    type="text"
                                    required
                                    placeholder="claude-3-5-sonnet-20241022"
                                    :description="__('Pilih dari preset cepat di bawah atau ketik ID model Claude lainnya.')"
                                />
                                <div class="flex flex-wrap gap-1.5">
                                    @foreach ($this->availableModels['anthropic'] as $modelId => $modelLabel)
                                        <button
                                            type="button"
                                            wire:key="anthropic-preset-{{ $modelId }}"
                                            wire:click="applyModelPreset('anthropic', '{{ $modelId }}')"
                                            class="rounded-md border px-2 py-1 font-mono text-xs transition-colors {{ $anthropicModel === $modelId ? 'border-indigo-500 bg-indigo-50 text-indigo-700 dark:border-indigo-400 dark:bg-indigo-950/60 dark:text-indigo-300' : 'border-zinc-200 bg-zinc-50 text-zinc-600 hover:border-zinc-300 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-300' }}"
                                        >
                                            {{ $modelId }}
                                        </button>
                                    @endforeach
                                </div>
                            </div>

                            <div class="md:col-span-2">
                                <flux:input
                                    wire:model="anthropicBaseUrl"
                                    :label="__('Base URL (Opsional)')"
                                    type="url"
                                    placeholder="https://api.anthropic.com/v1"
                                />
                            </div>
                        </div>
                    </div>
                @elseif ($activeTab === 'openai')
                    @php($openaiStatus = $this->providerStatuses['openai'])
                    <div class="space-y-5">
                        <div class="flex flex-col gap-3 rounded-lg border border-zinc-200 bg-zinc-50 p-4 sm:flex-row sm:items-center sm:justify-between dark:border-zinc-800 dark:bg-zinc-950/60">
                            <div class="space-y-1">
                                <div class="flex items-center gap-2 text-sm font-medium text-zinc-900 dark:text-white">
                                    <span>{{ __('Status Token OpenAI API') }}</span>
                                    @if ($openaiStatus['source'] === 'database')
                                        <flux:badge color="emerald" size="sm">{{ __('Tersimpan di Database (Terenkripsi)') }}</flux:badge>
                                    @elseif ($openaiStatus['source'] === 'env')
                                        <flux:badge color="sky" size="sm">{{ __('Menggunakan .env') }}</flux:badge>
                                    @else
                                        <flux:badge color="amber" size="sm">{{ __('Belum Dikonfigurasi') }}</flux:badge>
                                    @endif
                                </div>
                                @if ($openaiStatus['masked_key'])
                                    <p class="font-mono text-xs text-zinc-500 dark:text-zinc-400">
                                        {{ __('Token aktif:') }} {{ $openaiStatus['masked_key'] }}
                                    </p>
                                @else
                                    <p class="text-xs text-zinc-500 dark:text-zinc-400">
                                        {{ __('Masukkan API Key OpenAI di bawah untuk mengaktifkan model GPT.') }}
                                    </p>
                                @endif
                            </div>

                            <div class="flex items-center gap-2">
                                <flux:button
                                    type="button"
                                    wire:click="testConnection('openai')"
                                    wire:loading.attr="disabled"
                                    size="sm"
                                    variant="subtle"
                                    icon="bolt"
                                >
                                    {{ __('Tes OpenAI') }}
                                </flux:button>
                                @if ($openaiStatus['has_db_key'])
                                    <flux:button
                                        type="button"
                                        wire:click="clearProviderKey('openai')"
                                        size="sm"
                                        variant="danger"
                                        icon="trash"
                                    >
                                        {{ __('Hapus Token DB') }}
                                    </flux:button>
                                @endif
                            </div>
                        </div>

                        <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
                            <div class="md:col-span-2">
                                <flux:input
                                    wire:model="openaiApiKey"
                                    :label="__('OpenAI API Key Baru')"
                                    type="password"
                                    viewable
                                    autocomplete="off"
                                    placeholder="{{ $openaiStatus['configured'] ? __('Kosongkan jika tidak ingin mengubah token aktif') : __('sk-proj-...') }}"
                                    :description="__('Token disimpan dalam bentuk terenkripsi di database.')"
                                />
                            </div>

                            <div class="space-y-2 md:col-span-2">
                                <flux:input
                                    wire:model="openaiModel"
                                    :label="__('Model OpenAI')"
                                    type="text"
                                    required
                                    placeholder="gpt-4o-mini"
                                    :description="__('Pilih dari preset cepat di bawah atau ketik ID model OpenAI (atau endpoint OpenAI-compatible) lainnya.')"
                                />
                                <div class="flex flex-wrap gap-1.5">
                                    @foreach ($this->availableModels['openai'] as $modelId => $modelLabel)
                                        <button
                                            type="button"
                                            wire:key="openai-preset-{{ $modelId }}"
                                            wire:click="applyModelPreset('openai', '{{ $modelId }}')"
                                            class="rounded-md border px-2 py-1 font-mono text-xs transition-colors {{ $openaiModel === $modelId ? 'border-indigo-500 bg-indigo-50 text-indigo-700 dark:border-indigo-400 dark:bg-indigo-950/60 dark:text-indigo-300' : 'border-zinc-200 bg-zinc-50 text-zinc-600 hover:border-zinc-300 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-300' }}"
                                        >
                                            {{ $modelId }}
                                        </button>
                                    @endforeach
                                </div>
                            </div>

                            <div class="md:col-span-2">
                                <flux:input
                                    wire:model="openaiBaseUrl"
                                    :label="__('Base URL (Opsional)')"
                                    type="url"
                                    placeholder="https://api.openai.com/v1"
                                    :description="__('Dapat diarahkan ke layanan OpenAI-compatible seperti OpenRouter, vLLM, atau Ollama.')"
                                />
                            </div>
                        </div>
                    </div>
                @else
                    <div class="space-y-4">
                        <flux:callout variant="secondary" icon="information-circle">
                            <flux:callout.heading>{{ __('Mode Simulasi Lokal (Mock AI)') }}</flux:callout.heading>
                            <flux:callout.text>
                                {{ __('Provider Mock menghasilkan analisis insiden simulasi secara lokal tanpa memerlukan API Key atau koneksi internet. Cocok untuk pengujian sistem, demo, atau saat kuota API habis.') }}
                            </flux:callout.text>
                        </flux:callout>

                        <div class="flex items-center justify-end">
                            <flux:button
                                type="button"
                                wire:click="testConnection('mock')"
                                wire:loading.attr="disabled"
                                size="sm"
                                variant="subtle"
                                icon="bolt"
                            >
                                {{ __('Tes Mock Driver') }}
                            </flux:button>
                        </div>
                    </div>
                @endif
            </div>
        </div>

        {{-- Network & Auto-Polling Settings --}}
        <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
            {{-- Network & Timeout --}}
            <div class="rounded-xl border border-zinc-200 bg-white p-5 shadow-xs dark:border-zinc-800 dark:bg-zinc-900">
                <flux:heading size="lg">{{ __('Jaringan & Batas Waktu') }}</flux:heading>
                <flux:text class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">
                    {{ __('Berlaku untuk seluruh panggilan HTTP ke provider AI.') }}
                </flux:text>

                <div class="mt-5 space-y-4">
                    <flux:input
                        wire:model="httpProxy"
                        :label="__('HTTP / SOCKS5 Proxy (Opsional)')"
                        type="text"
                        placeholder="http://127.0.0.1:7890"
                        :description="__('Kosongkan jika koneksi internet tidak memerlukan proxy.')"
                    />

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <flux:input
                            wire:model="requestTimeout"
                            :label="__('Request Timeout (detik)')"
                            type="number"
                            min="5"
                            max="300"
                            required
                        />

                        <flux:input
                            wire:model="connectTimeout"
                            :label="__('Connect Timeout (detik)')"
                            type="number"
                            min="3"
                            max="120"
                            required
                        />
                    </div>
                </div>
            </div>

            {{-- Auto Polling --}}
            <div class="rounded-xl border border-zinc-200 bg-white p-5 shadow-xs dark:border-zinc-800 dark:bg-zinc-900">
                <flux:heading size="lg">{{ __('Auto-Polling Analisis Insiden') }}</flux:heading>
                <flux:text class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">
                    {{ __('Atur jadwal otomatis untuk menganalisis insiden baru yang belum diproses AI.') }}
                </flux:text>

                <div class="mt-5 space-y-4">
                    <flux:switch
                        wire:model="pollingEnabled"
                        :label="__('Aktifkan Auto-Polling Terjadwal')"
                        :description="__('Otomatis memproses insiden baru dan melewati panggilan AI jika tidak ada insiden baru.')"
                    />

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <flux:select wire:model="pollingInterval" :label="__('Interval Polling')">
                            <flux:select.option value="5">{{ __('Setiap 5 menit') }}</flux:select.option>
                            <flux:select.option value="10">{{ __('Setiap 10 menit') }}</flux:select.option>
                            <flux:select.option value="15">{{ __('Setiap 15 menit') }}</flux:select.option>
                            <flux:select.option value="30">{{ __('Setiap 30 menit') }}</flux:select.option>
                        </flux:select>

                        <flux:input
                            wire:model="pollingBatchLimit"
                            :label="__('Maks. Insiden per Batch')"
                            type="number"
                            min="1"
                            max="100"
                            required
                        />
                    </div>
                </div>
            </div>
        </div>

        {{-- Save Footer --}}
        <div class="flex flex-col gap-3 rounded-xl border border-zinc-200 bg-white p-4 sm:flex-row sm:items-center sm:justify-between dark:border-zinc-800 dark:bg-zinc-900">
            <p class="text-xs text-zinc-500 dark:text-zinc-400">
                {{ __('Perubahan langsung diterapkan ke layanan analisis AI dan worker tanpa perlu restart aplikasi.') }}
            </p>
            <div class="flex items-center justify-end gap-3">
                <flux:button type="submit" variant="primary" icon="check" data-test="save-ai-settings-button">
                    {{ __('Simpan Pengaturan AI') }}
                </flux:button>
            </div>
        </div>
    </form>

    {{-- Reset Confirmation Modal --}}
    <flux:modal wire:model="showResetModal" class="max-w-md">
        <div class="space-y-4">
            <div>
                <flux:heading size="lg">{{ __('Reset ke Nilai Bawaan .env?') }}</flux:heading>
                <flux:text class="mt-2">
                    {{ __('Semua token API, pilihan model, dan pengaturan AI yang tersimpan di database akan dihapus. Sistem akan kembali menggunakan konfigurasi dari file .env.') }}
                </flux:text>
            </div>

            <div class="flex justify-end gap-2">
                <flux:button type="button" variant="subtle" wire:click="$set('showResetModal', false)">
                    {{ __('Batal') }}
                </flux:button>
                <flux:button type="button" variant="danger" wire:click="resetToDefaults" data-test="confirm-reset-ai-settings-button">
                    {{ __('Ya, Reset Semua') }}
                </flux:button>
            </div>
        </div>
    </flux:modal>
</div>
