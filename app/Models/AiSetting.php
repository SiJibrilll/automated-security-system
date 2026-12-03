<?php

namespace App\Models;

use App\Services\Ai\AiSettingsService;
use Database\Factories\AiSettingFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string|null $default_provider
 * @property string|null $gemini_api_key
 * @property string|null $gemini_model
 * @property string|null $gemini_base_url
 * @property string|null $gemini_thinking_level
 * @property string|null $anthropic_api_key
 * @property string|null $anthropic_model
 * @property string|null $anthropic_base_url
 * @property string|null $openai_api_key
 * @property string|null $openai_model
 * @property string|null $openai_base_url
 * @property string|null $http_proxy
 * @property int|null $request_timeout
 * @property int|null $connect_timeout
 * @property bool|null $polling_enabled
 * @property int|null $polling_interval
 * @property int|null $polling_batch_limit
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class AiSetting extends Model
{
    /** @use HasFactory<AiSettingFactory> */
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'default_provider',
        'gemini_api_key',
        'gemini_model',
        'gemini_base_url',
        'gemini_thinking_level',
        'anthropic_api_key',
        'anthropic_model',
        'anthropic_base_url',
        'openai_api_key',
        'openai_model',
        'openai_base_url',
        'http_proxy',
        'request_timeout',
        'connect_timeout',
        'polling_enabled',
        'polling_interval',
        'polling_batch_limit',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'gemini_api_key',
        'anthropic_api_key',
        'openai_api_key',
    ];

    /**
     * Bootstrap the model and clear cached AI settings on mutations.
     */
    protected static function booted(): void
    {
        static::saved(function (): void {
            app(AiSettingsService::class)->clearCache();
        });

        static::deleted(function (): void {
            app(AiSettingsService::class)->clearCache();
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'gemini_api_key' => 'encrypted',
            'anthropic_api_key' => 'encrypted',
            'openai_api_key' => 'encrypted',
            'request_timeout' => 'integer',
            'connect_timeout' => 'integer',
            'polling_enabled' => 'boolean',
            'polling_interval' => 'integer',
            'polling_batch_limit' => 'integer',
        ];
    }
}
