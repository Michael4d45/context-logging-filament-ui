<?php

declare(strict_types=1);

namespace Michael4d45\ContextLoggingFilamentUi\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Http;

/**
 * Same-origin bridge for embedding SPX in the explorer iframe.
 *
 * Cross-origin iframes break SPX because its JS fetches use credentials:
 * "same-origin" and rely on an SPX_KEY cookie — blocked as a third-party
 * cookie when the explorer host differs from the app host.
 */
class SpxBridgeController
{
    public function __invoke(Request $request, string $app): Response
    {
        $config = config("context-logging-filament-ui.apps.{$app}");
        if (! is_array($config)) {
            abort(404, 'App not found');
        }

        $base = rtrim((string) ($config['spx_base_url'] ?? ''), '/');
        if ($base === '') {
            abort(404, 'SPX base URL not configured for this app');
        }

        $httpKey = (string) ($config['spx_http_key'] ?? 'dev');
        $query = $request->query();
        if (! isset($query['SPX_KEY']) || $query['SPX_KEY'] === '') {
            $query['SPX_KEY'] = $httpKey;
        }
        if (! isset($query['SPX_UI_URI']) || $query['SPX_UI_URI'] === '') {
            $query['SPX_UI_URI'] = '/';
        }

        $upstream = $base.'/?'.http_build_query($query);

        try {
            $upstreamResponse = Http::withHeaders([
                'Accept' => $request->header('Accept', '*/*'),
                'Cookie' => 'SPX_KEY='.$httpKey,
            ])
                ->timeout(60)
                ->withOptions(['stream' => false])
                ->get($upstream);
        } catch (\Throwable $e) {
            abort(502, 'SPX upstream unreachable: '.$e->getMessage());
        }

        $contentType = $upstreamResponse->header('Content-Type') ?: 'text/html; charset=utf-8';
        $body = $upstreamResponse->body();

        $response = response($body, $upstreamResponse->status())
            ->header('Content-Type', $contentType)
            ->header('Cache-Control', 'no-store');

        // First-party cookie so SPX's credentialed relative fetches keep working
        // after it rewrites the query string (dropping SPX_KEY). Path follows the
        // panel-mounted bridge URL (e.g. /admin/context-logging-filament-ui/.../spx-bridge).
        $response->headers->setCookie(cookie(
            name: 'SPX_KEY',
            value: $httpKey,
            minutes: 60 * 24,
            path: '/'.$request->path(),
            secure: $request->secure(),
            httpOnly: false,
            sameSite: 'Lax',
        ));

        return $response;
    }
}
