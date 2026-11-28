<?php

namespace App\Services\Ai;

use App\Models\Incident;
use App\Models\IncidentAnalysis;
use App\Services\Ai\DTOs\AiPrompt;
use App\Services\Ai\DTOs\AiResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

class IncidentAnalysisService
{
    public function __construct(
        protected AiManager $ai
    ) {}

    /**
     * Analyze an incident using the specified or default AI provider.
     *
     * Returns null when the AI provider fails so the incident remains unanalyzed.
     */
    public function analyze(
        Incident $incident,
        ?string $provider = null,
        ?string $customInstructions = null
    ): ?IncidentAnalysis {
        $prompt = $this->buildPrompt($incident, $customInstructions);

        $driver = $this->ai->driver($provider);
        $response = $driver->analyze($prompt);

        if ($response->failed() || trim($response->content) === '') {
            Log::error('AI incident analysis failed; incident left unanalyzed.', [
                'incident_id' => $incident->id,
                'incident_code' => $incident->incident_id,
                'provider' => $response->provider,
                'model' => $response->model,
                'error' => $response->errorMessage ?: 'AI provider returned an empty response.',
            ]);

            return null;
        }

        return $this->persistAnalysis($incident, $prompt, $response);
    }

    /**
     * Check if there are any incidents pending AI analysis.
     */
    public function hasPendingIncidents(bool $includeFailed = false): bool
    {
        return Incident::pendingAnalysis($includeFailed)->exists();
    }

    /**
     * Count how many incidents are pending AI analysis.
     */
    public function countPendingIncidents(bool $includeFailed = false): int
    {
        return Incident::pendingAnalysis($includeFailed)->count();
    }

    /**
     * Analyze all pending/unanalyzed incidents up to a given limit.
     * Skips AI calls if there are no new incidents, saving tokens.
     *
     * @return Collection<int, IncidentAnalysis>
     */
    public function analyzePendingIncidents(
        ?int $limit = null,
        ?string $provider = null,
        bool $includeFailed = false,
        ?string $customInstructions = null
    ): Collection {
        $query = Incident::pendingAnalysis($includeFailed)
            ->orderBy('id', 'asc');

        if ($limit !== null && $limit > 0) {
            $query->limit($limit);
        }

        $pendingIncidents = $query->get();

        if ($pendingIncidents->isEmpty()) {
            Log::info('AI Incident Polling: No new incidents found. Skipping AI request to save tokens.');

            return collect();
        }

        Log::info("AI Incident Polling: Found {$pendingIncidents->count()} new incident(s) to analyze.");

        return $pendingIncidents
            ->map(function (Incident $incident) use ($provider, $customInstructions): ?IncidentAnalysis {
                return $this->analyze($incident, $provider, $customInstructions);
            })
            ->filter()
            ->values();
    }

    /**
     * Build the structured prompt for security incident analysis.
     */
    public function buildPrompt(Incident $incident, ?string $customInstructions = null): AiPrompt
    {
        $context = [
            'incident_id' => $incident->incident_id,
            'timestamp' => $incident->timestamp?->toIso8601String(),
            'hypervisor' => $incident->hypervisor,
            'signature' => $incident->signature,
            'severity_label' => $incident->severity_label,
            'raw_incident_data' => $incident->incident_json,
        ];

        $systemPrompt = <<<'PROMPT'
You are a Senior Cyber Security Operations Center (SOC) Analyst and Threat Intelligence specialist.
Your task is to analyze the provided security incident data and return an objective threat assessment.

You MUST respond strictly with a valid JSON object matching the following structure:
{
  "summary": "Concise 1-2 sentence executive summary of the incident",
  "threat_level": "critical|high|medium|low|info",
  "is_false_positive": false,
  "confidence_score": 0.95,
  "detailed_analysis": "Technical analysis of the attack indicators, threat actor TTPs, and potential impact",
  "recommendations": [
    "Immediate containment action 1",
    "Remediation action 2",
    "Hardening advice 3"
  ]
}
PROMPT;

        $userPrompt = "Analyze this security incident detected on hypervisor '{$incident->hypervisor}' with signature '{$incident->signature}'.";

        if ($customInstructions) {
            $userPrompt .= "\n\nAdditional Analyst Instructions: {$customInstructions}";
        }

        return new AiPrompt(
            userPrompt: $userPrompt,
            systemPrompt: $systemPrompt,
            context: $context,
            temperature: 0.2,
            responseSchema: [
                'type' => 'object',
                'properties' => [
                    'summary' => ['type' => 'string'],
                    'threat_level' => ['type' => 'string'],
                    'is_false_positive' => ['type' => 'boolean'],
                    'confidence_score' => ['type' => 'number'],
                    'detailed_analysis' => ['type' => 'string'],
                    'recommendations' => [
                        'type' => 'array',
                        'items' => ['type' => 'string'],
                    ],
                ],
                'required' => [
                    'summary',
                    'threat_level',
                    'is_false_positive',
                    'confidence_score',
                    'detailed_analysis',
                    'recommendations',
                ],
            ]
        );
    }

    /**
     * Persist the AI analysis results to the database.
     */
    protected function persistAnalysis(
        Incident $incident,
        AiPrompt $prompt,
        AiResponse $response
    ): IncidentAnalysis {
        $parsed = $response->json();

        if ($parsed === null) {
            return $incident->analyses()->create([
                'provider' => $response->provider,
                'model' => $response->model,
                'status' => 'completed',
                'threat_level' => null,
                'is_false_positive' => false,
                'confidence_score' => null,
                'summary' => 'AI analysis completed without structured JSON',
                'detailed_analysis' => $response->content,
                'recommendations' => [],
                'prompt' => $prompt->compilePrompt(),
                'raw_response' => $response->raw ?: ['content' => $response->content],
                'tokens_used' => $response->tokensUsed,
            ]);
        }

        return $incident->analyses()->create([
            'provider' => $response->provider,
            'model' => $response->model,
            'status' => 'completed',
            'threat_level' => $parsed['threat_level'] ?? null,
            'is_false_positive' => (bool) ($parsed['is_false_positive'] ?? false),
            'confidence_score' => isset($parsed['confidence_score']) ? (float) $parsed['confidence_score'] : null,
            'summary' => $parsed['summary'] ?? null,
            'detailed_analysis' => $parsed['detailed_analysis'] ?? ($parsed['analysis'] ?? null),
            'recommendations' => (array) ($parsed['recommendations'] ?? []),
            'prompt' => $prompt->compilePrompt(),
            'raw_response' => $response->raw ?: $parsed,
            'tokens_used' => $response->tokensUsed,
        ]);
    }
}
