<?php

declare(strict_types=1);

namespace AmbonAI\Services;

use AmbonAI\Helpers;

class SelfHostedAiService
{
    public static function baseUrl(): string
    {
        return rtrim(trim(Helpers::setting('self_hosted_api_url', (string) env('SELF_HOSTED_API_URL', 'http://127.0.0.1:8100'))), '/');
    }

    public static function apiKey(): string
    {
        return trim(Helpers::setting('self_hosted_api_key', (string) env('SELF_HOSTED_API_KEY', 'amboina-ai-secret-2026')));
    }

    /**
     * Query /health on the Python FastAPI Self-Hosted AI Server (short timeout).
     */
    public static function health(): array
    {
        $url = self::baseUrl();
        if ($url === '') {
            return ['ok' => false, 'message' => 'URL Server AI Self-Hosted belum diisi.'];
        }

        $res = Helpers::httpRequest('GET', $url . '/health', [], null, 3);
        if (! $res['ok'] || ! is_array($res['json'])) {
            return [
                'ok' => false,
                'url' => $url,
                'message' => 'Server AI Python FastAPI belum aktif di ' . $url,
            ];
        }

        return [
            'ok' => true,
            'url' => $url,
            'gpu' => $res['json']['gpu'] ?? ['gpu_name' => 'Unknown', 'vram_gb' => 0],
            'engines' => $res['json']['engines'] ?? [],
        ];
    }

    public static function submitVideo(array $engine, string $toolId, string $prompt, array $input, string $aspectRatio, string $resolution, int $durationSec): array
    {
        $baseUrl = self::baseUrl();
        if ($baseUrl === '') {
            return ['ok' => false, 'message' => 'URL Server AI Self-Hosted belum diatur di Panel Admin.'];
        }

        $isAvatar = ($engine['category'] ?? '') === 'avatar' || in_array($toolId, ['ai_avatar', 'ai_lip_sync'], true);
        $imageSource = trim((string) ($input['image_source'] ?? ''));

        if ($isAvatar && $imageSource === '') {
            return ['ok' => false, 'message' => 'Mode AI Lip-Sync / Presenter memerlukan foto wajah presenter. Silakan unggah foto terlebih dahulu.'];
        }

        // Convert local relative paths (/uploads/...) to data URIs so remote Colab/RunPod servers can read them too!
        $imagePayload = self::toTransferableSource($imageSource, 'image/jpeg');
        $audioPayload = self::toTransferableSource(trim((string) ($input['audio_source_url'] ?? '')), 'audio/mpeg');

        $endpoint = $isAvatar ? '/v1/avatar' : '/v1/video';
        $cloneSourceRaw = trim((string) ($input['voice_clone_source'] ?? ''));
        $clonePayload = $cloneSourceRaw !== '' ? self::toTransferableSource($cloneSourceRaw, 'audio/mpeg') : '';
        $payload = [
            'prompt' => $prompt,
            'image_source' => $imagePayload,
            'audio_source' => $audioPayload,
            'voice_id' => (string) ($input['voice_id'] ?? 'nadya_news'),
            'voice_clone_source' => $clonePayload,
            'voice_clone_gender' => (string) ($input['voice_clone_gender'] ?? 'female'),
            'duration' => $durationSec,
            'aspect_ratio' => $aspectRatio,
            'resolution' => $resolution,
            'tool_id' => $toolId,
            'motion_preset' => (string) ($input['motion_preset'] ?? 'Presentasi Studio Berwibawa'),
            'camera_movement' => (string) ($input['camera_movement'] ?? 'Statis Tripod Studio'),
        ];

        if ($isAvatar) {
            $payload['backend'] = (string) ($engine['selfhosted_backend'] ?? 'auto');
        }

        $res = Helpers::httpRequest('POST', $baseUrl . $endpoint, self::authHeaders(), $payload, 45);
        if (! $res['ok'] || ! is_array($res['json']) || empty($res['json']['job_id'])) {
            $detail = is_array($res['json']) ? (string) ($res['json']['detail'] ?? $res['json']['message'] ?? '') : '';
            if ($res['status'] === 0) {
                return [
                    'ok' => false,
                    'message' => 'Tidak dapat terhubung ke Server AI Python FastAPI (' . $baseUrl . '). Jalankan ai-server/start-ai-server.bat di PC ini atau tempel URL Google Colab / RunPod di Panel Admin → Pengaturan API AI Self-Hosted.',
                ];
            }

            return [
                'ok' => false,
                'message' => 'Server AI Self-Hosted menolak permintaan (' . ($detail !== '' ? $detail : 'HTTP ' . $res['status']) . ').',
            ];
        }

        $jobId = (string) $res['json']['job_id'];
        $statusPath = (string) ($res['json']['status_path'] ?? ('/v1/jobs/' . $jobId));

        return [
            'ok' => true,
            'model' => (string) ($engine['remote_model'] ?? 'selfhosted-ai'),
            'status_url' => $baseUrl . $statusPath,
            'response_url' => $baseUrl,
        ];
    }

