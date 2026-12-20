<?php

declare(strict_types=1);

namespace Iconshed\Tests\Architecture;

use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<SizeLimitsRule>
 */
final class SizeLimitsRuleTest extends RuleTestCase
{
    protected function getRule(): Rule
    {
        // Small limits keep the fixture readable.
        return new SizeLimitsRule(__DIR__.'/Fixtures', maxFileLines: 70, maxBodyLines: 5, maxParameters: 2, maxNesting: 2);
    }

    public function test_reports_functions_over_a_limit(): void
    {
        $this->analyse([__DIR__.'/Fixtures/functions.php'], [
            ['Function body has 6 lines, the limit is 5.', 15],
            ['Function has 3 parameters, the limit is 2.', 25],
            ['Code is nested 3 levels deep, the limit is 2.', 31],
            ['Code is nested 3 levels deep, the limit is 2.', 54],
        ]);
    }

    public function test_reports_a_file_over_the_limit(): void
    {
        $this->analyse([__DIR__.'/Fixtures/long-file.php'], [
            ['File has 71 lines, the limit is 70.', 1],
        ]);
    }

    public function test_ignores_files_outside_the_directory(): void
    {
        $this->analyse([__DIR__.'/../Core/Scanning/SourceFinderTest.php'], []);
    }
}
