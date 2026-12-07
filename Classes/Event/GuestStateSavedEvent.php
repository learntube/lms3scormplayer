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

use LMS3\Lms3scormplayer\Tracking\ReportedResult;

/**
 * A guest (a player in the mode for guests) saved, and a listener of AnnounceGuestSavesEvent asked for the saves
 * of guests. The player stores nothing of it: the state of a guest stays in the browser.
 *
 * A guest has no name. The browser names it with a random identifier that it keeps for the package
 * (getGuest()); a browser without local storage gives a new one with every visit of the page. The identifier is
 * what the browser sent: anyone can send any identifier, so it tells guests apart, it proves nothing.
 */
final class GuestStateSavedEvent
{
    /**
     * @param array<string, mixed> $cmi
     */
    public function __construct(
        private readonly string $guest,
        private readonly int $packageUid,
        private readonly int $playedPackageUid,
        private readonly int $pageUid,
        private readonly array $cmi,
        private readonly ReportedResult $result,
        private readonly bool $completed,
        private readonly bool $statusReported,
        private readonly float $progress,
        private readonly bool $progressKnown,
        private readonly string $visit,
        private readonly int $visitSeconds,
        private readonly int $saveNumber,
        private readonly bool $resumed,
    ) {}

    /**
     * The identifier of the guest: letters and digits, 16 to 32 of them
     */
    public function getGuest(): string
    {
        return $this->guest;
    }

    /**
     * The package record of the default language
     */
    public function getPackageUid(): int
    {
        return $this->packageUid;
    }

    /**
     * The package record of the language version the guest plays
     */
    public function getPlayedPackageUid(): int
    {
        return $this->playedPackageUid;
    }

    public function getPageUid(): int
    {
        return $this->pageUid;
    }

    /**
     * The values of the SCORM runtime as the browser sent them (SCORM 1.2: with "core", SCORM 2004: flat)
     *
     * @return array<string, mixed>
     */
    public function getCmi(): array
    {
        return $this->cmi;
    }

    public function getResult(): ReportedResult
    {
        return $this->result;
    }

    /**
     * The package is completed after this save, by the rules the player has for a logged-in learner. A guest
     * has no stored state: a save that reports nothing about the completion says false here, see
     * isStatusReported().
     */
    public function isCompleted(): bool
    {
        return $this->completed;
    }

    /**
     * Whether this save reports a status at all. A package that was opened again often reports nothing until
     * the learner gets on: for a logged-in learner the player keeps an earlier completion then.
     */
    public function isStatusReported(): bool
    {
        return $this->statusReported;
    }

    public function getProgress(): float
    {
        return $this->progress;
    }

    /**
     * See LearnerStateSavedEvent::isProgressKnown()
     */
    public function isProgressKnown(): bool
    {
        return $this->progressKnown;
    }

    /**
     * See LearnerStateSavedEvent::getVisit()
     */
    public function getVisit(): string
    {
        return $this->visit;
    }

    public function getVisitSeconds(): int
    {
        return $this->visitSeconds;
    }

    /**
     * See LearnerStateSavedEvent::getSaveNumber()
     */
    public function getSaveNumber(): int
    {
        return $this->saveNumber;
    }

    /**
     * See LearnerStateSavedEvent::isResumed()
     */
    public function isResumed(): bool
    {
        return $this->resumed;
    }
}
