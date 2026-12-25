<?php

declare(strict_types=1);

namespace Iconshed\Tests\Core\Scanning;

use Iconshed\Core\Scanning\FilesystemSourceReader;
use Iconshed\Core\Scanning\IconUsage;
use Iconshed\Core\Scanning\Scanner;
use Iconshed\Core\Scanning\ScanResult;
use Iconshed\Core\Scanning\ScanWarning;
use Iconshed\Core\Scanning\SourceFile;
use Iconshed\Core\Scanning\SourceFinder;
use Iconshed\Core\Scanning\SourceReader;
use Iconshed\Tests\Support\MarkerExtractor;
use Iconshed\Tests\Support\TemporaryProject;
use PHPUnit\Framework\Attributes\RequiresFunction;
use PHPUnit\Framework\TestCase;

final class ScannerTest extends TestCase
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

    public function test_returns_usages_sorted_by_file_line_and_name(): void
    {
        $this->project->write('app/b.php', "exact:zap exact:bell\r\ndynamic:\$icon");
        $this->project->write('app/a.php', "\nexact:home");

        $this->assertEquals([
            IconUsage::exact('home', 'app/a.php', 2),
            IconUsage::exact('bell', 'app/b.php', 1),
            IconUsage::exact('zap', 'app/b.php', 1),
            IconUsage::dynamic('$icon', 'app/b.php', 2),
        ], $this->scan()->usages);
    }

    public function test_file_without_icons_gives_an_empty_result(): void
    {
        $this->project->write('app/empty.php');
        $this->project->write('app/plain.php', '<?php return 1;');

        $this->assertEquals(new ScanResult([], []), $this->scan());
    }

    public function test_skips_files_no_extractor_supports(): void
    {
        $this->project->write('app/notes.txt', "exact:home \xF0");

        $this->assertEquals(new ScanResult([], []), $this->scan());
    }

    public function test_warns_about_invalid_utf8_and_still_scans_the_file(): void
    {
        $this->project->write('app/a.php', "exact:home \xF0");

        $result = $this->scan();

        $this->assertEquals([IconUsage::exact('home', 'app/a.php', 1)], $result->usages);
        $this->assertSame(['app/a.php'], $this->warnedFiles($result));
    }

    public function test_warns_about_unreadable_file_and_continues(): void
    {
        $this->project->write('app/a.php', 'exact:lost');
        $this->project->write('app/b.php', 'exact:home');

        $reader = new class implements SourceReader
        {
            public function read(string $root, string $path): SourceFile|ScanWarning
            {
                return $path === 'app/a.php'
                    ? new ScanWarning($path, 'unreadable')
                    : (new FilesystemSourceReader)->read($root, $path);
            }
        };

        $result = $this->scan($reader);

        $this->assertEquals([IconUsage::exact('home', 'app/b.php', 1)], $result->usages);
        $this->assertSame(['app/a.php'], $this->warnedFiles($result));
    }

    public function test_reader_returns_a_warning_when_the_file_cannot_be_read(): void
    {
        $this->assertInstanceOf(ScanWarning::class, (new FilesystemSourceReader)->read($this->project->root, 'gone.php'));
    }

    public function test_reader_skips_a_file_too_large_to_scan_with_a_warning(): void
    {
        $this->project->write('app/a.php', str_repeat('x', SourceFile::MAX_BYTES));
        $this->project->write('app/b.php', str_repeat('x', SourceFile::MAX_BYTES + 1));
        $reader = new FilesystemSourceReader;

        $this->assertInstanceOf(SourceFile::class, $reader->read($this->project->root, 'app/a.php'));
        $this->assertEquals(
            new ScanWarning('app/b.php', 'The file is larger than 512 KB and was not scanned. Split it, or check its icons by hand.'),
            $reader->read($this->project->root, 'app/b.php'),
        );
    }

    public function test_reader_does_not_load_a_huge_file(): void
    {
        $this->project->write('app/a.php');
        $handle = fopen($this->project->root.'/app/a.php', 'r+b');
        $this->assertIsResource($handle);
        ftruncate($handle, 64 * 1024 * 1024);
        fclose($handle);
        memory_reset_peak_usage();
        $before = memory_get_peak_usage();

        $result = (new FilesystemSourceReader)->read($this->project->root, 'app/a.php');

        $this->assertInstanceOf(ScanWarning::class, $result);
        $this->assertLessThan(8 * 1024 * 1024, memory_get_peak_usage() - $before);
    }

    #[RequiresFunction('posix_mkfifo')]
    public function test_reader_skips_a_named_pipe_without_waiting(): void
    {
        // A pipe can take the place of a file after discovery; reading it would wait for a writer forever.
        $this->project->write('app/a.php');
        unlink($this->project->root.'/app/a.php');
        $this->assertTrue(posix_mkfifo($this->project->root.'/app/a.php', 0o600));

        $this->assertEquals($this->createNotRegularWarning('app/a.php'), (new FilesystemSourceReader)->read($this->project->root, 'app/a.php'));
    }

    public function test_reader_skips_a_directory_in_the_place_of_a_file(): void
    {
        $this->project->write('app/a.php/b.php');

        $result = (new FilesystemSourceReader)->read($this->project->root, 'app/a.php');

        // Windows cannot open a directory, so it reports a file that could not be read.
        $this->assertInstanceOf(ScanWarning::class, $result);
        $this->assertSame('app/a.php', $result->file);
    }

    private function createNotRegularWarning(string $path): ScanWarning
    {
        return new ScanWarning($path, 'The file is not a regular file, such as a pipe, a device or a directory, and was skipped. Replace it with a PHP file, or leave its folder out of the scanned paths.');
    }

    public function test_collects_warnings_from_paths_and_extractors(): void
    {
        $this->project->write('app/a.php', "\nwarn:odd");

        $result = $this->scan(paths: ['app', 'Modules']);

        $this->assertSame(['Modules', 'app/a.php'], $this->warnedFiles($result));
        $this->assertSame(2, $result->warnings[1]->line);
    }

    public function test_sorts_warnings_by_file_line_and_message(): void
    {
        $this->project->write('app/b.php', 'warn:first');
        $this->project->write('app/a.php', "\nwarn:zap warn:bell\nwarn:alarm \xF0");

        $this->assertSame(
            [['app/a.php', null], ['app/a.php', 'bell'], ['app/a.php', 'zap'], ['app/a.php', 'alarm'], ['app/b.php', 'first']],
            array_map(
                static fn (ScanWarning $warning): array => [$warning->file, $warning->line === null ? null : $warning->message],
                $this->scan()->warnings,
            ),
        );
    }

    /**
     * @param  list<string>  $paths
     */
    private function scan(SourceReader $reader = new FilesystemSourceReader, array $paths = ['app']): ScanResult
    {
        return (new Scanner(new SourceFinder, $reader, [new MarkerExtractor]))->scan($this->project->root, $paths);
    }

    /**
     * @return list<string>
     */
    private function warnedFiles(ScanResult $result): array
    {
        return array_map(static fn (ScanWarning $warning): string => $warning->file, $result->warnings);
    }
}
