<?php

declare(strict_types=1);

namespace AmbonAI\Services;

use AmbonAI\Helpers;
use CURLFile;

class ElevenLabsService
{
    private const API_BASE = 'https://api.elevenlabs.io/v1';

    public static function apiKey(): string
    {
        return trim(Helpers::setting('elevenlabs_api_key', (string) env('ELEVENLABS_API_KEY', '')));
    }

    public static function modelId(): string
    {
        return trim(Helpers::setting('elevenlabs_model_id', (string) env('ELEVENLABS_MODEL_ID', 'eleven_multilingual_v2'))) ?: 'eleven_multilingual_v2';
    }

    public static function defaultVoiceId(): string
    {
        return trim(Helpers::setting('elevenlabs_default_voice_id', (string) env('ELEVENLABS_DEFAULT_VOICE_ID', '')));
    }

    public static function isConfigured(): bool
    {
        return self::apiKey() !== '';
    }

    /**
     * Built-in curated ElevenLabs Multilingual v2 voices (flawless Bahasa Indonesia & broadcast tone).
     */
    public static function presetVoices(): array
    {
        $list = [];
        $def = self::defaultVoiceId();
        if ($def !== '') {
            $list[] = [
                'id' => 'eleven:' . $def,
                'voice_id' => $def,
                'name' => 'Suara Default ElevenLabs Saya',
                'gender' => 'Kustom',
                'role' => 'Voice ID Admin',
            ];
        }

        return array_merge($list, [
            ['id' => 'eleven:EXAVITQu4vr4xnSDxMaL', 'voice_id' => 'EXAVITQu4vr4xnSDxMaL', 'name' => 'Sarah (ElevenLabs)', 'gender' => 'Perempuan', 'role' => 'Presenter Berita Tenang'],
            ['id' => 'eleven:FGY2WhTYpPnrIDTdsKH5', 'voice_id' => 'FGY2WhTYpPnrIDTdsKH5', 'name' => 'Laura (ElevenLabs)', 'gender' => 'Perempuan', 'role' => 'Presenter Ramah & Jernih'],
            ['id' => 'eleven:cgSgspJ2msm6clMCkdW9', 'voice_id' => 'cgSgspJ2msm6clMCkdW9', 'name' => 'Jessica (ElevenLabs)', 'gender' => 'Perempuan', 'role' => 'Ekspresif & Natural'],
            ['id' => 'eleven:JBFqnCBsd6RMkjVDRZzb', 'voice_id' => 'JBFqnCBsd6RMkjVDRZzb', 'name' => 'George (ElevenLabs)', 'gender' => 'Laki-laki', 'role' => 'Anchor Berita Berwibawa'],
            ['id' => 'eleven:CwhRBWXzGAHq8TQ4Fs17', 'voice_id' => 'CwhRBWXzGAHq8TQ4Fs17', 'name' => 'Roger (ElevenLabs)', 'gender' => 'Laki-laki', 'role' => 'Narator Percaya Diri'],
            ['id' => 'eleven:IKne3meq5aSn9XLyUdCD', 'voice_id' => 'IKne3meq5aSn9XLyUdCD', 'name' => 'Charlie (ElevenLabs)', 'gender' => 'Laki-laki', 'role' => 'Santai & Dokumenter'],
        ]);
    }

    /**
     * Fetch ALL permitted voices directly from the user's ElevenLabs account (premade + cloned + custom).
     * Guarantees 100% compatibility with ElevenLabs Free & Paid plans without "library voice" 402 errors.
     */
    public static function accountVoices(): array
    {
        $key = self::apiKey();
        if ($key === '') {
            return [];
        }

        $res = Helpers::httpRequest('GET', self::API_BASE . '/voices', [
            'xi-api-key' => $key,
            'Accept' => 'application/json',
        ], null, 6);

        if (! ($res['ok'] ?? false) || ! is_array($res['json']['voices'] ?? null)) {
            return [];
        }

        $out = [];
        foreach ($res['json']['voices'] as $v) {
            $vid = trim((string) ($v['voice_id'] ?? ''));
            $cat = strtolower((string) ($v['category'] ?? ''));
            if ($vid === '' || ! in_array($cat, ['premade', 'cloned', 'generated', 'professional'], true)) {
                continue;
            }
            $labels = is_array($v['labels'] ?? null) ? $v['labels'] : [];
            $gRaw = strtolower((string) ($labels['gender'] ?? ''));
            $gender = $gRaw === 'male' ? 'Laki-laki' : ($gRaw === 'female' ? 'Perempuan' : 'ElevenLabs');
            $desc = (string) ($labels['use_case'] ?? $labels['description'] ?? strtoupper($cat));
            $out[] = [
                'id' => 'eleven:' . $vid,
                'voice_id' => $vid,
                'name' => (string) ($v['name'] ?? 'Voice ElevenLabs') . ' (ElevenLabs)',
                'gender' => $gender,
                'role' => ucwords(str_replace('_', ' ', $desc)),
                'category' => $cat,
            ];
        }

        return $out;
    }

    public static function allVoices(): array
    {
        $live = self::accountVoices();
        if (! empty($live)) {
            $merged = [];
            $seen = [];
            $def = self::defaultVoiceId();
            if ($def !== '') {
                $merged[] = [
                    'id' => 'eleven:' . $def,
                    'voice_id' => $def,
                    'name' => 'Suara Default ElevenLabs Saya',
                    'gender' => 'Kustom',
                    'role' => 'Voice ID Admin',
                ];
                $seen['eleven:' . $def] = true;
            }
            foreach ($live as $v) {
                if (isset($seen[$v['id']])) {
                    continue;
                }
                $seen[$v['id']] = true;
                $merged[] = $v;
            }
            return array_slice($merged, 0, 25);
        }

        return self::presetVoices();
    }

