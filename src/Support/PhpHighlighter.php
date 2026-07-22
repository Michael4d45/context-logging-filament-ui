<?php

declare(strict_types=1);

namespace Michael4d45\ContextLoggingFilamentUi\Support;

/**
 * Lightweight PHP syntax highlighter (ported from the React explorer).
 */
final class PhpHighlighter
{
    /** @var array<string, string> */
    private const CLASSES = [
        'keyword' => 'text-sky-300',
        'string' => 'text-emerald-300',
        'comment' => 'text-zinc-500 italic',
        'variable' => 'text-amber-300',
        'number' => 'text-cyan-300',
        'function' => 'text-violet-300',
        'type' => 'text-teal-300',
        'tag' => 'text-pink-300',
        'operator' => 'text-zinc-400',
    ];

    /** @var list<string> */
    private const KEYWORDS = [
        'abstract', 'and', 'array', 'as', 'break', 'callable', 'case', 'catch', 'class', 'clone',
        'const', 'continue', 'declare', 'default', 'die', 'do', 'echo', 'else', 'elseif', 'empty',
        'enddeclare', 'endfor', 'endforeach', 'endif', 'endswitch', 'endwhile', 'enum', 'eval',
        'exit', 'extends', 'final', 'finally', 'fn', 'for', 'foreach', 'function', 'global', 'goto',
        'if', 'implements', 'include', 'include_once', 'instanceof', 'insteadof', 'interface',
        'isset', 'list', 'match', 'namespace', 'new', 'or', 'print', 'private', 'protected',
        'public', 'readonly', 'require', 'require_once', 'return', 'static', 'switch', 'throw',
        'trait', 'try', 'unset', 'use', 'var', 'while', 'xor', 'yield', 'from', 'true', 'false',
        'null', 'self', 'parent', 'mixed', 'void', 'never', 'int', 'float', 'string', 'bool',
        'iterable', 'object',
    ];

    /** @var list<string> */
    private const OPS3 = ['===', '!==', '<=>', '<<=', '>>=', '**=', '??=', '...'];

    /** @var list<string> */
    private const OPS2 = [
        '==', '!=', '<=', '>=', '&&', '||', '??', '->', '=>', '::', '++', '--', '<<', '>>', '**',
        '+=', '-=', '*=', '/=', '.=', '%=', '&=', '|=', '^=',
    ];

    public static function highlight(string $source): string
    {
        $tokens = self::tokenize($source);
        $html = '';
        foreach ($tokens as $token) {
            $text = e($token['text']);
            $kind = $token['kind'];
            if ($kind === 'plain' || ! isset(self::CLASSES[$kind])) {
                $html .= $text;
            } else {
                $html .= '<span class="'.self::CLASSES[$kind].'">'.$text.'</span>';
            }
        }

        return $html;
    }

    /**
     * @return list<array{kind: string, text: string}>
     */
    private static function tokenize(string $src): array
    {
        $tokens = [];
        $i = 0;
        $len = strlen($src);
        $keywords = array_fill_keys(self::KEYWORDS, true);

        $push = function (string $kind, string $text) use (&$tokens): void {
            if ($text === '') {
                return;
            }
            $last = $tokens[array_key_last($tokens)] ?? null;
            if ($last !== null && $last['kind'] === $kind) {
                $tokens[array_key_last($tokens)]['text'] .= $text;

                return;
            }
            $tokens[] = ['kind' => $kind, 'text' => $text];
        };

        while ($i < $len) {
            $ch = $src[$i];

            if (substr($src, $i, 5) === '<?php' || substr($src, $i, 3) === '<?=') {
                $n = substr($src, $i, 5) === '<?php' ? 5 : 3;
                $push('tag', substr($src, $i, $n));
                $i += $n;
                continue;
            }
            if (substr($src, $i, 2) === '?>') {
                $push('tag', '?>');
                $i += 2;
                continue;
            }

            if (substr($src, $i, 2) === '//' || $ch === '#') {
                $end = strpos($src, "\n", $i);
                $end = $end === false ? $len : $end;
                $push('comment', substr($src, $i, $end - $i));
                $i = $end;
                continue;
            }

            if (substr($src, $i, 2) === '/*') {
                $end = strpos($src, '*/', $i + 2);
                $end = $end === false ? $len : $end + 2;
                $push('comment', substr($src, $i, $end - $i));
                $i = $end;
                continue;
            }

            if ($ch === "'" || $ch === '"') {
                $quote = $ch;
                $j = $i + 1;
                while ($j < $len) {
                    if ($src[$j] === '\\') {
                        $j += 2;
                        continue;
                    }
                    if ($src[$j] === $quote) {
                        $j++;
                        break;
                    }
                    $j++;
                }
                $push('string', substr($src, $i, $j - $i));
                $i = $j;
                continue;
            }

            if ($ch === '$' && $i + 1 < $len && self::isIdentStart($src[$i + 1])) {
                $j = $i + 1;
                while ($j < $len && self::isIdent($src[$j])) {
                    $j++;
                }
                $push('variable', substr($src, $i, $j - $i));
                $i = $j;
                continue;
            }

            if (ctype_digit($ch) || ($ch === '.' && $i + 1 < $len && ctype_digit($src[$i + 1]))) {
                $j = $i + 1;
                while ($j < $len && preg_match('/[0-9a-fA-FxXbBeE._]/', $src[$j])) {
                    $j++;
                }
                $push('number', substr($src, $i, $j - $i));
                $i = $j;
                continue;
            }

            if (self::isIdentStart($ch)) {
                $j = $i + 1;
                while ($j < $len && self::isIdent($src[$j])) {
                    $j++;
                }
                $word = substr($src, $i, $j - $i);
                $lower = strtolower($word);
                $k = $j;
                while ($k < $len && ($src[$k] === ' ' || $src[$k] === "\t")) {
                    $k++;
                }
                $next = $k < $len ? $src[$k] : '';
                if (isset($keywords[$lower])) {
                    $push('keyword', $word);
                } elseif ($next === '(') {
                    $push('function', $word);
                } elseif (preg_match('/^[A-Z]/', $word)) {
                    $push('type', $word);
                } else {
                    $push('plain', $word);
                }
                $i = $j;
                continue;
            }

            $three = substr($src, $i, 3);
            $two = substr($src, $i, 2);
            if (in_array($three, self::OPS3, true)) {
                $push('operator', $three);
                $i += 3;
                continue;
            }
            if (in_array($two, self::OPS2, true)) {
                $push('operator', $two);
                $i += 2;
                continue;
            }
            if (str_contains('=+-*/%<>!&|^~.?@', $ch)) {
                $push('operator', $ch);
                $i++;
                continue;
            }

            $push('plain', $ch);
            $i++;
        }

        return $tokens;
    }

    private static function isIdentStart(string $ch): bool
    {
        return (bool) preg_match('/[A-Za-z_\x80-\xff]/', $ch);
    }

    private static function isIdent(string $ch): bool
    {
        return (bool) preg_match('/[A-Za-z0-9_\x80-\xff]/', $ch);
    }
}
