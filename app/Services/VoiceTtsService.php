<?php

declare(strict_types=1);

namespace AmbonAI\Services;

use AmbonAI\Database;
use AmbonAI\Helpers;

class VoiceTtsService
{
    public static function userClones(int $userId): array
    {
        if ($userId <= 0) {
            return [];
        }
        $stmt = Database::pdo()->prepare('SELECT * FROM voice_clones WHERE user_id = ? ORDER BY id DESC LIMIT 20');
        $stmt->execute([$userId]);

        return $stmt->fetchAll();
    }

    public static function findClone(int $cloneId, int $userId, bool $isAdmin = false): ?array
    {
        if ($cloneId <= 0) {
            return null;
        }
        $pdo = Database::pdo();
        if ($isAdmin) {
            $stmt = $pdo->prepare('SELECT * FROM voice_clones WHERE id = ? LIMIT 1');
            $stmt->execute([$cloneId]);
        } else {
            $stmt = $pdo->prepare('SELECT * FROM voice_clones WHERE id = ? AND user_id = ? LIMIT 1');
            $stmt->execute([$cloneId, $userId]);
        }

        return $stmt->fetch() ?: null;
    }

    public static function catalog(): array
    {
        return [
            ['id' => 'nadya_news', 'name' => 'Nadya Latuconsina', 'gender' => 'Perempuan', 'role' => 'Presenter Berita', 'lang' => 'id', 'tl' => 'id', 'pitch' => 1.00, 'rate' => 1.02],
            ['id' => 'rendy_anchor', 'name' => 'Rendy Pattinama', 'gender' => 'Laki-laki', 'role' => 'Anchor Utama', 'lang' => 'id', 'tl' => 'id', 'pitch' => 0.84, 'rate' => 1.00],
            ['id' => 'marvin_dub', 'name' => 'Marvin Siahaya', 'gender' => 'Laki-laki', 'role' => 'Dubbing Dokumenter', 'lang' => 'id', 'tl' => 'id', 'pitch' => 0.80, 'rate' => 0.96],
            ['id' => 'gadis_promo', 'name' => 'Gadis Maluku', 'gender' => 'Perempuan', 'role' => 'Promo & Iklan', 'lang' => 'id', 'tl' => 'id', 'pitch' => 1.06, 'rate' => 1.06],
            ['id' => 'en_anchor', 'name' => 'Clara Broadcast (EN)', 'gender' => 'Perempuan', 'role' => 'English Anchor', 'lang' => 'en', 'tl' => 'en', 'pitch' => 1.00, 'rate' => 1.00],
        ];
    }

    public static function findVoice(string $voiceId): array
    {
        foreach (self::catalog() as $v) {
            if ($v['id'] === $voiceId) {
                return $v;
            }
        }

        return self::catalog()[0];
    }

