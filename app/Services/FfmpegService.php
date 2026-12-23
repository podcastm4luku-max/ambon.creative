<?php

declare(strict_types=1);

namespace AmbonAI\Services;

use AmbonAI\Helpers;

class FfmpegService
{
    private static ?string $resolvedBinary = null;

    public static function binary(): string
    {
        if (self::$resolvedBinary !== null) {
            return self::$resolvedBinary;
        }

        $configured = trim(Helpers::setting('ffmpeg_path', ''));
        $candidates = [];

        if ($configured !== '' && strtolower($configured) !== 'ffmpeg') {
            $candidates[] = $configured;
        }

        if (PHP_OS_FAMILY === 'Windows') {
            $parentDir = dirname(base_path());
            $candidates = array_merge($candidates, [
                base_path('bin/ffmpeg.exe'),
                $parentDir . DIRECTORY_SEPARATOR . 'playout-desktop' . DIRECTORY_SEPARATOR . 'node_modules' . DIRECTORY_SEPARATOR . 'ffmpeg-static' . DIRECTORY_SEPARATOR . 'ffmpeg.exe',
                $parentDir . DIRECTORY_SEPARATOR . 'playout-desktop' . DIRECTORY_SEPARATOR . 'dist' . DIRECTORY_SEPARATOR . 'NUSA-TV-Playout-Client-Windows11' . DIRECTORY_SEPARATOR . 'bin' . DIRECTORY_SEPARATOR . 'ffmpeg.exe',
                'C:\\ffmpeg\\bin\\ffmpeg.exe',
                'C:\\Program Files\\ffmpeg\\bin\\ffmpeg.exe',
                'C:\\ProgramData\\chocolatey\\bin\\ffmpeg.exe',
            ]);
        } else {
            $candidates = array_merge($candidates, [
                base_path('bin/ffmpeg'),
                '/usr/bin/ffmpeg',
                '/usr/local/bin/ffmpeg',
                '/opt/homebrew/bin/ffmpeg',
            ]);
        }

        foreach ($candidates as $path) {
            if ($path !== '' && is_file($path)) {
                self::$resolvedBinary = $path;

                return $path;
            }
        }

        $fallback = $configured !== '' ? $configured : 'ffmpeg';
        self::$resolvedBinary = $fallback;

        return $fallback;
    }

    public static function canExec(): bool
    {
        if (! function_exists('exec')) {
            return false;
        }
        $disabled = array_map('trim', explode(',', strtolower((string) ini_get('disable_functions'))));

        return ! in_array('exec', $disabled, true);
    }

    public static function safeExec(string $cmd, ?array &$output = null, ?int &$code = null): bool
    {
        $output = [];
        $code = 127;
        if (! self::canExec()) {
            return false;
        }
        @exec($cmd, $output, $code);

        return $code === 0;
    }

    public static function isAvailable(): bool
    {
        if (! self::canExec()) {
            return false;
        }

        $bin = self::binary();
        if (is_file($bin)) {
            return true;
        }

        $cmd = (PHP_OS_FAMILY === 'Windows' ? 'where ' : 'which ') . escapeshellarg($bin) . ' 2>&1';
        self::safeExec($cmd, $out, $code);

        return $code === 0 && ! empty($out);
    }

    /**
     * Probe media duration (in seconds) using ffmpeg stderr output (no ffprobe required).
     */
    public static function probeDuration(string $absPath): float
    {
        if (! is_file($absPath) || ! self::isAvailable()) {
            return 0.0;
        }

        $cmd = escapeshellarg(self::binary()) . ' -i ' . escapeshellarg($absPath) . ' 2>&1';
        self::safeExec($cmd, $lines, $rc);
        $joined = implode("\n", $lines);

        if (preg_match('/Duration:\s*(\d{2}):(\d{2}):(\d{2}(?:\.\d+)?)/', $joined, $m)) {
            return ((int) $m[1] * 3600) + ((int) $m[2] * 60) + (float) $m[3];
        }

        return 0.0;
    }

