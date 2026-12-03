<?php

namespace App\Services\Ai;

use App\Models\AiSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Throwable;

class AiSettingsService
{
    public const string CACHE_KEY = 'ai_settings.current.v2';

    /**
     * Supported AI providers.
     *
     * @var list<string>
     */
    public const array PROVIDERS = ['gemini', 'anthropic', 'openai', 'mock'];

    /**
     * Supported Gemini thinking levels.
     *
     * @var list<string>
     */
    public const array GEMINI_THINKING_LEVELS = ['none', 'minimal', 'low', 'medium', 'high'];

    /**
     * Supported polling intervals in minutes.
     *
     * @var list<int>
     */
    public const array POLLING_INTERVALS = [5, 10, 15, 30];

    /**
     * Get the persisted AI settings record, or null if not yet created or table unavailable.
     *
     * Caches raw model attributes as a plain array so it stays compatible with Laravel's
     * restricted cache deserialization (serializable_classes = false) while keeping API keys encrypted.
     */
    public function getRecord(): ?AiSetting
    {
        try {
            $cached = Cache::remember(self::CACHE_KEY, now()->addMinutes(10), function (): array|false {
                if (! Schema::hasTable('ai_settings')) {
                    return false;
                }

                $record = AiSetting::query()->first();

                return $record instanceof AiSetting ? $record->getAttributes() : false;
            });

            if (! is_array($cached)) {
                return null;
            }

            return (new AiSetting)->newFromBuilder($cached);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Clear the cached AI settings and invalidate resolved AI drivers.
     */
    public function clearCache(): void
    {
        Cache::forget(self::CACHE_KEY);
        Cache::forget('ai_settings.current');

        if (app()->resolved(AiManager::class)) {
            app(AiManager::class)->forgetDrivers();
        }
    }

    /**
     * Return a lightweight version string that changes whenever persisted settings are updated.
     */
    public function version(): string
    {
        $record = $this->getRecord();

        if (! $record instanceof AiSetting) {
            return 'env';
        }

        return sprintf('%d:%s', $record->id, $record->updated_at?->format('U.u') ?? '0');
    }

    /**
     * Resolve the active default AI provider (DB override -> .env/config fallback).
     */
    public function getDefaultProvider(): string
    {
        $record = $this->getRecord();

        if ($record instanceof AiSetting && is_string($record->default_provider) && in_array($record->default_provider, self::PROVIDERS, true)) {
            return $record->default_provider;
        }

        return (string) config('ai.default', 'gemini');
    }

    /**
     * Resolve merged configuration for a given AI provider.
     *
     * @return array<string, mixed>
     */
    public function getProviderConfig(string $provider): array
    {
        /** @var array<string, mixed> $base */
        $base = (array) config("ai.providers.{$provider}", []);
        $record = $this->getRecord();

        if (! $record instanceof AiSetting) {
            return $base;
        }

        if ($record->http_proxy !== null && trim($record->http_proxy) !== '') {
            $base['proxy'] = trim($record->http_proxy);
        }

        if ($record->request_timeout !== null && $record->request_timeout > 0) {
            $base['timeout'] = $record->request_timeout;
        }

        if ($record->connect_timeout !== null && $record->connect_timeout > 0) {
            $base['connect_timeout'] = $record->connect_timeout;
        }

        return match ($provider) {
            'gemini' => $this->mergeProviderFields($base, [
                'api_key' => $record->gemini_api_key,
                'model' => $record->gemini_model,
                'base_url' => $record->gemini_base_url,
                'thinking_level' => $record->gemini_thinking_level,
            ]),
            'anthropic' => $this->mergeProviderFields($base, [
                'api_key' => $record->anthropic_api_key,
                'model' => $record->anthropic_model,
                'base_url' => $record->anthropic_base_url,
            ]),
            'openai' => $this->mergeProviderFields($base, [
                'api_key' => $record->openai_api_key,
                'model' => $record->openai_model,
                'base_url' => $record->openai_base_url,
            ]),
            default => $base,
        };
    }

    /**
     * Resolve global network & timeout configuration.
     *
     * @return array{proxy: ?string, timeout: int, connect_timeout: int}
     */
    public function getNetworkConfig(): array
    {
        $record = $this->getRecord();

        $proxy = $record instanceof AiSetting ? $record->http_proxy : null;
        if ($proxy === null || trim($proxy) === '') {
            $envProxy = config('ai.proxy');
            $proxy = is_string($envProxy) && trim($envProxy) !== '' ? trim($envProxy) : null;
        }

        return [
            'proxy' => $proxy,
            'timeout' => ($record instanceof AiSetting && $record->request_timeout !== null)
                ? $record->request_timeout
                : (int) config('ai.timeout', 90),
            'connect_timeout' => ($record instanceof AiSetting && $record->connect_timeout !== null)
                ? $record->connect_timeout
                : (int) config('ai.connect_timeout', 15),
        ];
    }

    /**
     * Resolve merged auto-polling configuration.
     *
     * @return array{enabled: bool, interval: int, batch_limit: int}
     */
    public function getPollingConfig(): array
    {
        $record = $this->getRecord();

        return [
            'enabled' => ($record instanceof AiSetting && $record->polling_enabled !== null)
                ? $record->polling_enabled
                : (bool) config('ai.polling.enabled', true),
            'interval' => ($record instanceof AiSetting && $record->polling_interval !== null)
                ? $record->polling_interval
                : (int) config('ai.polling.interval', 5),
            'batch_limit' => ($record instanceof AiSetting && $record->polling_batch_limit !== null)
                ? $record->polling_batch_limit
                : (int) config('ai.polling.batch_limit', 10),
        ];
    }

    /**
     * Get curated model presets for each provider.
     *
     * @return array<string, array<string, string>>
     */
    public function availableModels(): array
    {
        return [
            'gemini' => [
                'gemini-3.8-flash' => 'Gemini 3.8 Flash (Default)',
                'gemini-3.6-flash' => 'Gemini 3.6 Flash',
                'gemini-3.5-flash' => 'Gemini 3.5 Flash',
                'gemini-3.5-flash-lite' => 'Gemini 3.5 Flash-Lite',
            ],
            'anthropic' => [
                'claude-sonnet-4-20250514' => 'Claude Sonnet 4',
                'claude-3-7-sonnet-20250219' => 'Claude 3.7 Sonnet',
                'claude-3-5-sonnet-20241022' => 'Claude 3.5 Sonnet',
                'claude-3-5-haiku-20241022' => 'Claude 3.5 Haiku',
            ],
            'openai' => [
                'gpt-4o-mini' => 'GPT-4o Mini (Default)',
                'gpt-4o' => 'GPT-4o',
                'gpt-4.1-mini' => 'GPT-4.1 Mini',
                'gpt-4.1' => 'GPT-4.1',
                'o4-mini' => 'o4-mini',
            ],
            'mock' => [
                'mock-security-agent-v1' => 'Mock Security Agent v1 (Simulasi Lokal)',
            ],
        ];
    }

    /**
     * Build status summary for every AI provider without exposing raw API keys.
     *
     * @return array<string, array{configured: bool, source: string, masked_key: ?string, model: string, base_url: ?string, has_db_key: bool}>
     */
    public function getProviderStatuses(): array
    {
        $record = $this->getRecord();
        $statuses = [];

        foreach (self::PROVIDERS as $provider) {
            $merged = $this->getProviderConfig($provider);
            $model = is_string($merged['model'] ?? null) ? $merged['model'] : '';
            $baseUrl = is_string($merged['base_url'] ?? null) ? $merged['base_url'] : null;

            if ($provider === 'mock') {
                $statuses[$provider] = [
                    'configured' => true,
                    'source' => 'builtin',
                    'masked_key' => null,
                    'model' => $model,
                    'base_url' => null,
                    'has_db_key' => false,
                ];

                continue;
            }

            $dbKey = match ($provider) {
                'gemini' => $record?->gemini_api_key,
                'anthropic' => $record?->anthropic_api_key,
                'openai' => $record?->openai_api_key,
            };

            $envKey = config("ai.providers.{$provider}.api_key");
            $hasDbKey = is_string($dbKey) && trim($dbKey) !== '';
            $hasEnvKey = is_string($envKey) && trim($envKey) !== '';

            if ($hasDbKey) {
                $source = 'database';
                $effectiveKey = $dbKey;
            } elseif ($hasEnvKey) {
                $source = 'env';
                $effectiveKey = $envKey;
            } else {
                $source = 'none';
                $effectiveKey = null;
            }

            $statuses[$provider] = [
                'configured' => $effectiveKey !== null,
                'source' => $source,
                'masked_key' => $effectiveKey !== null ? self::maskApiKey($effectiveKey) : null,
                'model' => $model,
                'base_url' => $baseUrl,
                'has_db_key' => $hasDbKey,
            ];
        }

        return $statuses;
    }

    /**
     * Persist updated AI settings. Blank API keys are ignored so existing keys remain intact.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function update(array $attributes): AiSetting
    {
        $record = AiSetting::query()->first() ?? new AiSetting;

        $nullableStrings = [
            'default_provider',
            'gemini_model',
            'gemini_base_url',
            'gemini_thinking_level',
            'anthropic_model',
            'anthropic_base_url',
            'openai_model',
            'openai_base_url',
            'http_proxy',
        ];

        foreach ($nullableStrings as $field) {
            if (array_key_exists($field, $attributes)) {
                $value = $attributes[$field];
                $record->{$field} = is_string($value) && trim($value) !== '' ? trim($value) : null;
            }
        }

        foreach (['gemini_api_key', 'anthropic_api_key', 'openai_api_key'] as $secretField) {
            if (array_key_exists($secretField, $attributes)) {
                $value = $attributes[$secretField];
                if (is_string($value) && trim($value) !== '') {
                    $record->{$secretField} = trim($value);
                }
            }
        }

        foreach (['request_timeout', 'connect_timeout', 'polling_interval', 'polling_batch_limit'] as $intField) {
            if (array_key_exists($intField, $attributes)) {
                $value = $attributes[$intField];
                $record->{$intField} = is_numeric($value) ? (int) $value : null;
            }
        }

        if (array_key_exists('polling_enabled', $attributes)) {
            $record->polling_enabled = $attributes['polling_enabled'] === null
                ? null
                : (bool) $attributes['polling_enabled'];
        }

        $record->save();
        $this->clearCache();

        return $record;
    }

    /**
     * Remove the database-stored API key for a given provider so it falls back to .env (or unconfigured).
     */
    public function clearApiKey(string $provider): void
    {
        $column = match ($provider) {
            'gemini' => 'gemini_api_key',
            'anthropic' => 'anthropic_api_key',
            'openai' => 'openai_api_key',
            default => null,
        };

        if ($column === null) {
            return;
        }

        $record = AiSetting::query()->first();

        if ($record instanceof AiSetting) {
            $record->{$column} = null;
            $record->save();
            $this->clearCache();
        }
    }

    /**
     * Delete all database overrides and revert to .env configuration defaults.
     */
    public function resetToEnvironmentDefaults(): void
    {
        AiSetting::query()->delete();
        $this->clearCache();
    }

    /**
     * Mask an API key for safe display in the UI.
     */
    public static function maskApiKey(string $key): string
    {
        $trimmed = trim($key);
        $length = strlen($trimmed);

        if ($length <= 8) {
            return str_repeat('•', max(4, $length));
        }

        return substr($trimmed, 0, 4).str_repeat('•', 8).substr($trimmed, -4);
    }

    /**
     * Overlay non-empty string fields from DB onto base provider config.
     *
     * @param  array<string, mixed>  $base
     * @param  array<string, ?string>  $overrides
     * @return array<string, mixed>
     */
    protected function mergeProviderFields(array $base, array $overrides): array
    {
        foreach ($overrides as $key => $value) {
            if (is_string($value) && trim($value) !== '') {
                $base[$key] = trim($value);
            }
        }

        return $base;
    }
}
