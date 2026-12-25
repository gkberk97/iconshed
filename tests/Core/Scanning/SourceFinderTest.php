<?php

declare(strict_types=1);

namespace Iconshed\Tests\Core\Scanning;

use ErrorException;
use Iconshed\Core\Scanning\FilesystemSourceReader;
use Iconshed\Core\Scanning\FoundSources;
use Iconshed\Core\Scanning\ScanWarning;
use Iconshed\Core\Scanning\SourceFile;
use Iconshed\Core\Scanning\SourceFinder;
use Iconshed\Tests\Support\TemporaryProject;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresOperatingSystemFamily;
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
     * @return iterable<string, array{string, string}>
     */
    public static function unusablePaths(): iterable
    {
        yield 'missing' => ['Modules', 'does not exist'];
        yield 'empty' => ['', 'is empty'];
        yield 'inside an excluded directory' => ['vendor/acme', 'excluded directory'];
        yield 'parent directory' => ['app/../../other', 'must be relative'];
        yield 'absolute' => ['/etc', 'must be relative'];
        yield 'absolute on Windows' => ['C:\\project\\app', 'must be relative'];
    }

    #[DataProvider('unusablePaths')]
    public function test_warns_about_unusable_path_and_continues(string $path, string $reason): void
    {
        $this->project->write('app/Menu.php');
        $this->project->write('vendor/acme/a.php');

        $found = (new SourceFinder)->find($this->project->root, [$path, 'app']);

        $this->assertSame(['app/Menu.php'], $found->files);
        $this->assertCount(1, $found->warnings);
        $this->assertStringContainsString($reason, $found->warnings[0]->message);
    }

    public function test_warnings_say_what_to_do(): void
    {
        $this->project->write('project/app/Menu.php');
        $this->project->write('project/vendor/acme/a.php');
        $this->project->write('project/gone.php');
        $this->project->write('outside/Menu.php');
        $this->project->link('project/gone.php', 'project/app/Broken.php');
        $this->project->link('project/app', 'project/app/Linked');
        $this->project->link('outside/Menu.php', 'project/app/Outside.php');
        unlink($this->project->root.'/project/gone.php');

        $found = (new SourceFinder)->find($this->project->root.'/project', ['Modules', 'app', 'vendor']);

        $this->assertSame([
            'Modules' => 'The configured path does not exist or is not a regular file or directory. Check its spelling and permissions, or remove it from the scanned paths.',
            'app/Broken.php' => 'This is not a readable file or directory and was skipped. Check its permissions and, for a link, its target, or leave its folder out of the scanned paths.',
            'app/Linked' => 'The directory is a symbolic link and was not scanned. Make sure that the scanned paths contain its target. If the target is outside the project or in an excluded directory, check its icons by hand.',
            'app/Outside.php' => 'The file is a symbolic link to outside the project and was not scanned. Replace it with a copy, or check its icons by hand.',
            'vendor' => 'The configured path is in an excluded directory and was not scanned. Remove it from the scanned paths, or check its icons by hand.',
        ], array_column($found->warnings, 'message', 'file'));
    }

    public function test_lists_a_file_named_like_an_excluded_directory(): void
    {
        $this->project->write('app/node_modules');
        $this->project->write('storage');

        $this->assertFinds(['app/node_modules', 'storage'], ['.']);
        $this->assertFinds(['storage'], ['storage']);
    }

    #[RequiresOperatingSystemFamily('Linux')]
    public function test_warns_about_directory_that_cannot_be_listed(): void
    {
        $this->project->write('app/Models/User.php');
        $this->project->write('app/Menu.php');

        $found = $this->findWithMode('app/Models', 0o000);

        $this->assertSame(['app/Menu.php'], $found->files);
        $this->assertEquals([new ScanWarning('app/Models', 'The directory could not be read and was skipped. Check its permissions, or run the scan again if it changed meanwhile.')], $found->warnings);
    }

    #[RequiresOperatingSystemFamily('Linux')]
    public function test_warns_about_entries_that_cannot_be_inspected(): void
    {
        $this->project->write('app/Models/User.php');
        $this->project->write('app/Menu.php');

        $found = $this->findWithMode('app', 0o444);

        $this->assertSame([], $found->files);
        $this->assertSame(['app/Menu.php', 'app/Models'], $this->warnedFiles($found));
    }

    #[RequiresOperatingSystemFamily('Linux')]
    public function test_warns_about_named_pipe_instead_of_reading_it(): void
    {
        $this->project->write('app/Menu.php');
        $this->assertTrue(posix_mkfifo($this->project->root.'/app/pipe.php', 0o600));

        $found = (new SourceFinder)->find($this->project->root, ['app']);

        $this->assertSame(['app/Menu.php'], $found->files);
        $this->assertSame(['app/pipe.php'], $this->warnedFiles($found));
    }

    public function test_warns_about_linked_directory_without_following_it(): void
    {
        $this->project->write('app/Menu.php');
        $this->project->link('app', 'app/loop');

        $found = (new SourceFinder)->find($this->project->root, ['app', 'app/loop', 'app/loop/Menu.php']);

        $this->assertSame(['app/Menu.php'], $found->files);
        $this->assertSame(['app/loop'], $this->warnedFiles($found));
    }

    public function test_lists_a_linked_file_whose_target_is_in_an_excluded_directory(): void
    {
        // Someone linked the file into a scanned folder on purpose (ADR-0002).
        $this->project->write('app/Menu.php');
        $this->project->write('vendor/acme/a.php');
        $this->project->link('vendor/acme/a.php', 'app/Linked.php');

        $this->assertFinds(['app/Linked.php', 'app/Menu.php'], ['app']);
    }

    public function test_warns_about_linked_file_outside_the_project_without_reading_it(): void
    {
        // A sibling whose name starts with the project's name is still outside.
        $sibling = $this->project->root.'-sibling';
        mkdir($sibling);
        touch($sibling.'/secret.php');

        try {
            $this->project->write('app/Menu.php');
            $this->project->link('app/Menu.php', 'app/Inside.php');
            $this->linkRelatively('Menu.php', 'app/Relative.php');
            $this->assertTrue(symlink($sibling.'/secret.php', $this->project->root.'/app/Outside.php'));
            $this->linkRelatively('Inside.php', 'app/ChainInside.php');
            $this->linkRelatively('Outside.php', 'app/ChainOutside.php');

            $found = (new SourceFinder)->find($this->project->root, ['app', 'app/Outside.php']);

            $this->assertSame(['app/ChainInside.php', 'app/Inside.php', 'app/Menu.php', 'app/Relative.php'], $found->files);
            $this->assertSame(['app/ChainOutside.php', 'app/Outside.php'], $this->warnedFiles($found));
        } finally {
            unlink($sibling.'/secret.php');
            rmdir($sibling);
        }
    }

    public function test_lists_a_link_replaced_by_a_file_while_it_is_resolved(): void
    {
        // An editor can replace the link after it was seen as one; a host that turns warnings into exceptions
        // must not stop the scan.
        $this->project->write('app/Menu.php');
        $this->project->link('app/Menu.php', 'app/Linked.php');
        $replace = function (string $link): void {
            unlink($link);
            $this->project->write('app/Linked.php');
        };
        // Every error is reported and thrown, also one that "@" would silence.
        $previousLevel = error_reporting(E_ALL);
        set_error_handler(static function (int $severity, string $message): never {
            throw new ErrorException($message, 0, $severity);
        });

        try {
            $found = (new SourceFinder($replace))->find($this->project->root, ['app']);
        } finally {
            restore_error_handler();
            error_reporting($previousLevel);
        }

        $this->assertSame(['app/Linked.php', 'app/Menu.php'], $found->files);
        $this->assertSame([], $found->warnings);
    }

    #[RequiresOperatingSystemFamily('Linux')]
    public function test_stops_following_links_that_become_a_loop_while_they_are_resolved(): void
    {
        // A chain longer than the system allows is not a file, so only a loop made after the file was seen reaches
        // the bound of 40 links. A link that seems to lead outside is looked at twice.
        $this->project->write('app/Menu.php');
        $this->project->link('app/Menu.php', 'app/Link0.php');
        $this->project->link('app/Link0.php', 'app/Link1.php');
        $reads = 0;
        $makeLoop = function () use (&$reads): void {
            if ($reads++ === 0) {
                unlink($this->project->root.'/app/Link0.php');
                $this->project->link('app/Link1.php', 'app/Link0.php');
            }
        };

        $found = (new SourceFinder($makeLoop))->find($this->project->root, ['app/Link1.php']);

        $this->assertSame([], $found->files);
        $this->assertSame(['app/Link1.php'], $this->warnedFiles($found));
        $this->assertStringContainsString('outside the project', $found->warnings[0]->message);
        $this->assertSame(80, $reads);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function vanishingPaths(): iterable
    {
        yield 'target' => ['project/app/Menu.php'];
        yield 'project root' => ['project'];
    }

    #[DataProvider('vanishingPaths')]
    #[RequiresOperatingSystemFamily('Linux')]
    public function test_leaves_a_link_that_cannot_be_resolved_any_more_to_the_reader(string $path): void
    {
        // As during a checkout or a deploy: the target can be back when the file is read.
        $this->project->write('project/app/Menu.php');
        $this->project->link('project/app/Menu.php', 'project/app/Linked.php');
        $vanish = function () use ($path): void {
            if (file_exists($this->project->root.'/'.$path)) {
                rename($this->project->root.'/'.$path, $this->project->root.'/gone');
            }
        };

        $found = (new SourceFinder($vanish))->find($this->project->root.'/project', ['app/Linked.php']);

        $this->assertSame(['app/Linked.php'], $found->files);
        $this->assertSame([], $found->warnings);
    }

    #[RequiresOperatingSystemFamily('Linux')]
    public function test_a_link_whose_target_is_back_when_it_is_read_is_scanned(): void
    {
        $this->project->write('app/Menu.php');
        $this->project->link('app/Menu.php', 'app/Linked.php');
        $target = $this->project->root.'/app/Menu.php';
        $removeTarget = static function () use ($target): void {
            rename($target, $target.'.gone');
        };

        $found = (new SourceFinder($removeTarget))->find($this->project->root, ['app/Linked.php']);
        $whileGone = (new FilesystemSourceReader)->read($this->project->root, 'app/Linked.php');
        rename($target.'.gone', $target);
        $whenBack = (new FilesystemSourceReader)->read($this->project->root, 'app/Linked.php');

        $this->assertSame(['app/Linked.php'], $found->files);
        $this->assertSame([], $found->warnings);
        $this->assertInstanceOf(ScanWarning::class, $whileGone);
        $this->assertStringContainsString('run the scan again', $whileGone->message);
        $this->assertInstanceOf(SourceFile::class, $whenBack);
        $this->assertSame('app/Linked.php', $whenBack->path);
    }

    /**
     * @return iterable<string, array{string, string, bool}>
     */
    public static function repointedDirectories(): iterable
    {
        yield 'from inside to outside' => ['project/inside', 'outside', false];
        yield 'from outside to inside' => ['outside', 'project/inside', true];
    }

    #[DataProvider('repointedDirectories')]
    #[RequiresOperatingSystemFamily('Linux')]
    public function test_judges_a_link_by_where_a_directory_on_its_path_points_now(string $before, string $after, bool $isFound): void
    {
        $this->writeLinkThroughDirectory($before);
        $finder = new SourceFinder;
        $root = $this->project->root.'/project';

        $this->assertSame($isFound ? [] : ['app/Linked.php'], $finder->find($root, ['app'])->files);
        $this->repoint('project/current', $after);
        $found = $finder->find($root, ['app']);

        $this->assertSame($isFound ? ['app/Linked.php'] : [], $found->files);
        $this->assertSame($isFound ? [] : ['app/Linked.php'], $this->warnedFiles($found));
    }

    #[RequiresOperatingSystemFamily('Linux')]
    public function test_judges_a_link_by_where_a_directory_points_after_the_link_was_read(): void
    {
        $this->writeLinkThroughDirectory('project/inside');
        $root = $this->project->root.'/project';
        $repoint = function () use ($root): void {
            // Another path of the same scan can have resolved the directory before it changes.
            $this->assertIsString(realpath($root.'/current/Menu.php'));
            $this->repoint('project/current', 'outside');
        };

        $found = (new SourceFinder($repoint))->find($root, ['app']);

        $this->assertSame([], $found->files);
        $this->assertSame(['app/Linked.php'], $this->warnedFiles($found));
    }

    #[RequiresOperatingSystemFamily('Linux')]
    public function test_finds_a_linked_file_after_the_link_that_is_the_root_was_repointed(): void
    {
        foreach (['one', 'two'] as $release) {
            $this->project->write("{$release}/app/Menu.php");
            $this->project->link("{$release}/app/Menu.php", "{$release}/app/Linked.php");
        }

        $this->project->link('one', 'current');
        $finder = new SourceFinder;
        $root = $this->project->root.'/current';

        $this->assertSame(['app/Linked.php', 'app/Menu.php'], $finder->find($root, ['app'])->files);
        // The application can resolve its own path between two scans.
        $this->assertSame(realpath($this->project->root.'/one'), realpath($root));
        $this->repoint('current', 'two');
        $found = $finder->find($root, ['app']);

        $this->assertSame(['app/Linked.php', 'app/Menu.php'], $found->files);
        $this->assertSame([], $found->warnings);
    }

    #[RequiresOperatingSystemFamily('Linux')]
    public function test_warns_about_a_link_into_the_directory_that_the_root_pointed_to_before(): void
    {
        $this->project->write('one/app/Menu.php');
        $this->project->write('two/app/Menu.php');
        $this->project->link('one/app/Menu.php', 'two/app/Linked.php');
        $this->project->link('one', 'current');
        $root = $this->project->root.'/current';

        $this->assertSame(realpath($this->project->root.'/one'), realpath($root));
        $this->repoint('current', 'two');
        $found = (new SourceFinder)->find($root, ['app']);

        $this->assertSame(['app/Menu.php'], $found->files);
        $this->assertSame(['app/Linked.php'], $this->warnedFiles($found));
    }

    #[RequiresOperatingSystemFamily('Linux')]
    public function test_finds_a_linked_file_when_the_root_is_repointed_while_the_link_is_resolved(): void
    {
        // A deploy does this: the root is then resolved in one release and the target in the next.
        foreach (['one', 'two'] as $release) {
            $this->project->write("{$release}/app/Menu.php");
            $this->linkRelatively('Menu.php', "{$release}/app/Linked.php");
        }

        $this->project->link('one', 'current');

        $found = (new SourceFinder(fn () => $this->repoint('current', 'two')))->find($this->project->root.'/current', ['app']);

        $this->assertSame(['app/Linked.php', 'app/Menu.php'], $found->files);
        $this->assertSame([], $found->warnings);
    }

    #[RequiresOperatingSystemFamily('Linux')]
    public function test_reads_a_link_target_as_a_linux_path(): void
    {
        // "C:" starts a path only on Windows; elsewhere it is part of a file name.
        $this->project->write('app/C:Menu.php');
        $this->linkRelatively('C:Menu.php', 'app/Menu.php');

        $this->assertFinds(['app/C:Menu.php', 'app/Menu.php'], ['app']);
    }

    #[RequiresOperatingSystemFamily('Linux')]
    public function test_a_backslash_ending_the_project_name_is_part_of_it(): void
    {
        $root = $this->project->root.'/project\\';
        $this->project->write('project/secret.php');
        $this->project->write('project\\/app/Menu.php');
        $this->assertTrue(symlink($this->project->root.'/project/secret.php', $root.'/app/Outside.php'));

        $found = (new SourceFinder)->find($root, ['app']);

        $this->assertSame(['app/Menu.php'], $found->files);
        $this->assertSame(['app/Outside.php'], $this->warnedFiles($found));
    }

    #[RequiresOperatingSystemFamily('Windows')]
    public function test_takes_a_drive_letter_in_either_case_as_the_same_drive(): void
    {
        // Windows paths ignore case, so the root and a link's target can name the same drive as "c:" and "C:".
        $root = $this->project->root;

        if (preg_match('/^[A-Za-z]:/', $root) !== 1) {
            $this->markTestSkipped("The temporary directory {$root} has no drive letter.");
        }

        $otherCase = $root[0] === strtoupper($root[0]) ? lcfirst($root) : ucfirst($root);
        $this->project->write('app/Menu.php');
        $this->assertTrue(symlink($root.'\\app\\Menu.php', $root.'\\app\\Linked.php'));
        $this->assertTrue(symlink($otherCase.'\\app\\Menu.php', $root.'\\app\\Other.php'));

        foreach ([$root, $otherCase] as $projectRoot) {
            $found = (new SourceFinder)->find($projectRoot, ['app']);

            $this->assertSame(['app/Linked.php', 'app/Menu.php', 'app/Other.php'], $found->files, $projectRoot);
            $this->assertSame([], $found->warnings, $projectRoot);
        }
    }

    /**
     * A linked file whose target lies below the linked directory "current" of the project.
     */
    private function writeLinkThroughDirectory(string $target): void
    {
        $this->project->write('project/inside/Menu.php');
        $this->project->write('outside/Menu.php');
        $this->project->write('project/app/.gitkeep');
        unlink($this->project->root.'/project/app/.gitkeep');
        $this->project->link($target, 'project/current');
        $this->project->link('project/current/Menu.php', 'project/app/Linked.php');
    }

    /**
     * By another process: PHP's own functions clear the realpath cache and would hide a stale answer.
     */
    private function repoint(string $link, string $target): void
    {
        $root = $this->project->root;
        exec('ln -sfn '.escapeshellarg("{$root}/{$target}").' '.escapeshellarg("{$root}/{$link}"), $output, $exitCode);

        $this->assertSame(0, $exitCode);
    }

    /**
     * Windows resolves a relative target against the working directory, not against the link.
     */
    private function linkRelatively(string $target, string $link): void
    {
        $workingDirectory = getcwd();
        chdir(dirname($this->project->root.'/'.$link));

        try {
            $this->assertTrue(symlink($target, basename($link)));
        } finally {
            chdir((string) $workingDirectory);
        }
    }

    private function findWithMode(string $directory, int $mode): FoundSources
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            $this->markTestSkipped('No permission stops root.');
        }

        $path = $this->project->root.'/'.$directory;
        chmod($path, $mode);

        try {
            return (new SourceFinder)->find($this->project->root, ['app']);
        } finally {
            chmod($path, 0o755);
        }
    }

    /**
     * @return list<string>
     */
    private function warnedFiles(FoundSources $found): array
    {
        return array_map(static fn (ScanWarning $warning): string => $warning->file, $found->warnings);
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
