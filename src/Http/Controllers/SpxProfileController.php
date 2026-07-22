<?php

declare(strict_types=1);

namespace Michael4d45\ContextLoggingFilamentUi\Http\Controllers;

use Michael4d45\ContextLoggingFilamentUi\Services\SpxReportClient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

final class SpxProfileController
{
    public function __construct(
        private readonly SpxReportClient $client,
    ) {}

    public function __invoke(Request $request, string $app, string $profileId): JsonResponse
    {
        $config = config("context-logging-filament-ui.apps.{$app}");
        if (! is_array($config)) {
            return response()->json(['message' => 'App not found'], 404);
        }

        if (! preg_match('/\Aspx-full-[A-Za-z0-9._-]+\z/', $profileId)) {
            return response()->json(['message' => 'Invalid SPX profile id'], 422);
        }

        $maxFrames = max(100, min(20_000, (int) $request->query('max_frames', 6000)));
        $minDuration = $request->query('min_duration_ms');
        $minDurationMs = is_numeric($minDuration)
            ? max(0.001, min(10_000, (float) $minDuration))
            : null;

        try {
            $profile = $this->client->get($config, $profileId, $maxFrames, $minDurationMs);
        } catch (ConnectionException $e) {
            return response()->json([
                'message' => 'SPX upstream is unreachable: '.$e->getMessage(),
            ], 502);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 502);
        }

        return response()
            ->json(['profile' => $profile])
            ->header('Cache-Control', 'private, max-age=300');
    }
}
