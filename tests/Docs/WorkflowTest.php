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

        $this->assertSame([], $this->forgottenJobs($workflow));
        // Without it the job is skipped after a failure, and GitHub accepts a skipped check.
        $this->assertMatchesRegularExpression('/^  passed:\n(?:    .*\n)*?    if: always\(\)$/m', $workflow);
    }

    public function test_finds_forgotten_jobs_in_every_notation(): void
    {
        $workflow = "jobs: # All jobs\n  tests:\n  audit: # Dependencies\n  'docs':\n    needs: [audit]\n  \"links\":\n  passed:\n    needs: [tests]\n";

        $this->assertSame(['audit', 'docs', 'links'], $this->forgottenJobs($workflow));
    }

    /**
     * @return list<string>
     */
    private function forgottenJobs(string $workflow): array
    {
        $jobs = preg_split('/^jobs:.*$/m', $workflow)[1] ?? '';

        preg_match_all('/^  ["\']?([\w-]+)["\']?:/m', $jobs, $names);
        preg_match('/^  passed:\n(?:    .*\n)*?    needs: \[(.+)\]$/m', $jobs, $needs);

        $this->assertContains('passed', $names[1], 'The jobs were not found.');

        return array_values(array_diff($names[1], explode(', ', $needs[1] ?? ''), ['passed']));
    }
}
