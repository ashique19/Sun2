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

        $systemPrompt = <<<'PROMPT'
You are transcribing a customer voice message from a Bangladeshi online jewellery shop (সুন্দরিতমা) Messenger inbox.
Transcribe the spoken words accurately in natural Bangla script (or English if spoken in English). Keep it concise and faithful to what was said.
Respond ONLY with JSON: {"transcript": "..."}
PROMPT;

        $result = $this->gemini->generateJsonFromParts($systemPrompt, [
            ['text' => 'Transcribe this voice message into Bangla (or English if spoken in English).'],
            [
                'inline_data' => [
                    'mime_type' => $mime,
                    'data' => base64_encode($bytes),
                ],
            ],
        ], [
            'temperature' => 0.1,
        ]);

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
        $url = trim((string) ($message->media_url ?? ''));
        if ($url === '') {
            throw new RuntimeException('Voice message audio URL is missing.');
        }

        // Local file path if stored locally
        if (! str_starts_with($url, 'http://') && ! str_starts_with($url, 'https://')) {
            $localPath = public_path(ltrim($url, '/'));
            if (! is_file($localPath)) {
                $localPath = storage_path('app/'.ltrim($url, '/'));
            }
            if (is_file($localPath)) {
                $bytes = file_get_contents($localPath);
                if ($bytes !== false && $bytes !== '') {
                    return [$bytes, $this->normalizeMime(mime_content_type($localPath) ?: 'audio/mp4')];
                }
            }
            throw new RuntimeException('Local voice message file not found.');
        }

        $response = Http::timeout(20)->get($url);
        if (! $response->successful() || $response->body() === '') {
            throw new RuntimeException('Could not download voice message audio (HTTP '.$response->status().').');
        }

        $contentType = (string) ($response->header('Content-Type') ?? 'audio/mp4');
        $mime = trim(explode(';', $contentType)[0]);

        return [$response->body(), $this->normalizeMime($mime)];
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
}
