<?php

declare(strict_types=1);

namespace Iconshed\Tests\Core\Scanning;

use Iconshed\Core\Scanning\ScanWarning;
use Iconshed\Core\Scanning\SourceFinder;
use Iconshed\Tests\Support\TemporaryProject;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SourceFinderTest extends TestCase
{
    private TemporaryProject $project;

    protected function setUp(): void
    {
        $this->project = new TemporaryProject;
    }

    protected function tearDown(): void
    {
        $this->project->delete();
    }

    public function test_lists_files_in_order_with_forward_slashes(): void
    {
        $this->project->write('routes/web.php');
        $this->project->write('app/Models/User.php');
        $this->project->write('app/Menu.php');

        $this->assertFinds(['app/Menu.php', 'app/Models/User.php', 'routes/web.php'], ['routes', 'app']);
    }

    public function test_lists_overlapping_paths_once(): void
    {
        $this->project->write('app/Filament/Page.php');

        $this->assertFinds(['app/Filament/Page.php'], ['app', 'app/Filament', './app/', 'app\\Filament']);
    }

    public function test_accepts_a_single_file_and_the_project_root(): void
    {
        $this->project->write('routes/web.php');
        $this->project->write('routes/api.php');

        $this->assertFinds(['routes/web.php'], ['routes/web.php']);
        $this->assertFinds(['routes/api.php', 'routes/web.php'], ['.']);
    }

    public function test_excludes_dependencies_and_root_storage(): void
    {
        $this->project->write('vendor/acme/a.php');
        $this->project->write('storage/framework/views/a.php');
        $this->project->write('node_modules/acme/a.php');
        $this->project->write('packages/menu/node_modules/acme/a.php');
        $this->project->write('packages/menu/vendor/autoload.php');
        $this->project->write('packages/menu/vendor/acme/a.php');
        $this->project->write('packages/menu/src/Menu.php');

        $this->assertFinds(['packages/menu/src/Menu.php'], ['.']);
    }

    public function test_includes_published_views_and_nested_storage(): void
    {
        $this->project->write('resources/views/vendor/mail/a.blade.php');
        $this->project->write('resources/views/storage/a.blade.php');

        $this->assertFinds(
            ['resources/views/storage/a.blade.php', 'resources/views/vendor/mail/a.blade.php'],
            ['resources/views'],
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unusablePaths(): iterable
    {
        yield 'missing' => ['Modules'];
        yield 'inside an excluded directory' => ['vendor/acme'];
        yield 'parent directory' => ['app/../../other'];
        yield 'absolute' => ['/etc'];
        yield 'absolute on Windows' => ['C:\\project\\app'];
    }

    #[DataProvider('unusablePaths')]
    public function test_warns_about_unusable_path_and_continues(string $path): void
    {
        $this->project->write('app/Menu.php');
        $this->project->write('vendor/acme/a.php');

        $found = (new SourceFinder)->find($this->project->root, [$path, 'app']);

        $this->assertSame(['app/Menu.php'], $found->files);
        $this->assertCount(1, $found->warnings);
    }

    public function test_warns_about_linked_directory_without_following_it(): void
    {
        $this->project->write('app/Menu.php');
        $this->project->link('app', 'app/loop');

        $found = (new SourceFinder)->find($this->project->root, ['app', 'app/loop', 'app/loop/Menu.php']);

        $this->assertSame(['app/Menu.php'], $found->files);
        $this->assertSame(['app/loop'], array_map(static fn (ScanWarning $warning): string => $warning->file, $found->warnings));
    }

    /**
     * @param  list<string>  $expected
     * @param  list<string>  $paths
     */
    private function assertFinds(array $expected, array $paths): void
    {
        $found = (new SourceFinder)->find($this->project->root, $paths);

        $this->assertSame($expected, $found->files);
        $this->assertSame([], $found->warnings);
    }
}
