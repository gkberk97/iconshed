<?php

declare(strict_types=1);

namespace Iconshed\Tests\Core\Scanning;

use Iconshed\Core\Scanning\PathResolver;
use PHPUnit\Framework\TestCase;

final class PathResolverTest extends TestCase
{
    public function test_a_project_can_be_the_root_of_the_file_system(): void
    {
        // As in a container. The path of such a project already ends in a separator.
        $root = PHP_OS_FAMILY === 'Windows' ? 'C:\\' : '/';

        $this->assertTrue((new PathResolver)->isInside($root, $root.'app'.DIRECTORY_SEPARATOR.'Menu.php'));
    }
}
