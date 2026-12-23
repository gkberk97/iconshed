<?php

declare(strict_types=1);

namespace Iconshed\Tests\Core\Scanning;

use Iconshed\Core\Scanning\MemoryBudget;
use PHPUnit\Framework\TestCase;

final class MemoryBudgetTest extends TestCase
{
    public function test_counts_the_memory_already_in_use(): void
    {
        $budget = new MemoryBudget(memory_get_usage() + 10_000_000);

        $this->assertTrue($budget->hasRoomFor(9_000_000));
        $this->assertFalse($budget->hasRoomFor(11_000_000));
    }

    public function test_has_room_without_a_limit(): void
    {
        $this->assertTrue((new MemoryBudget(-1))->hasRoomFor(PHP_INT_MAX));
    }

    public function test_takes_the_limit_of_php_as_it_is_now(): void
    {
        $budget = new MemoryBudget;
        $previous = ini_get('memory_limit');

        try {
            ini_set('memory_limit', '1G');
            $this->assertTrue($budget->hasRoomFor(500_000_000));
            $this->assertFalse($budget->hasRoomFor(1_100_000_000));
            ini_set('memory_limit', '-1');
            $this->assertTrue($budget->hasRoomFor(1_100_000_000));
        } finally {
            ini_set('memory_limit', $previous);
        }
    }
}
