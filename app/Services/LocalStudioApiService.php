<?php

declare(strict_types=1);

namespace AmbonAI\Services;

use AmbonAI\Helpers;

class LocalStudioApiService
{
    public static function apiKey(): string
    {
        $key = trim(Helpers::setting('local_api_key', ''));
        if ($key === '') {
            $key = 'amb_live_' . Helpers::randomHex(16);
            Helpers::setSetting('local_api_key', $key);
        }

        return $key;
    }

    public static function regenerateApiKey(): string
    {
        $key = 'amb_live_' . Helpers::randomHex(16);
        Helpers::setSetting('local_api_key', $key);

        return $key;
    }

    public static function verifyRequestApiKey(): bool
    {
        $expected = self::apiKey();
        $authHeader = trim((string) ($_SERVER['HTTP_AUTHORIZATION'] ?? ''));
        $sent = '';

        if (stripos($authHeader, 'Bearer ') === 0) {
            $sent = trim(substr($authHeader, 7));
        } elseif (! empty($_SERVER['HTTP_X_API_KEY'])) {
            $sent = trim((string) $_SERVER['HTTP_X_API_KEY']);
        }

        return $sent !== '' && hash_equals($expected, $sent);
    }

    /**
     * Render a broadcast-ready MP4 video locally using FFmpeg + TTS (no GPU, no external paid API).
     */
    public static function renderVideo(array $input): array
    {
        if (! FfmpegService::isAvailable()) {
            return [
                'ok' => false,
                'message' => 'FFmpeg belum ditemukan di server. Pastikan FFmpeg terpasang atau isi Path FFmpeg di Panel Admin.',
            ];
        }

        $prompt = trim((string) ($input['prompt'] ?? ''));
        if ($prompt === '') {
            return ['ok' => false, 'message' => 'Naskah atau prompt wajib diisi.'];
        }

        $aspectRatio = (string) ($input['aspect_ratio'] ?? '16:9');
        $resolution = (string) ($input['resolution'] ?? '720p');
        $requestedDur = max(4, min(120, (int) ($input['duration'] ?? 10)));
        $camera = trim((string) ($input['camera_movement'] ?? 'Statis Tripod Studio'));
        $videoStyle = trim((string) ($input['video_style'] ?? 'Siaran Berita TV HD'));
        $voiceId = trim((string) ($input['voice_id'] ?? 'nadya_news'));
        $showOverlay = ($input['show_overlay'] ?? true) !== false;
        $headline = trim((string) ($input['headline'] ?? ''));
        $brandName = trim(Helpers::setting('brand_name', 'AMBOINA CREATIVE'));

        [$width, $height] = self::resolveDimensions($aspectRatio, $resolution);
        $fps = 25;

        // 1. Prepare Audio (Custom upload or local TTS synthesis)
        $audioRel = null;
        $audioAbs = null;
        $customAudio = trim((string) ($input['audio_source_url'] ?? ''));
        if ($customAudio !== '' && str_starts_with($customAudio, '/uploads/')) {
            $candidate = public_path(ltrim($customAudio, '/'));
            if (is_file($candidate)) {
                $audioRel = $customAudio;
                $audioAbs = $candidate;
            }
        }

        if ($audioAbs === null) {
            $ttsRel = VoiceTtsService::synthesizeToFile($prompt, $voiceId);
            if ($ttsRel !== null) {
                $candidate = public_path(ltrim($ttsRel, '/'));
                if (is_file($candidate)) {
                    $audioRel = $ttsRel;
                    $audioAbs = $candidate;
                }
            }
        }

        $audioDur = $audioAbs ? FfmpegService::probeDuration($audioAbs) : 0.0;
        $finalDur = $audioDur > 0.5
            ? min(120.0, max((float) $requestedDur, ceil($audioDur + 0.8)))
            : (float) $requestedDur;
        $totalFrames = max(50, (int) ceil($finalDur * $fps));

        // 2. Prepare Visual Source (uploaded presenter/scene image OR studio backdrop)
        $tmpFiles = [];
        $imageAbs = self::materializeImageSource(
            (string) ($input['image_source'] ?? $input['image_url'] ?? $input['image_base64'] ?? ''),
            $tmpFiles
        );

        // 3. Prepare UTF-8 caption text files for safe FFmpeg drawtext (zero escaping failures)
        $fontPath = FfmpegService::findFontPath();
        $badgeFile = null;
        $captionFile = null;
        $tickerFile = null;

        if ($fontPath !== null && $showOverlay) {
            $storageDir = base_path('storage');
            if (! is_dir($storageDir)) {
                @mkdir($storageDir, 0755, true);
            }

            $badgeText = strtoupper($brandName) . '  •  LIVE STUDIO';
            $badgeFile = $storageDir . DIRECTORY_SEPARATOR . 'txt-badge-' . Helpers::randomHex(5) . '.txt';
            file_put_contents($badgeFile, $badgeText);
            $tmpFiles[] = $badgeFile;

            $cleanHeadline = $headline !== '' ? $headline : self::buildSummaryHeadline($prompt, $width >= $height ? 68 : 36);
            $wrappedCaption = self::wrapText($cleanHeadline, $width >= $height ? 58 : 30, 2);
            $captionFile = $storageDir . DIRECTORY_SEPARATOR . 'txt-cap-' . Helpers::randomHex(5) . '.txt';
            file_put_contents($captionFile, $wrappedCaption);
            $tmpFiles[] = $captionFile;

            $tickerText = preg_replace('/\s+/', ' ', $prompt) ?? $prompt;
            $tickerFile = $storageDir . DIRECTORY_SEPARATOR . 'txt-tick-' . Helpers::randomHex(5) . '.txt';
            file_put_contents($tickerFile, '   ' . $tickerText . '   •   ' . strtoupper($brandName) . '   ');
            $tmpFiles[] = $tickerFile;
        }

        // 4. Build Output Path
        $outDir = public_path('uploads/results');
        if (! is_dir($outDir)) {
            @mkdir($outDir, 0755, true);
        }
        $outName = 'local-' . date('Ymd-His') . '-' . Helpers::randomHex(4) . '.mp4';
        $outAbs = $outDir . DIRECTORY_SEPARATOR . $outName;

        // 5. Build FFmpeg Command & Filter Graph
        $bin = escapeshellarg(FfmpegService::binary());
        $inputs = [];

        if ($imageAbs !== null) {
            $inputs[] = '-loop 1 -i ' . escapeshellarg($imageAbs);
        } else {
            // Pure Text-to-Video: sleek Banda Teal broadcast studio gradient canvas
            $inputs[] = '-f lavfi -i ' . escapeshellarg("color=c=0x0b2530:s={$width}x{$height}:r={$fps}:d=" . sprintf('%.2f', $finalDur));
        }

        if ($audioAbs !== null) {
            $inputs[] = '-i ' . escapeshellarg($audioAbs);
            $hasRealAudio = true;
        } else {
            $inputs[] = '-f lavfi -i ' . escapeshellarg('anullsrc=r=44100:cl=stereo');
            $hasRealAudio = false;
        }

        $filterParts = [];
        $grade = self::styleColorFilter($videoStyle);

        if ($imageAbs !== null) {
            // Cover-fit image cleanly to exact output ratio (1.5x buffer) then apply smooth zoompan camera motion
            $bufW = (int) (ceil(($width * 1.4) / 2) * 2);
            $bufH = (int) (ceil(($height * 1.4) / 2) * 2);
            $zoomPan = self::cameraZoomPanFilter($camera, $totalFrames, $width, $height, $fps);
            $filterParts[] = "[0:v]scale={$bufW}:{$bufH}:force_original_aspect_ratio=increase,crop={$bufW}:{$bufH},setsar=1,{$zoomPan},{$grade}[vbase]";
        } else {
            // Animated subtle studio glow on text-to-video backdrop
            $filterParts[] = "[0:v]format=yuv420p,{$grade},drawbox=x=0:y=0:w=iw:h=10:color=0x0d9488@0.95:t=fill[vbase]";
        }

        $vLabel = 'vbase';

        // Add Broadcast Lower-Third + Animated Audio Waveform + Text Overlay
        if ($showOverlay) {
            $barH = (int) round($height * 0.21);
            $barY = $height - $barH;
            $accentH = max(4, (int) round($height * 0.007));
            $tickerH = max(28, (int) round($height * 0.055));
            $tickerY = $height - $tickerH;

            // Translucent broadcast lower-third panel & accent bar
            $overlayChain = "[{$vLabel}]"
                . "drawbox=x=0:y={$barY}:w=iw:h={$barH}:color=0x071a24@0.82:t=fill,"
                . "drawbox=x=0:y={$barY}:w=iw:h={$accentH}:color=0x0d9488@0.98:t=fill,"
                . "drawbox=x=0:y={$tickerY}:w=iw:h={$tickerH}:color=0x0a7380@0.95:t=fill";

            if ($fontPath !== null && $badgeFile !== null && $captionFile !== null && $tickerFile !== null) {
                $fontEsc = FfmpegService::escapeFilterPath($fontPath);
                $badgeEsc = FfmpegService::escapeFilterPath($badgeFile);
                $capEsc = FfmpegService::escapeFilterPath($captionFile);
                $tickEsc = FfmpegService::escapeFilterPath($tickerFile);

                $padX = max(20, (int) round($width * 0.03));
                $badgeSize = max(13, (int) round($height * 0.022));
                $capSize = max(18, (int) round($height * 0.034));
                $tickSize = max(14, (int) round($height * 0.024));

                $badgeY = $barY + $accentH + max(8, (int) round($height * 0.014));
                $capY = $badgeY + $badgeSize + max(8, (int) round($height * 0.012));
                $tickTextY = $tickerY + (int) round(($tickerH - $tickSize) / 2);

                // Top-left subtle broadcast pill
                $topPillW = min((int) round($width * 0.42), 340);
                $topPillH = max(28, (int) round($height * 0.048));
                $overlayChain .= ",drawbox=x={$padX}:y={$padX}:w={$topPillW}:h={$topPillH}:color=0x071a24@0.72:t=fill"
                    . ",drawbox=x={$padX}:y={$padX}:w=6:h={$topPillH}:color=0xd98218@1.0:t=fill"
                    . ",drawtext=fontfile='{$fontEsc}':textfile='{$badgeEsc}':fontcolor=white:fontsize={$badgeSize}:x=" . ($padX + 16) . ':y=' . ($padX + (int) round(($topPillH - $badgeSize) / 2));

                // Main lower-third headline caption
                $overlayChain .= ",drawtext=fontfile='{$fontEsc}':textfile='{$capEsc}':fontcolor=white:fontsize={$capSize}:line_spacing=6:x={$padX}:y={$capY}";

                // Smooth scrolling news ticker along bottom bar
                $scrollSpeed = max(65, (int) round($width * 0.085));
                $overlayChain .= ",drawtext=fontfile='{$fontEsc}':textfile='{$tickEsc}':fontcolor=white:fontsize={$tickSize}:x=w-mod(t*{$scrollSpeed}\\,w+tw):y={$tickTextY}";

                // If pure Text-to-Video (no photo), show large centered prompt card in middle of frame
                if ($imageAbs === null) {
                    $centerText = self::wrapText($prompt, $width >= $height ? 44 : 24, 5);
                    $centerFile = base_path('storage/txt-center-' . Helpers::randomHex(5) . '.txt');
                    file_put_contents($centerFile, $centerText);
                    $tmpFiles[] = $centerFile;
                    $centerEsc = FfmpegService::escapeFilterPath($centerFile);
                    $centerSize = max(22, (int) round($height * 0.044));
                    $overlayChain .= ",drawtext=fontfile='{$fontEsc}':textfile='{$centerEsc}':fontcolor=0xf3f8fa:fontsize={$centerSize}:line_spacing=10:x=(w-text_w)/2:y=(h-{$barH}-text_h)/2";
                }
            }

            $overlayChain .= '[vovl]';
            $filterParts[] = $overlayChain;
            $vLabel = 'vovl';

            // Add live synced audio waveform bar on the right side of the lower-third!
            if ($hasRealAudio) {
                $waveW = max(140, (int) round($width * 0.22));
                $waveH = max(36, (int) round(($barH - $tickerH - $accentH) * 0.65));
                $waveX = $width - $waveW - max(20, (int) round($width * 0.03));
                $waveY = $barY + $accentH + (int) round((($barH - $tickerH - $accentH) - $waveH) / 2);

                $filterParts[] = "[1:a]aformat=channel_layouts=mono,showwaves=s={$waveW}x{$waveH}:mode=cline:rate={$fps}:colors=0x38bdf8|0xf59e0b,format=rgba[vwave]";
                $filterParts[] = "[{$vLabel}][vwave]overlay=x={$waveX}:y={$waveY}:shortest=0[vout]";
                $vLabel = 'vout';
            }
        }

        // Pad audio with slight tail silence so video never cuts abruptly if requested duration > audio duration
        $filterParts[] = '[1:a]apad[aout]';
        $filterComplex = implode(';', $filterParts);

        $cmd = $bin . ' -y '
            . implode(' ', $inputs)
            . ' -filter_complex ' . escapeshellarg($filterComplex)
            . ' -map ' . escapeshellarg("[{$vLabel}]")
            . ' -map ' . escapeshellarg('[aout]')
            . ' -t ' . sprintf('%.2f', $finalDur)
            . ' -r ' . $fps
            . ' -c:v libx264 -preset veryfast -crf 23 -pix_fmt yuv420p'
            . ' -c:a aac -b:a 128k -ar 44100'
            . ' -movflags +faststart '
            . escapeshellarg($outAbs) . ' 2>&1';

        FfmpegService::safeExec($cmd, $ffmpegOut, $exitCode);

        // Clean up temporary files
        foreach ($tmpFiles as $tf) {
            if (is_file($tf)) {
                @unlink($tf);
            }
        }

        if ($exitCode !== 0 || ! is_file($outAbs) || filesize($outAbs) < 4096) {
            $tail = implode(' | ', array_slice($ffmpegOut, -5));

            return [
                'ok' => false,
                'message' => 'Gagal merender video lokal FFmpeg: ' . ($tail !== '' ? $tail : 'exit code ' . $exitCode),
            ];
        }

        return [
            'ok' => true,
            'status' => 'completed',
            'model' => 'amboina-local-ffmpeg-tts',
            'local_file_url' => '/uploads/results/' . $outName,
            'result_url' => '/uploads/results/' . $outName,
            'tts_audio_url' => $audioRel,
            'duration_sec' => round($finalDur, 1),
            'width' => $width,
            'height' => $height,
        ];
    }

