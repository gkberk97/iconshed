<?php

declare(strict_types=1);

namespace Iconshed\Tests\Core\Scanning;

use Iconshed\Core\Scanning\IconUsage;
use Iconshed\Core\Scanning\UsageKind;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class IconUsageTest extends TestCase
{
    public function test_exact_usage_has_a_name_and_no_expression(): void
    {
        $usage = IconUsage::exact('heroicon-o-home', 'app/Menu.php', 3);

        $this->assertSame(UsageKind::Exact, $usage->kind);
        $this->assertSame('heroicon-o-home', $usage->name);
        $this->assertNull($usage->expression);
        $this->assertSame('app/Menu.php', $usage->file);
        $this->assertSame(3, $usage->line);
    }

    public function test_dynamic_usage_has_an_expression_and_no_name(): void
    {
        $usage = IconUsage::dynamic('$icon', 'app/Menu.php', 3);

        $this->assertSame(UsageKind::Dynamic, $usage->kind);
        $this->assertNull($usage->name);
        $this->assertSame('$icon', $usage->expression);
    }

    public function test_rejects_empty_name(): void
    {
        $this->expectException(InvalidArgumentException::class);

        IconUsage::exact('', 'app/Menu.php', 1);
    }

    public function test_rejects_empty_expression(): void
    {
        $this->expectException(InvalidArgumentException::class);

        IconUsage::dynamic('', 'app/Menu.php', 1);
    }

    public function test_rejects_line_below_one(): void
    {
        $this->expectException(InvalidArgumentException::class);

        IconUsage::exact('heroicon-o-home', 'app/Menu.php', 0);
    }
}
