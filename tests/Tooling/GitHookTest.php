<?php

declare(strict_types=1);

namespace Iconshed\Tests\Tooling;

use Iconshed\Tests\Support\TemporaryProject;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * The command behind "composer hooks", in a clone of its own.
 */
#[Group('tooling')]
final class GitHookTest extends TestCase
{
    private TemporaryProject $clone;

    private string $install;

    protected function setUp(): void
    {
        $repository = dirname(__DIR__, 2);
        $this->clone = new TemporaryProject;

        /** @var array{scripts: array{hooks: string}} $composer */
        $composer = json_decode((string) file_get_contents("{$repository}/composer.json"), true, flags: JSON_THROW_ON_ERROR);
        $this->install = $composer['scripts']['hooks'];

        foreach (['install.sh', 'pre-push'] as $file) {
            $this->clone->write(".githooks/{$file}", (string) file_get_contents("{$repository}/.githooks/{$file}"));
        }

        if ($this->execute('git --version')[0] !== 0) {
            $this->markTestSkipped('Needs Git and a POSIX shell.');
        }

        $this->assertSame([0, []], $this->execute('git init --quiet'));
    }

    protected function tearDown(): void
    {
        $this->clone->delete();
    }

    public function test_copies_the_hook_into_the_clone(): void
    {
        $this->assertSame([0, []], $this->execute($this->install));

        $this->assertHookIsACopy();
    }

    public function test_replaces_what_was_set_up_before(): void
    {
        $this->execute('git config core.hooksPath .githooks && ln -s ../../.githooks/pre-push .git/hooks/pre-push');

        $this->assertSame([0, []], $this->execute($this->install));

        $this->assertHookIsACopy();
        $this->assertSame([0, ['.git/hooks']], $this->execute('git rev-parse --git-path hooks'));
    }

    public function test_replaces_an_older_version_of_the_hook(): void
    {
        $this->execute($this->install.' && echo "echo new" >> .githooks/pre-push');

        $this->assertSame([0, []], $this->execute($this->install));

        $this->assertHookIsACopy();
    }

    public function test_keeps_the_installed_hook_when_the_copy_fails(): void
    {
        $this->execute($this->install.' && mv .githooks/pre-push .githooks/moved');
        $hooks = $this->execute('ls -l .git/hooks; cat .git/hooks/pre-push');

        $this->assertNotSame(0, $this->execute($this->install)[0]);

        $this->assertSame($hooks, $this->execute('ls -l .git/hooks; cat .git/hooks/pre-push'));
    }

    public function test_leaves_other_files_in_the_hook_folder_alone(): void
    {
        $this->execute('echo mine > .git/hooks/pre-push.new');

        $this->assertSame([0, []], $this->execute($this->install));

        $this->assertSame([0, ['mine']], $this->execute('cat .git/hooks/pre-push.new'));
    }

    public function test_names_other_files_in_the_old_hook_folder(): void
    {
        $this->execute('touch .githooks/commit-msg .githooks/pre-commit && git add .githooks/commit-msg');

        $this->assertSame([0, [
            'Git does not run hooks from ".githooks". If one of these files is a hook of yours, move it to ".git/hooks":',
            '.githooks/commit-msg',
            '.githooks/pre-commit',
        ]], $this->execute($this->install));
        $this->assertHookIsACopy();
    }

    #[DataProvider('hooksOfTheUser')]
    public function test_leaves_a_hook_of_the_user_alone(string $create): void
    {
        $this->execute($create);
        $hook = $this->execute('ls -l .git/hooks/pre-push; cat .git/hooks/pre-push');

        [$exitCode, $output] = $this->execute($this->install);

        $this->assertSame(1, $exitCode);
        $this->assertStringContainsString('There is another hook in ".git/hooks/pre-push"', $output[0]);
        $this->assertCount(1, $output);
        $this->assertSame($hook, $this->execute('ls -l .git/hooks/pre-push; cat .git/hooks/pre-push'));
        $this->assertSame([0, ['.git/hooks']], $this->execute('git rev-parse --git-path hooks'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function hooksOfTheUser(): iterable
    {
        yield 'file' => ['echo "echo mine" > .git/hooks/pre-push'];
        yield 'file whose content Git knows' => ['echo "echo mine" | tee mine > .git/hooks/pre-push && git add mine'];
        yield 'file that the old setting switched off' => ['git config core.hooksPath .githooks && echo "echo mine" > .git/hooks/pre-push'];
        yield 'link whose target is missing' => ['ln -s /mnt/gone/pre-push .git/hooks/pre-push'];
    }

    public function test_leaves_a_hook_folder_of_the_user_alone(): void
    {
        $this->execute('git config core.hooksPath .githooks && git config --add core.hooksPath mine && touch .githooks/pre-commit');

        [$exitCode, $output] = $this->execute($this->install);

        $this->assertSame(1, $exitCode);
        $this->assertStringContainsString('Git takes its hooks from "mine"', $output[0]);
        $this->assertCount(1, $output);
        $this->assertSame([0, ['mine']], $this->execute('git config core.hooksPath'));
        $this->assertFileDoesNotExist($this->clone->root.'/.git/hooks/pre-push');
    }

    private function assertHookIsACopy(): void
    {
        $hook = $this->clone->root.'/.git/hooks/pre-push';

        $this->assertFalse(is_link($hook));
        $this->assertTrue(is_executable($hook));
        $this->assertFileEquals($this->clone->root.'/.githooks/pre-push', $hook);
    }

    /**
     * Without the environment of this process: during a push it can name the repository that is pushed.
     *
     * @return array{int, list<string>} The exit code and the output.
     */
    private function execute(string $command): array
    {
        exec(sprintf(
            'cd %s && env -i PATH=%s GIT_CONFIG_GLOBAL=/dev/null GIT_CONFIG_NOSYSTEM=1 sh -c %s 2>&1',
            escapeshellarg($this->clone->root),
            escapeshellarg((string) getenv('PATH')),
            escapeshellarg($command),
        ), $output, $exitCode);

        return [$exitCode, $output];
    }
}