    /**
     * Render a broadcast-ready PNG poster / thumbnail locally using FFmpeg (no GPU, no external API).
     */
    public static function renderImage(array $input): array
    {
        if (! FfmpegService::isAvailable()) {
            return [
                'ok' => false,
                'message' => 'FFmpeg belum ditemukan di server untuk Studio Gambar Lokal.',
            ];
        }

        $prompt = trim((string) ($input['prompt'] ?? ''));
        if ($prompt === '') {
            return ['ok' => false, 'message' => 'Deskripsi gambar wajib diisi.'];
        }

        $aspectRatio = (string) ($input['aspect_ratio'] ?? '16:9');
        $resolution = strtolower((string) ($input['resolution'] ?? '2k'));
        $resKey = $resolution === '4k' ? '1080p' : ($resolution === '1k' ? '480p' : '720p');
        [$width, $height] = self::resolveDimensions($aspectRatio, $resKey);

        $tmpFiles = [];
        $refs = is_array($input['reference_images'] ?? null) ? $input['reference_images'] : [];
        $refSrc = (string) ($refs[0] ?? $input['image_source'] ?? '');
        $imageAbs = self::materializeImageSource($refSrc, $tmpFiles);

        $brandName = strtoupper(trim(Helpers::setting('brand_name', 'AMBOINA CREATIVE')));
        $style = (string) ($input['style'] ?? 'Studio Berita TV Nasional HD');
        $grade = self::styleColorFilter($style);

        $outDir = public_path('uploads/results');
        if (! is_dir($outDir)) {
            @mkdir($outDir, 0755, true);
        }
        $outName = 'local-img-' . date('Ymd-His') . '-' . Helpers::randomHex(4) . '.png';
        $outAbs = $outDir . DIRECTORY_SEPARATOR . $outName;

        $fontPath = FfmpegService::findFontPath();
        $filter = $imageAbs !== null
            ? "scale={$width}:{$height}:force_original_aspect_ratio=increase,crop={$width}:{$height},setsar=1,{$grade}"
            : "{$grade},drawbox=x=0:y=0:w=iw:h=12:color=0xd98218@0.95:t=fill,drawbox=x=0:y=ih-12:w=iw:h=12:color=0x0d9488@0.95:t=fill";

        if ($fontPath !== null) {
            $storageDir = base_path('storage');
            if (! is_dir($storageDir)) {
                @mkdir($storageDir, 0755, true);
            }

            $badgeFile = $storageDir . DIRECTORY_SEPARATOR . 'img-badge-' . Helpers::randomHex(5) . '.txt';
            file_put_contents($badgeFile, $brandName . '  •  STUDIO VISUAL');
            $tmpFiles[] = $badgeFile;

            $titleFile = $storageDir . DIRECTORY_SEPARATOR . 'img-title-' . Helpers::randomHex(5) . '.txt';
            file_put_contents($titleFile, self::wrapText($prompt, $width >= $height ? 38 : 22, 4));
            $tmpFiles[] = $titleFile;

            $fontEsc = FfmpegService::escapeFilterPath($fontPath);
            $badgeEsc = FfmpegService::escapeFilterPath($badgeFile);
            $titleEsc = FfmpegService::escapeFilterPath($titleFile);

            $padX = max(28, (int) round($width * 0.045));
            $barH = (int) round($height * ($imageAbs !== null ? 0.28 : 0.62));
            $barY = $imageAbs !== null ? ($height - $barH) : (int) round(($height - $barH) / 2);
            $titleSize = max(24, (int) round($height * 0.048));
            $badgeSize = max(14, (int) round($height * 0.024));

            $filter .= ",drawbox=x=0:y={$barY}:w=iw:h={$barH}:color=0x071a24@0.78:t=fill"
                . ",drawbox=x={$padX}:y=" . ($barY + 22) . ":w=6:h=" . ($barH - 44) . ':color=0xd98218@1.0:t=fill'
                . ",drawtext=fontfile='{$fontEsc}':textfile='{$badgeEsc}':fontcolor=0x38bdf8:fontsize={$badgeSize}:x=" . ($padX + 20) . ':y=' . ($barY + 24)
                . ",drawtext=fontfile='{$fontEsc}':textfile='{$titleEsc}':fontcolor=white:fontsize={$titleSize}:line_spacing=10:x=" . ($padX + 20) . ':y=' . ($barY + 24 + $badgeSize + 14);
        }

        $bin = escapeshellarg(FfmpegService::binary());
        $inArg = $imageAbs !== null
            ? '-i ' . escapeshellarg($imageAbs)
            : '-f lavfi -i ' . escapeshellarg("color=c=0x0b2530:s={$width}x{$height}:d=1");

        $cmd = "{$bin} -y {$inArg} -vf " . escapeshellarg($filter) . ' -frames:v 1 ' . escapeshellarg($outAbs) . ' 2>&1';
        FfmpegService::safeExec($cmd, $out, $code);

        foreach ($tmpFiles as $tf) {
            if (is_file($tf)) {
                @unlink($tf);
            }
        }

        if ($code !== 0 || ! is_file($outAbs) || filesize($outAbs) < 1024) {
            return [
                'ok' => false,
                'message' => 'Gagal membuat gambar lokal FFmpeg: ' . implode(' | ', array_slice($out, -4)),
            ];
        }

        return [
            'ok' => true,
            'status' => 'completed',
            'model' => 'amboina-local-poster',
            'local_file_url' => '/uploads/results/' . $outName,
            'result_url' => '/uploads/results/' . $outName,
        ];
    }

