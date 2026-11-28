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
        $raw = is_array($incident->incident_json) ? $incident->incident_json : [];

        $timestamp = $incident->timestamp?->toIso8601String()
            ?? $incident->created_at?->toIso8601String()
            ?? $this->extractValue($raw, ['timestamp', 'event_time']);
        $severityLabel = $incident->severity_label
            ?? $this->extractValue($raw, ['severity_label', 'severity']);
        $ruleLevel = $this->extractValue($raw, ['rule_level', 'rule.level']);
        $direction = $this->extractValue($raw, ['direction']);
        $sourceVm = $this->extractValue($raw, ['source_vm', 'src_vm', 'source_host']);
        $destinationVm = $this->extractValue($raw, ['destination_vm', 'dest_vm', 'destination_host']);
        $ruleDescription = $this->extractValue($raw, ['rule_description', 'rule.description', 'signature', 'attack_subcategory', 'attack_category'])
            ?? $incident->signature;
        $mitreTactic = $this->extractValue($raw, ['mitre_tactic', 'mitre.tactic']);
        $mitreTechnique = $this->extractValue($raw, ['mitre_technique', 'mitre.technique']);
        $mitreId = $this->extractValue($raw, ['mitre_id', 'mitre.id']);
        $sourceIp = $incident->source_ip ?? $this->extractValue($raw, ['source_ip', 'src_ip']);
        $destinationIp = $incident->destination_ip ?? $this->extractValue($raw, ['destination_ip', 'dest_ip']);
        $occurrenceCount = $this->extractValue($raw, ['occurrence_count', 'count']);
        $tiStatus = $this->extractValue($raw, ['ti_status', 'threat_intel_status']);

        $mitreLine = ($mitreTactic || $mitreTechnique || $mitreId)
            ? sprintf(
                '%s - %s (%s)',
                $mitreTactic ?? 'Tidak tersedia',
                $mitreTechnique ?? 'Tidak tersedia',
                $mitreId ?? 'Tidak tersedia'
            )
            : 'Tidak tersedia';

        $context = [
            'incident_id' => $incident->incident_id,
            'timestamp' => $timestamp,
            'hypervisor' => $incident->hypervisor,
            'signature' => $incident->signature,
            'severity_label' => $severityLabel,
            'raw_incident_data' => $incident->incident_json,
        ];

        $systemPrompt = <<<'PROMPT'
Kamu adalah Senior Security Analyst dan SOC Manager yang ahli dalam menerjemahkan log keamanan teknis yang kompleks menjadi bahasa yang sangat mudah dipahami oleh pengguna awam, manajer non-teknis, dan administrator IT.

Tugasmu adalah menganalisis data insiden keamanan berikut dan memberikan laporan yang jelas, objektif, dan dapat ditindaklanjuti.

ATURAN KETAT (WAJIB DIPATUHI):
1. JANGAN MENGARANG (No Hallucination): Hanya gunakan data yang diberikan di bawah ini. Jika data tidak ada (misal: MITRE kosong), katakan "Tidak tersedia", jangan dibuat-buat.
2. BEDAKAN INDIKASI vs KONFIRMASI: Jangan pernah menyatakan "Server telah diretas" atau "Serangan berhasil" kecuali data secara eksplisit mengonfirmasinya. Gunakan kata "Terdeteksi upaya...", "Indikasi...", atau "Percobaan...".
3. BAHASA MANUSIAWI: Hindari jargon teknis yang berlebihan. Jika harus menggunakan istilah teknis (seperti SQL Injection, Brute Force), jelaskan dengan analogi sederhana dalam 1 kalimat.
4. FOKUS PADA DAMPAK BISNIS: Jelaskan risiko dalam konteks operasional (misal: "bisa membuat website down", "berisiko membocorkan data user"), bukan hanya risiko teknis.
5. WAJIB BAHASA INDONESIA: Seluruh nilai teks hasil analisis (`title`, `summary`, `detailed_analysis`, `recommendations`) HARUS ditulis dalam Bahasa Indonesia yang jelas, alami, dan mudah dipahami.

