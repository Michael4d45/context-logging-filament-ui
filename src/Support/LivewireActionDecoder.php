<?php

declare(strict_types=1);

namespace Michael4d45\ContextLoggingFilamentUi\Support;

/**
 * Decode and summarize Livewire action payloads from wide-event request context.
 */
final class LivewireActionDecoder
{
    /**
     * @param  array<string, mixed>|null  $detail
     * @return list<array{component: string, method: ?string, action: ?string}>
     */
    public static function targets(?array $detail): array
    {
        if ($detail === null || ! preg_match('#(?:^|/)livewire(?:-[^/]+)?/update$#', (string) ($detail['route'] ?? ''))) {
            return [];
        }

        $timeline = is_array($detail['timeline'] ?? null) ? $detail['timeline'] : [];
        $requestEvent = null;
        foreach ($timeline as $event) {
            if (is_array($event) && ($event['message'] ?? null) === 'Incoming Request') {
                $requestEvent = $event;
                break;
            }
        }

        if (! is_array($requestEvent)) {
            return [];
        }

        $context = is_array($requestEvent['context'] ?? null) ? $requestEvent['context'] : [];

        $normalized = [];
        if (is_array($context['livewire_actions'] ?? null)) {
            foreach ($context['livewire_actions'] as $value) {
                if (! is_array($value)) {
                    continue;
                }
                $component = (string) ($value['component'] ?? '');
                if ($component === '' || ! str_starts_with($component, 'App\\')) {
                    continue;
                }
                $method = isset($value['method']) && is_string($value['method']) ? $value['method'] : null;
                $rawAction = isset($value['action']) && is_string($value['action']) ? $value['action'] : null;
                $normalized[] = [
                    'component' => $component,
                    'method' => $method,
                    'action' => self::summarizeAction($method, $rawAction !== null ? [$rawAction] : []),
                ];
            }
        }

        if ($normalized !== []) {
            return self::unique($normalized);
        }

        $body = $context['body'] ?? null;
        if (! is_array($body)) {
            return [];
        }

        $components = $body['components'] ?? null;
        if (! is_array($components)) {
            return [];
        }

        $fallback = [];
        foreach ($components as $payload) {
            if (! is_array($payload)) {
                continue;
            }

            $snapshot = null;
            if (isset($payload['snapshot'])) {
                if (is_string($payload['snapshot'])) {
                    try {
                        $decoded = json_decode($payload['snapshot'], true, 512, JSON_THROW_ON_ERROR);
                        $snapshot = is_array($decoded) ? $decoded : null;
                    } catch (\JsonException) {
                        $snapshot = null;
                    }
                } elseif (is_array($payload['snapshot'])) {
                    $snapshot = $payload['snapshot'];
                }
            }

            $memo = is_array($snapshot['memo'] ?? null) ? $snapshot['memo'] : null;
            $component = is_string($memo['name'] ?? null) ? $memo['name'] : '';
            if ($component === '' || ! str_starts_with($component, 'App\\')) {
                continue;
            }

            $calls = is_array($payload['calls'] ?? null) ? $payload['calls'] : [];
            $usableCalls = [];
            foreach ($calls as $call) {
                if (! is_array($call) || ! isset($call['method']) || ! is_string($call['method'])) {
                    continue;
                }
                if (str_starts_with($call['method'], 'Over ')) {
                    continue;
                }
                $usableCalls[] = $call;
            }

            if ($usableCalls === []) {
                $fallback[] = ['component' => $component, 'method' => null, 'action' => null];
                continue;
            }

            foreach ($usableCalls as $call) {
                $method = (string) $call['method'];
                $params = is_array($call['params'] ?? null) ? $call['params'] : [];
                $fallback[] = [
                    'component' => $component,
                    'method' => $method,
                    'action' => self::summarizeAction($method, $params),
                ];
            }
        }

        return self::unique($fallback);
    }

