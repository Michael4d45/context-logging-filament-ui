<?php

declare(strict_types=1);

namespace Michael4d45\ContextLoggingFilamentUi\Services;

use RuntimeException;

final class SourceFileResolver
{
    /**
     * @param  array<string, mixed>  $appConfig
     * @return array<string, mixed>
     */
    public function resolve(
        array $appConfig,
        ?string $requestedPath,
        ?string $symbol,
        ?string $relatedSymbol,
        ?int $requestedLine,
        ?string $search = null,
    ): array {
        $location = $this->resolveLocation(
            $appConfig,
            $requestedPath,
            $symbol,
            $relatedSymbol,
            $requestedLine,
        );

        $root = $location['root'];
        $resolved = $location['resolved'];
        $line = $location['line'];
        $method = $location['method'];
        $meta = $location['meta'];

        $lines = file($resolved, FILE_IGNORE_NEW_LINES);
        if ($lines === false) {
            throw new RuntimeException('Unable to read source file');
        }

        if ($line === null && $method !== null) {
            $line = $this->findMethodLine($lines, $method);
        }
        if ($line === null && $search !== null && $search !== '') {
            $line = $this->findTextLine($lines, $search);
        }
        if ($line === null && $symbol !== null) {
            $line = $this->findClassLine($lines, pathinfo($resolved, PATHINFO_FILENAME));
        }
        if ($line === null && isset($meta['related_symbol'])) {
            $line = $this->findClassLine($lines, pathinfo($resolved, PATHINFO_FILENAME));
        }
        $line ??= 1;
        $line = max(1, min(max(1, count($lines)), $line));
        $startLine = max(1, $line - 45);
        $endLine = min(count($lines), max($line + 75, $startLine + 119));

        $excerpt = [];
        for ($number = $startLine; $number <= $endLine; $number++) {
            $excerpt[] = [
                'number' => $number,
                'text' => $lines[$number - 1] ?? '',
            ];
        }

        return [
            'root_path' => $root,
            'path' => $resolved,
            'display_path' => $this->displayPath($root, $resolved),
            'line' => $line,
            'start_line' => $startLine,
            'end_line' => $endLine,
            'total_lines' => count($lines),
            'language' => $this->languageFor($resolved),
            'lines' => $excerpt,
            'meta' => $meta,
        ];
    }

    /**
     * Whether the request would resolve to a readable source file (no excerpt I/O).
     *
     * @param  array<string, mixed>  $appConfig
     */
    public function exists(
        array $appConfig,
        ?string $requestedPath,
        ?string $symbol,
        ?string $relatedSymbol = null,
        ?int $requestedLine = null,
    ): bool {
        try {
            $this->resolveLocation(
                $appConfig,
                $requestedPath,
                $symbol,
                $relatedSymbol,
                $requestedLine,
            );

            return true;
        } catch (RuntimeException) {
            return false;
        }
    }

    /**
     * @param  array<string, mixed>  $appConfig
     * @return array{
     *     root: string,
     *     resolved: string,
     *     line: int|null,
     *     method: string|null,
     *     meta: array<string, mixed>
     * }
     */
    private function resolveLocation(
        array $appConfig,
        ?string $requestedPath,
        ?string $symbol,
        ?string $relatedSymbol,
        ?int $requestedLine,
    ): array {
        $root = realpath((string) ($appConfig['root_path'] ?? ''));
        if ($root === false || ! is_dir($root)) {
            throw new RuntimeException('Application source root is not configured or readable');
        }

        $containerRoot = rtrim((string) ($appConfig['container_root'] ?? '/var/www/html'), '/');
        $pathMappings = $this->normalizePathMappings($appConfig['path_mappings'] ?? []);
        $allowedRoots = $this->allowedRoots($root, $pathMappings);
        $line = $requestedLine;
        $method = null;
        $resolved = null;
        $meta = [];

        if ($symbol !== null && $symbol !== '') {
            [$resolved, $method] = $this->resolveSymbol($root, $containerRoot, $pathMappings, $allowedRoots, $symbol);
        } elseif ($requestedPath !== null && $requestedPath !== '') {
            [$path, $pathLine] = $this->splitPathAndLine($requestedPath);
            $line ??= $pathLine;
            $resolved = $this->resolvePath($root, $containerRoot, $pathMappings, $allowedRoots, $path);

            if (str_contains(str_replace('\\', '/', $resolved), '/storage/framework/views/')) {
                $compiledPath = $resolved;
                $bladePath = $this->compiledBladeSource($compiledPath);
                if ($bladePath !== null) {
                    $bladeResolved = $this->resolvePath($root, $containerRoot, $pathMappings, $allowedRoots, $bladePath);
                    $meta['compiled_path'] = $this->displayPath($root, $compiledPath);
                    $meta['blade_path'] = $this->displayPath($root, $bladeResolved);
                    $resolved = $bladeResolved;
                    $line = 1;
                }

                if ($relatedSymbol !== null && $relatedSymbol !== '') {
                    try {
                        [$relatedPath, $relatedMethod] = $this->resolveSymbol($root, $containerRoot, $pathMappings, $allowedRoots, $relatedSymbol);
                        $meta['related_symbol'] = $relatedSymbol;
                        $resolved = $relatedPath;
                        $method = $relatedMethod;
                        $line = null;
                    } catch (RuntimeException) {
                        // The original Blade source remains a useful fallback.
                    }
                }
            }
        }

        if ($resolved === null) {
            throw new RuntimeException('No source path or application symbol was provided');
        }

        $displayRoot = $this->displayRoot($allowedRoots, $resolved);

        return [
            'root' => $displayRoot,
            'resolved' => $resolved,
            'line' => $line,
            'method' => $method,
            'meta' => $meta,
        ];
    }

