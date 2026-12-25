<?php

declare(strict_types=1);

namespace Iconshed\Tests\Core\Scanning;

use ErrorException;
use Iconshed\Core\Scanning\FilesystemSourceReader;
use Iconshed\Core\Scanning\ReadStep;
use Iconshed\Core\Scanning\ScanWarning;
use Iconshed\Core\Scanning\SourceFile;
use Iconshed\Tests\Support\TemporaryProject;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresOperatingSystemFamily;
use PHPUnit\Framework\TestCase;

/**
 * The project is the directory "project" of the temporary one, next to "outside". Another process makes each change:
 * PHP's own functions clear the realpath cache and would hide a stale answer.
 */
final class FilesystemSourceReaderTest extends TestCase
{
    private const OUTSIDE = 'The file is a symbolic link to outside the project and was not scanned. Replace it with a copy, or check its icons by hand.';

    private const CHANGED = 'The file changed during the scan and was skipped. Run the scan again.';

    private TemporaryProject $project;

    protected function setUp(): void
    {
        $this->project = new TemporaryProject;
        $this->project->write('project/app/Menu.php', 'inside');
        $this->project->write('outside/Menu.php', 'secret');
    }

    protected function tearDown(): void
    {
        $this->project->delete();
    }

    public function test_reads_a_file(): void
    {
        $this->assertReads('inside', new FilesystemSourceReader);
    }

    public function test_reads_links_that_stay_in_the_project(): void
    {
        $this->project->write('project/vendor/acme/a.php', 'vendor');
        $this->project->link('project/vendor/acme/a.php', 'project/app/Linked.php');
        $this->project->link('project/app/Linked.php', 'project/app/Chain.php');

        $this->assertReads('vendor', new FilesystemSourceReader, 'app/Linked.php');
        $this->assertReads('vendor', new FilesystemSourceReader, 'app/Chain.php');
    }

    public function test_reads_a_file_of_a_project_behind_a_linked_directory(): void
    {
        $this->project->link('project', 'current');

        $this->assertEquals(new SourceFile('app/Menu.php', 'inside'), (new FilesystemSourceReader)->read($this->project->root.'/current', 'app/Menu.php'));
    }

    public function test_skips_a_link_to_outside(): void
    {
        $this->project->link('outside/Menu.php', 'project/app/Outside.php');

        $this->assertWarns(self::OUTSIDE, new FilesystemSourceReader, 'app/Outside.php');
    }

