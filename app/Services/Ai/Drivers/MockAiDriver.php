<?php

namespace App\Services\Ai\Drivers;

use App\Services\Ai\DTOs\AiPrompt;
use App\Services\Ai\DTOs\AiResponse;

class MockAiDriver extends AbstractAiDriver
{
    public function getName(): string
    {
        return 'mock';
    }

    public function isConfigured(): bool
    {
        return true;
    }

    public function analyze(AiPrompt $prompt): AiResponse
    {
        $context = $prompt->context;
        $signature = $context['signature'] ?? 'Security Event';
        $severity = strtolower((string) ($context['severity_label'] ?? 'medium'));

        $mockAnalysis = [
            'title' => "Indikasi Aktivitas Keamanan: {$signature}",
            'summary' => "Simulasi analisis AI mendeteksi indikasi aktivitas mencurigakan terkait {$signature}.",
            'threat_level' => in_array($severity, ['critical', 'high', 'medium', 'low', 'info']) ? $severity : 'medium',
            'is_false_positive' => false,
            'confidence_score' => 0.95,
            'detailed_analysis' => "Terdeteksi upaya aktivitas anomali terkait [{$signature}]. Perlu verifikasi segera agar operasional layanan tetap aman dan tidak terganggu.",
            'recommendations' => [
                'Periksa lalu lintas jaringan dan aturan firewall pada hypervisor terkait.',
                'Verifikasi keabsahan aktivitas proses atau akun yang dilaporkan.',
                'Pastikan aturan pemantauan dan pembaruan keamanan host selalu mutakhir.',
            ],
        ];

        $content = json_encode($mockAnalysis, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) ?: '{}';

        return AiResponse::success(
            content: $content,
            provider: $this->getName(),
            model: $this->getModel(),
            tokensUsed: 120,
            raw: ['mock' => true, 'data' => $mockAnalysis]
        );
    }
}
