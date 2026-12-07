<?php

declare(strict_types=1);

namespace LMS3\Lms3scormplayer\Service;

/* * *************************************************************
 *
 *  Copyright notice
 *
 *  All rights reserved
 *
 *  This script is part of the TYPO3 project. The TYPO3 project is
 *  free software; you can redistribute it and/or modify
 *  it under the terms of the GNU General Public License as published by
 *  the Free Software Foundation; either version 2 of the License, or
 *  (at your option) any later version.
 *
 *  The GNU General Public License can be found at
 *  http://www.gnu.org/copyleft/gpl.html.
 *
 *  This script is distributed in the hope that it will be useful,
 *  but WITHOUT ANY WARRANTY; without even the implied warranty of
 *  MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 *  GNU General Public License for more details.
 *
 *  This copyright notice MUST APPEAR in all copies of the script!
 * ************************************************************* */

use LMS3\Lms3scormplayer\Service\Progress\Decoder\CaptivateDecoder;
use LMS3\Lms3scormplayer\Service\Progress\Decoder\DecoderInterface;
use LMS3\Lms3scormplayer\Service\Progress\Decoder\DecoderRegistry;
use LMS3\Lms3scormplayer\Service\Progress\Decoder\ISpringDecoder;
use LMS3\Lms3scormplayer\Service\Progress\Decoder\ModuleDecoder;
use LMS3\Lms3scormplayer\Service\Progress\Decoder\RiseDecoder;
use LMS3\Lms3scormplayer\Service\Progress\Decoder\ViwisDecoder;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Log\LogManager;
use TYPO3\CMS\Core\Resource\Security\FileNameValidator;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * @author (c) 2026 Stefan Ramaker <sramaker@learntube.de>
 */
class ScormPlayerService
{
    /**
     * Configuration files of Apache, PHP (FPM/CGI) and IIS, lower case
     */
    private const DENIED_PACKAGE_FILE_NAMES = ['.htaccess', '.htpasswd', '.user.ini', 'php.ini', 'web.config'];

    /**
     * In the folder of an unpacked package: size and modification time of the ZIP it was
     * unpacked from. Web servers do not deliver files whose name starts with a dot.
     */
    public const MARKER_FILE = '.lms3scormplayer.json';

    /**
     * unpack() unpacks a package into a folder of this name next to the folder of the package
     * ("new") and names the folder it replaces like this until that is removed ("old").
     * A folder of a package (<uid>_<name>) is never named like that.
     */
    private const TEMPORARY_FOLDER_PREFIX = '.lms3scormplayer-';
    private const TEMPORARY_FOLDER_PATTERN = '/^\.lms3scormplayer-(?:new|old)-[0-9a-f]{16}$/';

    public function getIframeDomain(array $settings): string
    {
        $domain = '';
        if (
            array_key_exists('iframeDomain', $settings)
            && $settings['iframeDomain']
        ) {
            $domain = $settings['iframeDomain'];
        } else {
            if (isset($_SERVER['HTTPS'])) {
                $protocol = ($_SERVER['HTTPS'] && $_SERVER['HTTPS'] != "off") ? "https" : "http";
            } else {
                $protocol = 'http';
            }
            $domain = $protocol . "://" . $_SERVER['SERVER_NAME'] . '/';
        }
        return $domain;
    }

    /**
     * Directory a package is extracted to: <extractedScormPackagesPath>/<uid>_<zip name>/.
     * Earlier uploads of the same package record leave further <uid>_* directories
     * behind, so this must not be guessed from the uid alone.
     *
     * @param array{uid?: int|string, identifier?: ?string} $package
     */
    public function getExtractPath(array $package, array $settings): string
    {
        if (empty($package['uid'])) {
            return '';
        }
        return Environment::getPublicPath()
            . '/' . trim((string)($settings['extractedScormPackagesPath'] ?? 'scorm'), '/')
            . '/' . $this->getExtractFolderName(
                (int)($package['extract_uid'] ?? $package['uid']),
                (string)($package['identifier'] ?? '')
            ) . '/';
    }

    /**
     * Name of the folder of a package inside extractedScormPackagesPath: the uid of the record
     * whose ZIP is played (a translation has its own record) and the name of that ZIP
     */
    public function getExtractFolderName(int $uid, string $zipIdentifier): string
    {
        return $uid . '_' . basename($zipIdentifier, '.zip');
    }

