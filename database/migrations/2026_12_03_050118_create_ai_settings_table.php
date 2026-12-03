<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('ai_settings', function (Blueprint $table) {
            $table->id();
            $table->string('default_provider', 50)->nullable();
            $table->text('gemini_api_key')->nullable();
            $table->string('gemini_model', 120)->nullable();
            $table->string('gemini_base_url', 255)->nullable();
            $table->string('gemini_thinking_level', 32)->nullable();
            $table->text('anthropic_api_key')->nullable();
            $table->string('anthropic_model', 120)->nullable();
            $table->string('anthropic_base_url', 255)->nullable();
            $table->text('openai_api_key')->nullable();
            $table->string('openai_model', 120)->nullable();
            $table->string('openai_base_url', 255)->nullable();
            $table->string('http_proxy', 255)->nullable();
            $table->unsignedInteger('request_timeout')->nullable();
            $table->unsignedInteger('connect_timeout')->nullable();
            $table->boolean('polling_enabled')->nullable();
            $table->unsignedInteger('polling_interval')->nullable();
            $table->unsignedInteger('polling_batch_limit')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ai_settings');
    }
};
