<?php

declare(strict_types=1);

namespace LMS3\Lms3scormplayer\Tests\Unit\Tracking;

use LMS3\Lms3scormplayer\Tracking\VisitTime;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The visits of a learner to a package, added up to the time spent with it
 */
final class VisitTimeTest extends TestCase
{
    #[Test]
    public function theFirstSaveOfAVisitStartsItOnTopOfTheTimeSoFar(): void
    {
        self::assertSame(
            ['visit_id' => 'visitA', 'visit_base' => 0, 'time_spent' => 12, 'visit_save' => 0],
            VisitTime::fieldsFor([], 'visitA', 12)
        );
        self::assertSame(
            ['visit_id' => 'visitB', 'visit_base' => 300, 'time_spent' => 305, 'visit_save' => 0],
            VisitTime::fieldsFor(['time_spent' => '300', 'visit_base' => '0', 'visit_id' => 'visitA'], 'visitB', 5)
        );
    }

    #[Test]
    public function laterSavesOfTheVisitMoveTheTotalOn(): void
    {
        $row = ['time_spent' => 305, 'visit_base' => 300, 'visit_id' => 'visitB'];

        self::assertSame(['time_spent' => 340], VisitTime::fieldsFor($row, 'visitB', 40));
    }

    #[Test]
    public function aSaveThatArrivesLateDoesNotTakeTimeBack(): void
    {
        $row = ['time_spent' => 340, 'visit_base' => 300, 'visit_id' => 'visitB'];

        self::assertSame([], VisitTime::fieldsFor($row, 'visitB', 20));
        self::assertSame([], VisitTime::fieldsFor($row, 'visitB', 40));
    }

    #[Test]
    public function aSaveWithoutAVisitChangesNothing(): void
    {
        $row = ['time_spent' => 340, 'visit_base' => 300, 'visit_id' => 'visitB'];

        self::assertSame([], VisitTime::fieldsFor($row, '', 50));
        self::assertSame([], VisitTime::fieldsFor($row, '-- ', 50));
        self::assertSame([], VisitTime::fieldsFor($row, 'visitB', -5));
    }

    #[Test]
    public function theSavesOfAVisitAreNumbered(): void
    {
        self::assertSame(
            ['visit_id' => 'visitA', 'visit_base' => 0, 'time_spent' => 3, 'visit_save' => 1],
            VisitTime::fieldsFor([], 'visitA', 3, 1)
        );
        self::assertSame(
            ['time_spent' => 9, 'visit_save' => 4],
            VisitTime::fieldsFor(['time_spent' => 3, 'visit_base' => 0, 'visit_id' => 'visitA', 'visit_save' => 1], 'visitA', 9, 4)
        );
        // a new visit starts its numbers again
        self::assertSame(
            ['visit_id' => 'visitB', 'visit_base' => 9, 'time_spent' => 9, 'visit_save' => 1],
            VisitTime::fieldsFor(['time_spent' => 9, 'visit_base' => 0, 'visit_id' => 'visitA', 'visit_save' => 7], 'visitB', 0, 1)
        );
        // a browser that sends no number: the count of the visit before does not stay
        self::assertSame(
            ['visit_id' => 'visitC', 'visit_base' => 9, 'time_spent' => 10, 'visit_save' => 0],
            VisitTime::fieldsFor(['time_spent' => 9, 'visit_id' => 'visitB', 'visit_save' => 5], 'visitC', 1)
        );
    }

    #[Test]
    public function anOlderSaveOfTheSameVisitIsOutdated(): void
    {
        $row = ['visit_id' => 'visitA', 'visit_save' => 5];

        self::assertTrue(VisitTime::isOutdated($row, 'visitA', 4));
        self::assertTrue(VisitTime::isOutdated($row, 'visitA', 5));
        self::assertFalse(VisitTime::isOutdated($row, 'visitA', 6));
        self::assertFalse(VisitTime::isOutdated($row, 'visitB', 1));
        self::assertFalse(VisitTime::isOutdated($row, 'visitA', 0));
        self::assertFalse(VisitTime::isOutdated($row, '', 3));
        self::assertFalse(VisitTime::isOutdated([], 'visitA', 1));
    }

    #[Test]
    public function theNameOfAVisitIsLettersAndDigitsOnly(): void
    {
        $fields = VisitTime::fieldsFor([], "ab-12'; DROP<x>" . str_repeat('z', 60), 3);

        self::assertSame('ab12DROPx' . str_repeat('z', 23), $fields['visit_id']);
    }

    #[Test]
    public function oneVisitCountsADayAtMost(): void
    {
        $fields = VisitTime::fieldsFor(['time_spent' => 100], 'visitA', 10_000_000);

        self::assertSame(100 + VisitTime::MAX_SECONDS_OF_A_VISIT, $fields['time_spent']);
    }
}
