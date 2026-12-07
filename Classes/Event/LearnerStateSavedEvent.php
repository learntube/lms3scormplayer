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
 * A save of a logged-in learner was stored. For extensions that keep more than the player does,
 * e.g. the answers to the questions of a package (cmi.interactions).
 */
final class LearnerStateSavedEvent
{
    /**
     * @param array<string, mixed> $cmi
     */
    public function __construct(
        private readonly int $userUid,
        private readonly int $packageUid,
        private readonly int $playedPackageUid,
        private readonly int $pageUid,
        private readonly array $cmi,
        private readonly ReportedResult $result,
        private readonly bool $completed,
        private readonly float $progress,
        private readonly int $timeSpent,
        private readonly string $visit = '',
        private readonly int $visitSeconds = 0,
        private readonly bool $progressKnown = false,
        private readonly int $saveNumber = 0,
        private readonly bool $resumed = true,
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
     * The package record of the language version the learner plays; the learner's row belongs to it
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

    /**
     * Status and score of this save, in one form for SCORM 1.2 and 2004
     */
    public function getResult(): ReportedResult
    {
        return $this->result;
    }

    /**
     * The player counts the package as completed after this save
     */
    public function isCompleted(): bool
    {
        return $this->completed;
    }

    public function getProgress(): float
    {
        return $this->progress;
    }

    /**
     * Seconds the learner spent with the package so far, all visits
     */
    public function getTimeSpent(): int
    {
        return $this->timeSpent;
    }

    /**
     * The visit of the page this save belongs to: a name the player in the browser gives every time the
     * page with the package is opened, the same for all saves of that visit. '' when the browser sent none.
     */
    public function getVisit(): string
    {
        return $this->visit;
    }

    /**
     * Seconds the page was in front during this visit, as the browser counted them until this save
     */
    public function getVisitSeconds(): int
    {
        return $this->visitSeconds;
    }

    /**
     * Whether the progress is a measured one: a progress decoder read it from the state of the package, or
     * the package reported cmi.progress_measure. False: the progress only says "not completed" (0) or
     * "completed" (100).
     */
    public function isProgressKnown(): bool
    {
        return $this->progressKnown;
    }

    /**
     * The number of this save within its visit, counted by the browser from 1. The browser sends the last save
     * of a visit without waiting for one that is on its way: a listener that sees a lower number after a higher
     * one of the same visit has an older state in hand. 0 when the browser sent none.
     */
    public function getSaveNumber(): int
    {
        return $this->saveNumber;
    }

    /**
     * Whether the package was handed a saved state (place or suspend data) when this visit started, i.e. went
     * on where the learner left it. false: it started from the beginning. A browser that does not say counts as
     * resumed.
     */
    public function isResumed(): bool
    {
        return $this->resumed;
    }
}
