<?php

declare(strict_types=1);

namespace Iconshed\Core\Scanning;

/**
 * What an opened path turned out to be, before its contents are read.
 */
enum OpenedFile
{
    case InProject;
    case Outside;
    case NotRegular;

    /** The path is not the opened file any more, or cannot be resolved. */
    case Changed;
}