    /**
     * Synthesize ultra-realistic Indonesian / Multilingual speech via ElevenLabs TTS API.
     */
    public static function synthesizeToFile(
        string $text,
        string $voiceId,
        ?string $modelOverride = null,
        float $stability = 0.55,
        float $similarityBoost = 0.80,
        float $style = 0.20
    ): array {
        $key = self::apiKey();
        if ($key === '') {
            return [
                'ok' => false,
                'message' => 'API Key ElevenLabs belum diisi oleh Admin di Panel Admin (/admin) → Pengaturan ElevenLabs Audio AI.',
            ];
        }

        $cleanText = trim(preg_replace('/\s+/', ' ', $text) ?? $text);
        if ($cleanText === '') {
            return ['ok' => false, 'message' => 'Teks narasi audio wajib diisi.'];
        }

        $rawVoiceId = str_starts_with($voiceId, 'eleven:') ? substr($voiceId, 7) : $voiceId;
        $rawVoiceId = trim($rawVoiceId);
        if ($rawVoiceId === '' || $rawVoiceId === 'default') {
            $rawVoiceId = self::defaultVoiceId() ?: 'EXAVITQu4vr4xnSDxMaL';
        }

        $model = trim((string) ($modelOverride ?: self::modelId())) ?: 'eleven_multilingual_v2';
        $payload = [
            'text' => $cleanText,
            'model_id' => $model,
            'voice_settings' => [
                'stability' => max(0.0, min(1.0, $stability)),
                'similarity_boost' => max(0.0, min(1.0, $similarityBoost)),
                'style' => max(0.0, min(1.0, $style)),
                'use_speaker_boost' => true,
            ],
        ];

        $callTts = static function (string $vid) use ($key, $payload): array {
            $url = self::API_BASE . '/text-to-speech/' . rawurlencode($vid) . '?output_format=mp3_44100_128';
            return Helpers::httpRequest('POST', $url, [
                'xi-api-key' => $key,
                'Accept' => 'audio/mpeg',
                'Content-Type' => 'application/json',
            ], $payload, 45);
        };

        $res = $callTts($rawVoiceId);

        // If Free tier rejects a legacy library voice ID, automatically retry with the first permitted account premade voice
        if (! ($res['ok'] ?? false) && str_contains(strtolower((string) ($res['body'] ?? '')), 'library voices')) {
            $acct = self::accountVoices();
            if (! empty($acct[0]['voice_id']) && $acct[0]['voice_id'] !== $rawVoiceId) {
                $res = $callTts((string) $acct[0]['voice_id']);
            }
        }

        if (! ($res['ok'] ?? false) || strlen((string) ($res['body'] ?? '')) < 512) {
            $detail = '';
            if (is_array($res['json'] ?? null)) {
                $d = $res['json']['detail'] ?? null;
                $detail = is_array($d) ? (string) ($d['message'] ?? json_encode($d)) : (string) $d;
            }
            return [
                'ok' => false,
                'message' => 'ElevenLabs gagal membuat audio (' . ($detail !== '' ? $detail : 'HTTP ' . (int) ($res['status'] ?? 0)) . ').',
            ];
        }

        $dir = public_path('uploads/media');
        if (! is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $fname = 'eleven-' . date('Ymd-His') . '-' . Helpers::randomHex(5) . '.mp3';
        $abs = $dir . DIRECTORY_SEPARATOR . $fname;
        file_put_contents($abs, (string) $res['body']);

        return [
            'ok' => true,
            'audio_url' => '/uploads/media/' . $fname,
            'provider' => 'elevenlabs',
            'model_id' => $model,
        ];
    }

    /**
     * Create a real ElevenLabs Instant Voice Clone from an uploaded 5-30s audio sample.
     */
    public static function instantVoiceClone(string $name, string $sampleAbsPath): array
    {
        $key = self::apiKey();
        if ($key === '' || ! is_file($sampleAbsPath)) {
            return ['ok' => false, 'voice_id' => null];
        }

        $mime = function_exists('mime_content_type') ? ((string) @mime_content_type($sampleAbsPath) ?: 'audio/mpeg') : 'audio/mpeg';
        $res = Helpers::httpRequest('POST', self::API_BASE . '/voices/add', [
            'xi-api-key' => $key,
            'Accept' => 'application/json',
        ], [
            'name' => 'AmbonCreative - ' . mb_substr($name, 0, 70),
            'description' => 'Voice clone created in Ambon Creative Studio',
            'files' => new CURLFile($sampleAbsPath, $mime, basename($sampleAbsPath)),
        ], 45, true);

        if (($res['ok'] ?? false) && ! empty($res['json']['voice_id'])) {
            return ['ok' => true, 'voice_id' => (string) $res['json']['voice_id']];
        }

        return ['ok' => false, 'voice_id' => null];
    }

    public static function deleteVoice(string $elevenVoiceId): void
    {
        $key = self::apiKey();
        $vid = trim($elevenVoiceId);
        if ($key === '' || $vid === '') {
            return;
        }
        Helpers::httpRequest('DELETE', self::API_BASE . '/voices/' . rawurlencode($vid), [
            'xi-api-key' => $key,
        ], null, 10);
    }
}
