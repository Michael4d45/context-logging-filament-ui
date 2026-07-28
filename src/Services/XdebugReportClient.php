<?php

declare(strict_types=1);

namespace Michael4d45\ContextLoggingFilamentUi\Services;

use RuntimeException;

final class XdebugReportClient
{
    public function __construct(
        private readonly CachegrindReportParser $parser,
        private readonly XdebugProfilePathResolver $pathResolver,
    ) {}

    /**
     * @param  array<string, mixed>  $appConfig
     * @return array<string, mixed>
     */
    public function get(
        array $appConfig,
        string $profileId,
        ?string $loggedPath,
        int $maxFrames = 6000,
        ?float $minDurationMs = null,
    ): array {
        $resolvedPath = $this->pathResolver->resolve($appConfig, $loggedPath, $profileId);
        $report = file_get_contents($resolvedPath);
        if ($report === false || $report === '') {
            throw new RuntimeException('Unable to read cachegrind profile');
        }

        $parsed = $this->parser->parse($report, $maxFrames, $minDurationMs);
        $cmd = $this->commandFromReport($report);

        return [
            'profile_id' => $profileId,
            'vendor' => 'xdebug',
            'path' => $resolvedPath,
            'metadata' => [
                'method' => null,
                'uri' => $cmd,
                'host' => null,
                'called_function_count' => $parsed['recorded_call_count'],
            ],
            ...$parsed,
        ];
    }

    private function commandFromReport(string $report): ?string
    {
        if (preg_match('/\Acmd:\s*(.+)\z/m', $report, $matches)) {
            return trim($matches[1]) !== '' ? trim($matches[1]) : null;
        }

        return null;
    }
}
