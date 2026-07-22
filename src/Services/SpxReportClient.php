<?php

declare(strict_types=1);

namespace Michael4d45\ContextLoggingFilamentUi\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final class SpxReportClient
{
    public function __construct(
        private readonly SpxReportParser $parser,
    ) {}

    /**
     * @param  array<string, mixed>  $appConfig
     * @return array<string, mixed>
     *
     * @throws ConnectionException
     * @throws RuntimeException
     */
    public function get(
        array $appConfig,
        string $profileId,
        int $maxFrames = 6000,
        ?float $minDurationMs = null,
    ): array {
        $base = rtrim((string) ($appConfig['spx_base_url'] ?? ''), '/');
        if ($base === '') {
            throw new RuntimeException('SPX base URL is not configured');
        }

        $httpKey = (string) ($appConfig['spx_http_key'] ?? 'dev');
        $metadata = $this->request($base, $httpKey, '/data/reports/metadata/'.$profileId);
        $metadataData = $metadata->json();
        if (! is_array($metadataData)) {
            throw new RuntimeException('SPX returned invalid report metadata');
        }

        $report = $this->request($base, $httpKey, '/data/reports/get/'.$profileId)->body();
        $parsed = $this->parser->parse($report, $metadataData, $maxFrames, $minDurationMs);

        return [
            'profile_id' => $profileId,
            'vendor' => 'spx',
            'metadata' => [
                'method' => $metadataData['http_method'] ?? null,
                'uri' => $metadataData['http_request_uri'] ?? null,
                'host' => $metadataData['http_host'] ?? null,
                'called_function_count' => (int) ($metadataData['called_function_count'] ?? 0),
            ],
            ...$parsed,
        ];
    }

    private function request(string $base, string $httpKey, string $uiUri): \Illuminate\Http\Client\Response
    {
        $response = Http::withHeaders([
            'Accept' => '*/*',
            'Cookie' => 'SPX_KEY='.$httpKey,
        ])
            ->timeout(60)
            ->get($base.'/', [
                'SPX_KEY' => $httpKey,
                'SPX_UI_URI' => $uiUri,
            ]);

        if (! $response->successful()) {
            throw new RuntimeException("SPX upstream returned {$response->status()}");
        }

        return $response;
    }
}
