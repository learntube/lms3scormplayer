<?php

declare(strict_types=1);

namespace LMS3\Lms3scormplayer\Event;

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
 * A logged-in learner completed a package: sent once, with the save that made it complete
 */
final class PackageCompletedEvent
{
    public function __construct(
        private readonly int $userUid,
        private readonly int $packageUid,
        private readonly int $playedPackageUid,
        private readonly int $completedAt,
    ) {}

    public function getUserUid(): int
    {
        return $this->userUid;
    }

    /**
     * The package record of the default language
     */
    public function getPackageUid(): int
    {
        return $this->packageUid;
    }

    /**
     * The package record of the language version the learner played
     */
    public function getPlayedPackageUid(): int
    {
        return $this->playedPackageUid;
    }

    public function getCompletedAt(): int
    {
        return $this->completedAt;
    }
}
