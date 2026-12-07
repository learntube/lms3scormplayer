<?php

declare(strict_types=1);

namespace LMS3\Lms3scormplayer\Tests\Unit\Tracking;

use LMS3\Lms3scormplayer\Tracking\GuestSave;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * A save of a guest: the identifier of the guest, and completion and progress by the rules the player has for a
 * logged-in learner
 */
final class GuestSaveTest extends TestCase
{
    #[Test]
    public function anIdentifierIsLettersAndDigits(): void
    {
        self::assertSame('a1B2c3D4e5F6g7H8', GuestSave::guest('a1B2c3D4e5F6g7H8'));
        self::assertSame(str_repeat('f', 32), GuestSave::guest(str_repeat('f', 32)));
        self::assertSame('', GuestSave::guest(''));
        self::assertSame('', GuestSave::guest('short'));
        self::assertSame('', GuestSave::guest(str_repeat('f', 33)));
        self::assertSame('', GuestSave::guest('a1B2c3D4e5F6g7H8-'));
        self::assertSame('', GuestSave::guest("a1B2c3D4e5F6g7H8\n"));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, bool, ?float, bool, bool, bool, float, bool}>
     */
    public static function saves(): iterable
    {
        // cmi, status set by the package, decoded progress, decoder found => completed, status reported, progress, known
        yield 'SCORM 2004 completed' => [['completion_status' => 'completed'], false, null, false, true, true, 100.0, false];
        yield 'SCORM 2004 incomplete with a progress measure' => [['completion_status' => 'incomplete', 'progress_measure' => '0.4'], false, null, false, false, true, 40.0, true];
        yield 'SCORM 2004 unknown' => [['completion_status' => 'unknown'], false, null, false, false, false, 0.0, false];
        yield 'SCORM 2004 a measure of 1' => [['completion_status' => 'incomplete', 'progress_measure' => '1'], false, null, false, true, true, 100.0, true];
        yield 'SCORM 1.2 passed, set by the package' => [['core' => ['lesson_status' => 'passed']], true, null, false, true, true, 100.0, false];
        yield 'SCORM 1.2 not attempted' => [['core' => ['lesson_status' => 'not attempted']], false, null, false, false, false, 0.0, false];
        yield 'SCORM 1.2 incomplete' => [['core' => ['lesson_status' => 'incomplete']], true, null, false, false, true, 0.0, false];
        // without a decoder the player takes the status as it is sent, as it does for a learner
        yield 'SCORM 1.2 completed by the runtime, no decoder' => [['core' => ['lesson_status' => 'completed']], false, null, false, true, true, 100.0, false];
        // with a decoder only a status the package set counts, or the pages it counted
        yield 'SCORM 1.2 completed by the runtime, with a decoder' => [['core' => ['lesson_status' => 'completed']], false, 60.0, true, false, true, 60.0, true];
        yield 'decoded progress of 100' => [['core' => ['lesson_status' => 'incomplete']], true, 100.0, true, true, true, 100.0, true];
        yield 'a decoder for the files, nothing decoded' => [['core' => ['lesson_status' => 'incomplete']], true, null, true, false, true, 0.0, true];
        yield 'decoded progress wins over the measure' => [['completion_status' => 'incomplete', 'progress_measure' => '0.9'], false, 30.0, true, false, true, 30.0, true];
        yield 'a negative measure is none' => [['completion_status' => 'incomplete', 'progress_measure' => '-1'], false, null, false, false, true, 0.0, false];
        yield 'nothing at all' => [[], false, null, false, false, false, 0.0, false];
    }

    /**
     * @param array<string, mixed> $cmi
     */
    #[Test]
    #[DataProvider('saves')]
    public function theVerdictFollowsTheRulesForLearners(
        array $cmi,
        bool $setByPackage,
        ?float $decoded,
        bool $decoderFound,
        bool $completed,
        bool $statusReported,
        float $progress,
        bool $known
    ): void {
        self::assertSame(
            ['completed' => $completed, 'statusReported' => $statusReported, 'progress' => $progress, 'progressKnown' => $known],
            GuestSave::verdict($cmi, $setByPackage, $decoded, $decoderFound)
        );
    }
}
