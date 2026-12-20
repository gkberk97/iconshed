<?php

declare(strict_types=1);

namespace Iconshed\Tests\Docs;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('tooling')]
final class WorkflowTest extends TestCase
{
    /**
     * The ruleset of main requires only "CI passed" (ADR-0006), so a job it does not need could fail unnoticed.
     */
    public function test_the_required_check_needs_every_other_job(): void
    {
        $workflow = (string) file_get_contents(dirname(__DIR__, 2).'/.github/workflows/tests.yml');
        $jobs = preg_split('/^jobs:$/m', $workflow)[1] ?? '';

        preg_match_all('/^  ([\w-]+):$/m', $jobs, $names);
        preg_match('/^    needs: \[(.+)\]$/m', $jobs, $needs);

        $this->assertContains('passed', $names[1]);
        $this->assertEqualsCanonicalizing([...explode(', ', $needs[1] ?? ''), 'passed'], $names[1]);
    }
}
