<?php

declare(strict_types=1);

namespace AmbonAI\Services;

use AmbonAI\Helpers;

class ModelCatalog
{
    public static function videoEngines(): array
    {
        return [
            [
                'id' => 'selfhosted-lipsync',
                'label' => 'Self-Hosted AI Lip-Sync (SadTalker / Wav2Lip)',
                'brand' => 'API AI Sendiri (FastAPI)',
                'provider' => 'selfhosted',
                'selfhosted_backend' => 'auto',
                'remote_model' => 'sadtalker-wav2lip',
                'category' => 'avatar',
                'badge' => 'Lip-Sync Asli • GTX 1650 OK',
                'desc' => 'Presenter bicara dengan gerak bibir & ekspresi wajah asli mengikuti suara Neural Indonesia (Edge-TTS) — jalan di PC GPU / Colab T4 gratis.',
                'base_cost_per_sec_idr' => 0,
                'max_duration' => 60,
                'supports_audio_sync' => true,
            ],
            [
                'id' => 'selfhosted-video-ai',
                'label' => 'Self-Hosted Video AI (Wan2.1 / Diffusers)',
                'brand' => 'API AI Sendiri (FastAPI)',
                'provider' => 'selfhosted',
                'remote_model' => 'wan2.1-t2v-1.3b',
                'category' => 'video',
                'badge' => 'Video AI • GPU 12GB+ / Colab',
                'desc' => 'Pembuatan Video AI open-source (Text-to-Video) lewat server Python FastAPI Anda sendiri (Colab T4 16GB gratis / RunPod / VPS GPU).',
                'base_cost_per_sec_idr' => 0,
                'max_duration' => 30,
                'supports_audio_sync' => false,
            ],
            [
                'id' => 'amboina-local-ffmpeg',
                'label' => 'Amboina News Slide (FFmpeg + TTS)',
                'brand' => 'Fallback Tanpa GPU',
                'provider' => 'local',
                'remote_model' => 'amboina-local-ffmpeg-tts',
                'category' => 'local',
                'badge' => 'Cepat • Tanpa GPU',
                'desc' => 'Mode cadangan cepat tanpa GPU: foto + narasi TTS + zoom kamera + running text berita TV.',
                'base_cost_per_sec_idr' => 0,
                'max_duration' => 120,
                'supports_audio_sync' => true,
            ],
            [
                'id' => 'kling-avatar-pro',
                'label' => 'Kling AI Avatar v2 Pro',
                'brand' => 'Kling Video',
                'provider' => 'fal',
                'remote_model' => 'fal-ai/kling-video/ai-avatar/v2/pro',
                'category' => 'avatar',
                'badge' => 'Terbaik Presenter',
                'desc' => 'Lip-sync bibir 100% mengikuti audio MP3, wajah super tajam, bisa 30–60 detik utuh.',
                'base_cost_per_sec_idr' => 1900,
                'max_duration' => 60,
                'supports_audio_sync' => true,
            ],
            [
                'id' => 'kling-v26-pro',
                'label' => 'Kling Video v2.6 Pro',
                'brand' => 'Kling Video',
                'provider' => 'fal',
                'remote_model' => 'fal-ai/kling-video/v2.6/pro/image-to-video',
                't2v_model' => 'fal-ai/kling-video/v2.6/pro/text-to-video',
                'category' => 'video',
                'badge' => 'Sinematik HD',
                'desc' => 'Gerakan kamera & fisika paling realistis untuk film, iklan, dan dokumenter.',
                'base_cost_per_sec_idr' => 1650,
                'max_duration' => 10,
                'supports_audio_sync' => false,
            ],
            [
                'id' => 'omnihuman-v15',
                'label' => 'ByteDance OmniHuman',
                'brand' => 'Dreamina / ByteDance',
                'provider' => 'fal',
                'remote_model' => 'fal-ai/bytedance/omnihuman',
                'category' => 'avatar',
                'badge' => 'Ultra Realistis',
                'desc' => 'Presenter virtual dengan gestur tangan, tubuh, dan ekspresi wajah paling hidup.',
                'base_cost_per_sec_idr' => 2400,
                'max_duration' => 30,
                'supports_audio_sync' => true,
            ],
            [
                'id' => 'dreamina-seedance-2',
                'label' => 'Dreamina / Seedance 2.0 Fast',
                'brand' => 'Dreamina',
                'provider' => 'aiport',
                'remote_model' => 'seedance-2.0-fast-img2video',
                't2v_model' => 'seedance-2.0-fast',
                'multimodal_model' => 'seedance-2.0-fast-multimodal',
                'category' => 'video',
                'badge' => 'Real-Person Mode',
                'desc' => 'Model Dreamina ByteDance dengan mode manusia asli tajam, 4–15 detik per klip.',
                'base_cost_per_sec_idr' => 3230,
                'max_duration' => 15,
                'supports_audio_sync' => true,
            ],
            [
                'id' => 'minimax-h3-enhanced',
                'label' => 'Minimax H3 Enhanced',
                'brand' => 'Minimax',
                'provider' => 'aiport',
                'remote_model' => 'minimax-h3-enhanced-img2video',
                't2v_model' => 'minimax-h3-enhanced',
                'multimodal_model' => 'minimax-h3-enhanced-multimodal',
                'category' => 'video',
                'badge' => 'Hemat Rupiah',
                'desc' => 'Cepat, hemat biaya, mendukung 4–15 detik (+ audio bawaan & multimodal).',
                'base_cost_per_sec_idr' => 950,
                'max_duration' => 15,
                'supports_audio_sync' => true,
            ],
            [
                'id' => 'gemini-omni-v2v',
                'label' => 'Gemini Omni 1.2 Flash',
                'brand' => 'Google / AIport',
                'provider' => 'aiport',
                'remote_model' => 'gemini-omni-flash-img2video',
                'multimodal_model' => 'gemini-omni-flash-multimodal',
                'category' => 'edit',
                'badge' => 'Video-to-Video',
                'desc' => 'Unggul untuk Video-to-Video, ubah gaya video, dan Background Replacement.',
                'base_cost_per_sec_idr' => 950,
                'max_duration' => 15,
                'supports_audio_sync' => false,
            ],
        ];
    }

