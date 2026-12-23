<?php

declare(strict_types=1);

namespace Iconshed\Core\Scanning;

/**
 * The steps of FilesystemSourceReader between which another process can change a path.
 */
enum ReadStep
{
    case IdentifyHandle;
    case ResolveProject;
    case ResolvePath;
    case CompareFile;
    case ResolveAgain;
    case Reopen;
}
