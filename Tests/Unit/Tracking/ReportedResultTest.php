<?php

declare(strict_types=1);

namespace LMS3\Lms3scormplayer\Tests\Unit\Tracking;

use LMS3\Lms3scormplayer\Tracking\ReportedResult;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Status and score of a save, read from the values the SCORM runtime sends
 * (shapes as sent for packages of Rise, Storyline, iSpring and Captivate).
 */
final class ReportedResultTest extends TestCase
{
    /**
     * @return iterable<string, array{string, bool, ?string, ?string}>
     */
    public static function statusesOfScorm12(): iterable
    {
        yield 'passed' => ['passed', true, 'completed', 'passed'];
        yield 'completed' => ['completed', true, 'completed', null];
        yield 'failed' => ['failed', true, 'incomplete', 'failed'];
        yield 'incomplete' => ['incomplete', true, 'incomplete', null];
        yield 'browsed' => ['browsed', true, 'incomplete', null];
        yield 'not attempted' => ['not attempted', true, 'not attempted', null];
        yield 'empty' => ['', true, null, null];
        yield 'unknown word' => ['done', true, null, null];
        yield 'other spelling' => [' Passed ', true, 'completed', 'passed'];
        yield 'completed by the runtime, not by the package' => ['completed', false, null, null];
        yield 'passed by the runtime, not by the package' => ['passed', false, null, null];
    }

    #[Test]
    #[DataProvider('statusesOfScorm12')]
    public function theOneStatusOfScorm12IsReadAsCompletionAndSuccess(
        string $lessonStatus,
        bool $setByPackage,
        ?string $completion,
        ?string $success
    ): void {
        $result = ReportedResult::fromCmi(['core' => ['lesson_status' => $lessonStatus]], $setByPackage);

        self::assertSame($completion, $result->completionStatus);
        self::assertSame($success, $result->successStatus);
    }

    /**
     * @return iterable<string, array{mixed, mixed, ?string, ?string}>
     */
    public static function statusesOfScorm2004(): iterable
    {
        yield 'completed and passed' => ['completed', 'passed', 'completed', 'passed'];
        yield 'completed and failed' => ['completed', 'failed', 'completed', 'failed'];
        yield 'incomplete, success unknown' => ['incomplete', 'unknown', 'incomplete', null];
        yield 'not attempted' => ['not attempted', 'unknown', 'not attempted', null];
        yield 'both unknown' => ['unknown', 'unknown', null, null];
        yield 'empty' => ['', '', null, null];
        yield 'not text' => [['completed'], 7, null, null];
    }

    #[Test]
    #[DataProvider('statusesOfScorm2004')]
    public function theTwoStatusesOfScorm2004AreTakenAsReported(
        mixed $completionStatus,
        mixed $successStatus,
        ?string $completion,
        ?string $success
    ): void {
        // the status of a 2004 package never comes from the runtime, the flag is for SCORM 1.2 only
        $result = ReportedResult::fromCmi(
            ['completion_status' => $completionStatus, 'success_status' => $successStatus],
            false
        );

        self::assertSame($completion, $result->completionStatus);
        self::assertSame($success, $result->successStatus);
    }

    #[Test]
    public function aPackageWithoutAScoreReportsNone(): void
    {
        // what Rise, Storyline and Captivate send before a quiz: only the default of the highest score
        $scorm12 = ReportedResult::fromCmi(['core' => ['score' => ['raw' => '', 'min' => '', 'max' => '100']]]);
        $scorm2004 = ReportedResult::fromCmi([
            'completion_status' => 'incomplete',
            'score' => ['scaled' => '', 'raw' => '', 'min' => '', 'max' => ''],
        ]);

        foreach ([$scorm12, $scorm2004] as $result) {
            self::assertNull($result->scoreRaw);
            self::assertNull($result->scoreMin);
            self::assertNull($result->scoreMax);
            self::assertNull($result->scoreScaled);
        }
        self::assertFalse($scorm12->hasValues());
        self::assertTrue($scorm2004->hasValues());
    }