    public static function imageEngines(): array
    {
        return [
            [
                'id' => 'selfhosted-sdxl-flux',
                'label' => 'Self-Hosted SDXL / FLUX (Python FastAPI)',
                'brand' => 'API AI Sendiri (FastAPI)',
                'provider' => 'selfhosted',
                'remote_model' => 'sdxl-turbo',
                'badge' => 'Open-Source • Gratis',
                'desc' => 'Generate gambar AI open-source langsung dari server Python FastAPI (GPU NVIDIA / Google Colab T4 gratis).',
                'base_cost_idr' => 0,
            ],
            [
                'id' => 'amboina-local-poster',
                'label' => 'Amboina Local Poster HD (FFmpeg)',
                'brand' => 'API Lokal Sendiri',
                'provider' => 'local',
                'remote_model' => 'amboina-local-poster',
                'badge' => 'GRATIS • Tanpa GPU',
                'desc' => 'Buat poster & thumbnail berita HD lokal instan tanpa API eksternal (mendukung latar foto & teks judul).',
                'base_cost_idr' => 0,
            ],
            [
                'id' => 'gpt-image-2',
                'label' => 'GPT Image 2 (2K/4K)',
                'brand' => 'OpenAI / AIport',
                'provider' => 'aiport',
                'remote_model' => 'gpt-image-2',
                'badge' => 'Termurah & Tajam',
                'desc' => 'Sangat tajam untuk poster, thumbnail berita, dan foto presenter studio 2K/4K.',
                'base_cost_idr' => 380,
            ],
            [
                'id' => 'gpt-image-2.5-flare',
                'label' => 'GPT Image 2.5 Flare',
                'brand' => 'OpenAI / AIport',
                'provider' => 'aiport',
                'remote_model' => 'gpt-image-2.5-flare',
                'badge' => 'Detail Premium',
                'desc' => 'Pencahayaan sinematik & detail kulit fotorealistik tinggi.',
                'base_cost_idr' => 1140,
            ],
            [
                'id' => 'flux-pro-11',
                'label' => 'FLUX 1.1 Pro (Raphael Engine)',
                'brand' => 'Black Forest Labs / fal.ai',
                'provider' => 'fal',
                'remote_model' => 'fal-ai/flux-pro/v1.1',
                'badge' => 'Standar Raphael',
                'desc' => 'Kualitas fotorealistik setara Raphael AI & Midjourney dengan kontrol prompt presisi.',
                'base_cost_idr' => 700,
            ],
            [
                'id' => 'flux-dev',
                'label' => 'FLUX.1 Dev Fast',
                'brand' => 'Black Forest Labs / fal.ai',
                'provider' => 'fal',
                'remote_model' => 'fal-ai/flux/dev',
                'badge' => 'Cepat & Fleksibel',
                'desc' => 'Ideal untuk eksplorasi cepat gaya ilustrasi, anime, dan konsep studio.',
                'base_cost_idr' => 450,
            ],
            [
                'id' => 'muse-image',
                'label' => 'Muse Image (Meta)',
                'brand' => 'Meta / AIport',
                'provider' => 'aiport',
                'remote_model' => 'muse-image',
                'badge' => 'Super Hemat',
                'desc' => 'Pembuatan gambar super cepat dan sangat hemat kredit.',
                'base_cost_idr' => 190,
            ],
        ];
    }

