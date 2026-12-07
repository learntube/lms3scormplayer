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
 * A player in the mode for guests (without a login) is about to be shown. A guest's state stays in the browser
 * and nothing of it reaches the server: a listener that wants the saves of guests calls announce(). The browser
 * then sends every save, without a name and with a random identifier it keeps for the package, and the player
 * announces each one with a GuestStateSavedEvent.
 *
 * Nobody calls announce() unless an extension asks for it, e.g. the reports of LMS3 SCORM Report when its
 * administrator switched recording guests on.
 */
final class AnnounceGuestSavesEvent
{
    private bool $announced = false;

    public function __construct(
        private readonly int $packageUid,
        private readonly int $pageUid,
    ) {}

    /**
     * The package record of the default language
     */
    public function getPackageUid(): int
    {
        return $this->packageUid;
    }

    public function getPageUid(): int
    {
        return $this->pageUid;
    }

    public function announce(): void
    {
        $this->announced = true;
    }

    public function isAnnounced(): bool
    {
        return $this->announced;
    }
}
