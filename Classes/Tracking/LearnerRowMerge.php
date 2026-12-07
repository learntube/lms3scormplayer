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
 * Several rows of one learner for one package become one. They came from two requests that
 * created the learner's row at the same moment, before the table had a unique key.
 *
 * The row with the latest save stays and keeps its place in the module, status and score. It
 * takes what the learner reached in any of the rows: completion with its earliest date and the
 * highest progress. The time spent is added up.
 */
final class LearnerRowMerge
{
    /**
     * @param list<array<string, mixed>> $rows the rows of one learner and one package, at least one
     * @return array{keep: int, fields: array<string, int|string>, delete: list<int>}
     */
    public static function plan(array $rows): array
    {
        usort($rows, static fn(array $a, array $b): int => [
            (int)($b['last_access'] ?? 0), (int)($b['tstamp'] ?? 0), (int)$b['uid'],
        ] <=> [
            (int)($a['last_access'] ?? 0), (int)($a['tstamp'] ?? 0), (int)$a['uid'],
        ]);
        $keep = $rows[0];
        $others = array_slice($rows, 1);

        $completed = 0;
        $completedAt = 0;
        $progress = 0.0;
        $timeSpent = 0;
        foreach ($rows as $row) {
            $completed = max($completed, (int)($row['completed'] ?? 0) > 0 ? 1 : 0);
            $progress = max($progress, (float)($row['progress'] ?? 0));
            $timeSpent += (int)($row['time_spent'] ?? 0);
            $at = (int)($row['completed_at'] ?? 0);
            if ($at > 0 && ($completedAt === 0 || $at < $completedAt)) {
                $completedAt = $at;
            }
        }

        $fields = [];
        if ($completed !== ((int)($keep['completed'] ?? 0) > 0 ? 1 : 0)) {
            $fields['completed'] = $completed;
        }
        if ($completed === 1 && $completedAt !== (int)($keep['completed_at'] ?? 0)) {
            $fields['completed_at'] = $completedAt;
        }
        if ($progress > (float)($keep['progress'] ?? 0)) {
            $fields['progress'] = number_format($progress, 2, '.', '');
        }
        // a database that does not have the column yet has no time to add up
        if (array_key_exists('time_spent', $keep) && $timeSpent !== (int)$keep['time_spent']) {
            $fields['time_spent'] = $timeSpent;
        }

        return [
            'keep' => (int)$keep['uid'],
            'fields' => $fields,
            'delete' => array_map(static fn(array $row): int => (int)$row['uid'], $others),
        ];
    }
}
