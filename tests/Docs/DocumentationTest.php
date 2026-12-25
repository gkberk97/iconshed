<?php

declare(strict_types=1);

namespace Iconshed\Tests\Docs;

use Iconshed\Tests\Support\TemporaryProject;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('tooling')]
final class DocumentationTest extends TestCase
{
    private const CARD = "# S-101: First card\n\n## Scope\n\n## Acceptance criteria\n\n## Tests\n\n## Dependencies\n\n## Open questions\n";

    private const ADR = "# ADR-0001: Old\n\n- **Status:** superseded by [ADR-0002](0002-new.md)\n- **Date:** 2026-12-18\n";

    private TemporaryProject $project;

    protected function setUp(): void
    {
        $this->project = new TemporaryProject;
        $this->project->write('README.md', 'See [the cards](docs/sprints/README.md) and [a site](https://example.com/x.md).');
        $this->project->write('docs/sprints/README.md', "| Card | Title |\n| --- | --- |\n| [S-101](S-101-first.md) | First card |\n");
        $this->project->write('docs/sprints/S-101-first.md', self::CARD);
        $this->project->write('docs/adr/0001-old.md', self::ADR);
        $this->project->write('docs/adr/0002-new.md', "# ADR-0002: New\n\n- **Status:** accepted\n- **Date:** 2026-12-19\n- **Supersedes:** [ADR-0001](0001-old.md)\n");
        $this->project->write('spec/data.json', '{}');
        $this->project->write('src/Code.php', '<?php // TODO(S-101): finish');
        $this->project->write('composer.json', '{"require": {"illuminate/support": "^11.0 || ^12.0"}}');
        $this->project->write('.github/workflows/tests.yml', "      matrix:\n        laravel: ['11', '12']\n");
    }

    protected function tearDown(): void
    {
        $this->project->delete();
    }

    public function test_documentation_of_this_repository_is_consistent(): void
    {
        $this->assertSame([], (new DocumentationChecker(dirname(__DIR__, 2)))->problems());
    }

    public function test_accepts_consistent_documentation(): void
    {
        $this->assertSame([], (new DocumentationChecker($this->project->root))->problems());
    }

    #[DataProvider('harmlessDocuments')]
    public function test_accepts(string $path, string $contents): void
    {
        $this->project->write($path, $contents);

        $this->assertSame([], (new DocumentationChecker($this->project->root))->problems());
    }

    public function test_ignores_another_adr_in_a_supersession_link_target(): void
    {
        $this->project->write('docs/adr/0001-old.md', str_replace('[ADR-0002](0002-new.md)', '[ADR-0003](0003-newer.md)', self::ADR));
        $this->project->write('docs/adr/0002-new.md', "# ADR-0002: New\n\n- **Status:** accepted\n- **Date:** 2026-12-19\n");
        $this->project->write('docs/adr/0003-newer.md', "# ADR-0003: Newer\n\n- **Status:** accepted\n- **Date:** 2026-12-20\n- **Supersedes:** [ADR-0001](0001-old.md#ADR-0002)\n");

        $this->assertSame([], (new DocumentationChecker($this->project->root))->problems());
    }

