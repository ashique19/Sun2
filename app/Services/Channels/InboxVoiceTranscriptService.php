<?php

namespace App\Services\Channels;

use App\Models\ChannelMessage;
use App\Services\Admin\GeminiClient;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class InboxVoiceTranscriptService
{
    public function __construct(private readonly GeminiClient $gemini) {}

    public function transcribe(ChannelMessage $message): string
    {
        $payload = is_array($message->raw_payload) ? $message->raw_payload : [];
        $existing = trim((string) ($payload['voice_transcript'] ?? ''));
        if ($existing !== '') {
            return $existing;
        }

        if (! $this->gemini->isConfigured()) {
            throw new RuntimeException('Gemini API key is not configured (GEMINI_API_KEY).');
        }

        [$bytes, $mime] = $this->fetchAudioBytes($message);

        if ($mime === 'audio/mp4') {
            $converted = $this->transcodeMp4ToMp3($bytes);
            if ($converted !== null) {
                $bytes = $converted;
                $mime = 'audio/mp3';
            }
        }

        $systemPrompt = <<<'PROMPT'
You are transcribing a customer voice message from a Bangladeshi online jewellery shop (সুন্দরিতমা) Messenger inbox.
Transcribe the spoken words accurately in natural Bangla script (or English if spoken in English). Keep it concise and faithful to what was said.
Respond ONLY with JSON: {"transcript": "..."}
PROMPT;

        $mimesToTry = [$mime];
        if ($mime === 'audio/mp4') {
            $mimesToTry[] = 'audio/mp3';
            $mimesToTry[] = 'video/mp4';
            $mimesToTry[] = 'audio/aac';
        } elseif ($mime === 'audio/mpeg') {
            $mimesToTry[] = 'audio/mp3';
            $mimesToTry[] = 'audio/aac';
        }

        $base64 = base64_encode($bytes);
        $result = null;
        $lastError = null;

        foreach (array_values(array_unique($mimesToTry)) as $candidateMime) {
            try {
                $result = $this->gemini->generateJsonFromParts($systemPrompt, [
                    ['text' => 'Transcribe this voice message into Bangla (or English if spoken in English).'],
                    [
                        'inline_data' => [
                            'mime_type' => $candidateMime,
                            'data' => $base64,
                        ],
                    ],
                ], [
                    'temperature' => 0.1,
                ]);
                $lastError = null;
                break;
            } catch (RuntimeException $e) {
                $lastError = $e;
                if (! str_contains($e->getMessage(), '(400)')) {
                    throw $e;
                }
            }
        }

        if ($lastError !== null || ! is_array($result)) {
            $headHex = bin2hex(substr($bytes, 0, 12));
            $size = strlen($bytes);
            throw new RuntimeException(
                ($lastError?->getMessage() ?? 'Could not transcribe this voice message.')
                ." [mime={$mime}, bytes={$size}, head={$headHex}]"
            );
        }

        $transcript = trim((string) ($result['transcript'] ?? ''));
        if ($transcript === '') {
            throw new RuntimeException('Could not transcribe this voice message.');
        }

        $payload['voice_transcript'] = $transcript;
        $message->forceFill(['raw_payload' => $payload])->save();

        return $transcript;
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function fetchAudioBytes(ChannelMessage $message): array
    {
        // 1. Prefer locally cached media file if present (persisted by ChannelMessageMediaController in media_path).
        $resolvedLocal = $message->localMediaPath();
        if ($resolvedLocal !== null && is_file($resolvedLocal)) {
            $bytes = file_get_contents($resolvedLocal);
            if ($bytes !== false && strlen($bytes) > 64 && ! $this->looksLikeInvalidMedia($bytes, '')) {
                $mime = $this->detectAudioMime($bytes, mime_content_type($resolvedLocal) ?: (string) ($message->media_mime ?? ''));

                return [$bytes, $mime];
            }
        }

        $localCandidate = trim((string) ($message->media_path ?? $message->media_local_path ?? ''));
        if ($localCandidate !== '') {
            $full = str_starts_with($localCandidate, DIRECTORY_SEPARATOR)
                ? $localCandidate
                : public_path(ltrim($localCandidate, '/'));
            if (! is_file($full)) {
                $full = storage_path('app/public/'.ltrim($localCandidate, '/'));
            }
            if (! is_file($full)) {
                $full = storage_path('app/'.ltrim($localCandidate, '/'));
            }
            if (is_file($full)) {
                $bytes = file_get_contents($full);
                if ($bytes !== false && strlen($bytes) > 64 && ! $this->looksLikeInvalidMedia($bytes, '')) {
                    $mime = $this->detectAudioMime($bytes, mime_content_type($full) ?: (string) ($message->media_mime ?? ''));

                    return [$bytes, $mime];
                }
            }
        }

        $url = trim((string) ($message->media_url ?? ''));
        if ($url === '') {
            throw new RuntimeException('Voice message audio URL is missing.');
        }

        // 2. Local relative path stored in media_url.
        if (! str_starts_with($url, 'http://') && ! str_starts_with($url, 'https://')) {
            $localPath = public_path(ltrim($url, '/'));
            if (! is_file($localPath)) {
                $localPath = storage_path('app/'.ltrim($url, '/'));
            }
            if (is_file($localPath)) {
                $bytes = file_get_contents($localPath);
                if ($bytes !== false && strlen($bytes) > 64) {
                    return [$bytes, $this->detectAudioMime($bytes, mime_content_type($localPath) ?: '')];
                }
            }
            throw new RuntimeException('Local voice message file not found.');
        }

        // 3. Fetch remote URL (plain GET first for signed Facebook CDN URLs, then authorized URL fallback).
        $response = Http::timeout(20)->get($url);
        $bytes = $response->successful() ? $response->body() : '';
        $contentType = (string) ($response->header('Content-Type') ?? '');

        if ($bytes === '' || $this->looksLikeInvalidMedia($bytes, $contentType)) {
            $authUrl = app(MessengerInboundService::class)->authorizedMediaUrl($url);
            if ($authUrl !== $url) {
                $retry = Http::timeout(20)->get($authUrl);
                if ($retry->successful() && ! $this->looksLikeInvalidMedia($retry->body(), (string) ($retry->header('Content-Type') ?? ''))) {
                    $response = $retry;
                    $bytes = $retry->body();
                    $contentType = (string) ($retry->header('Content-Type') ?? '');
                }
            }
        }

        if (! $response->successful() || $bytes === '' || $this->looksLikeInvalidMedia($bytes, $contentType)) {
            throw new RuntimeException('Voice message audio link has expired on Facebook or could not be downloaded.');
        }

        $headerMime = trim(explode(';', $contentType)[0]);
        $mime = $this->detectAudioMime($bytes, $headerMime !== '' ? $headerMime : (string) ($message->media_mime ?? ''));

        return [$bytes, $mime];
    }

    private function looksLikeInvalidMedia(string $bytes, string $contentType): bool
    {
        $ct = strtolower($contentType);
        if (
            str_contains($ct, 'text/html')
            || str_contains($ct, 'application/json')
            || str_contains($ct, 'text/plain')
            || str_contains($ct, 'application/xml')
        ) {
            return true;
        }

        $prefix = ltrim(substr($bytes, 0, 64));

        return str_starts_with($prefix, '<!DOCTYPE')
            || str_starts_with($prefix, '<!doctype')
            || str_starts_with($prefix, '<html')
            || str_starts_with($prefix, '<HTML')
            || str_starts_with($prefix, '<?xml')
            || str_starts_with($prefix, '{')
            || str_starts_with($prefix, '[');
    }

    private function detectAudioMime(string $bytes, string $fallbackMime): string
    {
        if (strlen($bytes) >= 12 && substr($bytes, 4, 4) === 'ftyp') {
            return 'audio/mp4';
        }
        if (str_starts_with($bytes, 'OggS')) {
            return 'audio/ogg';
        }
        if (str_starts_with($bytes, 'RIFF') && substr($bytes, 8, 4) === 'WAVE') {
            return 'audio/wav';
        }
        if (strlen($bytes) >= 2 && ord($bytes[0]) === 0xFF && (ord($bytes[1]) & 0xF6) === 0xF0) {
            return 'audio/aac';
        }
        if (str_starts_with($bytes, 'ID3') || (strlen($bytes) >= 2 && ord($bytes[0]) === 0xFF && (ord($bytes[1]) & 0xE0) === 0xE0)) {
            return 'audio/mpeg';
        }
        if (str_starts_with($bytes, "\x1A\x45\xDF\xA3")) {
            return 'audio/webm';
        }

        return $this->normalizeMime($fallbackMime);
    }

    private function normalizeMime(string $mime): string
    {
        $mime = strtolower(trim($mime));

        return match (true) {
            str_contains($mime, 'mp4'), str_contains($mime, 'm4a'), str_contains($mime, 'aac') => 'audio/mp4',
            str_contains($mime, 'mpeg'), str_contains($mime, 'mp3') => 'audio/mpeg',
            str_contains($mime, 'ogg'), str_contains($mime, 'opus') => 'audio/ogg',
            str_contains($mime, 'wav') => 'audio/wav',
            str_contains($mime, 'webm') => 'audio/webm',
            default => 'audio/mp4',
        };
    }

    private function transcodeMp4ToMp3(string $bytes): ?string
    {
        if (! function_exists('proc_open')) {
            return null;
        }

        $tmpIn = tempnam(sys_get_temp_dir(), 'sun_v_in_');
        $tmpOut = tempnam(sys_get_temp_dir(), 'sun_v_out_');
        if ($tmpIn === false || $tmpOut === false) {
            return null;
        }

        $mp3Out = $tmpOut.'.mp3';
        @unlink($tmpOut);

        try {
            file_put_contents($tmpIn, $bytes);

            $cmd = [
                'ffmpeg',
                '-y',
                '-hide_banner',
                '-loglevel', 'error',
                '-i', $tmpIn,
                '-vn',
                '-ac', '1',
                '-ar', '16000',
                '-b:a', '48k',
                $mp3Out,
            ];

            $descriptors = [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ];

            $proc = @proc_open($cmd, $descriptors, $pipes);
            if (! is_resource($proc)) {
                return null;
            }

            fclose($pipes[0]);
            stream_get_contents($pipes[1]);
            stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);

            $exitCode = proc_close($proc);
            if ($exitCode !== 0 || ! is_file($mp3Out)) {
                return null;
            }

            $mp3Bytes = file_get_contents($mp3Out);

            return ($mp3Bytes !== false && strlen($mp3Bytes) > 64) ? $mp3Bytes : null;
        } finally {
            @unlink($tmpIn);
            @unlink($mp3Out);
        }
    }
}
