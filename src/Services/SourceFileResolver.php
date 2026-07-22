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
        $line = $requestedLine;
        $method = null;
        $resolved = null;
        $meta = [];

        if ($symbol !== null && $symbol !== '') {
            [$resolved, $method] = $this->resolveAppSymbol($root, $symbol);
        } elseif ($requestedPath !== null && $requestedPath !== '') {
            [$path, $pathLine] = $this->splitPathAndLine($requestedPath);
            $line ??= $pathLine;
            $resolved = $this->resolvePath($root, $containerRoot, $path);

            if (str_contains(str_replace('\\', '/', $resolved), '/storage/framework/views/')) {
                $compiledPath = $resolved;
                $bladePath = $this->compiledBladeSource($compiledPath);
                if ($bladePath !== null) {
                    $bladeResolved = $this->resolvePath($root, $containerRoot, $bladePath);
                    $meta['compiled_path'] = $this->displayPath($root, $compiledPath);
                    $meta['blade_path'] = $this->displayPath($root, $bladeResolved);
                    $resolved = $bladeResolved;
                    $line = 1;
                }

                if ($relatedSymbol !== null && $relatedSymbol !== '') {
                    try {
                        [$relatedPath, $relatedMethod] = $this->resolveAppSymbol($root, $relatedSymbol);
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

        $this->assertWithinRoot($root, $resolved);

        return [
            'root' => $root,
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

    private function resolvePath(string $root, string $containerRoot, string $path): string
    {
        $path = str_replace('\\', '/', trim($path));
        if ($containerRoot !== '' && ($path === $containerRoot || str_starts_with($path, $containerRoot.'/'))) {
            $path = $root.substr($path, strlen($containerRoot));
        } elseif (! str_starts_with($path, '/')) {
            $path = $root.'/'.ltrim($path, '/');
        }

        $resolved = realpath($path);
        if ($resolved === false || ! is_file($resolved)) {
            throw new RuntimeException("Source file not found: {$path}");
        }

        $this->assertWithinRoot($root, $resolved);

        return $resolved;
    }

    /**
     * @return array{string, string|null}
     */
    private function resolveAppSymbol(string $root, string $symbol): array
    {
        $symbol = ltrim($symbol, '\\');
        [$class, $methodPart] = array_pad(explode('::', $symbol, 2), 2, null);
        if (! str_starts_with($class, 'App\\')) {
            throw new RuntimeException("Only App\\ symbols can be resolved: {$class}");
        }

        $relative = 'app/'.str_replace('\\', '/', substr($class, 4)).'.php';
        $resolved = realpath($root.'/'.$relative);
        if ($resolved === false || ! is_file($resolved)) {
            throw new RuntimeException("Application class source not found: {$relative}");
        }

        $method = null;
        if (is_string($methodPart) && preg_match('/\A([A-Za-z_][A-Za-z0-9_]*)/', $methodPart, $matches)) {
            $method = $matches[1];
        }

        return [$resolved, $method];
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

    private function assertWithinRoot(string $root, string $path): void
    {
        if ($path !== $root && ! str_starts_with($path, $root.DIRECTORY_SEPARATOR)) {
            throw new RuntimeException('Source path is outside the configured application root');
        }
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