    public function test_accepts_supersession_of_an_adr_with_four_digits(): void
    {
        // PHP turns the array key "1000" into an integer, but not "0001".
        $this->project->write('docs/adr/1000-old.md', "# ADR-1000: Old\n\n- **Status:** superseded by [ADR-1001](1001-new.md)\n- **Date:** 2026-12-18\n");
        $this->project->write('docs/adr/1001-new.md', "# ADR-1001: New\n\n- **Status:** accepted\n- **Date:** 2026-12-19\n- **Supersedes:** [ADR-1000](1000-old.md)\n");

        $this->assertSame([], (new DocumentationChecker($this->project->root))->problems());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function harmlessDocuments(): iterable
    {
        yield 'links in code' => ['README.md', "Write `[card](S-NNN.md)`.\n\n```\n[x](gone.md)\n```\n"];
        yield 'link with code before an example' => ['README.md', 'Use [`x`](README.md), write `[card](S-NNN.md)`.'];
        yield 'example after an escaped backslash' => ['README.md', '\\\\\\\\`[x](gone.md)`'];
        yield 'escaped character between brackets' => ['README.md', '[x]\\`(gone.md)'];
        yield 'code between brackets' => ['README.md', '[x]`a`(gone.md)'];
        yield 'README next to the ADRs' => ['docs/adr/README.md', '# Decisions'];
        yield 'made-up card in the tests of the documentation' => ['tests/Docs/CheckerTest.php', '<?php // S-999'];
        yield 'rejected ADR' => ['docs/adr/0003-no.md', "# ADR-0003: No\n\n- **Status:** rejected\n- **Date:** 2026-12-20\n"];
    }

    #[DataProvider('inconsistencies')]
    public function test_reports_inconsistency(string $path, string $contents, string $problem): void
    {
        $this->project->write($path, $contents);

        $this->assertSame([$problem], (new DocumentationChecker($this->project->root))->problems());
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function inconsistencies(): iterable
    {
        yield 'broken link' => ['README.md', '[x](docs/gone.md#part)', 'README.md: the link to docs/gone.md is broken.'];
        yield 'broken link before other code' => ['README.md', 'See [`a`](gone.md) and run `b`.', 'README.md: the link to gone.md is broken.'];
        yield 'broken link between escaped backticks' => ['README.md', '\\`[a](gone.md)\\`', 'README.md: the link to gone.md is broken.'];
        yield 'broken link after an escaped backslash' => ['README.md', '\\\\\\\\`safe` [x](gone.md) `tail`', 'README.md: the link to gone.md is broken.'];
        yield 'supersession without a link' => ['docs/adr/0003-newer.md', "# ADR-0003: Newer\n\n- **Status:** accepted\n- **Date:** 2026-12-20\n- **Supersedes:** ADR-0002\n", 'docs/adr/0002-new.md: the status must be "superseded by ADR-0003".'];
        yield 'unknown card in code' => ['src/Code.php', '<?php // TODO(S-999): finish', 'src/Code.php: S-999 does not exist.'];
        yield 'unknown card in a test' => ['tests/CodeTest.php', '<?php // S-999', 'tests/CodeTest.php: S-999 does not exist.'];
        yield 'unknown card in a script of the tests' => ['tests/run.sh', '# S-999', 'tests/run.sh: S-999 does not exist.'];
        yield 'unknown card in a PHP file of the root' => ['tool.php', '<?php // S-999', 'tool.php: S-999 does not exist.'];
        yield 'unknown card in the research' => ['research/README.md', 'S-999', 'research/README.md: S-999 does not exist.'];
        yield 'unknown card in the data' => ['spec/data.json', '{"note": "S-999"}', 'spec/data.json: S-999 does not exist.'];
        yield 'unknown ADR' => ['README.md', 'See ADR-0009.', 'README.md: ADR-0009 does not exist.'];
        yield 'unknown ADR in CI' => ['.github/dependabot.yml', '# ADR-0009', '.github/dependabot.yml: ADR-0009 does not exist.'];
        yield 'unlisted card' => ['docs/sprints/S-102-second.md', str_replace('S-101', 'S-102', self::CARD), 'docs/sprints/S-102-second.md: the sprint README does not list this card.'];
        yield 'different title' => ['docs/sprints/S-101-first.md', str_replace('First', 'Other', self::CARD), 'docs/sprints/S-101-first.md: the title differs from the sprint README.'];
        yield 'missing section' => ['docs/sprints/S-101-first.md', str_replace("## Tests\n", '', self::CARD), 'docs/sprints/S-101-first.md: the section "Tests" is missing.'];
        yield 'wrong ADR heading' => ['docs/adr/0001-old.md', str_replace('# ADR-0001', '# ADR-0002', self::ADR), 'docs/adr/0001-old.md: the heading must start with "# ADR-0001: ".'];
        yield 'unknown ADR status' => ['docs/adr/0001-old.md', str_replace('superseded by', 'replaced by', self::ADR), 'docs/adr/0001-old.md: the status is missing or unknown.'];
        yield 'ADR without date' => ['docs/adr/0001-old.md', str_replace('2026-12-18', 'soon', self::ADR), 'docs/adr/0001-old.md: the date is missing.'];
        yield 'one-sided supersession' => ['docs/adr/0002-new.md', "# ADR-0002: New\n\n- **Status:** accepted\n- **Date:** 2026-12-19\n", 'docs/adr/0001-old.md: ADR-0002 does not name ADR-0001 under "Supersedes".'];
        yield 'superseded ADR still accepted' => ['docs/adr/0001-old.md', "# ADR-0001: Old\n\n- **Status:** accepted\n- **Date:** 2026-12-18\n", 'docs/adr/0001-old.md: the status must be "superseded by ADR-0002".'];
        yield 'ADR superseded twice' => ['docs/adr/0003-newer.md', "# ADR-0003: Newer\n\n- **Status:** accepted\n- **Date:** 2026-12-20\n- **Supersedes:** [ADR-0001](0001-old.md)\n", 'docs/adr/0001-old.md: the status must be "superseded by ADR-0003".'];
        yield 'two cards with one number' => ['docs/sprints/S-101-again.md', self::CARD, 'docs/sprints/S-101-again.md: another file has the same number.'];
        yield 'two ADRs with one number' => ['docs/adr/0001-again.md', self::ADR, 'docs/adr/0001-again.md: another file has the same number.'];
        yield 'invalid JSON' => ['spec/data.json', '{', 'spec/data.json: invalid JSON.'];
        yield 'untested Laravel version' => ['composer.json', '{"require": {"illuminate/support": "^11.0 || ^12.0 || ^13.0"}}', 'composer.json allows Laravel 11, 12, 13, but CI tests 11, 12.'];
    }
}