    /**
     * @return array{0: int, 1: int}
     */
    private static function resolveDimensions(string $aspectRatio, string $resolution): array
    {
        $baseH = match ($resolution) {
            '1080p' => 1080,
            '480p' => 480,
            default => 720,
        };

        [$w, $h] = match ($aspectRatio) {
            '9:16' => [(int) round($baseH * 9 / 16), $baseH],
            '1:1' => [$baseH, $baseH],
            '4:3' => [(int) round($baseH * 4 / 3), $baseH],
            default => [(int) round($baseH * 16 / 9), $baseH],
        };

        // Ensure even dimensions for H.264 yuv420p
        return [(int) (ceil($w / 2) * 2), (int) (ceil($h / 2) * 2)];
    }

    private static function cameraZoomPanFilter(string $camera, int $frames, int $w, int $h, int $fps): string
    {
        $c = strtolower($camera);
        $f = max(25, $frames);

        if (str_contains($c, 'zoom in')) {
            $z = "min(1.18,1+0.18*on/{$f})";
            $x = 'iw/2-(iw/zoom/2)';
            $y = 'ih/2-(ih/zoom/2)';
        } elseif (str_contains($c, 'zoom out')) {
            $z = "max(1.0,1.18-0.18*on/{$f})";
            $x = 'iw/2-(iw/zoom/2)';
            $y = 'ih/2-(ih/zoom/2)';
        } elseif (str_contains($c, 'pan')) {
            $z = '1.14';
            $x = "(iw-iw/zoom)*on/{$f}";
            $y = 'ih/2-(ih/zoom/2)';
        } elseif (str_contains($c, 'tilt')) {
            $z = '1.14';
            $x = 'iw/2-(iw/zoom/2)';
            $y = "(ih-ih/zoom)*(1-on/{$f})";
        } elseif (str_contains($c, 'drone') || str_contains($c, 'orbit')) {
            $z = "min(1.20,1.04+0.16*on/{$f})";
            $x = "(iw-iw/zoom)*(0.2+0.6*on/{$f})";
            $y = "(ih-ih/zoom)*(0.5-0.25*on/{$f})";
        } elseif (str_contains($c, 'handheld')) {
            $z = '1.08';
            $x = 'iw/2-(iw/zoom/2)+10*sin(on/18)';
            $y = 'ih/2-(ih/zoom/2)+6*cos(on/23)';
        } else {
            // Statis Tripod Studio: subtle studio breathing motion
            $z = "min(1.04,1+0.04*on/{$f})";
            $x = 'iw/2-(iw/zoom/2)';
            $y = 'ih/2-(ih/zoom/2)';
        }

        return "zoompan=z='{$z}':x='{$x}':y='{$y}':d={$f}:s={$w}x{$h}:fps={$fps}";
    }