    /**
     * @param  list<mixed>  $params
     */
    public static function summarizeAction(?string $method, array $params): ?string
    {
        if ($params === []) {
            return null;
        }

        $first = $params[0];
        if (is_array($first)) {
            return self::summarizeDecodedPayload($method, $first);
        }

        if (! is_string($first) && ! is_int($first) && ! is_float($first) && ! is_bool($first)) {
            return null;
        }

        $value = trim((string) $first);
        if ($value === '') {
            return null;
        }
        if (self::isHumanLabel($value)) {
            return $value;
        }

        $decoded = self::decodePayload($value);

        return $decoded !== null ? self::summarizeDecodedPayload($method, $decoded) : null;
    }

    /**
     * @param  array<string, mixed>|list<mixed>  $data
     */
    private static function summarizeDecodedPayload(?string $method, array $data): ?string
    {
        if (array_is_list($data)) {
            $first = $data[0] ?? null;

            return is_string($first) && self::isHumanLabel($first) ? $first : null;
        }

        $nestedData = $data['data'] ?? null;
        $forMountList = is_array($nestedData) && is_array($nestedData['forMount'] ?? null)
            ? $nestedData['forMount']
            : null;
        $forMount = is_array($forMountList[0] ?? null) ? $forMountList[0] : null;

        if ($forMount !== null) {
            $ownerRecord = is_array($forMount['ownerRecord'] ?? null) ? $forMount['ownerRecord'] : null;
            $owner = is_array($ownerRecord[1] ?? null) ? $ownerRecord[1] : null;
            if (is_string($owner['class'] ?? null)) {
                $short = class_basename($owner['class']);
                $key = $owner['key'] ?? null;

                return is_string($key) || is_int($key) ? "{$short}#{$key}" : $short;
            }
            if (is_string($forMount['pageClass'] ?? null)) {
                return class_basename($forMount['pageClass']);
            }
        }

        foreach (['name', 'action', 'label', 'event'] as $key) {
            $candidate = $data[$key] ?? null;
            if (is_string($candidate) && self::isHumanLabel($candidate)) {
                return $candidate;
            }
        }

        if (isset($data[0]) && is_string($data[0]) && self::isHumanLabel($data[0])) {
            return $data[0];
        }

        if ($method !== null && str_starts_with($method, '__')) {
            return null;
        }

        return null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function decodePayload(string $value): ?array
    {
        if (str_starts_with($value, '{') || str_starts_with($value, '[')) {
            try {
                $decoded = json_decode($value, true, 512, JSON_THROW_ON_ERROR);

                return is_array($decoded) ? $decoded : null;
            } catch (\JsonException) {
                return null;
            }
        }

        if (strlen($value) < 16 || ! preg_match('/^[A-Za-z0-9+\/_-]+=*$/', $value)) {
            return null;
        }

        $normalized = strtr($value, '-_', '+/');
        $json = base64_decode($normalized, true);
        if ($json === false) {
            return null;
        }

        try {
            $decoded = json_decode($json, true, 512, JSON_THROW_ON_ERROR);

            return is_array($decoded) ? $decoded : null;
        } catch (\JsonException) {
            return null;
        }
    }

    private static function isHumanLabel(string $value): bool
    {
        $length = strlen($value);
        if ($length === 0 || $length > 80) {
            return false;
        }
        if ($length > 24 && preg_match('/^[A-Za-z0-9+\/_-]+=*$/', $value)) {
            return false;
        }
        if ($value[0] === '{' || $value[0] === '[') {
            return false;
        }

        return preg_match('/^[\w\s.\-:\/#]+$/u', $value) === 1;
    }

    /**
     * @param  list<array{component: string, method: ?string, action: ?string}>  $actions
     * @return list<array{component: string, method: ?string, action: ?string}>
     */
    private static function unique(array $actions): array
    {
        $seen = [];
        $out = [];
        foreach ($actions as $action) {
            $key = $action['component']."\0".($action['method'] ?? '')."\0".($action['action'] ?? '');
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $out[] = $action;
        }

        return $out;
    }
}
