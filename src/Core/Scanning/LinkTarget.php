<?php

declare(strict_types=1);

namespace Iconshed\Core\Scanning;

/**
 * Where a linked file leads, seen from the project.
 */
enum LinkTarget
{
    case Inside;
    case Outside;

    /** The target or the project was there when the file was found, and is not now, as during a checkout. */
    case Missing;
}
