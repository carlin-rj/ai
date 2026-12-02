<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$phpBinary = $argv[1] ?? PHP_BINARY;

$targets = [$root.'/functions.php'];
foreach (['src', 'compat', 'database', 'config', 'tests/Compat'] as $directory) {
    $path = $root.'/'.$directory;
    if (! is_dir($path)) {
        continue;
    }

    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path));
    foreach ($iterator as $file) {
        if ($file->isFile() && $file->getExtension() === 'php') {
            $targets[] = $file->getPathname();
        }
    }
}

sort($targets);

$failures = 0;
foreach ($targets as $file) {
    $output = [];
    $exitCode = 0;
    exec(escapeshellarg($phpBinary).' -l '.escapeshellarg($file).' 2>&1', $output, $exitCode);

    if ($exitCode !== 0) {
        $failures++;
        fwrite(STDERR, 'FAIL: '.substr($file, strlen($root) + 1)."\n".implode("\n", $output)."\n");
    }
}

fwrite(STDOUT, sprintf("PHP syntax lint checked %d files with %s: %d failure(s).\n", count($targets), $phpBinary, $failures));

exit($failures > 0 ? 1 : 0);