    public static function tenTools(): array
    {
        return [
            ['id' => 'text_to_video', 'icon' => '📝', 'label' => 'Text-to-Video', 'desc' => 'Teks menjadi video'],
            ['id' => 'image_to_video', 'icon' => '🖼️', 'label' => 'Image-to-Video', 'desc' => 'Foto menjadi video'],
            ['id' => 'video_to_video', 'icon' => '🎬', 'label' => 'Video-to-Video', 'desc' => 'Mengubah gaya video yang sudah ada'],
            ['id' => 'video_extension', 'icon' => '⏩', 'label' => 'Video Extension', 'desc' => 'Memperpanjang durasi video'],
            ['id' => 'ai_lip_sync', 'icon' => '👄', 'label' => 'AI Lip Sync', 'desc' => 'Menyesuaikan gerakan bibir dengan suara'],
            ['id' => 'ai_avatar', 'icon' => '🧑‍💼', 'label' => 'AI Avatar', 'desc' => 'Membuat presenter virtual'],
            ['id' => 'ai_voice', 'icon' => '🎙️', 'label' => 'AI Voice', 'desc' => 'Membuat narasi suara'],
            ['id' => 'motion_control', 'icon' => '🕺', 'label' => 'Motion Control', 'desc' => 'Mengendalikan gerakan karakter'],
            ['id' => 'camera_movement', 'icon' => '🎥', 'label' => 'Camera Movement', 'desc' => 'Simulasi zoom, pan, tilt, drone'],
            ['id' => 'background_replacement', 'icon' => '🌄', 'label' => 'Background Replacement', 'desc' => 'Mengganti latar belakang'],
        ];
    }

    public static function findVideoEngine(string $id): ?array
    {
        foreach (self::videoEngines() as $e) {
            if ($e['id'] === $id) {
                return $e;
            }
        }

        return null;
    }

    public static function findImageEngine(string $id): ?array
    {
        foreach (self::imageEngines() as $e) {
            if ($e['id'] === $id) {
                return $e;
            }
        }

        return null;
    }

    public static function sellPriceWithMargin(int $baseCostIdr): int
    {
        $marginPct = max(0, min(300, (int) Helpers::setting('profit_margin_pct', '35')));
        $raw = (int) ceil($baseCostIdr * (1 + ($marginPct / 100)));

        // Round up to nearest Rp 50 for clean IDR pricing
        return (int) (ceil($raw / 50) * 50);
    }

    public static function estimateVideoCost(array $engine, int $durationSec): int
    {
        if (($engine['provider'] ?? '') === 'selfhosted') {
            return max(0, (int) Helpers::setting('self_hosted_cost_idr', '0'));
        }
        if (($engine['provider'] ?? '') === 'local') {
            return max(0, (int) Helpers::setting('local_render_cost_idr', '0'));
        }

        $base = (int) ($engine['base_cost_per_sec_idr'] ?? 1000) * max(4, $durationSec);

        return self::sellPriceWithMargin($base);
    }

    public static function estimateImageCost(array $engine): int
    {
        if (in_array($engine['provider'] ?? '', ['local', 'selfhosted'], true)) {
            return 0;
        }

        return self::sellPriceWithMargin((int) ($engine['base_cost_idr'] ?? 400));
    }
}
