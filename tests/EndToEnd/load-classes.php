<?php

declare(strict_types=1);

// Loads every class of the installed package. A class that extends or implements something from a
// development package stops with an error; composer-dependency-analyser finds other uses.

if (! isset($argv[1])) {
    fwrite(STDERR, "Usage: load-classes.php <application>\n");
    exit(1);
}

$application = $argv[1];
$source = $application.'/vendor/gkberk97/iconshed/src';

require $application.'/vendor/autoload.php';

$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS));
$count = 0;

foreach ($files as $file) {
    assert($file instanceof SplFileInfo);

    if ($file->getExtension() !== 'php') {
        continue;
    }

    $class = 'Iconshed\\'.strtr(substr($file->getPathname(), strlen($source) + 1, -4), '/', '\\');

    if (! class_exists($class) && ! interface_exists($class) && ! trait_exists($class)) {
        fwrite(STDERR, "FAILED: {$class} cannot be loaded\n");
        exit(1);
    }

    $count++;
}

if ($count === 0) {
    fwrite(STDERR, "FAILED: the installed package has no classes\n");
    exit(1);
}

echo "Loaded {$count} classes\n";