    /**
     * @return array{string, int|null}
     */
    private function splitPathAndLine(string $value): array
    {
        if (preg_match('/\A(.+):(\d+)\z/', trim($value), $matches)) {
            return [$matches[1], (int) $matches[2]];
        }

        return [trim($value), null];
    }

    /**
     * @param  array<string, string>  $pathMappings
     * @param  list<string>  $allowedRoots
     */
    private function resolvePath(
        string $root,
        string $containerRoot,
        array $pathMappings,
        array $allowedRoots,
        string $path,
    ): string {
        $path = str_replace('\\', '/', trim($path));
        $mappedPrefix = $this->longestMatchingPrefix($path, array_keys($pathMappings));

        if ($mappedPrefix !== null) {
            $path = rtrim($pathMappings[$mappedPrefix], '/').substr($path, strlen($mappedPrefix));
        } elseif ($containerRoot !== '' && ($path === $containerRoot || str_starts_with($path, $containerRoot.'/'))) {
            $path = $root.substr($path, strlen($containerRoot));
        } elseif (! str_starts_with($path, '/')) {
            $path = $root.'/'.ltrim($path, '/');
        }

        $resolved = realpath($path);
        if ($resolved === false || ! is_file($resolved)) {
            throw new RuntimeException("Source file not found: {$path}");
        }

        $this->assertWithinAllowedRoots($allowedRoots, $resolved);

        return $resolved;
    }

    /**
     * @return array{string, string|null}
     */
    /**
     * @param  array<string, string>  $pathMappings
     * @param  list<string>  $allowedRoots
     * @return array{string, string|null}
     */
    private function resolveSymbol(
        string $root,
        string $containerRoot,
        array $pathMappings,
        array $allowedRoots,
        string $symbol,
    ): array {
        $symbol = ltrim($symbol, '\\');
        [$class, $methodPart] = array_pad(explode('::', $symbol, 2), 2, null);
        if (! is_string($class) || $class === '' || ! str_contains($class, '\\')) {
            throw new RuntimeException("Invalid class symbol: {$symbol}");
        }

        $resolved = $this->locateClassFile($root, $containerRoot, $pathMappings, $allowedRoots, $class);
        if ($resolved === null) {
            throw new RuntimeException("Class source not found: {$class}");
        }

        $this->assertWithinAllowedRoots($allowedRoots, $resolved);

        $method = null;
        if (is_string($methodPart) && preg_match('/\A([A-Za-z_][A-Za-z0-9_]*)/', $methodPart, $matches)) {
            $method = $matches[1];
        }

        return [$resolved, $method];
    }

    /**
     * Resolve a class to a file via Composer classmap, then PSR-4, then App\ convention.
     */
    /**
     * @param  array<string, string>  $pathMappings
     * @param  list<string>  $allowedRoots
     */
    private function locateClassFile(
        string $root,
        string $containerRoot,
        array $pathMappings,
        array $allowedRoots,
        string $class,
    ): ?string {
        $classmap = $this->composerMap($root, 'autoload_classmap.php');
        if (isset($classmap[$class]) && is_string($classmap[$class])) {
            try {
                return $this->resolvePath($root, $containerRoot, $pathMappings, $allowedRoots, $classmap[$class]);
            } catch (RuntimeException) {
                // Fall through to PSR-4 / App convention.
            }
        }

        $psr4 = $this->composerMap($root, 'autoload_psr4.php');
        if ($psr4 !== []) {
            $prefixes = array_keys($psr4);
            usort($prefixes, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));
            foreach ($prefixes as $prefix) {
                if (! str_starts_with($class, $prefix)) {
                    continue;
                }
                $relative = str_replace('\\', '/', substr($class, strlen($prefix))).'.php';
                $dirs = $psr4[$prefix] ?? [];
                if (! is_array($dirs)) {
                    continue;
                }
                foreach ($dirs as $dir) {
                    if (! is_string($dir) || $dir === '') {
                        continue;
                    }
                    try {
                        return $this->resolvePath(
                            $root,
                            $containerRoot,
                            $pathMappings,
                            $allowedRoots,
                            rtrim($dir, '/\\').'/'.$relative,
                        );
                    } catch (RuntimeException) {
                        continue;
                    }
                }
            }
        }