    /**
     * @return iterable<string, array{0: list<array{ReadStep, string}>, 1: non-empty-string, 2?: string}>
     */
    public static function provideChanges(): iterable
    {
        $linkOutside = 'ln -sfn ../../outside/Menu.php project/app/Menu.php';
        $linkInside = 'ln -sfn Other.php project/app/Menu.php';
        $makeFile = 'rm -rf project/app/Menu.php; printf new > project/app/Menu.php';
        $makeDirectory = 'rm -rf project/app/Menu.php; mkdir project/app/Menu.php';
        $swapDirectory = 'mv project/app project/real; ln -s ../outside project/app';
        $restoreDirectory = 'rm project/app; mv project/real project/app';

        yield 'link to outside after the open' => [[[ReadStep::IdentifyHandle, $linkOutside]], self::OUTSIDE];
        yield 'link to outside after the path was resolved' => [[[ReadStep::CompareFile, $linkOutside]], self::OUTSIDE];
        yield 'link to outside only while the path is resolved' => [[[ReadStep::ResolvePath, $linkOutside], [ReadStep::Reopen, $makeFile]], 'new'];
        yield 'directory linked to outside after the open' => [[[ReadStep::IdentifyHandle, $swapDirectory]], self::OUTSIDE];
        yield 'directory linked to outside after the comparison' => [[[ReadStep::ResolveAgain, $swapDirectory]], self::OUTSIDE];
        yield 'directory linked to another place inside after the comparison' => [
            [[ReadStep::ResolveAgain, 'mv project/app project/real; ln -s real project/app']],
            'inside',
        ];
        yield 'file saved after the open' => [[[ReadStep::ResolveProject, 'printf new > project/n; mv project/n project/app/Menu.php']], 'new'];
        yield 'link to inside put in place' => [[[ReadStep::ResolveProject, "printf other > project/app/Other.php; {$linkInside}"]], 'other'];
        yield 'link put in place after the path was resolved' => [[[ReadStep::CompareFile, "printf other > project/app/Other.php; {$linkInside}"]], 'other'];
        yield 'file deleted after the open' => [[[ReadStep::ResolveProject, 'rm project/app/Menu.php']], self::CHANGED];
        yield 'file deleted after the path was resolved' => [[[ReadStep::CompareFile, 'rm project/app/Menu.php']], self::CHANGED];
        yield 'file deleted after the comparison' => [[[ReadStep::ResolveAgain, 'rm project/app/Menu.php']], self::CHANGED];
        yield 'file saved in both attempts' => [
            [[ReadStep::CompareFile, 'printf new > project/n; mv project/n project/app/Menu.php'], [ReadStep::CompareFile, 'printf newer > project/n; mv project/n project/app/Menu.php']],
            self::CHANGED,
        ];
        yield 'link put in place in both attempts' => [
            [[ReadStep::CompareFile, "printf other > project/app/Other.php; {$linkInside}"], [ReadStep::CompareFile, 'mv project/app/Other.php project/app/Last.php; ln -s Last.php project/app/Other.php']],
            self::CHANGED,
        ];
        yield 'directory linked to another place inside in both attempts' => [
            [[ReadStep::ResolveAgain, 'mv project/app project/real; ln -s real project/app'], [ReadStep::ResolveAgain, 'mv project/real project/last; ln -s last project/real']],
            self::CHANGED,
        ];
        yield 'link to outside, deleted before the second attempt' => [[[ReadStep::IdentifyHandle, $linkOutside], [ReadStep::Reopen, 'rm project/app/Menu.php']], self::CHANGED];
        yield 'file saved, then deleted in the second attempt' => [
            [[ReadStep::CompareFile, 'printf new > project/n; mv project/n project/app/Menu.php'], [ReadStep::ResolvePath, 'rm project/app/Menu.php']],
            self::CHANGED,
        ];
        yield 'file saved, then replaced by a directory in the second attempt' => [
            [[ReadStep::CompareFile, 'printf new > project/n; mv project/n project/app/Menu.php'], [ReadStep::CompareFile, $makeDirectory]],
            'The file is not a regular file',
        ];
        yield 'project gone after the open' => [[[ReadStep::ResolveProject, 'mv project gone']], self::CHANGED];
        yield 'directory in the place of the file' => [[[ReadStep::CompareFile, $makeDirectory]], 'The file is not a regular file'];
        yield 'directory in the place of the file for a moment' => [[[ReadStep::CompareFile, $makeDirectory], [ReadStep::Reopen, $makeFile]], 'new'];
        // Only the last step sees it: the opened file is the one outside, and so is the one compared with it.
        yield 'directory that links outside, except while the path is resolved' => [
            [[ReadStep::ResolveProject, $restoreDirectory], [ReadStep::CompareFile, $swapDirectory]],
            self::OUTSIDE,
            $swapDirectory,
        ];
        // As CodeRabbit reported it: the opened file is outside, and the path leads inside when it is resolved.
        yield 'link to outside opened, then changed to inside and back' => [
            [[ReadStep::ResolveProject, "printf other > project/app/Other.php; {$linkInside}"], [ReadStep::CompareFile, 'ln -sfn ../../outside/Menu.php project/app/Other.php']],
            self::OUTSIDE,
            $linkOutside,
        ];
    }

    /**
     * @param  list<array{ReadStep, string}>  $changes  Commands, each run once at its step.
     * @param  non-empty-string  $expected  The contents, or the start of the warning.
     */
    #[DataProvider('provideChanges')]
    #[RequiresOperatingSystemFamily('Linux')]
    public function test_judges_a_path_that_changes_while_it_is_read(array $changes, string $expected, string $before = 'true'): void
    {
        // The realpath cache then holds the paths as they were when the scan began.
        $this->assertIsString(realpath($this->project->root.'/project/app/Menu.php'));
        $this->execute($before);

        $result = $this->readWhileChanging($changes);

        $this->assertSame([], $changes, 'A step was not reached.');
        $this->assertStringStartsWith($expected, $result instanceof SourceFile ? $result->contents : $result->message);
    }