    /**
     * Find a usable system TrueType font for FFmpeg drawtext on Windows or Linux.
     */
    public static function findFontPath(): ?string
    {
        $candidates = PHP_OS_FAMILY === 'Windows'
            ? [
                'C:\\Windows\\Fonts\\segoeuib.ttf',
                'C:\\Windows\\Fonts\\segoeui.ttf',
                'C:\\Windows\\Fonts\\arialbd.ttf',
                'C:\\Windows\\Fonts\\arial.ttf',
                'C:\\Windows\\Fonts\\calibrib.ttf',
            ]
            : [
                '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',
                '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf',
                '/usr/share/fonts/truetype/liberation/LiberationSans-Bold.ttf',
                '/usr/share/fonts/truetype/freefont/FreeSansBold.ttf',
            ];

        foreach ($candidates as $font) {
            if (is_file($font)) {
                return $font;
            }
        }

        return null;
    }

    /**
     * Escape a file path for FFmpeg filter option values (fontfile=... / textfile=...).
     */
    public static function escapeFilterPath(string $path): string
    {
        $p = str_replace('\\', '/', $path);
        $p = str_replace(':', '\\:', $p);
        $p = str_replace("'", "\\'", $p);

        return $p;
    }

    /**
     * Concatenate multiple local MP4 segments into a single seamless MP4 (for 30s / 60s broadcast videos).
     */
    public static function concatVideos(array $localRelativePaths, ?string $replaceAudioRelativePath = null): ?string
    {
        if (! self::isAvailable() || count($localRelativePaths) === 0) {
            return null;
        }

        $absList = [];
        foreach ($localRelativePaths as $rel) {
            $abs = public_path(ltrim($rel, '/'));
            if (is_file($abs)) {
                $absList[] = $abs;
            }
        }
        if (empty($absList)) {
            return null;
        }

        $dir = public_path('uploads/results');
        if (! is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }

        $listFile = base_path('storage/concat-' . Helpers::randomHex(6) . '.txt');
        $lines = array_map(static fn (string $p): string => "file '" . str_replace("'", "'\\''", $p) . "'", $absList);
        file_put_contents($listFile, implode("\n", $lines));

        $outName = 'merged-' . date('Ymd-His') . '-' . Helpers::randomHex(4) . '.mp4';
        $outAbs = $dir . DIRECTORY_SEPARATOR . $outName;
        $bin = escapeshellarg(self::binary());

        $audioAbs = $replaceAudioRelativePath ? public_path(ltrim($replaceAudioRelativePath, '/')) : null;
        if ($audioAbs && is_file($audioAbs)) {
            $cmd = "{$bin} -y -f concat -safe 0 -i " . escapeshellarg($listFile)
                . ' -i ' . escapeshellarg($audioAbs)
                . ' -map 0:v:0 -map 1:a:0 -c:v libx264 -preset fast -crf 22 -c:a aac -b:a 128k -shortest -movflags +faststart '
                . escapeshellarg($outAbs) . ' 2>&1';
        } else {
            $cmd = "{$bin} -y -f concat -safe 0 -i " . escapeshellarg($listFile)
                . ' -c:v libx264 -preset fast -crf 22 -c:a aac -b:a 128k -movflags +faststart '
                . escapeshellarg($outAbs) . ' 2>&1';
        }

        self::safeExec($cmd, $output, $code);
        @unlink($listFile);

        if ($code === 0 && is_file($outAbs) && filesize($outAbs) > 2048) {
            return '/uploads/results/' . $outName;
        }

        return null;
    }

    /**
     * Extract last frame from a local MP4 for seamless Video Extension.
     */
    public static function extractLastFrame(string $localRelativeVideo): ?string
    {
        if (! self::isAvailable()) {
            return null;
        }
        $abs = public_path(ltrim($localRelativeVideo, '/'));
        if (! is_file($abs)) {
            return null;
        }

        $dir = public_path('uploads/media');
        if (! is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }

        $outName = 'lastframe-' . Helpers::randomHex(6) . '.jpg';
        $outAbs = $dir . DIRECTORY_SEPARATOR . $outName;
        $bin = escapeshellarg(self::binary());

        $cmd = "{$bin} -y -sseof -0.15 -i " . escapeshellarg($abs) . ' -frames:v 1 -q:v 2 ' . escapeshellarg($outAbs) . ' 2>&1';
        self::safeExec($cmd, $output, $code);

        if ($code === 0 && is_file($outAbs) && filesize($outAbs) > 512) {
            return '/uploads/media/' . $outName;
        }

        return null;
    }
}
