<?php

declare(strict_types=1);

namespace Iconshed\Core\Scanning;

enum UsageKind
{
    /** The icon name is known. */
    case Exact;

    /** An icon is used, but its name is only known at runtime. */
    case Dynamic;
}
