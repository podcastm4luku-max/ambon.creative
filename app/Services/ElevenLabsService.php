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
            ['id' => 'eleven:21m00Tcm4TlvDq8ikWAM', 'voice_id' => '21m00Tcm4TlvDq8ikWAM', 'name' => 'Rachel (ElevenLabs)', 'gender' => 'Perempuan', 'role' => 'Presenter Berita Tenang'],
            ['id' => 'eleven:EXAVITQu4vr4xnSDxMaL', 'voice_id' => 'EXAVITQu4vr4xnSDxMaL', 'name' => 'Sarah / Bella (ElevenLabs)', 'gender' => 'Perempuan', 'role' => 'Narasi Lembut & Hangat'],
            ['id' => 'eleven:pNInz6obpgDQGcFmaJgB', 'voice_id' => 'pNInz6obpgDQGcFmaJgB', 'name' => 'Adam (ElevenLabs)', 'gender' => 'Laki-laki', 'role' => 'Anchor Berita Berwibawa'],
            ['id' => 'eleven:ErXwobaYiN019PkySvjV', 'voice_id' => 'ErXwobaYiN019PkySvjV', 'name' => 'Antoni (ElevenLabs)', 'gender' => 'Laki-laki', 'role' => 'Dokumenter & Podcast'],
            ['id' => 'eleven:TxGEqnHWrfWFTfGW9XjX', 'voice_id' => 'TxGEqnHWrfWFTfGW9XjX', 'name' => 'Josh (ElevenLabs)', 'gender' => 'Laki-laki', 'role' => 'Narator Promo & Iklan'],
            ['id' => 'eleven:MF3mGyEYCl7XYWbV9V6O', 'voice_id' => 'MF3mGyEYCl7XYWbV9V6O', 'name' => 'Elli (ElevenLabs)', 'gender' => 'Perempuan', 'role' => 'Host Muda & Edukasi'],
        ]);
    }

    /**
     * Fetch custom/cloned voices from the user's ElevenLabs account (short timeout, safe fallback).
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
            if ($vid === '' || ! in_array($cat, ['cloned', 'generated', 'professional'], true)) {
                continue;
            }
            $out[] = [
                'id' => 'eleven:' . $vid,
                'voice_id' => $vid,
                'name' => (string) ($v['name'] ?? 'Voice ElevenLabs'),
                'gender' => 'Akun Saya',
                'role' => strtoupper($cat),
            ];
        }

        return $out;
    }

    public static function allVoices(): array
    {
        $merged = [];
        $seen = [];
        foreach (array_merge(self::accountVoices(), self::presetVoices()) as $v) {
            if (isset($seen[$v['id']])) {
                continue;
            }
            $seen[$v['id']] = true;
            $merged[] = $v;
        }

        return $merged;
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
            $rawVoiceId = self::defaultVoiceId() ?: '21m00Tcm4TlvDq8ikWAM';
        }

        $model = trim((string) ($modelOverride ?: self::modelId())) ?: 'eleven_multilingual_v2';
        $url = self::API_BASE . '/text-to-speech/' . rawurlencode($rawVoiceId) . '?output_format=mp3_44100_128';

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

        $res = Helpers::httpRequest('POST', $url, [
            'xi-api-key' => $key,
            'Accept' => 'audio/mpeg',
            'Content-Type' => 'application/json',
        ], $payload, 45);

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
