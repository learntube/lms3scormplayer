<?php

declare(strict_types=1);

/*
 * Runs with the autoloader of the TYPO3 project the extension is installed
 * in (like the other lms3 extensions' "../../autoload.php"), found by walking
 * up from the current directory, so it also works through the path-repository
 * symlink. autoload-dev of an installed package is not part of that
 * autoloader, hence the Tests namespace is added here.
 */
$directory = getcwd();
$autoloader = null;
while ($directory !== dirname($directory)) {
    if (is_file($directory . '/vendor/autoload.php') && is_dir($directory . '/vendor/typo3')) {
        $autoloader = require $directory . '/vendor/autoload.php';
        break;
    }
    $directory = dirname($directory);
}

if (!$autoloader instanceof \Composer\Autoload\ClassLoader) {
    fwrite(STDERR, "Run the tests from inside a TYPO3 project that has lms3/lms3scormplayer installed.\n");
    exit(1);
}

$autoloader->addPsr4('LMS3\\Lms3scormplayer\\Tests\\', __DIR__);
