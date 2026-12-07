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

/**
 * Which folders in the folder the packages are unpacked into nobody uses any more.
 *
 * A package is unpacked into <uid>_<name of its ZIP>/. The folder stays when the record is
 * deleted, and when an editor gives the record a ZIP of another name, which gets a folder of
 * its own. This class only tells which of these folders may go; it reads names and
 * modification times, the caller knows the package records and removes the folders.
 *
 * Nothing goes before a grace period is over: a learner may still be in the content of a
 * folder, and a folder may belong to a record that was created a moment ago.
 */
final class UnusedPackageFolders
{
    /**
     * A request that unpacks a package may still work on a temporary folder of this age,
     * whatever the grace period is
     */
    private const TEMPORARY_FOLDER_MIN_AGE = 3600;

    /**
     * @param string $directory absolute path of the folder the packages are unpacked into
     * @param array<int, list<string>> $currentFolders for every package record that exists, of every
     *                                                language: uid => the folder names of its ZIP as
     *                                                it is now (none for a record without a ZIP)
     * @param int $graceSeconds length of the grace period
     * @param int $now Unix time the ages are counted from
     * @return list<array{name: string, reason: string}> in the order of the names
     */
    public function find(string $directory, array $currentFolders, int $graceSeconds, int $now): array
    {
        clearstatcache();
        $unused = [];
        foreach (@scandir($directory) ?: [] as $name) {
            $path = $directory . '/' . $name;
            // Files are not ours. A symbolic link is never removed, nor anything behind it.
            if ($name === '.' || $name === '..' || is_link($path) || !is_dir($path)) {
                continue;
            }

            if (ScormPlayerService::isTemporaryFolder($name)) {
                if ($this->isOlderThan($path, max($graceSeconds, self::TEMPORARY_FOLDER_MIN_AGE), $now)) {
                    $unused[] = ['name' => $name, 'reason' => 'left behind by an unpacking that broke off'];
                }
                continue;
            }

            // Only names the player gives: the uid as it is written, without leading zeros
            if (
                preg_match('/^(\d+)_/', $name, $match) !== 1
                || (string)(int)$match[1] !== $match[1]
                || (int)$match[1] < 1
            ) {
                continue;
            }
            $uid = (int)$match[1];

            if (!array_key_exists($uid, $currentFolders)) {
                if ($this->isOlderThan($path, $graceSeconds, $now)) {
                    $unused[] = [
                        'name' => $name,
                        'reason' => sprintf('package record %d does not exist any more', $uid),
                    ];
                }
                continue;
            }
            if (in_array($name, $currentFolders[$uid], true)) {
                continue;
            }

            // The folder of an earlier ZIP of the record. It stays until the ZIP of today is unpacked
            // and has been for the grace period: until then it is all there is, or was a moment ago.
            foreach ($currentFolders[$uid] as $current) {
                $currentPath = $directory . '/' . $current;
                if (
                    !is_link($currentPath)
                    && is_dir($currentPath)
                    && $this->isOlderThan($currentPath, $graceSeconds, $now)
                ) {
                    $unused[] = [
                        'name' => $name,
                        'reason' => sprintf('package record %d is played from %s now', $uid, $current),
                    ];
                    break;
                }
            }
        }

        return $unused;
    }

    /**
     * By the modification time of the folder itself: the last time something was put directly
     * into it, which is when it was unpacked or, for a folder of an older version of the
     * player, when it got its marker
     */
    private function isOlderThan(string $folder, int $seconds, int $now): bool
    {
        $modified = @filemtime($folder);

        return $modified !== false && $modified < $now - $seconds;
    }
}
