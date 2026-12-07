<?php

declare(strict_types=1);

namespace LMS3\Lms3scormplayer\Builder;

/**
 * The folders the SCORM player unpacked earlier versions of a built package into: <uid>_<name of the ZIP>/ in
 * its folder of unpacked packages. When a new package is created they are not played any more, but a
 * learner may be in the package at that moment, and its images and media are loaded as they are needed
 * (the slides of a slideshow as they come into view). So the version that was played until now stays for
 * a day; only then it goes.
 *
 * @author (c) 2026 Stefan Ramaker <sramaker@learntube.de>
 */
final class UnpackedVersions
{
    public const GRACE_SECONDS = 86400;

    /**
     * @param string $directory the folder the player unpacks into
     * @param string $current name of the ZIP of the package that was just created
     * @param list<string> $replaced names of the ZIPs the record had until now
     * @param int $now Unix time
     * @return list<string> the names of the folders that were removed
     */
    public function tidy(string $directory, int $uid, string $current, array $replaced, int $now): array
    {
        $keep = $this->folder($uid, $current);
        $replacedFolders = array_map(fn(string $zip): string => $this->folder($uid, $zip), $replaced);
        $removed = [];
        clearstatcache();
        foreach (glob($directory . '/' . $uid . '_*-v*', GLOB_ONLYDIR) ?: [] as $path) {
            $name = basename($path);
            if ($name === $keep || is_link($path)) {
                continue;
            }
            if (in_array($name, $replacedFolders, true)) {
                // its day starts now: the time of the folder is the time it stopped being the package
                @touch($path, $now);
                continue;
            }
            $modified = @filemtime($path);
            if ($modified !== false && $modified < $now - self::GRACE_SECONDS && $this->remove($path)) {
                $removed[] = $name;
            }
        }

        return $removed;
    }

    private function folder(int $uid, string $zip): string
    {
        return $uid . '_' . basename($zip, '.zip');
    }

    private function remove(string $path): bool
    {
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($items as $item) {
            $item->isDir() && !$item->isLink() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }

        return @rmdir($path);
    }
}
