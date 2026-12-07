<?php

declare(strict_types=1);

namespace LMS3\Lms3scormplayer\Tests\Unit\Tracking;

use LMS3\Lms3scormplayer\Tracking\LearnerRowMerge;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Several rows of one learner for one package become one
 */
final class LearnerRowMergeTest extends TestCase
{
    #[Test]
    public function theRowWithTheLatestSaveStays(): void
    {
        $plan = LearnerRowMerge::plan([
            ['uid' => 11, 'last_access' => 100, 'tstamp' => 50],
            ['uid' => 12, 'last_access' => 300, 'tstamp' => 60],
            ['uid' => 13, 'last_access' => 200, 'tstamp' => 70],
        ]);

        self::assertSame(12, $plan['keep']);
        self::assertSame([13, 11], $plan['delete']);
    }

    #[Test]
    public function withoutATimeOfTheLastSaveTheNewestRowStays(): void
    {
        // rows of a database that does not have the newer columns yet
        $plan = LearnerRowMerge::plan([
            ['uid' => 11, 'tstamp' => 50, 'completed' => 0, 'progress' => '0.00'],
            ['uid' => 14, 'tstamp' => 50, 'completed' => 0, 'progress' => '0.00'],
        ]);

        self::assertSame(14, $plan['keep']);
        self::assertSame([11], $plan['delete']);
        self::assertSame([], $plan['fields']);
    }

    #[Test]
    public function whatTheLearnerReachedInAnyRowIsKept(): void
    {
        $plan = LearnerRowMerge::plan([
            ['uid' => 21, 'last_access' => 900, 'completed' => 0, 'completed_at' => 0, 'progress' => '40.00', 'time_spent' => 120],
            ['uid' => 20, 'last_access' => 500, 'completed' => 1, 'completed_at' => 450, 'progress' => '100.00', 'time_spent' => 600],
            ['uid' => 19, 'last_access' => 100, 'completed' => 1, 'completed_at' => 90, 'progress' => '100.00', 'time_spent' => 30],
        ]);

        self::assertSame(21, $plan['keep']);
        self::assertSame(
            ['completed' => 1, 'completed_at' => 90, 'progress' => '100.00', 'time_spent' => 750],
            $plan['fields']
        );
        self::assertSame([20, 19], $plan['delete']);
    }

    #[Test]
    public function aRowThatHasEverythingAlreadyIsNotWritten(): void
    {
        $plan = LearnerRowMerge::plan([
            ['uid' => 31, 'last_access' => 900, 'completed' => 1, 'completed_at' => 400, 'progress' => '100.00', 'time_spent' => 50],
            ['uid' => 30, 'last_access' => 0, 'completed' => 0, 'completed_at' => 0, 'progress' => '0.00', 'time_spent' => 0],
        ]);

        self::assertSame(31, $plan['keep']);
        self::assertSame([], $plan['fields']);
        self::assertSame([30], $plan['delete']);
    }

    #[Test]
    public function oneRowStaysAsItIs(): void
    {
        self::assertSame(
            ['keep' => 5, 'fields' => [], 'delete' => []],
            LearnerRowMerge::plan([['uid' => 5, 'completed' => 1, 'completed_at' => 7, 'progress' => '100.00', 'time_spent' => 9]])
        );
    }
}
