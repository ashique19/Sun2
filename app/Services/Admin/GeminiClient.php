<?php

namespace App\Services\Admin;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class GeminiClient
{
    public function isConfigured(): bool
    {
        return $this->apiKeys() !== [];
    }

    /**
     * @return list<string>
     */
    public function apiKeys(): array
    {
        $keys = [];

        foreach ([
            config('gemini.api_key'),
            ...(array) config('gemini.api_keys', []),
        ] as $key) {
            if (! is_string($key)) {
                continue;
            }

            $key = trim($key);

            if ($key === '' || in_array($key, $keys, true)) {
                continue;
            }

            $keys[] = $key;
        }

        return $keys;
    }

    /**
     * @return list<string>
     */
    public function textModels(): array
    {
        return $this->uniqueModels([
            config('gemini.model'),
            ...(array) config('gemini.models', []),
        ], 'gemini-2.5-flash');
    }

    /**
     * @return list<string>
     */
    public function imageModels(): array
    {
        return $this->uniqueModels([
            config('gemini.image_model'),
            ...(array) config('gemini.image_models', []),
        ], 'gemini-2.5-flash-image');
    }

    /**
     * @return list<string>
     */
    public function videoModels(): array
    {
        return $this->uniqueModels([
            config('gemini.video_model'),
            ...(array) config('gemini.video_models', []),
        ], 'veo-3.0-fast-generate-001');
    }

    /**
     * @param  array<string, mixed>  $generationConfig
     * @return array<string, mixed>
     */
    public function generateJson(string $systemPrompt, string $userPrompt, array $generationConfig = []): array
    {
        return $this->generateJsonFromParts($systemPrompt, [
            ['text' => $userPrompt],
        ], $generationConfig);
    }