    #[Test]
    public function theScoreOfScorm12IsRead(): void
    {
        $result = ReportedResult::fromCmi([
            'core' => ['lesson_status' => 'passed', 'score' => ['raw' => '85', 'min' => '0', 'max' => '100']],
        ]);

        self::assertSame(85.0, $result->scoreRaw);
        self::assertSame(0.0, $result->scoreMin);
        self::assertSame(100.0, $result->scoreMax);
        self::assertNull($result->scoreScaled);
    }

    #[Test]
    public function theScoreOfScorm2004IsRead(): void
    {
        $result = ReportedResult::fromCmi([
            'completion_status' => 'completed',
            'success_status' => 'passed',
            'score' => ['scaled' => '0.8', 'raw' => '8', 'min' => '0', 'max' => '10'],
        ]);

        self::assertSame(8.0, $result->scoreRaw);
        self::assertSame(0.0, $result->scoreMin);
        self::assertSame(10.0, $result->scoreMax);
        self::assertSame(0.8, $result->scoreScaled);
    }

    #[Test]
    public function aScaledScoreAloneCounts(): void
    {
        $result = ReportedResult::fromCmi(['success_status' => 'failed', 'score' => ['scaled' => '-0.25']]);

        self::assertNull($result->scoreRaw);
        self::assertSame(-0.25, $result->scoreScaled);
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function valuesThatAreNoScore(): iterable
    {
        yield 'text' => ['high'];
        yield 'list' => [[85]];
        yield 'too large for the column' => ['1e12'];
        yield 'not finite' => ['INF'];
        yield 'null' => [null];
    }

    #[Test]
    #[DataProvider('valuesThatAreNoScore')]
    public function aValueThatIsNoScoreIsNotRead(mixed $value): void
    {
        $result = ReportedResult::fromCmi(['core' => ['score' => ['raw' => $value, 'max' => '100']]]);

        self::assertNull($result->scoreRaw);
        self::assertNull($result->scoreMax);
    }

    #[Test]
    public function aScaledScoreOutsideItsRangeIsNotRead(): void
    {
        self::assertNull(ReportedResult::fromCmi(['completion_status' => 'x', 'score' => ['scaled' => '85']])->scoreScaled);
    }

    #[Test]
    public function valuesThatAreNotAListOfValuesGiveAnEmptyResult(): void
    {
        self::assertFalse(ReportedResult::fromCmi([])->hasValues());
        self::assertFalse(ReportedResult::fromCmi(['core' => 'x'])->hasValues());
        self::assertFalse(ReportedResult::fromCmi(['core' => ['score' => 'x', 'lesson_status' => ['a']]])->hasValues());
        self::assertFalse(ReportedResult::fromCmi(['completion_status' => null, 'score' => 5])->hasValues());
    }

    #[Test]
    public function onlyWhatThePackageReportedIsWrittenToTheRow(): void
    {
        $row = ['completion_status' => 'incomplete', 'success_status' => 'failed', 'score_raw' => '40.00'];

        self::assertSame([], (new ReportedResult())->fieldsFor($row));
        self::assertSame(
            ['completion_status' => 'completed', 'success_status' => 'passed', 'score_raw' => 85.0, 'score_max' => 100.0],
            (new ReportedResult('completed', 'passed', 85.0, null, 100.0))->fieldsFor($row)
        );
        self::assertSame(['score_scaled' => 0.5], (new ReportedResult(scoreScaled: 0.5))->fieldsFor($row));
    }

    #[Test]
    public function notAttemptedDoesNotReplaceAStatusTheLearnerReached(): void
    {
        $notAttempted = new ReportedResult('not attempted');

        self::assertSame(['completion_status' => 'not attempted'], $notAttempted->fieldsFor([]));
        self::assertSame(['completion_status' => 'not attempted'], $notAttempted->fieldsFor(['completion_status' => '']));
        self::assertSame([], $notAttempted->fieldsFor(['completion_status' => 'incomplete']));
        self::assertSame([], $notAttempted->fieldsFor(['completion_status' => 'completed']));
    }

    #[Test]
    public function aLaterStatusReplacesAnEarlierOne(): void
    {
        self::assertSame(
            ['completion_status' => 'incomplete', 'success_status' => 'failed'],
            (new ReportedResult('incomplete', 'failed'))->fieldsFor(['completion_status' => 'completed', 'success_status' => 'passed'])
        );
    }
}
