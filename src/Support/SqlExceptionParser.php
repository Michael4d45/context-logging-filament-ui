<?php

declare(strict_types=1);

namespace Michael4d45\ContextLoggingFilamentUi\Support;

final class SqlExceptionParser
{
    /**
     * @return array{sql: string, summary: string}|null
     */
    public static function extractFromMessage(string $text): ?array
    {
        if ($text === '') {
            return null;
        }

        $looksLikeDbError = preg_match('/SQLSTATE\[/i', $text)
            || preg_match('/\(SQL:/i', $text)
            || preg_match('/,\s*SQL:/i', $text);
        if (! $looksLikeDbError) {
            return null;
        }

        $marker = ', SQL: ';
        $idx = strrpos($text, $marker);
        if ($idx === false) {
            $marker = '(SQL: ';
            $idx = strrpos($text, $marker);
        }
        if ($idx === false) {
            return null;
        }

        $sql = substr($text, $idx + strlen($marker));

        if (preg_match('/,\s*Bindings:/i', $sql, $bindingsMatch, PREG_OFFSET_CAPTURE)) {
            $sql = substr($sql, 0, $bindingsMatch[0][1]);
        }

        $sql = self::stripExtraTrailingParens(trim($sql));
        if (! self::looksLikeSql($sql)) {
            return null;
        }

        $summary = trim(substr($text, 0, $idx));
        $summary = preg_replace('/\s*\(Connection:\s*[\s\S]*$/i', '', $summary) ?? $summary;
        $summary = trim($summary);
        if ($summary === '') {
            $summary = trim(substr($text, 0, min(160, strlen($text))));
        }

        return ['sql' => $sql, 'summary' => $summary];
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array{sql: string, summary: string}|null
     */
    public static function find(string $message, array $context): ?array
    {
        $candidates = [$message];

        foreach ($context as $value) {
            if (is_string($value)) {
                $candidates[] = $value;
                continue;
            }
            if (is_array($value)) {
                foreach (['message', 'exception', 'error', 'sql', 'SQL', 'query'] as $key) {
                    if (isset($value[$key]) && is_string($value[$key])) {
                        $candidates[] = $value[$key];
                    }
                }
            }
        }

        foreach ($candidates as $candidate) {
            $parsed = self::extractFromMessage($candidate);
            if ($parsed !== null) {
                return $parsed;
            }
        }

        return null;
    }

    private static function stripExtraTrailingParens(string $sql): string
    {
        $open = substr_count($sql, '(');
        $close = substr_count($sql, ')');

        $out = $sql;
        while (str_ends_with($out, ')') && $close > $open) {
            $out = rtrim(substr($out, 0, -1));
            $close--;
        }

        return $out;
    }

    private static function looksLikeSql(string $sql): bool
    {
        $trimmed = trim($sql);
        if ($trimmed === '') {
            return false;
        }

        if (preg_match('/^(select|insert|update|delete|with|replace|call|alter|create|drop|truncate|show|explain)\b/i', $trimmed)) {
            return true;
        }

        return preg_match('/`[\w]+`/', $trimmed) === 1
            || preg_match('/\b(into|from|set|values)\b/i', $trimmed) === 1;
    }
}
