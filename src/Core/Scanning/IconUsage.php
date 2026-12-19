<?php

declare(strict_types=1);

namespace Iconshed\Core\Scanning;

use InvalidArgumentException;

final readonly class IconUsage
{
    public UsageKind $kind;

    private function __construct(
        public ?string $name,
        public ?string $expression,
        public string $file,
        public int $line,
    ) {
        if (($name ?? $expression) === '') {
            throw new InvalidArgumentException('An icon usage needs a name or an expression.');
        }

        if ($line < 1) {
            throw new InvalidArgumentException("Line numbers start at 1, got {$line}.");
        }

        $this->kind = $name === null ? UsageKind::Dynamic : UsageKind::Exact;
    }

    public static function exact(string $name, string $file, int $line): self
    {
        return new self($name, null, $file, $line);
    }

    /**
     * @param  string  $expression  The source code that decides the name, e.g. "$icon".
     */
    public static function dynamic(string $expression, string $file, int $line): self
    {
        return new self(null, $expression, $file, $line);
    }
}
