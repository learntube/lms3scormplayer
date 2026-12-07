<?php

declare(strict_types=1);

namespace LMS3\Lms3scormplayer\Tracking;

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
 * What a save of a guest says, for the players that announce the saves of guests (AnnounceGuestSavesEvent).
 * The rules are those the player has for a logged-in learner, without what it reads from the learner's row:
 * a guest has none.
 */
final class GuestSave
{
    /**
     * The identifier the browser gave the guest: letters and digits, at least 16 and at most 32 of them
     * (Partials/Scorm/JavaScript.html sends 32). Anything else is no identifier: ''.
     */
    public static function guest(string $header): string
    {
        return preg_match('/^[A-Za-z0-9]{16,32}\z/', $header) === 1 ? $header : '';
    }

    /**
     * Completion and progress after a save of a guest
     *
     * @param array<string, mixed> $cmi the values of the SCORM runtime as sent with the save
     * @param bool $statusSetByModule SCORM 1.2: the package set cmi.core.lesson_status itself
     * @param float|null $decodedProgress what a progress decoder read from the state of the package
     * @param bool $decoderFound the files of the package are those of a package with a progress decoder
     * @return array{completed: bool, statusReported: bool, progress: float, progressKnown: bool}
     */
    public static function verdict(array $cmi, bool $statusSetByModule, ?float $decodedProgress, bool $decoderFound): array
    {
        $core = is_array($cmi['core'] ?? null) ? $cmi['core'] : [];
        $completion = self::text($cmi['completion_status'] ?? null);
        $lessonStatus = self::text($core['lesson_status'] ?? null);
        $done = ['completed', 'passed'];

        // the package reports it: SCORM 2004, or a SCORM 1.2 status the package set (not the runtime's own)
        $reportedCompleted = in_array($completion, $done, true) || (in_array($lessonStatus, $done, true) && $statusSetByModule);
        $measure = $cmi['progress_measure'] ?? null;
        $measured = is_scalar($measure) && is_numeric($measure) && (float)$measure >= 0 ? (float)$measure * 100.0 : null;
        $progress = $decodedProgress ?? $measured ?? 0.0;
        $progressKnown = $decodedProgress !== null || $measured !== null || $decoderFound;

        $completed = $progressKnown
            ? $progress >= 100.0 || $reportedCompleted
            : in_array($completion, $done, true) || in_array($lessonStatus, $done, true);
        $status = array_key_exists('completion_status', $cmi) ? $completion : $lessonStatus;

        return [
            'completed' => $completed,
            'statusReported' => !in_array($status, ['', 'not attempted', 'unknown'], true),
            'progress' => $completed ? 100.0 : max(0.0, min(100.0, $progress)),
            'progressKnown' => $progressKnown,
        ];
    }

    private static function text(mixed $value): string
    {
        return is_scalar($value) ? strtolower(trim((string)$value)) : '';
    }
}