        if (str_starts_with($class, 'App\\')) {
            $relative = 'app/'.str_replace('\\', '/', substr($class, 4)).'.php';
            try {
                return $this->resolvePath($root, $containerRoot, $pathMappings, $allowedRoots, $relative);
            } catch (RuntimeException) {
                return null;
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private function composerMap(string $root, string $filename): array
    {
        $path = $root.'/vendor/composer/'.$filename;
        if (! is_file($path)) {
            return [];
        }

        /** @var mixed $map */
        $map = require $path;

        return is_array($map) ? $map : [];
    }

    private function compiledBladeSource(string $compiledPath): ?string
    {
        $contents = file_get_contents($compiledPath);
        if ($contents === false) {
            return null;
        }

        if (! preg_match('/\/\*\*PATH\s+(.+?)\s+ENDPATH\*\*\//s', $contents, $matches)) {
            return null;
        }

        return trim($matches[1]);
    }

    /**
     * @param  list<string>  $lines
     */
    private function findMethodLine(array $lines, string $method): ?int
    {
        $pattern = '/\bfunction\s+'.preg_quote($method, '/').'\s*\(/';
        foreach ($lines as $index => $line) {
            if (preg_match($pattern, $line)) {
                return $index + 1;
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $lines
     */
    private function findClassLine(array $lines, string $class): ?int
    {
        $pattern = '/\b(?:class|trait|interface|enum)\s+'.preg_quote($class, '/').'\b/';
        foreach ($lines as $index => $line) {
            if (preg_match($pattern, $line)) {
                return $index + 1;
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $lines
     */
    private function findTextLine(array $lines, string $search): ?int
    {
        foreach ($lines as $index => $line) {
            if (str_contains($line, $search)) {
                return $index + 1;
            }
        }

        return null;
    }

    /**
     * @param  mixed  $pathMappings
     * @return array<string, string>
     */
    private function normalizePathMappings(mixed $pathMappings): array
    {
        if (! is_array($pathMappings)) {
            return [];
        }

        $normalized = [];
        foreach ($pathMappings as $containerPrefix => $hostPath) {
            if (! is_string($containerPrefix) || ! is_string($hostPath) || $hostPath === '') {
                continue;
            }

            $containerPrefix = rtrim(str_replace('\\', '/', trim($containerPrefix)), '/');
            if ($containerPrefix === '') {
                continue;
            }

            $resolvedHost = realpath($hostPath);
            if ($resolvedHost === false || ! is_dir($resolvedHost)) {
                continue;
            }

            $normalized[$containerPrefix] = $resolvedHost;
        }

        uksort(
            $normalized,
            static fn (string $a, string $b): int => strlen($b) <=> strlen($a),
        );

        return $normalized;
    }

    /**
     * @param  array<string, string>  $pathMappings
     * @return list<string>
     */
    private function allowedRoots(string $root, array $pathMappings): array
    {
        $roots = [$root];

        foreach ($pathMappings as $hostPath) {
            if (! in_array($hostPath, $roots, true)) {
                $roots[] = $hostPath;
            }
        }

        return $roots;
    }

    /**
     * @param  list<string>  $allowedRoots
     */
    private function assertWithinAllowedRoots(array $allowedRoots, string $path): void
    {
        foreach ($allowedRoots as $root) {
            if ($path === $root || str_starts_with($path, $root.DIRECTORY_SEPARATOR)) {
                return;
            }
        }

        throw new RuntimeException('Source path is outside the configured application root');
    }

    /**
     * @param  list<string>  $allowedRoots
     */
    private function displayRoot(array $allowedRoots, string $path): string
    {
        foreach ($allowedRoots as $root) {
            if ($path === $root || str_starts_with($path, $root.DIRECTORY_SEPARATOR)) {
                return $root;
            }
        }

        return $allowedRoots[0];
    }

    /**
     * @param  list<string>  $prefixes
     */
    private function longestMatchingPrefix(string $path, array $prefixes): ?string
    {
        $matched = null;

        foreach ($prefixes as $prefix) {
            if ($path !== $prefix && ! str_starts_with($path, $prefix.'/')) {
                continue;
            }

            if ($matched === null || strlen($prefix) > strlen($matched)) {
                $matched = $prefix;
            }
        }

        return $matched;
    }

    private function displayPath(string $root, string $path): string
    {
        return $path === $root ? '.' : ltrim(substr($path, strlen($root)), DIRECTORY_SEPARATOR);
    }

    private function languageFor(string $path): string
    {
        return str_ends_with($path, '.blade.php') ? 'blade' : pathinfo($path, PATHINFO_EXTENSION);
    }
}