    /**
     * Synthesize narration MP3 bytes and save into public/uploads/media/.
     * Primary: Google Translate TTS (Indonesian/English).
     * Fallback: Local Windows SAPI / PowerShell TTS (offline capable) + FFmpeg voice shaping.
     */
    public static function synthesizeToFile(string $text, string $voiceId = 'nadya_news', int $userId = 0): ?string
    {
        $clean = trim(preg_replace('/\s+/', ' ', $text) ?? $text);
        if ($clean === '') {
            return null;
        }

        // Priority 0: Direct ElevenLabs voice ("eleven:<voice_id>")
        if (str_starts_with($voiceId, 'eleven:')) {
            $el = ElevenLabsService::synthesizeToFile($clean, $voiceId);
            if (($el['ok'] ?? false) && ! empty($el['audio_url'])) {
                return (string) $el['audio_url'];
            }
            return null;
        }

        $cloneSource = '';
        $cloneGender = 'female';
        $effectiveVoiceId = $voiceId;
        if (str_starts_with($voiceId, 'clone:')) {
            $cloneId = (int) substr($voiceId, 6);
            $clone = self::findClone($cloneId, $userId, false);
            if ($clone) {
                // If ElevenLabs Instant Voice Clone exists and API key is active, use ElevenLabs!
                $elVid = trim((string) ($clone['elevenlabs_voice_id'] ?? ''));
                if ($elVid !== '' && ElevenLabsService::isConfigured()) {
                    $el = ElevenLabsService::synthesizeToFile($clean, 'eleven:' . $elVid);
                    if (($el['ok'] ?? false) && ! empty($el['audio_url'])) {
                        return (string) $el['audio_url'];
                    }
                }
                $cloneGender = ($clone['gender'] ?? 'female') === 'male' ? 'male' : 'female';
                $effectiveVoiceId = $cloneGender === 'male' ? 'rendy_anchor' : 'nadya_news';
                $cloneSource = SelfHostedAiService::toTransferableSource((string) $clone['sample_url'], 'audio/mpeg');
            } else {
                $effectiveVoiceId = 'nadya_news';
            }
        }

        $voice = self::findVoice($effectiveVoiceId);
        $tl = (string) ($voice['tl'] ?? 'id');

        $dir = public_path('uploads/media');
        if (! is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }

        $filename = 'voice-' . date('Ymd-His') . '-' . Helpers::randomHex(5) . '.mp3';
        $finalAbs = $dir . DIRECTORY_SEPARATOR . $filename;

        // Priority 1: Self-Hosted Neural Edge-TTS + Optional Voice Cloning Timbre Transfer
        $shUrl = SelfHostedAiService::baseUrl();
        if ($shUrl !== '') {
            $headers = SelfHostedAiService::apiKey() !== '' ? ['Authorization' => 'Bearer ' . SelfHostedAiService::apiKey()] : [];
            $shResp = Helpers::httpRequest('POST', $shUrl . '/v1/tts', $headers, [
                'text' => $clean,
                'voice_id' => $effectiveVoiceId,
                'voice_clone_source' => $cloneSource,
                'voice_clone_gender' => $cloneGender,
            ], 45);
            if ($shResp['ok'] && is_array($shResp['json']) && ! empty($shResp['json']['audio_path'])) {
                $dl = Helpers::httpRequest('GET', $shUrl . (string) $shResp['json']['audio_path'], [], null, 25);
                if ($dl['ok'] && strlen($dl['body']) > 512) {
                    file_put_contents($finalAbs, $dl['body']);

                    return '/uploads/media/' . $filename;
                }
            }
        }

        $chunks = self::splitChunks($clean, 170);
        $mp3Data = '';

        foreach ($chunks as $chunk) {
            $url = 'https://translate.google.com/translate_tts?ie=UTF-8&client=tw-ob&tl=' . rawurlencode($tl) . '&q=' . rawurlencode($chunk);
            $res = Helpers::httpRequest('GET', $url, [
                'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36',
            ], null, 15);

            if ($res['ok'] && strlen($res['body']) > 256) {
                $mp3Data .= $res['body'];
            }
        }

        if (strlen($mp3Data) >= 256) {
            $rawAbs = $dir . DIRECTORY_SEPARATOR . 'raw-' . $filename;
            file_put_contents($rawAbs, $mp3Data);

            // Apply subtle FFmpeg vocal timbre/tempo shaping per presenter profile
            if (self::applyVoiceShaping($rawAbs, $finalAbs, $voice)) {
                @unlink($rawAbs);

                return '/uploads/media/' . $filename;
            }

            @rename($rawAbs, $finalAbs);

            return '/uploads/media/' . $filename;
        }

        // Offline fallback on Windows using System.Speech.Synthesis (SAPI) + FFmpeg -> MP3
        if (PHP_OS_FAMILY === 'Windows' && self::synthesizeViaWindowsSapi($clean, $finalAbs, $voice)) {
            return '/uploads/media/' . $filename;
        }

        // Offline fallback on Linux using espeak-ng / espeak if available
        if (PHP_OS_FAMILY !== 'Windows' && self::synthesizeViaEspeak($clean, $tl, $finalAbs)) {
            return '/uploads/media/' . $filename;
        }

        return null;
    }

    private static function applyVoiceShaping(string $inputAbs, string $outputAbs, array $voice): bool
    {
        if (! FfmpegService::isAvailable() || ! is_file($inputAbs)) {
            return false;
        }

        $pitch = (float) ($voice['pitch'] ?? 1.0);
        $rate = (float) ($voice['rate'] ?? 1.0);
        $sampleRate = 24000;
        $targetRate = (int) round($sampleRate * $pitch);
        $atempo = max(0.5, min(2.0, $rate / max(0.5, $pitch)));

        $filter = sprintf(
            'aresample=%d,asetrate=%d,atempo=%.3f,aresample=44100,loudnorm=I=-16:TP=-1.5:LRA=11',
            $sampleRate,
            $targetRate,
            $atempo
        );

        $cmd = escapeshellarg(FfmpegService::binary())
            . ' -y -i ' . escapeshellarg($inputAbs)
            . ' -af ' . escapeshellarg($filter)
            . ' -c:a libmp3lame -b:a 128k '
            . escapeshellarg($outputAbs) . ' 2>&1';

        FfmpegService::safeExec($cmd, $out, $code);

        return $code === 0 && is_file($outputAbs) && filesize($outputAbs) > 512;
    }

