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
 * The time a learner spent with a package: the player in the browser counts the seconds a package
 * was open in front during one visit of the page and sends them, with a name of the visit, with
 * every save. The visits are added up here.
 *
 * time_spent holds the total with the visit that is under way, visit_base the total before it.
 *
 * The saves of a visit are numbered. At the end of a visit the browser sends its last save without
 * waiting for one that is still on its way, so an older one can arrive after a newer one: visit_save
 * holds the number of the newest save that was stored, an older one of the same visit is left out.
 */
final class VisitTime
{
    public const MAX_SECONDS_OF_A_VISIT = 86400;

    /**
     * The name of a visit as it is stored: letters and digits
     */
    public static function name(string $visit): string
    {
        return substr((string)preg_replace('/[^A-Za-z0-9]/', '', $visit), 0, 32);
    }

    /**
     * A newer save of the same visit was stored already
     *
     * @param array<string, mixed> $row the learner's row as it is stored
     */
    public static function isOutdated(array $row, string $visit, int $save): bool
    {
        $visit = self::name($visit);

        return $visit !== '' && $save > 0
            && (string)($row['visit_id'] ?? '') === $visit
            && (int)($row['visit_save'] ?? 0) >= $save;
    }

    /**
     * @param array<string, mixed> $row the learner's row as it is stored
     * @param int $save number of the save within its visit, 0 when the browser sent none
     * @return array<string, int|string> the columns to write, none when the save names no visit
     */
    public static function fieldsFor(array $row, string $visit, int $seconds, int $save = 0): array
    {
        $visit = self::name($visit);
        if ($visit === '' || $seconds < 0) {
            return [];
        }
        $seconds = min($seconds, self::MAX_SECONDS_OF_A_VISIT);
        $spent = (int)($row['time_spent'] ?? 0);
        $number = $save > 0 ? ['visit_save' => $save] : [];

        if ((string)($row['visit_id'] ?? '') !== $visit) {
            return ['visit_id' => $visit, 'visit_base' => $spent, 'time_spent' => $spent + $seconds]
                + ($number ?: ['visit_save' => 0]);
        }

        // the total never goes back
        $total = (int)($row['visit_base'] ?? 0) + $seconds;

        return ($total > $spent ? ['time_spent' => $total] : []) + $number;
    }
}
