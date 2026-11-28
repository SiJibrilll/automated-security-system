<?php

use App\Models\Incident;
use App\Models\IncidentAnalysis;
use App\Services\Ai\IncidentAnalysisService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

uses(RefreshDatabase::class);

test('incident analysis service compiles incident context into Indonesian SOC prompt template', function () {
    $incident = Incident::factory()->create([
        'incident_id' => 'INC-12345',
        'hypervisor' => 'proxmox-node-01',
        'signature' => 'ET EXPLOIT Suspicious Command Execution',
        'severity_label' => 'high',
        'incident_json' => [
            'rule_level' => 12,
            'direction' => 'lateral',
            'source_vm' => 'vm-finance-01',
            'destination_vm' => 'vm-db-01',
            'source_ip' => '10.20.4.114',
            'destination_ip' => '10.20.100.25',
            'occurrence_count' => 14,
            'ti_status' => 'enriched_known_malicious',
        ],
    ]);

    $service = app(IncidentAnalysisService::class);
    $prompt = $service->buildPrompt($incident);

    expect($prompt->context['incident_id'])->toBe('INC-12345')
        ->and($prompt->context['hypervisor'])->toBe('proxmox-node-01')
        ->and($prompt->context['signature'])->toBe('ET EXPLOIT Suspicious Command Execution')
        ->and($prompt->compilePrompt())->toContain('DATA INSIDEN:')
        ->and($prompt->compilePrompt())->toContain('Tingkat Keparahan: high (Level 12)')
        ->and($prompt->compilePrompt())->toContain('Arah Serangan: lateral (dari vm-finance-01 ke vm-db-01)')
        ->and($prompt->compilePrompt())->toContain('Kategori MITRE ATT&CK: Tidak tersedia')
        ->and($prompt->compilePrompt())->toContain('IP Sumber: 10.20.4.114 | IP Tujuan: 10.20.100.25')
        ->and($prompt->compilePrompt())->toContain('Jumlah Kejadian Berulang: 14 kali')
        ->and($prompt->compilePrompt())->toContain('Status Threat Intel: enriched_known_malicious')
        ->and($prompt->systemPrompt)->toContain('Senior Security Analyst dan SOC Manager')
        ->and($prompt->systemPrompt)->toContain('WAJIB BAHASA INDONESIA')
        ->and($prompt->responseSchema['required'])->toContain('title');
});

test('incident analysis service analyzes and persists analysis with mock driver', function () {
    $incident = Incident::factory()->create([
        'signature' => 'ET SCAN Potential SSH Brute Force',
        'severity_label' => 'high',
    ]);

    $service = app(IncidentAnalysisService::class);
    $analysis = $service->analyze($incident, provider: 'mock');

    expect($analysis)->toBeInstanceOf(IncidentAnalysis::class)
        ->and($analysis->incident_id)->toBe($incident->id)
        ->and($analysis->provider)->toBe('mock')
        ->and($analysis->status)->toBe('completed')
        ->and($analysis->threat_level)->toBe('high')
        ->and($analysis->recommendations)->toBeArray()
        ->and($analysis->recommendations)->not->toBeEmpty();

    $this->assertDatabaseHas('incident_analyses', [
        'id' => $analysis->id,
        'incident_id' => $incident->id,
        'provider' => 'mock',
        'status' => 'completed',
    ]);

    expect($incident->fresh()->analyses)->toHaveCount(1)
        ->and($incident->fresh()->latestAnalysis->id)->toBe($analysis->id);
});

test('incident analysis service analyzes and persists analysis with gemini driver', function () {
    config()->set('ai.providers.gemini.api_key', 'test-gemini-key');

    Http::fake([
        'generativelanguage.googleapis.com/*' => Http::response([
            'steps' => [
                [
                    'type' => 'model_output',
                    'content' => [
                        [
                            'type' => 'text',
                            'text' => json_encode([
                                'title' => 'Upaya Pengambilan Kredensial pada Hypervisor',
                                'summary' => 'Terdeteksi upaya pengambilan kredensial kritis pada hypervisor.',
                                'threat_level' => 'critical',
                                'is_false_positive' => false,
                                'confidence_score' => 0.98,
                                'detailed_analysis' => 'Indikasi pola serangan menyerupai pencurian kredensial memori LSASS.',
                                'recommendations' => [
                                    'Isolasi VM segera',
                                    'Ganti seluruh kredensial istimewa',
                                ],
                            ]),
                        ],
                    ],
                ],
            ],
            'usage' => [
                'total_tokens' => 240,
            ],
        ], 200),
    ]);

    $incident = Incident::factory()->create([
        'signature' => 'ET TROJAN Mimikatz In-Memory Execution',
        'severity_label' => 'critical',
    ]);

    $service = app(IncidentAnalysisService::class);
    $analysis = $service->analyze($incident, provider: 'gemini');

    expect($analysis->provider)->toBe('gemini')
        ->and($analysis->status)->toBe('completed')
        ->and($analysis->title)->toBe('Upaya Pengambilan Kredensial pada Hypervisor')
        ->and($analysis->threat_level)->toBe('critical')
        ->and($analysis->is_false_positive)->toBeFalse()
        ->and($analysis->confidence_score)->toBe(0.98)
        ->and($analysis->tokens_used)->toBe(240)
        ->and($analysis->recommendations)->toContain('Isolasi VM segera');
});

