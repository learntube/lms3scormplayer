<?php

declare(strict_types=1);

namespace LMS3\Lms3scormplayer\Builder;

/**
 * Names of built packages. Every build is a new version with a ZIP name of its own, "<slug>-<uid>-v<version>.zip":
 * the player unpacks a package into "<uid>_<name of the ZIP>", so a new version is a new folder and a learner
 * never gets the files of two versions mixed.
 *
 * @author (c) 2026 Stefan Ramaker <sramaker@learntube.de>
 */
final class PackageName
{
    /**
     * The name of a package as a file name: ASCII letters and digits, "-" between words, at most 60 characters
     */
    public static function slug(string $name): string
    {
        $slug = strtolower(trim((string)preg_replace('/[^A-Za-z0-9]+/', '-', iconv('UTF-8', 'ASCII//TRANSLIT', $name) ?: $name), '-'));

        return substr($slug, 0, 60);
    }

    public static function zip(string $slug, int $uid, int $version): string
    {
        return sprintf('%s-%d-v%d.zip', $slug, $uid, $version);
    }
}
