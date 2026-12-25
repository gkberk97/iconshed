<?php

declare(strict_types=1);

namespace Iconshed\Core\Scanning;

/**
 * Tells whether a step fits into the memory PHP may use: going over its limit cannot be caught and stops the whole run.
 * A limit outside PHP, such as that of a container, is not seen: set "memory_limit" below it, or pass a limit below it.
 */
final readonly class MemoryBudget
{
    /** Left free: PHP reserves memory in blocks of 2 MB and cannot use every gap in them. */
    private const RESERVE_BYTES = 8 * 1024 * 1024;

    /**
     * @param  int|null  $limitBytes  A limit besides the "memory_limit" of PHP; null or not positive for none. The lower
     *                                one counts, and that of PHP as it is when asked: PHP stops the run at it whatever
     *                                is allowed here.
     */
    public function __construct(private ?int $limitBytes = null) {}

    public function hasRoomFor(int $bytes): bool
    {
        // Not positive means no limit.
        $limits = array_filter([$this->limitBytes ?? 0, $this->readLimitOfPhp()], static fn (int $limit): bool => $limit > 0);
        $limit = $limits === [] ? null : min($limits);

        if ($limit === null || $this->fits($bytes, $limit)) {
            return true;
        }

        // Blocks PHP keeps after a large file count as in use until it gives them back.
        gc_mem_caches();

        return $this->fits($bytes, $limit);
    }

    /**
     * PHP also runs with a value such as "1.5G", which it takes as "1G". Reading it gives a warning, which must not stop
     * the scan where warnings become exceptions; "@" does not keep it from an error handler.
     */
    private function readLimitOfPhp(): int
    {
        // standards-exception(no early abstraction): one helper for the four copies of this handler is proposed, S-118
        set_error_handler(static fn (): bool => true);

        try {
            return ini_parse_quantity(ini_get('memory_limit'));
        } finally {
            restore_error_handler();
        }
    }

    /**
     * PHP compares its limit with the memory it has reserved, not with the memory in use.
     */
    private function fits(int $bytes, int $limit): bool
    {
        return $limit - memory_get_usage(true) - self::RESERVE_BYTES >= $bytes;
    }
}
