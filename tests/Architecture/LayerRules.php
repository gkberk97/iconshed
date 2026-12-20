<?php

declare(strict_types=1);

namespace Iconshed\Tests\Architecture;

use PHPat\Selector\Selector;
use PHPat\Test\Attributes\TestRule;
use PHPat\Test\Builder\Rule;
use PHPat\Test\PHPat;

/**
 * Run by PHPStan through phpat, not by PHPUnit.
 */
final class LayerRules
{
    #[TestRule]
    public function core_depends_only_on_php_and_itself(): Rule
    {
        return PHPat::rule()
            ->classes(Selector::inNamespace('Iconshed\Core'))
            ->canOnly()->dependOn()
            ->classes(Selector::inNamespace('Iconshed\Core'), Selector::isStandardClass())
            ->because('the core must stay portable; CoreIndependenceTest checks functions such as config()');
    }

    #[TestRule]
    public function classes_are_final(): Rule
    {
        return PHPat::rule()
            ->classes(Selector::inNamespace('Iconshed'))
            ->excluding(
                Selector::inNamespace('Iconshed\Tests'),
                Selector::isAbstract(),
                Selector::isEnum(),
                Selector::isInterface(),
                Selector::isTrait(),
            )
            ->should()->beFinal()
            ->because('AGENTS.md makes final the default');
    }
}