    /**
     * Multimodal JSON generation. Each part is either:
     * - ['text' => string]
     * - ['inline_data' => ['mime_type' => string, 'data' => base64-string]]
     *
     * @param  list<array<string, mixed>>  $parts
     * @param  array<string, mixed>  $generationConfig
     * @return array<string, mixed>
     */
    public function generateJsonFromParts(string $systemPrompt, array $parts, array $generationConfig = []): array
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Gemini API key is not configured (GEMINI_API_KEY).');
        }

        if ($parts === []) {
            throw new RuntimeException('Gemini request parts cannot be empty.');
        }

        $payload = [
            'system_instruction' => [
                'parts' => [['text' => $systemPrompt]],
            ],
            'contents' => [
                [
                    'role' => 'user',
                    'parts' => $parts,
                ],
            ],
            'generationConfig' => array_merge([
                'temperature' => 0.1,
                'responseMimeType' => 'application/json',
            ], $generationConfig),
        ];

        $response = $this->requestWithFailover(
            label: 'Gemini API',
            models: $this->textModels(),
            timeout: (int) config('gemini.timeout', 20),
            payload: $payload,
        );

        $text = (string) data_get($response->json(), 'candidates.0.content.parts.0.text', '');
        $text = trim($text);

        if ($text === '') {
            throw new RuntimeException('Gemini returned an empty response.');
        }

        if (preg_match('/^```(?:json)?\s*(.*?)\s*```$/s', $text, $matches)) {
            $text = trim($matches[1]);
        }

        $decoded = json_decode($text, true);

        if (! is_array($decoded)) {
            Log::warning('Gemini JSON decode failed.', ['text' => $text]);
            throw new RuntimeException('Gemini returned invalid JSON.');
        }

        return $decoded;
    }

    /**
     * Generate / edit an image from multimodal parts (text + optional inline image).
     *
     * @param  list<array<string, mixed>>  $parts
     * @return array{mime: string, base64: string}
     */
    public function generateImage(array $parts, ?string $systemPrompt = null): array
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Gemini API key is not configured (GEMINI_API_KEY).');
        }

        if ($parts === []) {
            throw new RuntimeException('Gemini image request parts cannot be empty.');
        }

        $payload = [
            'contents' => [
                [
                    'role' => 'user',
                    'parts' => $parts,
                ],
            ],
            'generationConfig' => [
                'responseModalities' => ['TEXT', 'IMAGE'],
            ],
        ];

        if ($systemPrompt !== null && trim($systemPrompt) !== '') {
            $payload['system_instruction'] = [
                'parts' => [['text' => trim($systemPrompt)]],
            ];
        }

        $response = $this->requestWithFailover(
            label: 'Gemini image API',
            models: $this->imageModels(),
            timeout: (int) config('gemini.image_timeout', 90),
            payload: $payload,
            requireInlineImage: true,
        );

        $responseParts = data_get($response->json(), 'candidates.0.content.parts', []);

        if (! is_array($responseParts)) {
            throw new RuntimeException('Gemini image response had no content parts.');
        }

        foreach ($responseParts as $part) {
            if (! is_array($part)) {
                continue;
            }

            $inline = $part['inlineData'] ?? $part['inline_data'] ?? null;

            if (! is_array($inline)) {
                continue;
            }

            $mime = (string) ($inline['mimeType'] ?? $inline['mime_type'] ?? 'image/png');
            $data = (string) ($inline['data'] ?? '');

            if ($data === '') {
                continue;
            }

            return [
                'mime' => $mime !== '' ? $mime : 'image/png',
                'base64' => $data,
            ];
        }

        throw new RuntimeException('Gemini did not return an image.');
    }

    /**
     * Try API keys × models in serial until one succeeds.
     *
     * @param  list<string>  $models
     * @param  array<string, mixed>  $payload
     */
    private function requestWithFailover(
        string $label,
        array $models,
        int $timeout,
        array $payload,
        bool $requireInlineImage = false,
    ): Response {
        $keys = $this->apiKeys();
        $models = array_values(array_filter($models, fn ($model) => is_string($model) && trim($model) !== ''));

        if ($keys === [] || $models === []) {
            throw new RuntimeException('Gemini API key is not configured (GEMINI_API_KEY).');
        }

        $baseUrl = rtrim((string) config('gemini.base_url'), '/');
        $errors = [];
        $attempt = 0;

        foreach ($keys as $keyIndex => $apiKey) {
            $skipRemainingModelsForKey = false;

            foreach ($models as $modelIndex => $model) {
                if ($skipRemainingModelsForKey) {
                    break;
                }

                $attempt++;
                $url = $baseUrl.'/models/'.$model.':generateContent';

                try {
                    $response = Http::timeout($timeout)
                        ->withQueryParameters(['key' => $apiKey])
                        ->acceptJson()
                        ->asJson()
                        ->post($url, $payload);
                } catch (\Throwable $e) {
                    $errors[] = $this->truncateError($e->getMessage());
                    Log::warning('Gemini request failed; trying next credential/model.', [
                        'label' => $label,
                        'model' => $model,
                        'key_index' => $keyIndex,
                        'attempt' => $attempt,
                        'error' => $e->getMessage(),
                    ]);

                    continue;
                }

                if ($response->successful()) {
                    if ($requireInlineImage && ! $this->responseContainsInlineImage($response)) {
                        $errors[] = "{$model}: no image in response";
                        Log::warning('Gemini returned success without an image; trying next.', [
                            'label' => $label,
                            'model' => $model,
                            'key_index' => $keyIndex,
                            'attempt' => $attempt,
                        ]);

                        continue;
                    }

                    if ($attempt > 1) {
                        Log::info('Gemini failover succeeded.', [
                            'label' => $label,
                            'model' => $model,
                            'key_index' => $keyIndex,
                            'attempt' => $attempt,
                        ]);
                    }

                    return $response;
                }

                $status = $response->status();
                $body = $response->body();
                $formatted = $this->formatHttpError($label, $status, $body);
                $errors[] = $formatted;

                Log::warning('Gemini request rejected; evaluating failover.', [
                    'label' => $label,
                    'model' => $model,
                    'key_index' => $keyIndex,
                    'attempt' => $attempt,
                    'status' => $status,
                ]);

                if ($this->isAuthFailure($status, $body) || $this->isKeyLevelQuotaFailure($status, $body)) {
                    // Bad key or key/project quota — skip other models for this key.
                    $skipRemainingModelsForKey = true;

                    continue;
                }

                if ($this->shouldTryNext($status, $body)) {
                    continue;
                }

                // Non-retryable client error (e.g. bad prompt) — stop early.
                throw new RuntimeException($formatted);
            }
        }

        throw new RuntimeException($this->summarizeFailoverFailure($label, $attempt, $errors));
    }

    /**
     * @param  list<string>  $errors
     */
    private function summarizeFailoverFailure(string $label, int $attempt, array $errors): string
    {
        $unique = array_values(array_unique(array_filter($errors)));

        if ($unique === []) {
            return "{$label} failed for all configured keys/models.";
        }

        $joined = strtolower(implode(' ', $unique));

        if (
            str_contains($joined, 'quota')
            || str_contains($joined, 'rate limit')
            || str_contains($joined, 'resource_exhausted')
            || str_contains($joined, 'resource exhausted')
            || str_contains($joined, 'billing')
        ) {
            return 'Gemini image quota exceeded for all configured API keys. '
                .'Enable billing in Google AI Studio, wait for the daily reset, '
                .'or add another key via GEMINI_API_KEYS. '
                .'See https://ai.google.dev/gemini-api/docs/rate-limits';
        }

        return "{$label} failed after {$attempt} attempt(s): ".$this->truncateError(implode(' | ', $unique), 420);
    }

    private function responseContainsInlineImage(Response $response): bool
    {
        $parts = data_get($response->json(), 'candidates.0.content.parts', []);

        if (! is_array($parts)) {
            return false;
        }

        foreach ($parts as $part) {
            if (! is_array($part)) {
                continue;
            }

            $inline = $part['inlineData'] ?? $part['inline_data'] ?? null;
            $data = is_array($inline) ? (string) ($inline['data'] ?? '') : '';

            if ($data !== '') {
                return true;
            }
        }

        return false;
    }

    private function isAuthFailure(int $status, string $body): bool
    {
        if (in_array($status, [401, 403], true)) {
            return true;
        }

        $haystack = strtolower($body);

        return str_contains($haystack, 'api key not valid')
            || str_contains($haystack, 'invalid api key')
            || str_contains($haystack, 'permission denied')
            || str_contains($haystack, 'api_key_invalid');
    }

    /**
     * Project/key billing or daily quota — remaining models on this key will not help.
     */
    private function isKeyLevelQuotaFailure(int $status, string $body): bool
    {
        if ($status !== 429) {
            return false;
        }

        $haystack = strtolower($body);

        return str_contains($haystack, 'check your plan and billing')
            || str_contains($haystack, 'billing details')
            || str_contains($haystack, 'exceeded your current quota')
            || str_contains($haystack, 'free_tier')
            || str_contains($haystack, 'limit: 0');
    }

    private function shouldTryNext(int $status, string $body): bool
    {
        if (in_array($status, [408, 429, 500, 502, 503, 504], true)) {
            return true;
        }

        // Model missing / not enabled for this project — try the next model.
        if ($status === 404) {
            return true;
        }

        $haystack = strtolower($body);

        return str_contains($haystack, 'resource_exhausted')
            || str_contains($haystack, 'rate limit')
            || str_contains($haystack, 'quota')
            || str_contains($haystack, 'unavailable')
            || str_contains($haystack, 'overloaded')
            || str_contains($haystack, 'model not found')
            || str_contains($haystack, 'is not found');
    }

    /**
     * @param  list<mixed>  $candidates
     * @return list<string>
     */
    private function uniqueModels(array $candidates, string $fallback): array
    {
        $models = [];

        foreach ($candidates as $model) {
            if (! is_string($model)) {
                continue;
            }

            $model = trim($model);

            if ($model === '' || in_array($model, $models, true)) {
                continue;
            }

            $models[] = $model;
        }

        return $models !== [] ? $models : [$fallback];
    }

    private function formatHttpError(string $label, int $status, string $body): string
    {
        $body = trim($body);

        if ($body === '') {
            return "{$label} error ({$status}).";
        }

        $decoded = json_decode($body, true);
        $message = is_array($decoded)
            ? (string) (data_get($decoded, 'error.message') ?: data_get($decoded, 'message') ?: '')
            : '';

        if ($message !== '') {
            return "{$label} error ({$status}): ".$this->truncateError($message);
        }

        return "{$label} error ({$status}): ".$this->truncateError($body);
    }

    private function truncateError(string $message, int $max = 280): string
    {
        $message = trim(preg_replace('/\s+/', ' ', $message) ?? $message);

        if (strlen($message) <= $max) {
            return $message;
        }

        return substr($message, 0, $max - 1).'…';
    }

    /**
     * Start an async Veo image-to-video generation via Gemini predictLongRunning.
     *
     * @return array{operation: string, model: string, api_key_index: int}
     */
    public function startVideoGeneration(string $prompt, string $imageBytes, string $imageMime): array
    {
        $keys = $this->apiKeys();
        if ($keys === []) {
            throw new RuntimeException('Gemini API key is not configured (GEMINI_API_KEY).');
        }

        $baseUrl = (string) config('gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta');
        $timeout = max(15, (int) config('gemini.video_timeout', 60));
        $models = $this->videoModels();
        $lastError = 'Gemini video generation failed.';

        $payload = [
            'instances' => [[
                'prompt' => $prompt,
                'image' => [
                    'bytesBase64Encoded' => base64_encode($imageBytes),
                    'mimeType' => $imageMime,
                ],
            ]],
            'parameters' => [
                'sampleCount' => 1,
            ],
        ];

        $triedModels = [];

        foreach ($models as $model) {
            $triedModels[$model] = true;
            $result = $this->tryStartVideoModel($baseUrl, $model, $keys, $payload, $timeout, $lastError);
            if ($result !== null) {
                return $result;
            }
        }

        // If configured model IDs returned 404/unavailable, auto-discover live predictLongRunning video models.
        $discoveredModels = $this->discoverVideoModels($baseUrl, $keys[0], $timeout);
        foreach ($discoveredModels as $discovered) {
            if (isset($triedModels[$discovered])) {
                continue;
            }

            $triedModels[$discovered] = true;
            $result = $this->tryStartVideoModel($baseUrl, $discovered, $keys, $payload, $timeout, $lastError);
            if ($result !== null) {
                return $result;
            }
        }

        if ($discoveredModels === [] && str_contains($lastError, '(404)')) {
            throw new RuntimeException(
                'No Veo video models are available on this Gemini API key (ListModels returned 0 predictLongRunning Veo models). Veo requires a paid/billing-enabled Gemini API key in Google AI Studio.'
            );
        }

        throw new RuntimeException($lastError);
    }

    /**
     * @param  list<string>  $keys
     * @param  array<string, mixed>  $payload
     * @return array{operation: string, model: string, api_key_index: int}|null
     */
    private function tryStartVideoModel(
        string $baseUrl,
        string $model,
        array $keys,
        array $payload,
        int $timeout,
        string &$lastError,
    ): ?array {
        foreach ($keys as $keyIndex => $apiKey) {
            $endpoint = "{$baseUrl}/models/{$model}:predictLongRunning";

            $response = Http::timeout($timeout)
                ->acceptJson()
                ->withHeaders(['x-goog-api-key' => $apiKey])
                ->post($endpoint, $payload);

            if ($response->successful()) {
                $operation = (string) ($response->json('name') ?? '');
                if ($operation === '') {
                    throw new RuntimeException("Gemini video ({$model}) returned no operation name.");
                }

                return [
                    'operation' => $operation,
                    'model' => $model,
                    'api_key_index' => $keyIndex,
                ];
            }

            $status = $response->status();
            $lastError = $this->formatHttpError("Gemini video ({$model})", $status, $response->body());

            if (in_array($status, [404, 429, 500, 503], true)) {
                continue;
            }

            throw new RuntimeException($lastError);
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private function discoverVideoModels(string $baseUrl, string $apiKey, int $timeout): array
    {
        $response = Http::timeout(min($timeout, 15))
            ->acceptJson()
            ->withHeaders(['x-goog-api-key' => $apiKey])
            ->get("{$baseUrl}/models", ['pageSize' => 100]);

        if (! $response->successful()) {
            return [];
        }

        $items = $response->json('models');
        if (! is_array($items)) {
            return [];
        }

        $fast = [];
        $other = [];

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            $methods = $item['supportedGenerationMethods'] ?? [];
            if (! is_array($methods) || ! in_array('predictLongRunning', $methods, true)) {
                continue;
            }

            $name = preg_replace('/^models\//', '', (string) ($item['name'] ?? '')) ?? '';
            $name = trim($name);
            if ($name === '' || ! str_contains(strtolower($name), 'veo')) {
                continue;
            }

            if (str_contains(strtolower($name), 'fast')) {
                $fast[] = $name;
            } else {
                $other[] = $name;
            }
        }

        return array_values(array_unique([...$fast, ...$other]));
    }

    /**
     * Poll a Veo long-running operation.
     *
     * @return array{done: bool, video_uri: ?string, video_bytes: ?string, error: ?string}
     */
    public function pollVideoOperation(string $operation, int $apiKeyIndex = 0): array
    {
        $keys = $this->apiKeys();
        $apiKey = $keys[$apiKeyIndex] ?? ($keys[0] ?? '');
        if ($apiKey === '') {
            throw new RuntimeException('Gemini API key is not configured (GEMINI_API_KEY).');
        }

        $baseUrl = (string) config('gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta');
        $timeout = max(15, (int) config('gemini.video_timeout', 60));
        $endpoint = "{$baseUrl}/".ltrim($operation, '/');

        $response = Http::timeout($timeout)
            ->acceptJson()
            ->withHeaders(['x-goog-api-key' => $apiKey])
            ->get($endpoint);

        if (! $response->successful()) {
            throw new RuntimeException($this->formatHttpError('Gemini video poll', $response->status(), $response->body()));
        }

        $json = $response->json();
        if (! is_array($json)) {
            throw new RuntimeException('Gemini video poll returned invalid JSON.');
        }

        if (! empty($json['error'])) {
            $msg = (string) (data_get($json, 'error.message') ?: 'Video generation failed.');

            return [
                'done' => true,
                'video_uri' => null,
                'video_bytes' => null,
                'error' => $this->truncateError($msg),
            ];
        }

        if (empty($json['done'])) {
            return [
                'done' => false,
                'video_uri' => null,
                'video_bytes' => null,
                'error' => null,
            ];
        }

        $videoUri = data_get($json, 'response.generateVideoResponse.generatedSamples.0.video.uri')
            ?? data_get($json, 'response.videos.0.uri');

        if (is_string($videoUri) && $videoUri !== '') {
            return [
                'done' => true,
                'video_uri' => $videoUri,
                'video_bytes' => null,
                'error' => null,
            ];
        }

        $base64 = data_get($json, 'response.generateVideoResponse.generatedSamples.0.video.bytesBase64Encoded')
            ?? data_get($json, 'response.videos.0.bytesBase64Encoded');

        if (is_string($base64) && $base64 !== '') {
            $decoded = base64_decode($base64, true);
            if ($decoded !== false && $decoded !== '') {
                return [
                    'done' => true,
                    'video_uri' => null,
                    'video_bytes' => $decoded,
                    'error' => null,
                ];
            }
        }

        $raiReasons = data_get($json, 'response.generateVideoResponse.raiMediaFilteredReasons');
        if (is_array($raiReasons) && $raiReasons !== []) {
            return [
                'done' => true,
                'video_uri' => null,
                'video_bytes' => null,
                'error' => 'Blocked by safety filter: '.$this->truncateError(implode('; ', array_map('strval', $raiReasons))),
            ];
        }

        return [
            'done' => true,
            'video_uri' => null,
            'video_bytes' => null,
            'error' => 'Gemini finished without returning a video.',
        ];
    }

    public function downloadVideoBytes(string $videoUri, int $apiKeyIndex = 0): string
    {
        $keys = $this->apiKeys();
        $apiKey = $keys[$apiKeyIndex] ?? ($keys[0] ?? '');
        if ($apiKey === '') {
            throw new RuntimeException('Gemini API key is not configured (GEMINI_API_KEY).');
        }

        $timeout = max(30, (int) config('gemini.video_timeout', 60));

        $response = Http::timeout($timeout)
            ->withOptions(['allow_redirects' => true])
            ->withHeaders(['x-goog-api-key' => $apiKey])
            ->get($videoUri);

        if (! $response->successful()) {
            throw new RuntimeException($this->formatHttpError('Gemini video download', $response->status(), $response->body()));
        }

        $bytes = $response->body();
        if ($bytes === '') {
            throw new RuntimeException('Downloaded video file was empty.');
        }

        return $bytes;
    }
}