    private static function styleColorFilter(string $style): string
    {
        $s = strtolower($style);
        if (str_contains($s, 'sinematik') || str_contains($s, 'film')) {
            return 'eq=contrast=1.08:saturation=1.12:brightness=-0.02';
        }
        if (str_contains($s, 'dokumenter') || str_contains($s, 'alam')) {
            return 'eq=contrast=1.05:saturation=1.18:brightness=0.01';
        }
        if (str_contains($s, 'neon')) {
            return 'eq=contrast=1.12:saturation=1.28:brightness=0.0';
        }
        if (str_contains($s, 'animasi') || str_contains($s, '3d')) {
            return 'eq=contrast=1.06:saturation=1.22:brightness=0.02';
        }

        // Default: crisp TV HD broadcast look
        return 'eq=contrast=1.04:saturation=1.08:brightness=0.01';
    }

    private static function materializeImageSource(string $source, array &$tmpFiles): ?string
    {
        $src = trim($source);
        if ($src === '') {
            return null;
        }

        $storageDir = base_path('storage');
        if (! is_dir($storageDir)) {
            @mkdir($storageDir, 0755, true);
        }

        // Data URI (base64 image from Studio file upload)
        if (preg_match('#^data:image/([a-zA-Z0-9+.\-]+);base64,(.+)$#s', $src, $m)) {
            $ext = strtolower($m[1]);
            if ($ext === 'jpeg') {
                $ext = 'jpg';
            }
            if (! in_array($ext, ['jpg', 'png', 'webp', 'bmp'], true)) {
                $ext = 'png';
            }
            $bytes = base64_decode($m[2], true);
            if ($bytes === false || strlen($bytes) < 64) {
                return null;
            }
            $tmp = $storageDir . DIRECTORY_SEPARATOR . 'src-img-' . Helpers::randomHex(5) . '.' . $ext;
            file_put_contents($tmp, $bytes);
            $tmpFiles[] = $tmp;

            return $tmp;
        }

        // Local relative upload path
        if (str_starts_with($src, '/uploads/')) {
            $abs = public_path(ltrim($src, '/'));

            return is_file($abs) ? $abs : null;
        }

        // Remote HTTP/HTTPS image URL
        if (preg_match('#^https?://#i', $src)) {
            $res = Helpers::httpRequest('GET', $src, [], null, 20);
            if ($res['ok'] && strlen($res['body']) > 128) {
                $ext = str_contains(strtolower($res['content_type']), 'png') ? 'png' : 'jpg';
                $tmp = $storageDir . DIRECTORY_SEPARATOR . 'src-url-' . Helpers::randomHex(5) . '.' . $ext;
                file_put_contents($tmp, $res['body']);
                $tmpFiles[] = $tmp;

                return $tmp;
            }
        }

        return null;
    }