test('incident analysis service leaves incident unanalyzed and logs error when provider returns http error', function () {
    config()->set('ai.providers.gemini.api_key', 'test-gemini-key');

    Log::spy();

    Http::fake([
        'generativelanguage.googleapis.com/*' => Http::response([
            'error' => [
                'message' => 'Rate limit exceeded for resource.',
            ],
        ], 429),
    ]);

    $incident = Incident::factory()->create();

    $service = app(IncidentAnalysisService::class);
    $analysis = $service->analyze($incident, provider: 'gemini');

    expect($analysis)->toBeNull()
        ->and($incident->fresh()->analyses)->toBeEmpty()
        ->and(Incident::unanalyzed()->whereKey($incident->id)->exists())->toBeTrue();

    $this->assertDatabaseEmpty('incident_analyses');

    Log::shouldHaveReceived('error')
        ->with('Gemini AI HTTP Error', Mockery::on(function (array $context): bool {
            return $context['provider'] === 'gemini'
                && $context['status'] === 429
                && str_contains($context['error'], 'Rate limit exceeded');
        }))
        ->once();

    Log::shouldHaveReceived('error')
        ->with('AI incident analysis failed; incident left unanalyzed.', Mockery::on(function (array $context) use ($incident): bool {
            return $context['incident_id'] === $incident->id
                && $context['provider'] === 'gemini'
                && str_contains($context['error'], 'Rate limit exceeded');
        }))
        ->once();
});

test('incident analysis service leaves incident unanalyzed and logs error on connection failure', function () {
    config()->set('ai.providers.openai.api_key', 'test-openai-key');

    Log::spy();

    Http::fake([
        'api.openai.com/*' => Http::failedConnection(),
    ]);

    $incident = Incident::factory()->create();

    $service = app(IncidentAnalysisService::class);
    $analysis = $service->analyze($incident, provider: 'openai');

    expect($analysis)->toBeNull()
        ->and($incident->fresh()->analyses)->toBeEmpty()
        ->and(Incident::unanalyzed()->whereKey($incident->id)->exists())->toBeTrue();

    $this->assertDatabaseEmpty('incident_analyses');

    Log::shouldHaveReceived('error')
        ->with('OpenAI HTTP Exception', Mockery::on(function (array $context): bool {
            return $context['provider'] === 'openai'
                && ! empty($context['message']);
        }))
        ->once();

    Log::shouldHaveReceived('error')
        ->with('AI incident analysis failed; incident left unanalyzed.', Mockery::on(function (array $context) use ($incident): bool {
            return $context['incident_id'] === $incident->id
                && $context['provider'] === 'openai';
        }))
        ->once();
});

test('analyzePendingIncidents filters out failed analyses and leaves failed incidents unanalyzed', function () {
    config()->set('ai.providers.gemini.api_key', 'test-gemini-key');

    Http::fake([
        'generativelanguage.googleapis.com/*' => Http::sequence()
            ->push(['error' => ['message' => 'Server overloaded']], 503)
            ->push([
                'steps' => [
                    [
                        'type' => 'model_output',
                        'content' => [
                            [
                                'type' => 'text',
                                'text' => json_encode([
                                    'summary' => 'Valid analysis',
                                    'threat_level' => 'medium',
                                    'is_false_positive' => false,
                                    'confidence_score' => 0.88,
                                    'detailed_analysis' => 'Suspicious activity confirmed.',
                                    'recommendations' => ['Investigate host'],
                                ]),
                            ],
                        ],
                    ],
                ],
                'usage' => ['total_tokens' => 150],
            ], 200),
    ]);

    $failedIncident = Incident::factory()->create(['incident_id' => 'INC-FAIL']);
    $succeededIncident = Incident::factory()->create(['incident_id' => 'INC-OK']);

    $service = app(IncidentAnalysisService::class);
    $results = $service->analyzePendingIncidents(provider: 'gemini');

    expect($results)->toHaveCount(1)
        ->and($results->first()->incident_id)->toBe($succeededIncident->id)
        ->and(Incident::unanalyzed()->pluck('incident_id')->all())->toBe(['INC-FAIL']);

    $this->assertDatabaseMissing('incident_analyses', ['incident_id' => $failedIncident->id]);
    $this->assertDatabaseHas('incident_analyses', [
        'incident_id' => $succeededIncident->id,
        'status' => 'completed',
    ]);
});