    /**
     * A folder unpack() works with next to the folders of the packages. One that is still there
     * long after its request ended was left behind by a request that broke off.
     */
    public static function isTemporaryFolder(string $name): bool
    {
        return preg_match(self::TEMPORARY_FOLDER_PATTERN, $name) === 1;
    }

    public function extractPackage(string $zipFile, string $extractPath): void
    {
        if (!file_exists($extractPath)) {
            $zip = new \ZipArchive();
            // open() returns an error code (truthy) for a missing or broken file, true only on success
            if ($zip->open($zipFile) === true) {
                $this->extractAllowedEntries($zip, basename($zipFile), $extractPath);
            }
        }
    }

    /**
     * Unpacks a package like extractPackage() and keeps its folder up to date with its ZIP:
     * an editor can replace the ZIP by a file of the same name, which gives the same folder.
     *
     * The folder holds a marker with the size and the modification time of the ZIP it was
     * unpacked from, and a page view only compares the two. When they differ, the ZIP is
     * unpacked into a folder next to it, which then takes its place, so no page view gets a
     * half unpacked package. A ZIP that cannot be unpacked changes nothing.
     */
    public function unpack(string $zipFile, string $extractPath): void
    {
        $folder = rtrim($extractPath, '/');
        $zipState = $this->zipState($zipFile);
        if ($folder === '' || $zipState === null) {
            return;
        }

        if (is_dir($folder)) {
            $unpackedState = $this->readMarker($folder);
            if ($unpackedState === $zipState) {
                return;
            }
            if ($unpackedState === null) {
                // Unpacked by a version that wrote no marker. Taken as the content of the ZIP as
                // it is now: an update of the extension must not unpack every package again.
                $this->writeMarker($folder, $zipState);
                return;
            }
        }

        $zip = new \ZipArchive();
        if ($zip->open($zipFile) !== true) {
            // e.g. an upload that is not complete yet: the next page view tries again
            return;
        }
        // A name of its own for every request: two page views at once do not write into the same folder
        $new = dirname($folder) . '/' . self::TEMPORARY_FOLDER_PREFIX . 'new-' . bin2hex(random_bytes(8));
        try {
            if (
                $this->extractAllowedEntries($zip, basename($zipFile), $new)
                // a ZIP without any file that may be unpacked creates no folder
                && (is_dir($new) || @mkdir($new, 0777, true))
                && $this->writeMarker($new, $zipState)
            ) {
                $this->putInPlace($new, $folder, $zipState);
            } else {
                GeneralUtility::makeInstance(LogManager::class)->getLogger(self::class)->error(
                    'SCORM package {package} was not unpacked: not every file of it could be written to {folder}',
                    ['package' => basename($zipFile), 'folder' => dirname($folder)]
                );
            }
        } finally {
            // Still there when it was not put in place, also after the error handler turned a
            // warning of ZipArchive into an exception
            GeneralUtility::rmdir($new, true);
        }
    }

    /**
     * Moves a completely unpacked package to the place of its folder. Another request may have
     * done that meanwhile: what it put in place stays, and the copy of this request stays
     * where it is for the caller to remove.
     *
     * @param array{size: int, mtime: int} $zipState
     */
    private function putInPlace(string $new, string $folder, array $zipState): void
    {
        // a second look at the folder: unpacking took its time
        clearstatcache(true, $folder);
        $old = null;
        if (is_dir($folder)) {
            if ($this->readMarker($folder) === $zipState) {
                return;
            }
            $old = dirname($folder) . '/' . self::TEMPORARY_FOLDER_PREFIX . 'old-' . bin2hex(random_bytes(8));
            if (!@rename($folder, $old)) {
                // moved away by another request at this moment
                $old = null;
            }
        }
        // Fails when a folder with files is in place again: the package of another request
        @rename($new, $folder);
        if ($old !== null) {
            GeneralUtility::rmdir($old, true);
        }
    }

    /**
     * Unpacks the files of an opened ZIP that may lie in the public folder and closes it
     *
     * @return bool false: not every one of these files could be written
     */
    private function extractAllowedEntries(\ZipArchive $zip, string $packageName, string $target): bool
    {
        // The package is unpacked below the document root: only files the web server
        // delivers as they are, none it would run or read as its configuration
        $entries = [];
        $skipped = [];
        for ($index = 0; $index < $zip->numFiles; $index++) {
            $name = $zip->getNameIndex($index);
            if ($name === false) {
                continue;
            }
            if ($this->isAllowedPackageEntry($name)) {
                $entries[] = $name;
            } else {
                $skipped[] = $name;
            }
        }
        $unpacked = $entries === [] || $zip->extractTo($target, $entries);
        $zip->close();
        if ($skipped !== []) {
            GeneralUtility::makeInstance(LogManager::class)->getLogger(self::class)->warning(
                'SCORM package {package}: {count} file(s) not unpacked, the web server could run them or'
                . ' read them as configuration: {files}',
                [
                    'package' => $packageName,
                    'count' => count($skipped),
                    'files' => implode(', ', array_slice($skipped, 0, 20)),
                ]
            );
        }

        return $unpacked;
    }

