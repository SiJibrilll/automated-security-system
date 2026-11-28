<?php

namespace App\Services\Ai\Drivers;

use App\Services\Ai\DTOs\AiPrompt;
use App\Services\Ai\DTOs\AiResponse;
use Illuminate\Support\Facades\Log;
use Throwable;

class OpenAiDriver extends AbstractAiDriver
{
    public function getName(): string
    {
        return 'openai';
    }

    public function analyze(AiPrompt $prompt): AiResponse
    {
        if (! $this->isConfigured()) {
            return AiResponse::failure(
                'OpenAI API key is not configured. Please set OPENAI_API_KEY in your .env file.',
                $this->getName(),
                $this->getModel()
            );
        }

        $endpoint = "{$this->getBaseUrl()}/chat/completions";

        $messages = [];

        if ($prompt->systemPrompt) {
            $messages[] = [
                'role' => 'system',
                'content' => $prompt->systemPrompt,
            ];
        }

        $messages[] = [
            'role' => 'user',
            'content' => $prompt->compilePrompt(),
        ];

        $body = [
            'model' => $this->getModel(),
            'messages' => $messages,
        ];

        if ($prompt->temperature !== null) {
            $body['temperature'] = $prompt->temperature;
        }

        if ($prompt->maxTokens !== null) {
            $body['max_tokens'] = $prompt->maxTokens;
        }

        if ($prompt->responseSchema !== null) {
            $body['response_format'] = ['type' => 'json_object'];
        }

        try {
            $response = $this->createHttpClient()
                ->withToken($this->getApiKey() ?? '')
                ->post($endpoint, $body);

            if ($response->failed()) {
                $errorData = $response->json();
                $errorMessage = $errorData['error']['message'] ?? ($response->body() ?: 'OpenAI API request failed.');

                Log::error('OpenAI HTTP Error', [
                    'provider' => $this->getName(),
                    'model' => $this->getModel(),
                    'status' => $response->status(),
                    'error' => $errorMessage,
                    'endpoint' => $endpoint,
                ]);

                return AiResponse::failure(
                    "OpenAI API Error ({$response->status()}): {$errorMessage}",
                    $this->getName(),
                    $this->getModel(),
                    is_array($errorData) ? $errorData : []
                );
            }

            $data = $response->json() ?? [];

            if (isset($data['error'])) {
                $errorMessage = is_array($data['error'])
                    ? ($data['error']['message'] ?? json_encode($data['error']))
                    : (string) $data['error'];

                Log::error('OpenAI Response Error', [
                    'provider' => $this->getName(),
                    'model' => $this->getModel(),
                    'status' => $response->status(),
                    'error' => $errorMessage,
                    'endpoint' => $endpoint,
                ]);

                return AiResponse::failure(
                    "OpenAI API Error: {$errorMessage}",
                    $this->getName(),
                    $this->getModel(),
                    $data
                );
            }

            $content = $data['choices'][0]['message']['content'] ?? '';
            $tokensUsed = $data['usage']['total_tokens'] ?? null;

            return AiResponse::success(
                content: $content,
                provider: $this->getName(),
                model: $this->getModel(),
                tokensUsed: $tokensUsed,
                raw: $data,
            );
        } catch (Throwable $e) {
            Log::error('OpenAI HTTP Exception', [
                'provider' => $this->getName(),
                'model' => $this->getModel(),
                'endpoint' => $endpoint,
                'message' => $e->getMessage(),
            ]);

            return AiResponse::failure(
                "OpenAI Connection Exception: {$e->getMessage()}",
                $this->getName(),
                $this->getModel()
            );
        }
    }
}
