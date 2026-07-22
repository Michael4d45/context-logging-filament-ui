<?php

declare(strict_types=1);

namespace Michael4d45\ContextLoggingFilamentUi\Tests\Unit;

use Michael4d45\ContextLoggingFilamentUi\Services\SourceFileResolver;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;

final class SourceFileResolverTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir().'/context-source-'.bin2hex(random_bytes(6));
        mkdir($this->root.'/app/Livewire', 0777, true);
        mkdir($this->root.'/storage/framework/views', 0777, true);
        mkdir($this->root.'/vendor/example/views', 0777, true);

        file_put_contents(
            $this->root.'/app/Livewire/Orders.php',
            "<?php\n\nnamespace App\\Livewire;\n\nfinal class Orders\n{\n    public function table(): void {}\n}\n",
        );
        file_put_contents($this->root.'/vendor/example/views/orders.blade.php', '<div>Orders</div>');
        file_put_contents(
            $this->root.'/storage/framework/views/compiled.php',
            "<?php echo 'compiled'; ?>\n<?php /**PATH /var/www/html/vendor/example/views/orders.blade.php ENDPATH**/ ?>",
        );
    }

    protected function tearDown(): void
    {
        if (is_dir($this->root)) {
            $items = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($this->root, RecursiveDirectoryIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST,
            );
            foreach ($items as $item) {
                /** @var SplFileInfo $item */
                $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
            }
            rmdir($this->root);
        }
        parent::tearDown();
    }

    public function test_it_resolves_relative_trace_paths_and_lines(): void
    {
        $source = $this->resolver()->resolve(
            $this->config(),
            'app/Livewire/Orders.php:7',
            null,
            null,
            null,
        );

        self::assertSame('app/Livewire/Orders.php', $source['display_path']);
        self::assertSame(7, $source['line']);
    }

    public function test_compiled_blade_prefers_related_application_component(): void
    {
        $source = $this->resolver()->resolve(
            $this->config(),
            '/var/www/html/storage/framework/views/compiled.php',
            null,
            'App\\Livewire\\Orders::Livewire\\Mechanisms\\ExtendBlade\\{closure}',
            null,
        );

        self::assertSame('app/Livewire/Orders.php', $source['display_path']);
        self::assertSame(5, $source['line']);
        self::assertSame('storage/framework/views/compiled.php', $source['meta']['compiled_path']);
        self::assertSame('vendor/example/views/orders.blade.php', $source['meta']['blade_path']);
    }

    public function test_action_label_search_is_used_for_inherited_framework_methods(): void
    {
        $source = $this->resolver()->resolve(
            $this->config(),
            null,
            'App\\Livewire\\Orders::mountAction',
            null,
            null,
            'public function table',
        );

        self::assertSame('app/Livewire/Orders.php', $source['display_path']);
        self::assertSame(7, $source['line']);
    }

    public function test_it_rejects_source_outside_the_app_root(): void
    {
        $outside = dirname($this->root).'/outside-'.bin2hex(random_bytes(4)).'.php';
        file_put_contents($outside, '<?php');

        try {
            $this->expectException(RuntimeException::class);
            $this->resolver()->resolve($this->config(), $outside, null, null, null);
        } finally {
            unlink($outside);
        }
    }

    public function test_exists_reports_resolvable_and_missing_paths(): void
    {
        $resolver = $this->resolver();
        $config = $this->config();

        self::assertTrue($resolver->exists($config, 'app/Livewire/Orders.php', null));
        self::assertFalse($resolver->exists($config, 'app/Missing/Nope.php', null));
    }

    /**
     * @return array<string, string>
     */
    private function config(): array
    {
        return [
            'root_path' => $this->root,
            'container_root' => '/var/www/html',
        ];
    }

    private function resolver(): SourceFileResolver
    {
        return new SourceFileResolver;
    }
}
