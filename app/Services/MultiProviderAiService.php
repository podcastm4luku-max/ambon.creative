<?php

declare(strict_types=1);

namespace AmbonAI\Services;

use AmbonAI\Database;
use AmbonAI\Helpers;

class MultiProviderAiService
{
    public static function submitVideo(int $userId, array $input): array
    {
        $engineId = (string) ($input['engine_id'] ?? 'minimax-h3-enhanced');
        $engine = ModelCatalog::findVideoEngine($engineId) ?? ModelCatalog::videoEngines()[0];
        $toolId = (string) ($input['tool_id'] ?? 'text_to_video');
        $prompt = trim((string) ($input['prompt'] ?? ''));
        $aspectRatio = (string) ($input['aspect_ratio'] ?? '16:9');
        $resolution = (string) ($input['resolution'] ?? '720p');
        $durationSec = max(4, min((int) ($engine['max_duration'] ?? 15), (int) ($input['duration'] ?? 10)));

        if ($prompt === '') {
            return ['ok' => false, 'message' => 'Prompt atau naskah wajib diisi.'];
        }

        // Resolve ElevenLabs or Cloned Voice for any video engine (including Self-Hosted Lip-Sync!)
        $voiceIdRaw = trim((string) ($input['voice_id'] ?? 'nadya_news'));
        if (str_starts_with($voiceIdRaw, 'eleven:') && empty($input['audio_source_url'])) {
            $elRes = ElevenLabsService::synthesizeToFile($prompt, $voiceIdRaw);
            if (! ($elRes['ok'] ?? false) || empty($elRes['audio_url'])) {
                return ['ok' => false, 'message' => (string) ($elRes['message'] ?? 'Gagal membuat suara ElevenLabs.')];
            }
            $input['audio_source_url'] = (string) $elRes['audio_url'];
        } elseif (str_starts_with($voiceIdRaw, 'clone:')) {
            $cloneId = (int) substr($voiceIdRaw, 6);
            $clone = VoiceTtsService::findClone($cloneId, $userId, false);
            if ($clone) {
                $elVid = trim((string) ($clone['elevenlabs_voice_id'] ?? ''));
                if ($elVid !== '' && ElevenLabsService::isConfigured() && empty($input['audio_source_url'])) {
                    $elRes = ElevenLabsService::synthesizeToFile($prompt, 'eleven:' . $elVid);
                    if (($elRes['ok'] ?? false) && ! empty($elRes['audio_url'])) {
                        $input['audio_source_url'] = (string) $elRes['audio_url'];
                    }
                }
                if (empty($input['audio_source_url'])) {
                    $gender = ($clone['gender'] ?? 'female') === 'male' ? 'male' : 'female';
                    $input['voice_clone_source'] = (string) $clone['sample_url'];
                    $input['voice_clone_gender'] = $gender;
                    $input['voice_id'] = $gender === 'male' ? 'rendy_anchor' : 'nadya_news';
                    if ($engine['provider'] !== 'selfhosted') {
                        $clonedAudio = VoiceTtsService::synthesizeToFile($prompt, $voiceIdRaw, $userId);
                        if ($clonedAudio) {
                            $input['audio_source_url'] = $clonedAudio;
                        }
                    }
                }
            }
        }

        $costIdr = ModelCatalog::estimateVideoCost($engine, $durationSec);
        $deduct = self::deductUserCredits($userId, $costIdr);
        if (! $deduct['ok']) {
            return $deduct;
        }

        $provider = $engine['provider'];
        if ($provider === 'selfhosted') {
            $submit = SelfHostedAiService::submitVideo($engine, $toolId, $prompt, $input, $aspectRatio, $resolution, $durationSec);
        } elseif ($provider === 'local') {
            $submit = LocalStudioApiService::renderVideo(array_merge($input, [
                'prompt' => $prompt,
                'aspect_ratio' => $aspectRatio,
                'resolution' => $resolution,
                'duration' => $durationSec,
            ]));
        } elseif ($provider === 'fal') {
            $submit = self::submitVideoViaFal($engine, $toolId, $prompt, $input, $aspectRatio, $durationSec);
        } else {
            $submit = self::submitVideoViaAiport($engine, $toolId, $prompt, $input, $aspectRatio, $resolution, $durationSec);
        }

        if (! ($submit['ok'] ?? false)) {
            if ($costIdr > 0) {
                self::refundUserCredits($userId, $costIdr);
            }

            return $submit;
        }

        $now = gmdate('Y-m-d H:i:s');
        $pdo = Database::pdo();
        $isDone = ($submit['status'] ?? '') === 'completed' && ! empty($submit['local_file_url']);
        $stmt = $pdo->prepare('INSERT INTO generations (user_id, category, tool_id, provider, model_id, model_label, prompt, settings_json, status, remote_status_url, remote_response_url, result_url, local_file_url, tts_audio_url, cost_idr, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $stmt->execute([
            $userId,
            'video',
            $toolId,
            $provider,
            $submit['model'] ?? $engine['remote_model'],
            $engine['label'],
            $prompt,
            json_encode(['aspect_ratio' => $aspectRatio, 'resolution' => $resolution, 'duration' => $submit['duration_sec'] ?? $durationSec], JSON_UNESCAPED_UNICODE),
            $isDone ? 'completed' : 'processing',
            $submit['status_url'] ?? null,
            $submit['response_url'] ?? null,
            $submit['result_url'] ?? null,
            $submit['local_file_url'] ?? null,
            $submit['tts_audio_url'] ?? null,
            $costIdr,
            $now,
            $now,
        ]);