    private static function synthesizeViaWindowsSapi(string $text, string $outputMp3Abs, array $voice = []): bool
    {
        if (! FfmpegService::canExec()) {
            return false;
        }
        $txtFile = base_path('storage/tts-' . Helpers::randomHex(5) . '.txt');
        $wavFile = base_path('storage/tts-' . Helpers::randomHex(5) . '.wav');
        file_put_contents($txtFile, $text);

        $wavLit = str_replace("'", "''", $wavFile);
        $txtLit = str_replace("'", "''", $txtFile);
        $preferFemale = ($voice['gender'] ?? 'Perempuan') === 'Perempuan';
        $genderTarget = $preferFemale ? 'Female' : 'Male';

        $psScript = "Add-Type -AssemblyName System.Speech;\n"
            . "\$s = New-Object System.Speech.Synthesis.SpeechSynthesizer;\n"
            . "\$voices = \$s.GetInstalledVoices() | Where-Object { \$_.Enabled };\n"
            . "\$pick = \$voices | Where-Object { \$_.VoiceInfo.Culture.Name -like 'id*' } | Select-Object -First 1;\n"
            . "if (-not \$pick) { \$pick = \$voices | Where-Object { \$_.VoiceInfo.Gender.ToString() -eq '{$genderTarget}' } | Select-Object -First 1; }\n"
            . "if (\$pick) { \$s.SelectVoice(\$pick.VoiceInfo.Name); }\n"
            . "\$s.SetOutputToWaveFile('{$wavLit}');\n"
            . "\$t = [System.IO.File]::ReadAllText('{$txtLit}', [System.Text.Encoding]::UTF8);\n"
            . "\$s.Speak(\$t);\n"
            . "\$s.Dispose();";

        $encoded = base64_encode((string) mb_convert_encoding($psScript, 'UTF-16LE', 'UTF-8'));
        $cmd = 'powershell -NoProfile -NonInteractive -EncodedCommand ' . $encoded . ' 2>&1';
        FfmpegService::safeExec($cmd, $out, $code);
        @unlink($txtFile);

        if ($code !== 0 || ! is_file($wavFile) || filesize($wavFile) < 512) {
            @unlink($wavFile);

            return false;
        }

        if (FfmpegService::isAvailable()) {
            $conv = escapeshellarg(FfmpegService::binary())
                . ' -y -i ' . escapeshellarg($wavFile)
                . ' -c:a libmp3lame -b:a 128k '
                . escapeshellarg($outputMp3Abs) . ' 2>&1';
            FfmpegService::safeExec($conv, $out2, $code2);
            @unlink($wavFile);

            return $code2 === 0 && is_file($outputMp3Abs) && filesize($outputMp3Abs) > 512;
        }

        @unlink($wavFile);

        return false;
    }

    private static function synthesizeViaEspeak(string $text, string $lang, string $outputMp3Abs): bool
    {
        if (! FfmpegService::isAvailable()) {
            return false;
        }

        $wavFile = base_path('storage/tts-' . Helpers::randomHex(5) . '.wav');
        $voiceLang = $lang === 'en' ? 'en' : 'id';
        $cmd = 'espeak-ng -v ' . escapeshellarg($voiceLang) . ' -w ' . escapeshellarg($wavFile) . ' ' . escapeshellarg($text) . ' 2>&1';
        FfmpegService::safeExec($cmd, $out, $code);

        if ($code !== 0 || ! is_file($wavFile)) {
            @unlink($wavFile);

            return false;
        }

        $conv = escapeshellarg(FfmpegService::binary())
            . ' -y -i ' . escapeshellarg($wavFile)
            . ' -c:a libmp3lame -b:a 128k '
            . escapeshellarg($outputMp3Abs) . ' 2>&1';
        FfmpegService::safeExec($conv, $out2, $code2);
        @unlink($wavFile);

        return $code2 === 0 && is_file($outputMp3Abs) && filesize($outputMp3Abs) > 512;
    }

    private static function splitChunks(string $text, int $maxLen): array
    {
        $sentences = preg_split('/(?<=[.!?])\s+/', $text) ?: [$text];
        $chunks = [];
        $buf = '';

        foreach ($sentences as $s) {
            $s = trim($s);
            if ($s === '') {
                continue;
            }
            if (mb_strlen($s) > $maxLen) {
                if ($buf !== '') {
                    $chunks[] = $buf;
                    $buf = '';
                }
                $words = preg_split('/\s+/', $s) ?: [$s];
                $part = '';
                foreach ($words as $w) {
                    $cand = $part === '' ? $w : ($part . ' ' . $w);
                    if (mb_strlen($cand) > $maxLen && $part !== '') {
                        $chunks[] = $part;
                        $part = $w;
                    } else {
                        $part = $cand;
                    }
                }
                if ($part !== '') {
                    $chunks[] = $part;
                }
                continue;
            }
            $cand = $buf === '' ? $s : ($buf . ' ' . $s);
            if (mb_strlen($cand) > $maxLen && $buf !== '') {
                $chunks[] = $buf;
                $buf = $s;
            } else {
                $buf = $cand;
            }
        }
        if ($buf !== '') {
            $chunks[] = $buf;
        }

        return $chunks ?: [mb_substr($text, 0, $maxLen)];
    }
}
