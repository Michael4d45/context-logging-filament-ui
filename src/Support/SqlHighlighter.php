<?php

declare(strict_types=1);

namespace Michael4d45\ContextLoggingFilamentUi\Support;

final class SqlHighlighter
{
    private const KEYWORDS = '/\b(SELECT|INSERT|UPDATE|DELETE|FROM|WHERE|AND|OR|JOIN|LEFT|RIGHT|INNER|OUTER|ON|AS|ORDER BY|GROUP BY|LIMIT|OFFSET|SET|INTO|VALUES|NULL|NOT|IN|LIKE|BETWEEN|HAVING|DISTINCT|COUNT|SUM|AVG|MAX|MIN|CASE|WHEN|THEN|ELSE|END|UNION|EXISTS|IS|ASC|DESC)\b/i';

    public static function format(string $sql): string
    {
        $s = preg_replace('/\s+/', ' ', trim($sql)) ?? trim($sql);
        $s = preg_replace('/\b(SELECT|INSERT INTO|UPDATE|DELETE FROM|WITH)\b/i', "\n$1", $s) ?? $s;
        $s = preg_replace(
            '/\b(FROM|WHERE|AND|OR|JOIN|LEFT JOIN|RIGHT JOIN|INNER JOIN|OUTER JOIN|ORDER BY|GROUP BY|HAVING|LIMIT|OFFSET|SET|VALUES)\b/i',
            "\n$1",
            $s,
        ) ?? $s;

        return ltrim($s, "\n");
    }

    public static function highlight(string $sql): string
    {
        $formatted = self::format($sql);
        $html = '';
        $offset = 0;
        if (preg_match_all(self::KEYWORDS, $formatted, $matches, PREG_OFFSET_CAPTURE)) {
            foreach ($matches[0] as $match) {
                [$word, $pos] = $match;
                if ($pos > $offset) {
                    $html .= e(substr($formatted, $offset, $pos - $offset));
                }
                $html .= '<span class="font-semibold text-sky-300">'.e(strtoupper($word)).'</span>';
                $offset = $pos + strlen($word);
            }
        }
        if ($offset < strlen($formatted)) {
            $html .= e(substr($formatted, $offset));
        }

        return $html;
    }
}
