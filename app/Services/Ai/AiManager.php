<?php

namespace App\Services\Ai;

use App\Services\Ai\Contracts\AiProviderContract;
use App\Services\Ai\Drivers\AnthropicAiDriver;
use App\Services\Ai\Drivers\GeminiAiDriver;
use App\Services\Ai\Drivers\MockAiDriver;
use App\Services\Ai\Drivers\OpenAiDriver;
use App\Services\Ai\DTOs\AiPrompt;
use App\Services\Ai\DTOs\AiResponse;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Manager;

/**
 * @mixin AiProviderContract
 */
class AiManager extends Manager
{
    protected ?string $resolvedSettingsVersion = null;

    public function __construct(
        Container $container,
        protected AiSettingsService $settings
    ) {
        parent::__construct($container);
    }

    /**
     * Get the default driver name.
     */
    public function getDefaultDriver(): string
    {
        return $this->settings->getDefaultProvider();
    }

    /**
     * Get a driver instance, automatically refreshing cached drivers if AI settings changed.
     *
     * @param  string|null  $driver
     */
    public function driver($driver = null): AiProviderContract
    {
        $currentVersion = $this->settings->version();

        if ($this->resolvedSettingsVersion !== null && $this->resolvedSettingsVersion !== $currentVersion) {
            $this->forgetDrivers();
        }

        $this->resolvedSettingsVersion = $currentVersion;

        return parent::driver($driver);
    }

    /**
     * Create the Gemini driver instance.
     */
    public function createGeminiDriver(): GeminiAiDriver
    {
        return new GeminiAiDriver($this->settings->getProviderConfig('gemini'));
    }

    /**
     * Create the Anthropic (Claude) driver instance.
     */
    public function createAnthropicDriver(): AnthropicAiDriver
    {
        return new AnthropicAiDriver($this->settings->getProviderConfig('anthropic'));
    }

    /**
     * Create the OpenAI driver instance.
     */
    public function createOpenaiDriver(): OpenAiDriver
    {
        return new OpenAiDriver($this->settings->getProviderConfig('openai'));
    }

    /**
     * Create the Mock driver instance.
     */
    public function createMockDriver(): MockAiDriver
    {
        return new MockAiDriver($this->settings->getProviderConfig('mock'));
    }

    /**
     * Create a one-off driver instance with custom configuration (e.g. for connection testing).
     *
     * @param  array<string, mixed>  $config
     */
    public function makeDriverWithConfig(string $provider, array $config): AiProviderContract
    {
        return match ($provider) {
            'gemini' => new GeminiAiDriver($config),
            'anthropic' => new AnthropicAiDriver($config),
            'openai' => new OpenAiDriver($config),
            default => new MockAiDriver($config),
        };
    }

    /**
     * Send a prompt to the default AI driver.
     */
    public function analyze(AiPrompt $prompt): AiResponse
    {
        return $this->driver()->analyze($prompt);
    }
}
