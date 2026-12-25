<?php

declare(strict_types=1);

namespace Iconshed\Tests\Core\Scanning;

use ErrorException;
use Iconshed\Core\Scanning\MemoryBudget;
use PHPUnit\Framework\TestCase;

final class MemoryBudgetTest extends TestCase
{
    public function test_counts_the_memory_already_in_use(): void
    {
        // Blocks an earlier test left behind would be given back in between and make room.
        gc_mem_caches();
        $budget = new MemoryBudget(memory_get_usage(true) + 20_000_000);

        $this->assertTrue($budget->hasRoomFor(9_000_000));
        $this->assertFalse($budget->hasRoomFor(13_000_000));
    }

    public function test_counts_memory_php_has_reserved_and_can_give_back(): void
    {
        $filler = array_map(static fn (int $size): string => str_repeat('x', 1_000 + $size % 7), range(1, 20_000));
        $budget = new MemoryBudget(memory_get_usage(true) + 9_000_000);
        unset($filler);

        $this->assertTrue($budget->hasRoomFor(15_000_000));
    }

    public function test_a_limit_of_its_own_never_loosens_the_one_of_php(): void
    {
        $previous = ini_get('memory_limit');

        try {
            ini_set('memory_limit', '1G');
            $this->assertFalse((new MemoryBudget(PHP_INT_MAX))->hasRoomFor(1_100_000_000));
            $this->assertTrue((new MemoryBudget(PHP_INT_MAX))->hasRoomFor(500_000_000));
            // Not positive means no limit of its own, as in "memory_limit".
            $this->assertFalse((new MemoryBudget(-1))->hasRoomFor(1_100_000_000));
            $this->assertTrue((new MemoryBudget(-1))->hasRoomFor(500_000_000));
        } finally {
            ini_set('memory_limit', $previous);
        }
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

    public function test_takes_a_limit_that_php_reads_with_a_warning(): void
    {
        // PHP takes it as "1G". Setting it gives the same warning as reading it.
        $previous = ini_get('memory_limit');
        @ini_set('memory_limit', '1.5G');
        set_error_handler(static function (int $level, string $message): never {
            throw new ErrorException($message, 0, $level);
        });

        try {
            $this->assertSame('1.5G', ini_get('memory_limit'));
            $this->assertTrue((new MemoryBudget)->hasRoomFor(500_000_000));
            $this->assertFalse((new MemoryBudget)->hasRoomFor(1_100_000_000));
        } finally {
            restore_error_handler();
            ini_set('memory_limit', $previous);
        }
    }
}