        return [
            'ok' => true,
            'generation_id' => (int) $pdo->lastInsertId(),
            'provider' => $provider,
            'model_label' => $engine['label'],
            'cost_idr' => $costIdr,
            'remaining_credits_idr' => $deduct['remaining'],
            'result_url' => $submit['local_file_url'] ?? $submit['result_url'] ?? null,
            'tts_audio_url' => $submit['tts_audio_url'] ?? null,
            'duration_sec' => $submit['duration_sec'] ?? $durationSec,
            'status' => $isDone ? 'completed' : 'processing',
        ];
    }

    public static function submitImage(int $userId, array $input): array
    {
        $engineId = (string) ($input['engine_id'] ?? 'gpt-image-2');
        $engine = ModelCatalog::findImageEngine($engineId) ?? ModelCatalog::imageEngines()[0];
        $mode = (string) ($input['mode'] ?? 'text2img');
        $prompt = trim((string) ($input['prompt'] ?? ''));

        if ($prompt === '') {
            return ['ok' => false, 'message' => 'Deskripsi gambar (prompt) wajib diisi.'];
        }

        $finalPrompt = self::composeRaphaelImagePrompt($prompt, $input);
        $aspectRatio = (string) ($input['aspect_ratio'] ?? '16:9');
        $resolution = (string) ($input['resolution'] ?? '2k');

        $costIdr = ModelCatalog::estimateImageCost($engine);
        $deduct = self::deductUserCredits($userId, $costIdr);
        if (! $deduct['ok']) {
            return $deduct;
        }

        $provider = $engine['provider'];
        if ($provider === 'selfhosted') {
            $submit = SelfHostedAiService::submitImage($engine, $finalPrompt, $aspectRatio, $resolution, $input);
        } elseif ($provider === 'local') {
            $submit = LocalStudioApiService::renderImage(array_merge($input, [
                'prompt' => $prompt,
                'aspect_ratio' => $aspectRatio,
                'resolution' => $resolution,
            ]));
        } elseif ($provider === 'fal') {
            $submit = self::submitImageViaFal($engine, $finalPrompt, $aspectRatio);
        } else {
            $submit = self::submitImageViaAiport($engine, $mode, $finalPrompt, $input, $aspectRatio, $resolution);
        }

        if (! ($submit['ok'] ?? false)) {
            self::refundUserCredits($userId, $costIdr);

            return $submit;
        }

        $now = gmdate('Y-m-d H:i:s');
        $pdo = Database::pdo();
        $isDone = ($submit['status'] ?? '') === 'completed' && ! empty($submit['local_file_url']);
        $stmt = $pdo->prepare('INSERT INTO generations (user_id, category, tool_id, provider, model_id, model_label, prompt, settings_json, status, remote_status_url, remote_response_url, result_url, local_file_url, cost_idr, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $stmt->execute([
            $userId,
            'image',
            $mode,
            $provider,
            $submit['model'] ?? $engine['remote_model'],
            $engine['label'],
            $prompt,
            json_encode(['aspect_ratio' => $aspectRatio, 'resolution' => $resolution, 'style' => $input['style'] ?? ''], JSON_UNESCAPED_UNICODE),
            $isDone ? 'completed' : 'processing',
            $submit['status_url'] ?? null,
            $submit['response_url'] ?? null,
            $submit['result_url'] ?? null,
            $submit['local_file_url'] ?? null,
            $costIdr,
            $now,
            $now,
        ]);

        return [
            'ok' => true,
            'generation_id' => (int) $pdo->lastInsertId(),
            'status' => $isDone ? 'completed' : 'processing',
            'result_url' => $submit['local_file_url'] ?? $submit['result_url'] ?? null,
            'cost_idr' => $costIdr,
            'remaining_credits_idr' => $deduct['remaining'],
        ];
    }

    public static function pollGeneration(int $generationId, int $userId, bool $isAdmin = false): array
    {
        $pdo = Database::pdo();
        $stmt = $pdo->prepare('SELECT * FROM generations WHERE id = ?');
        $stmt->execute([$generationId]);
        $gen = $stmt->fetch();

        if (! $gen || (! $isAdmin && (int) $gen['user_id'] !== $userId)) {
            return ['ok' => false, 'status' => 'failed', 'message' => 'Data render tidak ditemukan.'];
        }

        if ($gen['status'] === 'completed') {
            return [
                'ok' => true,
                'status' => 'completed',
                'category' => $gen['category'],
                'result_url' => $gen['local_file_url'] ?: $gen['result_url'],
                'tts_audio_url' => $gen['tts_audio_url'],
            ];
        }

        if ($gen['status'] === 'failed') {
            return [
                'ok' => false,
                'status' => 'failed',
                'message' => $gen['error_message'] ?: 'Render gagal.',
            ];
        }

        $provider = (string) $gen['provider'];
        if ($provider === 'selfhosted') {
            $res = SelfHostedAiService::pollJob($gen);
        } elseif ($provider === 'fal') {
            $res = self::pollFal($gen);
        } else {
            $res = self::pollAiport($gen);
        }

        $now = gmdate('Y-m-d H:i:s');

        if (($res['status'] ?? '') === 'completed' && ! empty($res['remote_url'])) {
            $ext = $gen['category'] === 'image' ? 'png' : 'mp4';
            $localUrl = self::cacheRemoteFile((string) $res['remote_url'], $ext);
            $pdo->prepare('UPDATE generations SET status = ?, result_url = ?, local_file_url = ?, updated_at = ? WHERE id = ?')
                ->execute(['completed', $res['remote_url'], $localUrl, $now, $generationId]);

            return [
                'ok' => true,
                'status' => 'completed',
                'category' => $gen['category'],
                'result_url' => $localUrl ?: $res['remote_url'],
                'tts_audio_url' => $gen['tts_audio_url'],
            ];
        }

        if (($res['status'] ?? '') === 'failed') {
            $errMsg = (string) ($res['message'] ?? 'Render gagal di server AI.');
            $pdo->prepare('UPDATE generations SET status = ?, error_message = ?, updated_at = ? WHERE id = ?')
                ->execute(['failed', $errMsg, $now, $generationId]);

            if ((int) $gen['refunded'] === 0 && (int) $gen['cost_idr'] > 0) {
                self::refundUserCredits((int) $gen['user_id'], (int) $gen['cost_idr']);
                $pdo->prepare('UPDATE generations SET refunded = 1 WHERE id = ?')->execute([$generationId]);
            }

            return ['ok' => false, 'status' => 'failed', 'message' => $errMsg . ' (Kredit dikembalikan otomatis)'];
        }

        return [
            'ok' => true,
            'status' => 'processing',
            'provider_status' => $res['provider_status'] ?? 'PROCESSING',
        ];
    }

    private static function submitVideoViaFal(array $engine, string $toolId, string $prompt, array $input, string $aspectRatio, int $durationSec): array
    {
        $apiKey = trim(Helpers::setting('fal_api_key', ''));
        if ($apiKey === '') {
            return ['ok' => false, 'message' => 'API Key fal.ai belum diisi oleh Admin di Panel Admin → Pengaturan API.'];
        }

        $imageSource = trim((string) ($input['image_source'] ?? ''));
        $isAvatar = ($engine['category'] === 'avatar') || in_array($toolId, ['ai_avatar', 'ai_lip_sync'], true);
        $ttsAudioRel = null;

        if ($isAvatar) {
            if ($imageSource === '') {
                return ['ok' => false, 'message' => 'Mode Presenter / AI Avatar memerlukan foto wajah presenter.'];
            }
            $audioSource = trim((string) ($input['audio_source_url'] ?? ''));
            if ($audioSource === '') {
                $ttsAudioRel = VoiceTtsService::synthesizeToFile($prompt, (string) ($input['voice_id'] ?? 'nadya_news'));
                if (! $ttsAudioRel) {
                    return ['ok' => false, 'message' => 'Gagal membuat audio narasi untuk Lip-Sync.'];
                }
                $audioSource = self::localToDataUriOrPublicUrl($ttsAudioRel, 'audio/mpeg');
            } else {
                $ttsAudioRel = $audioSource;
                $audioSource = self::localToDataUriOrPublicUrl($audioSource, 'audio/mpeg');
            }

            $model = $engine['remote_model'];
            $payload = [
                'image_url' => self::localToDataUriOrPublicUrl($imageSource, 'image/jpeg'),
                'audio_url' => $audioSource,
                'prompt' => $prompt,
            ];
        } else {
            $useT2v = ($toolId === 'text_to_video' || $imageSource === '') && ! empty($engine['t2v_model']);
            $model = $useT2v ? $engine['t2v_model'] : $engine['remote_model'];
            $payload = [
                'prompt' => self::decorateNonPresenterPrompt($toolId, $prompt, $input),
                'duration' => $durationSec >= 8 ? '10' : '5',
                'aspect_ratio' => in_array($aspectRatio, ['16:9', '9:16', '1:1'], true) ? $aspectRatio : '16:9',
            ];
            if (! $useT2v && $imageSource !== '') {
                $imgVal = self::localToDataUriOrPublicUrl($imageSource, 'image/jpeg');
                if (str_contains($model, 'v2.6') || str_contains($model, 'v3')) {
                    $payload['start_image_url'] = $imgVal;
                } else {
                    $payload['image_url'] = $imgVal;
                }
            }
        }

        $res = Helpers::httpRequest('POST', 'https://queue.fal.run/' . ltrim($model, '/'), [
            'Authorization' => 'Key ' . $apiKey,
        ], $payload, 30);

        if (! $res['ok']) {
            return ['ok' => false, 'message' => 'fal.ai error (HTTP ' . $res['status'] . '): ' . mb_substr($res['body'], 0, 220)];
        }

        $data = $res['json'] ?? [];
        if (empty($data['status_url']) || empty($data['response_url'])) {
            return ['ok' => false, 'message' => 'fal.ai tidak mengembalikan status_url antrean.'];
        }

        return [
            'ok' => true,
            'model' => $model,
            'status_url' => $data['status_url'],
            'response_url' => $data['response_url'],
            'tts_audio_url' => $ttsAudioRel,
        ];
    }

    private static function submitVideoViaAiport(array $engine, string $toolId, string $prompt, array $input, string $aspectRatio, string $resolution, int $durationSec): array
    {
        $apiKey = trim(Helpers::setting('aiport_api_key', ''));
        if ($apiKey === '') {
            return ['ok' => false, 'message' => 'API Key AIport belum diisi oleh Admin di Panel Admin → Pengaturan API.'];
        }

        $baseUrl = rtrim(Helpers::setting('aiport_base_url', 'https://aiport.id'), '/');
        $imageSource = trim((string) ($input['image_source'] ?? ''));
        $ratio = in_array($aspectRatio, ['16:9', '9:16', '1:1', '4:3', '3:4'], true) ? $aspectRatio : '16:9';
        $resVal = in_array($resolution, ['480p', '720p', '1080p'], true) ? $resolution : '720p';
        $dur = max(4, min(15, $durationSec));

        // Text-to-Video
        if (($toolId === 'text_to_video' || $imageSource === '') && ! empty($engine['t2v_model'])) {
            $model = $engine['t2v_model'];
            $res = Helpers::httpRequest('POST', $baseUrl . '/v1/video/generate', [
                'Authorization' => 'Bearer ' . $apiKey,
            ], [
                'model' => $model,
                'prompt' => self::decorateNonPresenterPrompt($toolId, $prompt, $input),
                'resolution' => $resVal,
                'duration' => $dur,
                'ratio' => $ratio,
            ], 30);

            return self::parseAiportJobResponse($res, $baseUrl, $model, null);
        }

        // Upload image frame to AIport
        $upImg = self::uploadFileToAiport($imageSource, '/v1/image/upload', $apiKey, $baseUrl, 'frame.jpg');
        if (! $upImg['ok']) {
            return $upImg;
        }

        $ttsAudioRel = null;
        $isSpeaking = in_array($toolId, ['ai_avatar', 'ai_lip_sync'], true);
        if ($isSpeaking && ! empty($engine['multimodal_model'])) {
            $audioSource = trim((string) ($input['audio_source_url'] ?? ''));
            if ($audioSource === '') {
                $ttsAudioRel = VoiceTtsService::synthesizeToFile($prompt, (string) ($input['voice_id'] ?? 'nadya_news'));
                $audioSource = $ttsAudioRel ?: '';
            } else {
                $ttsAudioRel = $audioSource;
            }

            if ($audioSource !== '') {
                $upAudio = self::uploadFileToAiport($audioSource, '/v1/audio/upload', $apiKey, $baseUrl, 'audio.mp3');
                if ($upAudio['ok']) {
                    $mmModel = $engine['multimodal_model'];
                    $mmRes = Helpers::httpRequest('POST', $baseUrl . '/v1/video/multimodal', [
                        'Authorization' => 'Bearer ' . $apiKey,
                    ], [
                        'model' => $mmModel,
                        'prompt' => $prompt,
                        'image_urls' => [$upImg['url']],
                        'audio_urls' => [$upAudio['url']],
                        'resolution' => $resVal,
                        'duration' => $dur,
                        'ratio' => $ratio,
                    ], 30);

                    if ($mmRes['ok']) {
                        return self::parseAiportJobResponse($mmRes, $baseUrl, $mmModel, $ttsAudioRel);
                    }
                }
            }
        }

        // Background replacement with custom bg image via multimodal
        $bgImage = trim((string) ($input['background_image'] ?? ''));
        if ($toolId === 'background_replacement' && $bgImage !== '' && ! empty($engine['multimodal_model'])) {
            $upBg = self::uploadFileToAiport($bgImage, '/v1/image/upload', $apiKey, $baseUrl, 'bg.jpg');
            if ($upBg['ok']) {
                $mmModel = $engine['multimodal_model'];
                $bgRes = Helpers::httpRequest('POST', $baseUrl . '/v1/video/multimodal', [
                    'Authorization' => 'Bearer ' . $apiKey,
                ], [
                    'model' => $mmModel,
                    'prompt' => self::decorateNonPresenterPrompt($toolId, $prompt, $input),
                    'image_urls' => [$upImg['url'], $upBg['url']],
                    'resolution' => $resVal,
                    'duration' => $dur,
                    'ratio' => $ratio,
                ], 30);

                if ($bgRes['ok']) {
                    return self::parseAiportJobResponse($bgRes, $baseUrl, $mmModel, null);
                }
            }
        }

        // Standard img2video
        $model = $engine['remote_model'];
        $finalPrompt = $isSpeaking ? $prompt : self::decorateNonPresenterPrompt($toolId, $prompt, $input);
        $res = Helpers::httpRequest('POST', $baseUrl . '/v1/video/img2video', [
            'Authorization' => 'Bearer ' . $apiKey,
        ], [
            'model' => $model,
            'prompt' => $finalPrompt,
            'resolution' => $resVal,
            'duration' => $dur,
            'ratio' => $ratio,
            'first_frame_url' => $upImg['url'],
        ], 30);

        return self::parseAiportJobResponse($res, $baseUrl, $model, $ttsAudioRel);
    }

    private static function submitImageViaFal(array $engine, string $prompt, string $aspectRatio): array
    {
        $apiKey = trim(Helpers::setting('fal_api_key', ''));
        if ($apiKey === '') {
            return ['ok' => false, 'message' => 'API Key fal.ai belum diisi oleh Admin.'];
        }

        $sizeMap = [
            '16:9' => 'landscape_16_9',
            '9:16' => 'portrait_16_9',
            '4:3' => 'landscape_4_3',
            '3:4' => 'portrait_4_3',
            '1:1' => 'square_hd',
        ];
        $model = $engine['remote_model'];
        $res = Helpers::httpRequest('POST', 'https://queue.fal.run/' . ltrim($model, '/'), [
            'Authorization' => 'Key ' . $apiKey,
        ], [
            'prompt' => $prompt,
            'image_size' => $sizeMap[$aspectRatio] ?? 'landscape_16_9',
            'num_images' => 1,
        ], 30);

        if (! $res['ok']) {
            return ['ok' => false, 'message' => 'fal.ai error (HTTP ' . $res['status'] . '): ' . mb_substr($res['body'], 0, 220)];
        }
        $data = $res['json'] ?? [];

        return [
            'ok' => true,
            'model' => $model,
            'status_url' => $data['status_url'] ?? null,
            'response_url' => $data['response_url'] ?? null,
        ];
    }

    private static function submitImageViaAiport(array $engine, string $mode, string $prompt, array $input, string $aspectRatio, string $resolution): array
    {
        $apiKey = trim(Helpers::setting('aiport_api_key', ''));
        if ($apiKey === '') {
            return ['ok' => false, 'message' => 'API Key AIport belum diisi oleh Admin.'];
        }
        $baseUrl = rtrim(Helpers::setting('aiport_base_url', 'https://aiport.id'), '/');
        $endpoint = $mode === 'img2img' ? '/v1/image/img2img' : '/v1/image/generate';

        $uploadedRefs = [];
        if ($mode === 'img2img') {
            $refs = is_array($input['reference_images'] ?? null) ? $input['reference_images'] : [];
            foreach (array_slice($refs, 0, 4) as $ref) {
                $up = self::uploadFileToAiport((string) $ref, '/v1/image/upload', $apiKey, $baseUrl, 'ref.jpg');
                if ($up['ok']) {
                    $uploadedRefs[] = $up['url'];
                }
            }
            if (empty($uploadedRefs)) {
                return ['ok' => false, 'message' => 'Unggah minimal 1 foto referensi untuk mode Edit Foto.'];
            }
        }

        $candidates = $mode === 'img2img'
            ? [null, $engine['remote_model'] . '-img2img', 'gpt-image-2-img2img', 'nano-banana', $engine['remote_model']]
            : [$engine['remote_model'], 'gpt-image-2', 'gpt-image-2.5-flare', 'muse-image'];

        $lastErr = 'AIport menolak permintaan gambar.';
        foreach (array_unique($candidates, SORT_REGULAR) as $candModel) {
            $payload = [
                'prompt' => $prompt,
                'aspect_ratio' => $aspectRatio,
            ];
            if ($candModel !== null && $candModel !== '') {
                $payload['model'] = $candModel;
            }
            if ($candModel !== 'muse-image') {
                $payload['resolution'] = in_array($resolution, ['1k', '2k', '4k'], true) ? $resolution : '2k';
            }
            if ($mode === 'img2img') {
                $payload['images'] = $uploadedRefs;
            }

            $res = Helpers::httpRequest('POST', $baseUrl . $endpoint, [
                'Authorization' => 'Bearer ' . $apiKey,
            ], $payload, 30);

            if ($res['ok']) {
                return self::parseAiportJobResponse($res, $baseUrl, (string) ($candModel ?? 'aiport-img2img'), null);
            }

            $lastErr = 'AIport error (HTTP ' . $res['status'] . '): ' . mb_substr($res['body'], 0, 220);
            if (! str_contains(strtoupper($res['body']), 'INVALID_MODEL')) {
                break;
            }
        }

        return ['ok' => false, 'message' => $lastErr];
    }

    private static function parseAiportJobResponse(array $res, string $baseUrl, string $model, ?string $ttsAudioRel): array
    {
        if (! $res['ok']) {
            return ['ok' => false, 'message' => 'AIport error (HTTP ' . $res['status'] . '): ' . mb_substr($res['body'], 0, 220)];
        }
        $data = $res['json'] ?? [];
        $jobId = $data['job_id'] ?? $data['id'] ?? $data['data']['job_id'] ?? $data['data']['id'] ?? null;
        if (! $jobId) {
            return ['ok' => false, 'message' => 'AIport tidak mengembalikan job_id.'];
        }
        $jobUrl = $baseUrl . '/v1/jobs/' . rawurlencode((string) $jobId);

        return [
            'ok' => true,
            'model' => $model,
            'status_url' => $jobUrl,
            'response_url' => $jobUrl,
            'tts_audio_url' => $ttsAudioRel,
        ];
    }

    private static function pollFal(array $gen): array
    {
        $apiKey = trim(Helpers::setting('fal_api_key', ''));
        $statusUrl = (string) ($gen['remote_status_url'] ?? '');
        $respUrl = (string) ($gen['remote_response_url'] ?? '');
        if (! str_starts_with($statusUrl, 'https://queue.fal.run/') || ! str_starts_with($respUrl, 'https://queue.fal.run/')) {
            return ['status' => 'failed', 'message' => 'URL status fal.ai tidak valid.'];
        }

        $res = Helpers::httpRequest('GET', $statusUrl, ['Authorization' => 'Key ' . $apiKey], null, 15);
        if (! $res['ok']) {
            return ['status' => 'failed', 'message' => 'Gagal cek status fal.ai (HTTP ' . $res['status'] . ').'];
        }
        $st = strtoupper((string) ($res['json']['status'] ?? 'IN_QUEUE'));
        if ($st === 'COMPLETED') {
            $r = Helpers::httpRequest('GET', $respUrl, ['Authorization' => 'Key ' . $apiKey], null, 20);
            $d = $r['json'] ?? [];
            $url = $d['video']['url'] ?? $d['images'][0]['url'] ?? $d['data']['video']['url'] ?? $d['data']['images'][0]['url'] ?? null;

            return $url ? ['status' => 'completed', 'remote_url' => $url] : ['status' => 'failed', 'message' => 'Hasil media fal.ai tidak ditemukan.'];
        }
        if ($st === 'FAILED') {
            return ['status' => 'failed', 'message' => 'Job gagal di fal.ai.'];
        }

        return ['status' => 'processing', 'provider_status' => $st];
    }

    private static function pollAiport(array $gen): array
    {
        $apiKey = trim(Helpers::setting('aiport_api_key', ''));
        $baseUrl = rtrim(Helpers::setting('aiport_base_url', 'https://aiport.id'), '/');
        $statusUrl = (string) ($gen['remote_status_url'] ?? '');
        if (! str_starts_with($statusUrl, $baseUrl . '/v1/jobs/')) {
            return ['status' => 'failed', 'message' => 'URL status AIport tidak valid.'];
        }

        $res = Helpers::httpRequest('GET', $statusUrl, ['Authorization' => 'Bearer ' . $apiKey], null, 20);
        if (! $res['ok']) {
            return ['status' => 'failed', 'message' => 'Gagal cek status AIport (HTTP ' . $res['status'] . ').'];
        }
        $d = $res['json'] ?? [];
        $st = strtolower((string) ($d['status'] ?? $d['data']['status'] ?? 'pending'));
        if (in_array($st, ['done', 'completed', 'succeeded', 'success', 'finished'], true)) {
            $url = $d['result_url'] ?? $d['result_urls'][0] ?? $d['video_url'] ?? $d['image_url'] ?? $d['data']['result_url'] ?? $d['data']['result_urls'][0] ?? null;

            return $url ? ['status' => 'completed', 'remote_url' => $url] : ['status' => 'failed', 'message' => 'result_url AIport kosong.'];
        }
        if (in_array($st, ['failed', 'error', 'cancelled', 'canceled'], true)) {
            return ['status' => 'failed', 'message' => (string) ($d['error'] ?? $d['message'] ?? 'Job gagal di AIport.')];
        }

        return ['status' => 'processing', 'provider_status' => strtoupper($st)];
    }

    private static function uploadFileToAiport(string $source, string $endpoint, string $apiKey, string $baseUrl, string $fallbackName): array
    {
        $trimmed = trim($source);
        if (str_starts_with($trimmed, $baseUrl . '/')) {
            return ['ok' => true, 'url' => $trimmed];
        }

        $tmpFile = null;
        $cleanup = false;

        if (str_starts_with($trimmed, 'data:')) {
            if (preg_match('/^data:[^;]+;base64,(.+)$/s', $trimmed, $m)) {
                $bytes = base64_decode($m[1], true);
                if ($bytes !== false && strlen($bytes) > 64) {
                    $tmpFile = base_path('storage/up-' . Helpers::randomHex(6) . '-' . $fallbackName);
                    file_put_contents($tmpFile, $bytes);
                    $cleanup = true;
                }
            }
        } elseif (str_starts_with($trimmed, '/')) {
            $abs = public_path(ltrim($trimmed, '/'));
            if (is_file($abs)) {
                $tmpFile = $abs;
            }
        } elseif (preg_match('/^https?:\/\//i', $trimmed)) {
            return ['ok' => true, 'url' => $trimmed];
        }

        if (! $tmpFile || ! is_file($tmpFile)) {
            return ['ok' => false, 'message' => 'File media tidak ditemukan untuk diunggah ke AIport.'];
        }

        $res = Helpers::httpRequest('POST', $baseUrl . $endpoint, [
            'Authorization' => 'Bearer ' . $apiKey,
        ], ['file' => new \CURLFile($tmpFile, mime_content_type($tmpFile) ?: 'application/octet-stream', basename($tmpFile))], 35, true);

        if ($cleanup) {
            @unlink($tmpFile);
        }

        if (! $res['ok']) {
            return ['ok' => false, 'message' => 'Gagal upload media ke AIport (HTTP ' . $res['status'] . ').'];
        }
        $url = $res['json']['url'] ?? $res['json']['data']['url'] ?? null;
        if (! is_string($url) || $url === '') {
            return ['ok' => false, 'message' => 'AIport tidak mengembalikan URL upload.'];
        }

        return ['ok' => true, 'url' => $url];
    }

    private static function localToDataUriOrPublicUrl(string $source, string $defaultMime): string
    {
        $trimmed = trim($source);
        if (str_starts_with($trimmed, 'data:') || preg_match('/^https?:\/\//i', $trimmed)) {
            return $trimmed;
        }
        if (str_starts_with($trimmed, '/')) {
            $base = Helpers::appBaseUrl();
            if (! str_contains($base, '127.0.0.1') && ! str_contains($base, 'localhost')) {
                return $base . $trimmed;
            }
            $abs = public_path(ltrim($trimmed, '/'));
            if (is_file($abs)) {
                $mime = mime_content_type($abs) ?: $defaultMime;

                return 'data:' . $mime . ';base64,' . base64_encode((string) file_get_contents($abs));
            }
        }

        return $trimmed;
    }

    private static function cacheRemoteFile(string $url, string $defaultExt): ?string
    {
        $res = Helpers::httpRequest('GET', $url, [], null, 45);
        if (! $res['ok'] || strlen($res['body']) < 512) {
            return null;
        }
        $dir = public_path('uploads/results');
        if (! is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $ext = $defaultExt;
        $ct = strtolower($res['content_type']);
        if (str_contains($ct, 'jpeg')) {
            $ext = 'jpg';
        } elseif (str_contains($ct, 'webp')) {
            $ext = 'webp';
        } elseif (str_contains($ct, 'mp4')) {
            $ext = 'mp4';
        }
        $name = 'ambonai-' . date('Ymd-His') . '-' . Helpers::randomHex(4) . '.' . $ext;
        file_put_contents($dir . DIRECTORY_SEPARATOR . $name, $res['body']);

        return '/uploads/results/' . $name;
    }

    private static function composeRaphaelImagePrompt(string $rawPrompt, array $input): string
    {
        $parts = [$rawPrompt];
        foreach (['style' => 'Style', 'lighting' => 'Lighting', 'composition' => 'Composition', 'color_tone' => 'Color Tone'] as $k => $lbl) {
            $v = trim((string) ($input[$k] ?? ''));
            if ($v !== '' && strtolower($v) !== 'otomatis') {
                $parts[] = "{$lbl}: {$v}.";
            }
        }
        $neg = trim((string) ($input['negative_prompt'] ?? ''));
        if ($neg !== '') {
            $parts[] = "Avoid: {$neg}.";
        }

        return implode(' ', $parts);
    }

    private static function decorateNonPresenterPrompt(string $toolId, string $prompt, array $input): string
    {
        $extra = [];
        if ($toolId === 'camera_movement' && ! empty($input['camera_movement'])) {
            $extra[] = 'Camera movement: ' . $input['camera_movement'] . '.';
        }
        if ($toolId === 'motion_control' && ! empty($input['motion_preset'])) {
            $extra[] = 'Character motion: ' . $input['motion_preset'] . ' (intensity ' . ($input['motion_intensity'] ?? 6) . '/10).';
        }
        if ($toolId === 'background_replacement' && ! empty($input['background_preset'])) {
            $extra[] = 'Keep subject identical and replace background with: ' . $input['background_preset'] . '.';
        }
        if ($toolId === 'video_to_video' && ! empty($input['video_style'])) {
            $extra[] = 'Transform video style into: ' . $input['video_style'] . '.';
        }

        return trim($prompt . (empty($extra) ? '' : ' ' . implode(' ', $extra)));
    }

    private static function deductUserCredits(int $userId, int $costIdr): array
    {
        $pdo = Database::pdo();
        $stmt = $pdo->prepare('SELECT credits_idr FROM users WHERE id = ?');
        $stmt->execute([$userId]);
        $row = $stmt->fetch();
        $bal = (int) ($row['credits_idr'] ?? 0);

        if ($bal < $costIdr) {
            return [
                'ok' => false,
                'message' => 'Kredit tidak mencukupi. Dibutuhkan ' . Helpers::formatRp($costIdr) . ', saldo Anda ' . Helpers::formatRp($bal) . '. Silakan Top Up di menu Top-Up Kredit.',
            ];
        }

        $remaining = $bal - $costIdr;
        $pdo->prepare('UPDATE users SET credits_idr = ? WHERE id = ?')->execute([$remaining, $userId]);

        return ['ok' => true, 'remaining' => $remaining];
    }

    private static function refundUserCredits(int $userId, int $amountIdr): void
    {
        Database::pdo()->prepare('UPDATE users SET credits_idr = credits_idr + ? WHERE id = ?')
            ->execute([$amountIdr, $userId]);
    }
}