    private static function buildSummaryHeadline(string $prompt, int $maxChars): string
    {
        $clean = trim(preg_replace('/\s+/', ' ', $prompt) ?? $prompt);
        $firstSentence = preg_split('/(?<=[.!?])\s+/', $clean)[0] ?? $clean;
        if (mb_strlen($firstSentence) <= $maxChars) {
            return $firstSentence;
        }

        return rtrim(mb_substr($clean, 0, $maxChars - 1)) . '…';
    }

    private static function wrapText(string $text, int $lineLen, int $maxLines): string
    {
        $clean = trim(preg_replace('/\s+/', ' ', $text) ?? $text);
        $words = preg_split('/\s+/', $clean) ?: [$clean];
        $lines = [];
        $current = '';

        foreach ($words as $w) {
            $cand = $current === '' ? $w : ($current . ' ' . $w);
            if (mb_strlen($cand) > $lineLen && $current !== '') {
                $lines[] = $current;
                $current = $w;
                if (count($lines) >= $maxLines - 1) {
                    break;
                }
            } else {
                $current = $cand;
            }
        }

        if ($current !== '' && count($lines) < $maxLines) {
            if (mb_strlen($current) > $lineLen) {
                $current = rtrim(mb_substr($current, 0, $lineLen - 1)) . '…';
            }
            $lines[] = $current;
        }

        return implode("\n", $lines);
    }
}
