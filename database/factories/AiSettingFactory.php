<?php

namespace Database\Factories;

use App\Models\AiSetting;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AiSetting>
 */
class AiSettingFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'default_provider' => 'gemini',
            'gemini_model' => 'gemini-3.8-flash',
            'gemini_thinking_level' => 'low',
            'anthropic_model' => 'claude-3-5-sonnet-20241022',
            'openai_model' => 'gpt-4o-mini',
            'request_timeout' => 90,
            'connect_timeout' => 15,
            'polling_enabled' => true,
            'polling_interval' => 5,
            'polling_batch_limit' => 10,
        ];
    }
}
