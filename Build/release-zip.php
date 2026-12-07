<?php

/*
 * The ZIP of the extension as it is sold: <folder>/<key>_<version>.zip, the files at its root. It is uploaded in the
 * Extension Manager of a TYPO3 without Composer, or unpacked into packages/<key>/ of a Composer installation.
 *
 * - The files are those of the commit (git archive): what .gitattributes marks "export-ignore" (tests, CI, Build/)
 *   is not in it.
 * - composer.json gets the version of ext_emconf.php: without Git, Composer knows the version only from there.
 * - Build/release-zip-extra.php, when the extension has one, adds files of its own (the Report: TCPDF).
 *
 *   php Build/release-zip.php [<folder>, default: build] [<commit>, default: HEAD]
 *
 * The same file is in lms3scormplayer, lms3scormreport, lms3pdfslides and lms3scormcreator.
 */

declare(strict_types=1);

$root = dirname(__DIR__);
$out = $argv[1] ?? 'build';
$commit = $argv[2] ?? 'HEAD';

$composer = json_decode((string)file_get_contents($root . '/composer.json'), true, 512, JSON_THROW_ON_ERROR);
$key = (string)($composer['extra']['typo3/cms']['extension-key'] ?? '');
$version = (static function (string $file): string {
    $_EXTKEY = 'extension';
    $EM_CONF = [];
    include $file;
    return (string)($EM_CONF['extension']['version'] ?? '');
})($root . '/ext_emconf.php');
if ($key === '' || preg_match('/^\d+\.\d+\.\d+$/', $version) !== 1) {
    fwrite(STDERR, "composer.json needs extra.typo3/cms.extension-key, ext_emconf.php a version like 14.0.0\n");
    exit(1);
}

$work = sys_get_temp_dir() . '/release-zip-' . bin2hex(random_bytes(6));
mkdir($work, 0777, true);
$command = sprintf('git -C %s archive --format=tar %s | tar -x -C %s', escapeshellarg($root), escapeshellarg($commit), escapeshellarg($work));
exec($command, $output, $code);
if ($code !== 0 || !is_file($work . '/ext_emconf.php')) {
    fwrite(STDERR, "git archive of $commit failed\n");
    exit(1);
}

$manifest = json_decode((string)file_get_contents($work . '/composer.json'), true, 512, JSON_THROW_ON_ERROR);
$manifest = array_slice($manifest, 0, 1, true) + ['version' => $version] + $manifest;
file_put_contents($work . '/composer.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");

if (is_file($root . '/Build/release-zip-extra.php')) {
    (static function (string $dir) use ($root): void {
        require $root . '/Build/release-zip-extra.php';
    })($work);
}

if (!is_dir($out)) {
    mkdir($out, 0777, true);
}
$zipFile = rtrim($out, '/') . '/' . $key . '_' . $version . '.zip';
$zip = new ZipArchive();
if ($zip->open($zipFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    fwrite(STDERR, "cannot write $zipFile\n");
    exit(1);
}
$files = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($work, FilesystemIterator::SKIP_DOTS)) as $file) {
    $files[] = substr($file->getPathname(), strlen($work) + 1);
}
sort($files);
foreach ($files as $file) {
    $zip->addFile($work . '/' . $file, $file);
}
$zip->close();

exec('rm -rf ' . escapeshellarg($work));
echo $zipFile, ' (', count($files), ' files, ', round(filesize($zipFile) / 1024), " KB)\n";