    #[RequiresOperatingSystemFamily('Linux')]
    public function test_does_not_compare_the_opened_file_with_the_target_of_a_link(): void
    {
        // The opened file is the one outside. The path leads to a file inside while it is resolved, but that file is
        // a link to the opened one while the two are compared.
        $this->execute('ln -sfn ../../outside/Menu.php project/app/Menu.php');
        $changes = [
            [ReadStep::ResolveProject, 'printf other > project/app/Other.php; ln -sfn Other.php project/app/Menu.php'],
            [ReadStep::CompareFile, 'ln -sfn ../../outside/Menu.php project/app/Other.php'],
            [ReadStep::ResolveAgain, 'rm project/app/Other.php; printf other > project/app/Other.php'],
        ];

        $result = $this->readWhileChanging($changes);

        $this->assertEquals(new ScanWarning('app/Menu.php', self::OUTSIDE), $result);
    }

    #[RequiresOperatingSystemFamily('Linux')]
    public function test_skips_a_file_below_a_directory_swapped_after_another_file_of_it_was_read(): void
    {
        $this->project->write('project/app/Other.php', 'other');
        $reader = new FilesystemSourceReader;

        $this->assertReads('other', $reader, 'app/Other.php');
        $this->execute('mv project/app project/real; ln -s ../outside project/app');

        $this->assertWarns(self::OUTSIDE, $reader);
    }

    #[RequiresOperatingSystemFamily('Linux')]
    public function test_reads_a_file_when_a_deploy_repoints_the_project_root(): void
    {
        $this->project->write('next/app/Menu.php', 'next');
        $this->project->link('project', 'current');
        $isRepointed = false;
        $reader = new FilesystemSourceReader(function (ReadStep $step) use (&$isRepointed): void {
            if ($step === ReadStep::ResolvePath && ! $isRepointed) {
                $isRepointed = true;
                $this->execute('ln -sfn next current');
            }
        });

        $this->assertEquals(new SourceFile('app/Menu.php', 'next'), $reader->read($this->project->root.'/current', 'app/Menu.php'));
    }

    public function test_php_identifies_an_opened_file_on_this_system(): void
    {
        // Without this, as could be on Windows, the reader would check only the path and no other test would tell.
        $file = $this->project->root.'/project/app/Menu.php';
        $handle = fopen($file, 'rb');
        $this->assertIsResource($handle);
        $opened = fstat($handle);
        fclose($handle);
        $found = lstat($file);

        $this->assertIsArray($opened);
        $this->assertIsArray($found);
        $this->assertNotSame(0, $opened['ino']);
        $this->assertSame([$opened['dev'], $opened['ino']], [$found['dev'], $found['ino']]);
    }

    public function test_the_same_inode_on_another_device_is_another_file(): void
    {
        $reader = new FilesystemSourceReader(changeStatus: static fn (array $status, ReadStep $step): array => $step === ReadStep::IdentifyHandle
            ? ['dev' => $status['dev'] + 1] + $status
            : $status);

        $this->assertWarns(self::CHANGED, $reader);
    }

    /**
     * @return iterable<string, array{string, string|null}>
     */
    public static function providePathsWithoutInodes(): iterable
    {
        yield 'file' => ['app/Menu.php', null];
        yield 'link to outside' => ['app/Outside.php', self::OUTSIDE];
    }

    #[DataProvider('providePathsWithoutInodes')]
    public function test_checks_only_the_path_where_an_opened_file_cannot_be_identified(string $path, ?string $warning): void
    {
        $this->project->link('outside/Menu.php', 'project/app/Outside.php');

        foreach ([ReadStep::IdentifyHandle, ReadStep::CompareFile] as $withoutInode) {
            // The device alone tells nothing.
            $reader = new FilesystemSourceReader(changeStatus: static fn (array $status, ReadStep $step): array => $step === $withoutInode
                ? ['dev' => 0, 'ino' => 0] + $status
                : $status);

            $warning === null ? $this->assertReads('inside', $reader, $path) : $this->assertWarns($warning, $reader, $path);
        }
    }