    public static function submitImage(array $engine, string $prompt, string $aspectRatio, string $resolution, array $input = []): array
    {
        $baseUrl = self::baseUrl();
        if ($baseUrl === '') {
            return ['ok' => false, 'message' => 'URL Server AI Self-Hosted belum diatur di Panel Admin.'];
        }

        $mode = (string) ($input['mode'] ?? 'text2img');
        $refRaw = '';
        if (! empty($input['reference_images']) && is_array($input['reference_images'])) {
            $refRaw = trim((string) ($input['reference_images'][0] ?? ''));
        } elseif (! empty($input['image_source'])) {
            $refRaw = trim((string) $input['image_source']);
        }
        $imageSource = $refRaw !== '' ? self::toTransferableSource($refRaw, 'image/jpeg') : '';

        $res = Helpers::httpRequest('POST', $baseUrl . '/v1/image', self::authHeaders(), [
            'prompt' => $prompt,
            'aspect_ratio' => $aspectRatio,
            'resolution' => $resolution,
            'mode' => $mode,
            'image_source' => $imageSource,
        ], 45);

        if (! $res['ok'] || ! is_array($res['json']) || empty($res['json']['job_id'])) {
            if ($res['status'] === 0) {
                return [
                    'ok' => false,
                    'message' => 'Tidak dapat terhubung ke Server AI Python FastAPI (' . $baseUrl . '). Jalankan ai-server/start-ai-server.bat atau gunakan Google Colab / RunPod di Panel Admin.',
                ];
            }
            $detail = is_array($res['json']) ? (string) ($res['json']['detail'] ?? $res['json']['message'] ?? '') : '';

            return ['ok' => false, 'message' => 'Server AI Self-Hosted gagal membuat gambar (' . ($detail ?: 'HTTP ' . $res['status']) . ').'];
        }

        $jobId = (string) $res['json']['job_id'];

        return [
            'ok' => true,
            'model' => (string) ($engine['remote_model'] ?? 'selfhosted-image'),
            'status_url' => $baseUrl . '/v1/jobs/' . $jobId,
            'response_url' => $baseUrl,
        ];
    }

    public static function pollJob(array $gen): array
    {
        $statusUrl = trim((string) ($gen['remote_status_url'] ?? ''));
        $baseUrl = rtrim(trim((string) ($gen['remote_response_url'] ?? self::baseUrl())), '/');
        if ($statusUrl === '') {
            return ['status' => 'failed', 'message' => 'URL status job Self-Hosted tidak tersedia.'];
        }

        $res = Helpers::httpRequest('GET', $statusUrl, self::authHeaders(), null, 15);
        if (! $res['ok'] || ! is_array($res['json'])) {
            if ($res['status'] === 0) {
                return ['status' => 'failed', 'message' => 'Koneksi ke Server AI Python FastAPI terputus saat render berlangsung.'];
            }

            return ['status' => 'processing', 'provider_status' => 'WAITING'];
        }

        $j = $res['json'];
        $st = strtolower((string) ($j['status'] ?? 'processing'));
        $progress = (int) ($j['progress'] ?? 0);
        $msg = trim((string) ($j['message'] ?? ''));

        if ($st === 'completed' && ! empty($j['result_path'])) {
            $rPath = (string) $j['result_path'];
            $remoteUrl = str_starts_with($rPath, 'http') ? $rPath : ($baseUrl . $rPath);

            return ['status' => 'completed', 'remote_url' => $remoteUrl];
        }

        if ($st === 'failed') {
            return ['status' => 'failed', 'message' => $msg !== '' ? $msg : 'Render gagal di server AI Self-Hosted.'];
        }

        return [
            'status' => 'processing',
            'provider_status' => ($msg !== '' ? $msg : 'PROCESSING') . ($progress > 0 ? " ({$progress}%)" : ''),
        ];
    }

    private static function authHeaders(): array
    {
        $key = self::apiKey();

        return $key !== '' ? ['Authorization' => 'Bearer ' . $key] : [];
    }

    public static function toTransferableSource(string $source, string $defaultMime): string
    {
        if ($source === '' || str_starts_with($source, 'data:') || preg_match('#^https?://#i', $source)) {
            return $source;
        }
        if (str_starts_with($source, '/uploads/')) {
            $abs = public_path(ltrim($source, '/'));
            if (is_file($abs)) {
                $mime = function_exists('mime_content_type') ? ((string) @mime_content_type($abs) ?: $defaultMime) : $defaultMime;

                return 'data:' . $mime . ';base64,' . base64_encode((string) file_get_contents($abs));
            }
        }

        return $source;
    }
}
