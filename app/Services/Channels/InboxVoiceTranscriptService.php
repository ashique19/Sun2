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
        $originalBytes = $bytes;
        $originalMime = $mime;

        if ($mime === 'audio/mp4') {
            $converted = $this->transcodeMp4ToMp3($bytes);
            if ($converted !== null) {
                $bytes = $converted;
                $mime = 'audio/mp3';
            } else {
                $adts = $this->extractAacAdtsFromMp4($bytes);
                if ($adts !== null) {
                    $bytes = $adts;
                    $mime = 'audio/aac';
                }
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
            $viaFiles = $this->transcribeViaFilesApi($systemPrompt, $originalBytes, $originalMime);
            if (is_array($viaFiles)) {
                $result = $viaFiles;
                $lastError = null;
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
     * @return ?array<string, mixed>
     */
    private function transcribeViaFilesApi(string $systemPrompt, string $bytes, string $mime): ?array
    {
        $apiKey = $this->gemini->apiKeys()[0] ?? '';
        if ($apiKey === '') {
            return null;
        }

        try {
            $upload = Http::timeout(25)
                ->withHeaders([
                    'X-Goog-Upload-Protocol' => 'raw',
                ])
                ->withBody($bytes, $mime)
                ->post('https://generativelanguage.googleapis.com/upload/v1beta/files?uploadType=media&key='.urlencode($apiKey));

            if (! $upload->successful()) {
                return null;
            }

            $fileUri = trim((string) data_get($upload->json(), 'file.uri', ''));
            $uploadedMime = trim((string) data_get($upload->json(), 'file.mimeType', $mime)) ?: $mime;
            if ($fileUri === '') {
                return null;
            }

            return $this->gemini->generateJsonFromParts($systemPrompt, [
                ['text' => 'Transcribe this voice message into Bangla (or English if spoken in English).'],
                [
                    'file_data' => [
                        'mime_type' => $uploadedMime,
                        'file_uri' => $fileUri,
                    ],
                ],
            ], [
                'temperature' => 0.1,
            ]);
        } catch (\Throwable) {
            return null;
        }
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

    /**
     * Pure-PHP MP4/M4A (ftypmp42/isom) -> raw ADTS AAC extractor so voice notes
     * transcribe on shared hosting without ffmpeg.
     */
    public function extractAacAdtsFromMp4(string $mp4): ?string
    {
        $len = strlen($mp4);
        if ($len < 32 || substr($mp4, 4, 4) !== 'ftyp') {
            return null;
        }

        $moov = $this->findMp4Box($mp4, 0, $len, 'moov');
        if ($moov === null) {
            return null;
        }

        // Find the audio trak containing stbl -> stsd -> mp4a.
        $pos = $moov['dataStart'];
        $moovEnd = $moov['end'];
        $stbl = null;
        $esds = null;

        while ($pos + 8 <= $moovEnd) {
            $trak = $this->findMp4Box($mp4, $pos, $moovEnd, 'trak');
            if ($trak === null) {
                break;
            }
            $pos = $trak['end'];

            $mdia = $this->findMp4Box($mp4, $trak['dataStart'], $trak['end'], 'mdia');
            if ($mdia === null) {
                continue;
            }
            $minf = $this->findMp4Box($mp4, $mdia['dataStart'], $mdia['end'], 'minf');
            if ($minf === null) {
                continue;
            }
            $candidateStbl = $this->findMp4Box($mp4, $minf['dataStart'], $minf['end'], 'stbl');
            if ($candidateStbl === null) {
                continue;
            }
            $stsd = $this->findMp4Box($mp4, $candidateStbl['dataStart'], $candidateStbl['end'], 'stsd');
            if ($stsd === null || $stsd['end'] < $stsd['dataStart'] + 8) {
                continue;
            }
            // stsd: 4 bytes version/flags + 4 bytes entry_count, then sample entry boxes.
            $mp4a = $this->findMp4Box($mp4, $stsd['dataStart'] + 8, $stsd['end'], 'mp4a');
            if ($mp4a === null || $mp4a['end'] < $mp4a['dataStart'] + 28) {
                continue;
            }
            // mp4a AudioSampleEntry header is 28 bytes before child boxes (esds).
            $candidateEsds = $this->findMp4Box($mp4, $mp4a['dataStart'] + 28, $mp4a['end'], 'esds');
            if ($candidateEsds !== null) {
                $stbl = $candidateStbl;
                $esds = $candidateEsds;
                break;
            }
        }

        if ($stbl === null || $esds === null) {
            return null;
        }

        $asc = $this->parseAudioSpecificConfig($mp4, $esds['dataStart'], $esds['end']);
        if ($asc === null) {
            return null;
        }
        [$profile, $freqIdx, $channels] = $asc;

        // Parse stsz (sample sizes).
        $stsz = $this->findMp4Box($mp4, $stbl['dataStart'], $stbl['end'], 'stsz');
        if ($stsz === null || $stsz['end'] < $stsz['dataStart'] + 12) {
            return null;
        }
        $fixedSize = unpack('N', substr($mp4, $stsz['dataStart'] + 4, 4))[1];
        $sampleCount = unpack('N', substr($mp4, $stsz['dataStart'] + 8, 4))[1];
        if ($sampleCount <= 0 || $sampleCount > 100000) {
            return null;
        }

        $sampleSizes = [];
        if ($fixedSize > 0) {
            $sampleSizes = array_fill(0, $sampleCount, $fixedSize);
        } else {
            $sizesOffset = $stsz['dataStart'] + 12;
            if ($sizesOffset + ($sampleCount * 4) > $stsz['end']) {
                return null;
            }
            $sampleSizes = array_values(unpack('N*', substr($mp4, $sizesOffset, $sampleCount * 4)));
        }

        // Parse stco or co64 (chunk offsets).
        $chunkOffsets = [];
        $stco = $this->findMp4Box($mp4, $stbl['dataStart'], $stbl['end'], 'stco');
        if ($stco !== null && $stco['end'] >= $stco['dataStart'] + 8) {
            $chunkCount = unpack('N', substr($mp4, $stco['dataStart'] + 4, 4))[1];
            if ($chunkCount > 0 && $stco['end'] >= $stco['dataStart'] + 8 + ($chunkCount * 4)) {
                $chunkOffsets = array_values(unpack('N*', substr($mp4, $stco['dataStart'] + 8, $chunkCount * 4)));
            }
        } else {
            $co64 = $this->findMp4Box($mp4, $stbl['dataStart'], $stbl['end'], 'co64');
            if ($co64 !== null && $co64['end'] >= $co64['dataStart'] + 8) {
                $chunkCount = unpack('N', substr($mp4, $co64['dataStart'] + 4, 4))[1];
                if ($chunkCount > 0 && $co64['end'] >= $co64['dataStart'] + 8 + ($chunkCount * 8)) {
                    $chunkOffsets = array_values(unpack('J*', substr($mp4, $co64['dataStart'] + 8, $chunkCount * 8)));
                }
            }
        }

        if ($chunkOffsets === []) {
            return null;
        }

        // Parse stsc (sample-to-chunk table).
        $stsc = $this->findMp4Box($mp4, $stbl['dataStart'], $stbl['end'], 'stsc');
        if ($stsc === null || $stsc['end'] < $stsc['dataStart'] + 8) {
            return null;
        }
        $stscCount = unpack('N', substr($mp4, $stsc['dataStart'] + 4, 4))[1];
        if ($stscCount <= 0 || $stsc['end'] < $stsc['dataStart'] + 8 + ($stscCount * 12)) {
            return null;
        }

        $stscEntries = [];
        $off = $stsc['dataStart'] + 8;
        for ($i = 0; $i < $stscCount; $i++) {
            $row = unpack('Nfirst/Nper/Ndesc', substr($mp4, $off + ($i * 12), 12));
            $stscEntries[] = [
                'first_chunk' => (int) $row['first'],
                'samples_per_chunk' => (int) $row['per'],
            ];
        }

        $adts = '';
        $sampleIdx = 0;
        $totalChunks = count($chunkOffsets);

        for ($chunkIdx = 0; $chunkIdx < $totalChunks && $sampleIdx < $sampleCount; $chunkIdx++) {
            $chunkNumber = $chunkIdx + 1;
            $samplesInChunk = $stscEntries[0]['samples_per_chunk'];
            foreach ($stscEntries as $entry) {
                if ($entry['first_chunk'] <= $chunkNumber) {
                    $samplesInChunk = $entry['samples_per_chunk'];
                } else {
                    break;
                }
            }

            $cursor = $chunkOffsets[$chunkIdx];
            for ($s = 0; $s < $samplesInChunk && $sampleIdx < $sampleCount; $s++) {
                $size = $sampleSizes[$sampleIdx];
                $sampleIdx++;

                if ($size <= 0 || $cursor + $size > $len) {
                    return null;
                }

                $frameLen = $size + 7;
                $adts .= pack(
                    'CCCCCCC',
                    0xFF,
                    0xF1,
                    ((($profile - 1) & 0x03) << 6) | (($freqIdx & 0x0F) << 2) | (($channels >> 2) & 0x01),
                    (($channels & 0x03) << 6) | (($frameLen >> 11) & 0x03),
                    ($frameLen >> 3) & 0xFF,
                    (($frameLen & 0x07) << 5) | 0x1F,
                    0xFC,
                );
                $adts .= substr($mp4, $cursor, $size);
                $cursor += $size;
            }
        }

        return strlen($adts) > 16 ? $adts : null;
    }

    /**
     * @return ?array{dataStart: int, end: int}
     */
    private function findMp4Box(string $mp4, int $start, int $end, string $type): ?array
    {
        $pos = $start;
        while ($pos + 8 <= $end) {
            $size = unpack('N', substr($mp4, $pos, 4))[1];
            $boxType = substr($mp4, $pos + 4, 4);
            $headerLen = 8;

            if ($size === 1) {
                if ($pos + 16 > $end) {
                    return null;
                }
                $size = unpack('J', substr($mp4, $pos + 8, 8))[1];
                $headerLen = 16;
            } elseif ($size === 0) {
                $size = $end - $pos;
            }

            if ($size < $headerLen || $pos + $size > $end) {
                return null;
            }

            if ($boxType === $type) {
                return [
                    'dataStart' => $pos + $headerLen,
                    'end' => $pos + $size,
                ];
            }

            $pos += $size;
        }

        return null;
    }

    /**
     * Extract [audioObjectType, samplingFrequencyIndex, channelConfiguration] from esds box.
     *
     * @return ?array{0: int, 1: int, 2: int}
     */
    private function parseAudioSpecificConfig(string $mp4, int $start, int $end): ?array
    {
        // esds has 4 bytes version/flags, then ES_Descriptor (tag 0x03) -> DecoderConfigDescriptor (0x04) -> DecoderSpecificInfo (0x05).
        $pos = $start + 4;
        while ($pos + 2 < $end) {
            $tag = ord($mp4[$pos]);
            $pos++;

            // Read variable-length descriptor size (1..4 bytes, MSB continuation bit).
            $descLen = 0;
            for ($i = 0; $i < 4 && $pos < $end; $i++) {
                $b = ord($mp4[$pos]);
                $pos++;
                $descLen = ($descLen << 7) | ($b & 0x7F);
                if (($b & 0x80) === 0) {
                    break;
                }
            }

            if ($tag === 0x03) {
                // ES_Descriptor: 2 bytes ES_ID + 1 byte flags (+ optional fields).
                if ($pos + 3 > $end) {
                    return null;
                }
                $flags = ord($mp4[$pos + 2]);
                $pos += 3;
                if (($flags & 0x80) !== 0) {
                    $pos += 2;
                }
                if (($flags & 0x40) !== 0 && $pos < $end) {
                    $pos += 1 + ord($mp4[$pos]);
                }
                if (($flags & 0x20) !== 0) {
                    $pos += 2;
                }

                continue;
            }

            if ($tag === 0x04) {
                // DecoderConfigDescriptor: 13 bytes fixed header before DecoderSpecificInfo.
                $pos += 13;

                continue;
            }

            if ($tag === 0x05) {
                if ($pos + 2 > $end) {
                    return null;
                }
                $b0 = ord($mp4[$pos]);
                $b1 = ord($mp4[$pos + 1]);
                $profile = ($b0 >> 3) & 0x1F;
                $freqIdx = (($b0 & 0x07) << 1) | (($b1 >> 7) & 0x01);
                $channels = ($b1 >> 3) & 0x0F;

                if ($profile <= 0 || $profile > 4 || $freqIdx > 12 || $channels <= 0) {
                    return null;
                }

                return [$profile, $freqIdx, $channels];
            }

            $pos += $descLen;
        }

        return null;
    }
}
