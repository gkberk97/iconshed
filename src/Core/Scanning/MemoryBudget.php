<?php

declare(strict_types=1);

namespace Iconshed\Core\Scanning;

/**
 * Tells whether a step fits into the memory PHP may use: going over its limit cannot be caught and stops the whole run.
 */
final readonly class MemoryBudget
{
    /** Left free: PHP reserves memory in blocks of 2 MB and cannot use every gap in them. */
    private const RESERVE_BYTES = 8 * 1024 * 1024;

    /**
     * @param  int|null  $limitBytes  Not positive for no limit; null for the "memory_limit" of PHP, which can change.
     */
    public function __construct(private ?int $limitBytes = null) {}

    public function hasRoomFor(int $bytes): bool
    {
        $limit = $this->limitBytes ?? ini_parse_quantity(ini_get('memory_limit'));

        if ($limit <= 0 || $this->fits($bytes, $limit)) {
            return true;
        }

        // Blocks PHP keeps after a large file count as in use until it gives them back.
        gc_mem_caches();

        return $this->fits($bytes, $limit);
    }

    /**
     * PHP compares its limit with the memory it has reserved, not with the memory in use.
     */
    private function fits(int $bytes, int $limit): bool
    {
        return $limit - memory_get_usage(true) - self::RESERVE_BYTES >= $bytes;
    }
}