    #[RequiresOperatingSystemFamily('Linux')]
    public function test_an_error_while_reading_gives_a_warning(): void
    {
        // The memory of the process: a regular file whose first page cannot be read. PHP gives "" for it, not false.
        $result = (new FilesystemSourceReader)->read('/proc/self', 'mem');

        $this->assertInstanceOf(ScanWarning::class, $result);
        $this->assertStringContainsString('could not be read', $result->message);
    }

    public function test_a_failure_does_not_reach_an_error_handler(): void
    {
        set_error_handler(static function (int $level, string $message): never {
            throw new ErrorException($message, 0, $level);
        });

        try {
            $result = (new FilesystemSourceReader)->read($this->project->root.'/project', 'app/Gone.php');
        } finally {
            restore_error_handler();
        }

        $this->assertEquals(new ScanWarning('app/Gone.php', 'The file could not be read and was skipped. Check its permissions, or run the scan again if it changed meanwhile.'), $result);
    }

    #[RequiresOperatingSystemFamily('Linux')]
    public function test_open_basedir_gives_warnings_and_does_not_stop_the_scan(): void
    {
        // In a process of its own, since the setting cannot be taken back. Its handler throws, as an application's can.
        $this->project->write('project/app/Swapped.php', 'inside');
        $this->execute('ln -s ../../outside/Menu.php project/app/Outside.php');
        $script = <<<'PHP'
            [, $autoload, $root] = $argv;
            require $autoload;
            $reader = new Iconshed\Core\Scanning\FilesystemSourceReader(static function (Iconshed\Core\Scanning\ReadStep $step) use ($root): void {
                if ($step === Iconshed\Core\Scanning\ReadStep::IdentifyHandle && ! is_link("{$root}/app/Swapped.php")) {
                    unlink("{$root}/app/Swapped.php");
                    exec('ln -s ../../outside/Menu.php '.escapeshellarg("{$root}/app/Swapped.php"));
                }
            });
            ini_set('open_basedir', implode(PATH_SEPARATOR, [$root, dirname($autoload), dirname($autoload, 2)]));
            set_error_handler(static function (int $level, string $message): never { throw new ErrorException($message); });
            echo $reader->read($root, 'app/Swapped.php')->message, "\n";
            $found = (new Iconshed\Core\Scanning\SourceFinder)->find($root, ['app']);
            echo implode(',', $found->files), "\n", implode(',', array_map(static fn ($warning) => $warning->file, $found->warnings));
            PHP;
        $autoload = dirname(__DIR__, 3).'/vendor/autoload.php';

        exec(implode(' ', array_map(escapeshellarg(...), [PHP_BINARY, '-r', $script, '--', $autoload, $this->project->root.'/project'])).' 2>&1', $output);

        $this->assertSame([self::CHANGED, 'app/Menu.php', 'app/Outside.php,app/Swapped.php'], $output);
    }

    /**
     * @param  list<array{ReadStep, string}>  $changes  The ones that ran are taken off.
     */
    private function readWhileChanging(array &$changes): SourceFile|ScanWarning
    {
        $reader = new FilesystemSourceReader(function (ReadStep $step) use (&$changes): void {
            if ($changes !== [] && $changes[0][0] === $step) {
                $this->execute(array_shift($changes)[1]);
            }
        });

        return $reader->read($this->project->root.'/project', 'app/Menu.php');
    }

    private function execute(string $command): void
    {
        exec('cd '.escapeshellarg($this->project->root).' && { '.$command.'; } 2>&1', $output, $exitCode);

        $this->assertSame(0, $exitCode, implode("\n", $output));
    }

    private function assertReads(string $contents, FilesystemSourceReader $reader, string $path = 'app/Menu.php'): void
    {
        $this->assertEquals(new SourceFile($path, $contents), $reader->read($this->project->root.'/project', $path));
    }

    private function assertWarns(string $message, FilesystemSourceReader $reader, string $path = 'app/Menu.php'): void
    {
        $this->assertEquals(new ScanWarning($path, $message), $reader->read($this->project->root.'/project', $path));
    }
}