    /**
     * What tells a ZIP from a file of the same name that replaced it
     *
     * @return array{size: int, mtime: int}|null null: there is no such file
     */
    private function zipState(string $zipFile): ?array
    {
        // not what PHP remembers from an earlier look, also in a process that runs for long
        clearstatcache(true, $zipFile);
        if (!is_file($zipFile)) {
            return null;
        }
        $size = filesize($zipFile);
        $modified = filemtime($zipFile);

        return $size === false || $modified === false ? null : ['size' => $size, 'mtime' => $modified];
    }

    /**
     * @return array{size: int, mtime: int}|null null: no marker, or not one this class wrote
     */
    private function readMarker(string $folder): ?array
    {
        $content = @file_get_contents($folder . '/' . self::MARKER_FILE, false, null, 0, 1024);
        $marker = is_string($content) ? json_decode($content, true) : null;
        if (!is_array($marker) || !is_int($marker['size'] ?? null) || !is_int($marker['mtime'] ?? null)) {
            return null;
        }

        return ['size' => $marker['size'], 'mtime' => $marker['mtime']];
    }

    /**
     * @param array{size: int, mtime: int} $zipState
     */
    private function writeMarker(string $folder, array $zipState): bool
    {
        return @file_put_contents($folder . '/' . self::MARKER_FILE, (string)json_encode($zipState)) !== false;
    }

    /**
     * A file or folder of a package that may be unpacked into the public folder.
     * Not allowed: what TYPO3 refuses as an upload (fileDenyPattern: PHP and other
     * scripts, .htaccess), further configuration files of web servers and of PHP,
     * and paths that lead out of the folder of the package.
     */
    public function isAllowedPackageEntry(string $entryName): bool
    {
        $path = str_replace('\\', '/', $entryName);
        if ($path === '' || $path[0] === '/' || preg_match('/^[a-z]:/i', $path) === 1) {
            return false;
        }

        $fileNameValidator = GeneralUtility::makeInstance(FileNameValidator::class);
        foreach (explode('/', rtrim($path, '/')) as $segment) {
            if ($segment === '..') {
                return false;
            }
            if ($segment === '' || $segment === '.') {
                continue;
            }
            if (
                !$fileNameValidator->isValid($segment)
                // also when the pattern of the installation was changed or emptied
                || preg_match('/' . FileNameValidator::DEFAULT_FILE_DENY_PATTERN . '/iu', $segment) === 1
                || in_array(strtolower($segment), self::DENIED_PACKAGE_FILE_NAMES, true)
            ) {
                return false;
            }
        }

        return true;
    }

