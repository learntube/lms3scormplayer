<?php

declare(strict_types=1);

namespace LMS3\Lms3scormplayer\Builder;

use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Turns a PackageFolder into a SCORM 1.2 package: the manifest with one SCO (index.html) that lists every
 * file, and the ZIP. The package carries everything it needs, so it runs in the LMS3 SCORM player, in any
 * other LMS and opened directly.
 *
 * The adapter (lib/scorm.js by convention) gives the page of the package window.LMS3Scorm: it finds the API
 * of the LMS, and does nothing when there is none.
 *
 * @author (c) 2026 Stefan Ramaker <sramaker@learntube.de>
 */
final class ScormPackageWriter
{
    public const MANIFEST = 'imsmanifest.xml';
    public const ADAPTER = 'EXT:lms3scormplayer/Resources/Private/Builder/scorm12.js';

    // already compressed: stored as they are, packing them again only costs time
    private const STORED = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'mp4', 'm4v', 'webm', 'ogv', 'mp3', 'm4a', 'ogg', 'oga', 'opus', 'woff', 'woff2', 'zip'];

    /**
     * @throws BuildException
     */
    public function addAdapter(PackageFolder $folder, string $relative = 'lib/scorm.js'): void
    {
        $folder->copy(GeneralUtility::getFileAbsFileName(self::ADAPTER), $relative);
    }

    /**
     * Writes the manifest into the folder and packs the folder into a ZIP
     *
     * @param string $identifier of the package, e.g. "checklist-184"; anything but letters, digits, "_", "." and "-" becomes "-"
     * @param int $version of the package, the version attribute of the manifest
     * @param string $title of the package and of its one item
     * @return string the path of the ZIP
     * @throws BuildException
     */
    public function write(PackageFolder $folder, string $identifier, int $version, string $title, string $zipPath): string
    {
        // the manifest lists itself
        $files = array_values(array_unique([...$folder->files(), self::MANIFEST]));
        sort($files);
        $folder->write(self::MANIFEST, self::manifest($identifier, $version, $title, $files));
        $this->zip($folder, $zipPath);

        return $zipPath;
    }

    /**
     * SCORM 1.2 manifest: one organization with one SCO (index.html) that lists every file of the package
     *
     * @param list<string> $files
     */
    public static function manifest(string $identifier, int $version, string $title, array $files): string
    {
        $h = static fn(string $s): string => htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $id = preg_replace('/[^A-Za-z0-9_.-]/', '-', $identifier) ?: 'package';
        $fileList = implode("\n", array_map(static fn(string $f): string => '      <file href="' . $h($f) . '"/>', $files));

        return <<<XML
            <?xml version="1.0" encoding="UTF-8"?>
            <manifest identifier="{$h($id)}" version="{$version}"
                xmlns="http://www.imsproject.org/xsd/imscp_rootv1p1p2"
                xmlns:adlcp="http://www.adlnet.org/xsd/adlcp_rootv1p2"
                xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
                xsi:schemaLocation="http://www.imsproject.org/xsd/imscp_rootv1p1p2 imscp_rootv1p1p2.xsd http://www.imsglobal.org/xsd/imsmd_rootv1p2p1 imsmd_rootv1p2p1.xsd http://www.adlnet.org/xsd/adlcp_rootv1p2 adlcp_rootv1p2.xsd">
              <metadata>
                <schema>ADL SCORM</schema>
                <schemaversion>1.2</schemaversion>
              </metadata>
              <organizations default="org-{$h($id)}">
                <organization identifier="org-{$h($id)}">
                  <title>{$h($title)}</title>
                  <item identifier="item-1" identifierref="sco-1" isvisible="true">
                    <title>{$h($title)}</title>
                  </item>
                </organization>
              </organizations>
              <resources>
                <resource identifier="sco-1" type="webcontent" adlcp:scormtype="sco" href="index.html">
            {$fileList}
                </resource>
              </resources>
            </manifest>

            XML;
    }

    /**
     * @throws BuildException
     */
    private function zip(PackageFolder $folder, string $zipPath): void
    {
        $zip = new \ZipArchive();
        if ($zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new BuildException(BuildException::PACKAGE);
        }
        foreach ($folder->files() as $file) {
            $zip->addFile($folder->path($file), $file);
            if (in_array(strtolower(pathinfo($file, PATHINFO_EXTENSION)), self::STORED, true)) {
                $zip->setCompressionName($file, \ZipArchive::CM_STORE);
            }
        }
        if (!$zip->close()) {
            throw new BuildException(BuildException::PACKAGE);
        }
    }
}
