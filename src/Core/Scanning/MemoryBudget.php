<?php

declare(strict_types=1);

namespace Iconshed\Core\Scanning;

/**
 * Tells whether a step fits into the memory PHP may use: going over its limit cannot be caught and stops the whole run.
 */
final readonly class MemoryBudget
{
    /**
     * @param  int|null  $limitBytes  Not positive for no limit; null for the "memory_limit" of PHP, which can change.
     */
    public function __construct(private ?int $limitBytes = null) {}

    public function hasRoomFor(int $bytes): bool
    {
        $limit = $this->limitBytes ?? ini_parse_quantity(ini_get('memory_limit'));

        return $limit <= 0 || $limit - memory_get_usage() >= $bytes;
    }
}