    public function resolveStartFile(string $extractPath, string $webScormDir, bool &$version2004): string
    {
        $startFile = $webScormDir . 'index.html';
        $version2004 = false;

        $manifestFile = null;
        $manifestRelativePath = '';
        if (file_exists($extractPath)) {
            $dirIterator = new \RecursiveDirectoryIterator($extractPath, \FilesystemIterator::SKIP_DOTS);
            $iterator = new \RecursiveIteratorIterator($dirIterator, \RecursiveIteratorIterator::SELF_FIRST);
            foreach ($iterator as $file) {
                if ($file->isFile() && strtolower($file->getFilename()) === 'imsmanifest.xml') {
                    $manifestFile = $file->getPathname();
                    $manifestDir = rtrim($file->getPath(), '/\\');
                    $trimmedExtractPath = rtrim($extractPath, '/\\');
                    if (strpos($manifestDir, $trimmedExtractPath) === 0) {
                        $manifestRelativePath = substr($manifestDir, strlen($trimmedExtractPath));
                        if ($manifestRelativePath !== '') {
                            $manifestRelativePath = trim($manifestRelativePath, '/\\') . '/';
                        }
                    }
                    break;
                }
            }
        }

        $XMLDoc = $manifestFile !== null && file_exists($manifestFile) ? @simplexml_load_file($manifestFile) : false;
        if ($XMLDoc !== false) {
            $version2004 = $this->isScorm2004Manifest($XMLDoc);

            foreach ($XMLDoc->resources->resource ?? [] as $resource) {
                if (
                    $resource->attributes('adlcp', true)
                    && ((
                        $resource->attributes('adlcp', true)->scormType
                        && (string)$resource->attributes('adlcp', true)->scormType == 'sco'
                    ) || (
                        $resource->attributes('adlcp', true)->scormtype
                        && (string)$resource->attributes('adlcp', true)->scormtype == 'sco'
                    ))
                ) {
                    if (isset($resource['href'])) {
                        $startFile = $webScormDir . $manifestRelativePath . $resource['href'];
                        break;
                    }
                }
            }
        } else {
            if (file_exists($extractPath)) {
                $dirIterator = new \RecursiveDirectoryIterator($extractPath, \FilesystemIterator::SKIP_DOTS);
                $iterator = new \RecursiveIteratorIterator($dirIterator, \RecursiveIteratorIterator::SELF_FIRST);
                foreach ($iterator as $file) {
                    if ($file->isFile() && strtolower($file->getFilename()) === 'index.html') {
                        $indexRelativePath = substr($file->getPathname(), strlen($extractPath));
                        $startFile = $webScormDir . ltrim($indexRelativePath, '/\\');
                        break;
                    }
                }
            }
        }

        return $startFile;
    }

    /**
     * SCORM 2004 or SCORM 1.2? The version the manifest states decides: "2004 3rd Edition",
     * "2004 4th Edition" and "CAM 1.3" (the 1st and 2nd edition of SCORM 2004) are 2004, "1.2" is 1.2.
     * Only a manifest that states no version is told by the namespaces it declares.
     */
    public function isScorm2004Manifest(\SimpleXMLElement $manifest): bool
    {
        $schemaVersion = strtolower(trim((string)($manifest->metadata->schemaversion ?? '')));
        if (str_contains($schemaVersion, '2004') || str_starts_with($schemaVersion, 'cam 1.3')) {
            return true;
        }
        if ($schemaVersion !== '') {
            return false;
        }

        $namespaces = implode(' ', $manifest->getDocNamespaces(true));

        return str_contains($namespaces, 'adlcp_v1p3') && !str_contains($namespaces, 'adlcp_rootv1p2');
    }

    public function decodeSuspendData(
        string $suspendData,
        ?string &$detectedDecoder = null,
        ?string $cachedDecoder = null,
        string $packageDir = ''
    ): ?float {
        if (!empty($cachedDecoder) && class_exists($cachedDecoder)) {
            /** @var DecoderInterface $decoder */
            $decoder = GeneralUtility::makeInstance($cachedDecoder);
            if ($decoder->canDecode($suspendData)) {
                $detectedDecoder = $cachedDecoder;
                return $decoder->decode($suspendData, $packageDir);
            }
        }

        /** @var DecoderRegistry $registry */
        $registry = GeneralUtility::makeInstance(DecoderRegistry::class);
        $match = $registry->findDecoder($suspendData);
        if ($match !== null) {
            $detectedDecoder = $match[1];
            return $match[0]->decode($suspendData, $packageDir);
        }

        return null;
    }

    public function detectDecoder(string $extractPath): ?string
    {
        if (empty($extractPath) || !file_exists($extractPath)) {
            return null;
        }

        if (
            file_exists($extractPath . '/scormcontent/lib/lzwcompress.js')
            || file_exists($extractPath . '/scormcontent/lib/player-0.0.11.min.js')
        ) {
            return RiseDecoder::class;
        }

        if (
            file_exists($extractPath . '/res/index.html')
            && is_dir($extractPath . '/res/data')
        ) {
            return ISpringDecoder::class;
        }

        if (
            file_exists($extractPath . '/project.js')
            || is_dir($extractPath . '/dr')
        ) {
            return CaptivateDecoder::class;
        }

        if (
            is_dir($extractPath . '/ViversaWBTPlayer')
            || file_exists($extractPath . '/app/js/viewerConfig.js')
        ) {
            return ViwisDecoder::class;
        }

        // a learning module of the shell of the package builder (Builder\ModuleShell)
        if (file_exists($extractPath . '/lib/shell.js') && file_exists($extractPath . '/index.html')) {
            return ModuleDecoder::class;
        }

        return null;
    }
}
