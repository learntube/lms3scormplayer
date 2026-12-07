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
 * What a package reports about a learner with a save: status and score, in one form for
 * SCORM 1.2 and SCORM 2004. A value the package did not report is null.
 *
 * SCORM 1.2 has one status (cmi.core.lesson_status), SCORM 2004 two. The one of 1.2 is read as:
 * passed = completed and passed, completed = completed, failed = incomplete and failed,
 * incomplete and browsed = incomplete.
 */
final class ReportedResult
{
    public const COMPLETED = 'completed';
    public const INCOMPLETE = 'incomplete';
    public const NOT_ATTEMPTED = 'not attempted';
    public const PASSED = 'passed';
    public const FAILED = 'failed';

    /** largest amount the columns of a score hold */
    private const MAX_SCORE = 99999999.99;

    public function __construct(
        public readonly ?string $completionStatus = null,
        public readonly ?string $successStatus = null,
        public readonly ?float $scoreRaw = null,
        public readonly ?float $scoreMin = null,
        public readonly ?float $scoreMax = null,
        public readonly ?float $scoreScaled = null,
    ) {}

    /**
     * @param array<string, mixed> $cmi the values of the SCORM runtime as sent with a save
     * @param bool $statusSetByPackage SCORM 1.2 only: the package set its status itself. The runtime
     *                                 reports a status of its own at the end of a session otherwise.
     */
    public static function fromCmi(array $cmi, bool $statusSetByPackage = true): self
    {
        if (array_key_exists('completion_status', $cmi) || array_key_exists('success_status', $cmi)) {
            $completion = self::text($cmi['completion_status'] ?? null);
            $success = self::text($cmi['success_status'] ?? null);
            $score = is_array($cmi['score'] ?? null) ? $cmi['score'] : [];

            return self::withScore(
                in_array($completion, [self::COMPLETED, self::INCOMPLETE, self::NOT_ATTEMPTED], true) ? $completion : null,
                in_array($success, [self::PASSED, self::FAILED], true) ? $success : null,
                $score
            );
        }

        $core = is_array($cmi['core'] ?? null) ? $cmi['core'] : [];
        $status = self::text($core['lesson_status'] ?? null);
        [$completion, $success] = match (true) {
            !$statusSetByPackage => [null, null],
            $status === 'passed' => [self::COMPLETED, self::PASSED],
            $status === 'completed' => [self::COMPLETED, null],
            $status === 'failed' => [self::INCOMPLETE, self::FAILED],
            $status === 'incomplete', $status === 'browsed' => [self::INCOMPLETE, null],
            $status === 'not attempted' => [self::NOT_ATTEMPTED, null],
            default => [null, null],
        };

        return self::withScore($completion, $success, is_array($core['score'] ?? null) ? $core['score'] : []);
    }

    public function hasValues(): bool
    {
        return $this->completionStatus !== null || $this->successStatus !== null
            || $this->scoreRaw !== null || $this->scoreScaled !== null;
    }

    /**
     * The columns of the learner's row to write for this result. What the package did not report
     * stays as it is, and "not attempted" does not replace a status the learner reached before.
     *
     * @param array<string, mixed> $row the learner's row as it is stored
     * @return array<string, string|float>
     */
    public function fieldsFor(array $row): array
    {
        $fields = [];
        if (
            $this->completionStatus !== null
            && ($this->completionStatus !== self::NOT_ATTEMPTED || (string)($row['completion_status'] ?? '') === '')
        ) {
            $fields['completion_status'] = $this->completionStatus;
        }
        if ($this->successStatus !== null) {
            $fields['success_status'] = $this->successStatus;
        }
        foreach (
            [
                'score_raw' => $this->scoreRaw,
                'score_min' => $this->scoreMin,
                'score_max' => $this->scoreMax,
                'score_scaled' => $this->scoreScaled,
            ] as $column => $value
        ) {
            if ($value !== null) {
                $fields[$column] = $value;
            }
        }

        return $fields;
    }

    /**
     * @param array<string, mixed> $score
     */
    private static function withScore(?string $completion, ?string $success, array $score): self
    {
        $raw = self::number($score['raw'] ?? null, self::MAX_SCORE);
        $scaled = self::number($score['scaled'] ?? null, 1.0);
        // a package that reports no score leaves the limits of one at their defaults ("max": "100")
        $reported = $raw !== null || $scaled !== null;

        return new self(
            $completion,
            $success,
            $raw,
            $reported ? self::number($score['min'] ?? null, self::MAX_SCORE) : null,
            $reported ? self::number($score['max'] ?? null, self::MAX_SCORE) : null,
            $scaled
        );
    }

    private static function text(mixed $value): string
    {
        return is_scalar($value) ? strtolower(trim((string)$value)) : '';
    }

    private static function number(mixed $value, float $limit): ?float
    {
        if (!is_scalar($value) || !is_numeric(trim((string)$value))) {
            return null;
        }
        $number = (float)trim((string)$value);

        return is_finite($number) && abs($number) <= $limit ? $number : null;
    }
}