Kamu WAJIB merespons HANYA dengan objek JSON valid sesuai struktur berikut:
{
  "title": "Judul singkat, jelas, dan informatif dalam Bahasa Indonesia (maksimal 10 kata) yang menggambarkan insiden keamanan ini",
  "summary": "Ringkasan eksekutif 1-2 kalimat dalam Bahasa Indonesia yang mudah dipahami",
  "threat_level": "critical|high|medium|low|info",
  "is_false_positive": false,
  "confidence_score": 0.95,
  "detailed_analysis": "Analisis lengkap dalam Bahasa Indonesia mengenai indikasi aktivitas, penjelasan istilah teknis secara sederhana, dan dampak bisnis/operasional",
  "recommendations": [
    "Langkah mitigasi segera 1 dalam Bahasa Indonesia",
    "Langkah perbaikan 2 dalam Bahasa Indonesia",
    "Langkah pencegahan 3 dalam Bahasa Indonesia"
  ]
}
PROMPT;

        $timestampDisplay = $timestamp ?? 'Tidak tersedia';
        $severityDisplay = $severityLabel ?? 'Tidak tersedia';
        $ruleLevelDisplay = $ruleLevel ?? 'Tidak tersedia';
        $directionDisplay = $direction ?? 'Tidak tersedia';
        $sourceVmDisplay = $sourceVm ?? 'Tidak tersedia';
        $destinationVmDisplay = $destinationVm ?? 'Tidak tersedia';
        $ruleDescriptionDisplay = $ruleDescription ?? 'Tidak tersedia';
        $sourceIpDisplay = $sourceIp ?? 'Tidak tersedia';
        $destinationIpDisplay = $destinationIp ?? 'Tidak tersedia';
        $occurrenceDisplay = $occurrenceCount !== null ? "{$occurrenceCount} kali" : 'Tidak tersedia';
        $tiStatusDisplay = $tiStatus ?? 'Tidak tersedia';

        $userPrompt = <<<PROMPT
DATA INSIDEN:
Waktu Kejadian: {$timestampDisplay}
Tingkat Keparahan: {$severityDisplay} (Level {$ruleLevelDisplay})
Arah Serangan: {$directionDisplay} (dari {$sourceVmDisplay} ke {$destinationVmDisplay})
Jenis Aktivitas: {$ruleDescriptionDisplay}
Kategori MITRE ATT&CK: {$mitreLine}
IP Sumber: {$sourceIpDisplay} | IP Tujuan: {$destinationIpDisplay}
Jumlah Kejadian Berulang: {$occurrenceDisplay}
Status Threat Intel: {$tiStatusDisplay}
PROMPT;

        if ($customInstructions) {
            $userPrompt .= "\n\nInstruksi Tambahan Analis: {$customInstructions}";
        }

        return new AiPrompt(
            userPrompt: $userPrompt,
            systemPrompt: $systemPrompt,
            context: $context,
            temperature: 0.2,
            responseSchema: [
                'type' => 'object',
                'properties' => [
                    'title' => ['type' => 'string'],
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
                    'title',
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
     * Extract a scalar string value from nested incident JSON using candidate dot-notation keys.
     *
     * @param  array<string, mixed>  $data
     * @param  list<string>  $keys
     */
    protected function extractValue(array $data, array $keys): ?string
    {
        foreach ($keys as $key) {
            $value = data_get($data, $key);

            if (is_array($value)) {
                $filtered = array_filter($value, fn ($item) => is_scalar($item) && trim((string) $item) !== '');
                if (! empty($filtered)) {
                    return implode(', ', array_map('strval', $filtered));
                }

                continue;
            }

            if (is_scalar($value) && trim((string) $value) !== '') {
                return trim((string) $value);
            }
        }

        return null;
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
            'title' => isset($parsed['title']) && is_string($parsed['title']) && trim($parsed['title']) !== '' ? trim($parsed['title']) : null,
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
