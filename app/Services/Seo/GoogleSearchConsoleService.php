<?php

namespace App\Services\Seo;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class GoogleSearchConsoleService
{
    public const CACHE_KEY = 'admin_seo_gsc_latest';

    public function siteUrl(): string
    {
        return trim((string) config('services.google.search_console_site_url', env('GOOGLE_SEARCH_CONSOLE_SITE_URL', '')));
    }

    public function credentialsPath(): string
    {
        $configured = trim((string) config('services.google.search_console_credentials', env('GOOGLE_SEARCH_CONSOLE_CREDENTIALS_PATH', '')));
        if ($configured !== '') {
            return str_starts_with($configured, DIRECTORY_SEPARATOR)
                ? $configured
                : base_path($configured);
        }

        return storage_path('app/google-search-console.json');
    }

    public function isConfigured(): bool
    {
        return $this->siteUrl() !== '' && is_file($this->credentialsPath());
    }

    /**
     * @return array<string, mixed>|null
     */
    public function cached(): ?array
    {
        $data = Cache::get(self::CACHE_KEY);

        return is_array($data) ? $data : null;
    }

    /**
     * Sync last N days of Search Console data and cache it.
     *
     * @return array<string, mixed>
     */
    public function sync(int $days = 28): array
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Google Search Console is not configured. Set GOOGLE_SEARCH_CONSOLE_SITE_URL and place the service account JSON at '.$this->credentialsPath().'.');
        }

        $token = $this->fetchAccessToken();
        $siteUrl = $this->siteUrl();
        $endpoint = 'https://www.googleapis.com/webmasters/v3/sites/'.rawurlencode($siteUrl).'/searchAnalytics/query';

        // Search Console data lags ~2 days behind today.
        $endDate = now()->subDays(2)->toDateString();
        $startDate = now()->subDays($days + 1)->toDateString();

        $totals = $this->query($endpoint, $token, [
            'startDate' => $startDate,
            'endDate' => $endDate,
            'rowLimit' => 1,
        ]);

        $queries = $this->query($endpoint, $token, [
            'startDate' => $startDate,
            'endDate' => $endDate,
            'dimensions' => ['query'],
            'rowLimit' => 15,
        ]);

        $pages = $this->query($endpoint, $token, [
            'startDate' => $startDate,
            'endDate' => $endDate,
            'dimensions' => ['page'],
            'rowLimit' => 15,
        ]);

        $totalRow = $totals['rows'][0] ?? null;

        $snapshot = [
            'site_url' => $siteUrl,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'synced_at' => now()->toDateTimeString(),
            'totals' => [
                'clicks' => (int) round((float) ($totalRow['clicks'] ?? 0)),
                'impressions' => (int) round((float) ($totalRow['impressions'] ?? 0)),
                'ctr' => round(((float) ($totalRow['ctr'] ?? 0)) * 100, 2),
                'position' => round((float) ($totalRow['position'] ?? 0), 1),
            ],
            'queries' => array_map(fn (array $row): array => [
                'query' => (string) ($row['keys'][0] ?? ''),
                'clicks' => (int) round((float) ($row['clicks'] ?? 0)),
                'impressions' => (int) round((float) ($row['impressions'] ?? 0)),
                'ctr' => round(((float) ($row['ctr'] ?? 0)) * 100, 2),
                'position' => round((float) ($row['position'] ?? 0), 1),
            ], $queries['rows'] ?? []),
            'pages' => array_map(fn (array $row): array => [
                'page' => (string) ($row['keys'][0] ?? ''),
                'clicks' => (int) round((float) ($row['clicks'] ?? 0)),
                'impressions' => (int) round((float) ($row['impressions'] ?? 0)),
                'ctr' => round(((float) ($row['ctr'] ?? 0)) * 100, 2),
                'position' => round((float) ($row['position'] ?? 0), 1),
            ], $pages['rows'] ?? []),
        ];

        Cache::forever(self::CACHE_KEY, $snapshot);

        return $snapshot;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function query(string $endpoint, string $accessToken, array $payload): array
    {
        $response = Http::withToken($accessToken)
            ->timeout(20)
            ->post($endpoint, $payload);

        if (! $response->successful()) {
            $message = (string) ($response->json('error.message') ?? ('HTTP '.$response->status()));
            throw new RuntimeException('Search Console API error: '.$message);
        }

        return (array) $response->json();
    }

    private function fetchAccessToken(): string
    {
        $raw = file_get_contents($this->credentialsPath());
        if ($raw === false) {
            throw new RuntimeException('Unable to read Google Search Console credentials file.');
        }

        $creds = json_decode($raw, true);
        if (! is_array($creds) || empty($creds['client_email']) || empty($creds['private_key'])) {
            throw new RuntimeException('Invalid Google service account JSON (missing client_email or private_key).');
        }

        $now = time();
        $header = $this->base64UrlEncode(json_encode(['alg' => 'RS256', 'typ' => 'JWT'], JSON_THROW_ON_ERROR));
        $claimSet = $this->base64UrlEncode(json_encode([
            'iss' => $creds['client_email'],
            'scope' => 'https://www.googleapis.com/auth/webmasters.readonly',
            'aud' => 'https://oauth2.googleapis.com/token',
            'iat' => $now,
            'exp' => $now + 3600,
        ], JSON_THROW_ON_ERROR));

        $signingInput = $header.'.'.$claimSet;
        $signature = '';
        $ok = openssl_sign($signingInput, $signature, (string) $creds['private_key'], OPENSSL_ALGO_SHA256);
        if (! $ok) {
            throw new RuntimeException('Failed to sign JWT with service account private key.');
        }

        $jwt = $signingInput.'.'.$this->base64UrlEncode($signature);

        $response = Http::asForm()
            ->timeout(15)
            ->post('https://oauth2.googleapis.com/token', [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $jwt,
            ]);

        if (! $response->successful() || empty($response->json('access_token'))) {
            $message = (string) ($response->json('error_description') ?? $response->json('error') ?? ('HTTP '.$response->status()));
            throw new RuntimeException('Google OAuth token exchange failed: '.$message);
        }

        return (string) $response->json('access_token');
    }

    private function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
