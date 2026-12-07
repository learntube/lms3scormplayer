<?php

declare(strict_types=1);

namespace LMS3\Lms3scormplayer\Tests\Unit\Service;

use LMS3\Lms3scormplayer\Service\UnusedPackageFolders;
use LMS3\Lms3scormplayer\Tests\Unit\TemporaryDirectoryTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Which folders of unpacked packages may be removed: those of records that are gone and
 * those of an earlier ZIP, after a grace period, and nothing the player did not create.
 */
final class UnusedPackageFoldersTest extends TestCase
{
    use TemporaryDirectoryTrait;

    private const NOW = 1700000000;
    private const HOUR = 3600;
    private const GRACE = 24 * self::HOUR;

    private const NEW_FOLDER = '.lms3scormplayer-new-0123456789abcdef';
    private const OLD_FOLDER = '.lms3scormplayer-old-fedcba9876543210';

    private UnusedPackageFolders $subject;

    protected function setUp(): void
    {
        $this->subject = new UnusedPackageFolders();
        $this->createTemporaryDirectory();
    }

    protected function tearDown(): void
    {
        $this->removeTemporaryDirectory();
    }

    #[Test]
    public function theFolderOfARecordThatIsGoneIsUnused(): void
    {
        $this->folder('7_course', 25 * self::HOUR);
        $this->folder('5_course', 25 * self::HOUR);

        self::assertSame(
            [['name' => '7_course', 'reason' => 'package record 7 does not exist any more']],
            $this->subject->find($this->directory, [5 => ['5_course']], self::GRACE, self::NOW)
        );
    }

    /**
     * @return iterable<string, array{int, int, bool}>
     */
    public static function agesOfFolders(): iterable
    {
        yield 'unpacked a moment ago' => [10, self::GRACE, false];
        yield 'an hour before the end of the grace period' => [23 * self::HOUR, self::GRACE, false];
        yield 'at the end of the grace period' => [self::GRACE, self::GRACE, false];
        yield 'a second after the grace period' => [self::GRACE + 1, self::GRACE, true];
        yield 'long ago' => [400 * 24 * self::HOUR, self::GRACE, true];
        yield 'no grace period, unpacked a second ago' => [1, 0, true];
        yield 'no grace period, unpacked in this second' => [0, 0, false];
        yield 'a time in the future' => [-self::HOUR, self::GRACE, false];
    }

    #[Test]
    #[DataProvider('agesOfFolders')]
    public function theFolderOfARecordThatIsGoneStaysForTheGracePeriod(int $age, int $grace, bool $unused): void
    {
        $this->folder('7_course', $age);

        self::assertSame(
            $unused ? ['7_course'] : [],
            array_column($this->subject->find($this->directory, [], $grace, self::NOW), 'name')
        );
    }

    #[Test]
    public function theFolderOfAnEarlierZipIsUnusedOnceTheFolderOfTheCurrentZipIsOldEnough(): void
    {
        // the age of the earlier folder itself does not count
        $this->folder('5_first', 400 * 24 * self::HOUR);
        $this->folder('5_second', self::HOUR);
        $this->folder('5_third', 25 * self::HOUR);

        self::assertSame(
            [
                ['name' => '5_first', 'reason' => 'package record 5 is played from 5_third now'],
                ['name' => '5_second', 'reason' => 'package record 5 is played from 5_third now'],
            ],
            $this->subject->find($this->directory, [5 => ['5_third']], self::GRACE, self::NOW)
        );
    }

    #[Test]
    public function theFolderOfAnEarlierZipStaysWhileTheCurrentZipIsNotUnpacked(): void
    {
        $this->folder('5_first', 400 * 24 * self::HOUR);

        self::assertSame([], $this->subject->find($this->directory, [5 => ['5_second']], self::GRACE, self::NOW));
    }

    #[Test]
    #[DataProvider('agesOfFolders')]
    public function theFolderOfAnEarlierZipStaysForTheGracePeriodOfTheCurrentFolder(int $age, int $grace, bool $unused): void
    {
        $this->folder('5_first', 400 * 24 * self::HOUR);
        $this->folder('5_second', $age);

        self::assertSame(
            $unused ? ['5_first'] : [],
            array_column($this->subject->find($this->directory, [5 => ['5_second']], $grace, self::NOW), 'name')
        );
    }

    #[Test]
    public function aRecordWithoutAZipKeepsItsFolders(): void
    {
        $this->folder('5_first', 400 * 24 * self::HOUR);

        self::assertSame([], $this->subject->find($this->directory, [5 => []], self::GRACE, self::NOW));
    }

    #[Test]
    public function aRecordWithSeveralFilesKeepsTheFolderOfEachAndNeedsOnlyOneUnpacked(): void
    {
        $this->folder('5_first', 400 * 24 * self::HOUR);
        $this->folder('5_b', 25 * self::HOUR);

        self::assertSame(
            [['name' => '5_first', 'reason' => 'package record 5 is played from 5_b now']],
            $this->subject->find($this->directory, [5 => ['5_a', '5_b']], self::GRACE, self::NOW)
        );
    }

    #[Test]
    public function theUidInTheNameTellsTheRecordNotTheNameOfTheZip(): void
    {
        // two records had a course.zip each, one of them is gone
        $this->folder('5_course', 25 * self::HOUR);
        $this->folder('50_course', 25 * self::HOUR);

        self::assertSame(
            ['50_course'],
            array_column($this->subject->find($this->directory, [5 => ['5_course']], 0, self::NOW), 'name')
        );
        self::assertSame(
            ['5_course'],
            array_column($this->subject->find($this->directory, [50 => ['50_course']], 0, self::NOW), 'name')
        );
    }

    #[Test]
    public function aTranslationHasAFolderOfItsOwn(): void
    {
        // record 8 is the German translation of record 5, each with its own ZIP
        $this->folder('5_course', 25 * self::HOUR);
        $this->folder('5_course-old', 25 * self::HOUR);
        $this->folder('8_kurs', 25 * self::HOUR);
        $this->folder('8_kurs-alt', 25 * self::HOUR);
        $this->folder('8_course', 25 * self::HOUR);

        self::assertSame(
            ['5_course-old', '8_course', '8_kurs-alt'],
            array_column(
                $this->subject->find($this->directory, [5 => ['5_course'], 8 => ['8_kurs']], self::GRACE, self::NOW),
                'name'
            )
        );
    }

    #[Test]
    public function symbolicLinksAreLeftAlone(): void
    {
        $elsewhere = $this->directory . '/elsewhere';
        mkdir($elsewhere);
        $packages = $this->directory . '/scorm';
        mkdir($packages);
        // named like the folder of a record that is gone, like a temporary folder, like the current folder
        mkdir($elsewhere . '/gone');
        mkdir($elsewhere . '/temporary');
        mkdir($elsewhere . '/current');
        symlink($elsewhere . '/gone', $packages . '/7_course');
        symlink($elsewhere . '/temporary', $packages . '/' . self::NEW_FOLDER);
        symlink($elsewhere . '/current', $packages . '/5_second');
        symlink($elsewhere . '/nothing', $packages . '/9_dangling');
        mkdir($packages . '/5_first');
        foreach (['gone', 'temporary', 'current'] as $name) {
            touch($elsewhere . '/' . $name, self::NOW - 400 * 24 * self::HOUR);
        }
        touch($packages . '/5_first', self::NOW - 400 * 24 * self::HOUR);

        // a link in place of the current folder does not count as the unpacked ZIP either
        self::assertSame([], $this->subject->find($packages, [5 => ['5_second']], self::GRACE, self::NOW));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function namesThePlayerDoesNotGive(): iterable
    {
        foreach ([
            'backup', 'course', '7', '7-course', '_7', '_7_course', 'x7_course', '7 _course', ' 7_course',
            '07_course', '0_course', '-7_course', '7.5_course', '99999999999999999999_course', '.7_course',
            '.hidden', '.lms3scormplayer', '.lms3scormplayer-new-0123', '.lms3scormplayer-tmp-0123456789abcdef',
            'lms3scormplayer-new-0123456789abcdef',
        ] as $name) {
            yield $name => [$name];
        }
    }

    #[Test]
    #[DataProvider('namesThePlayerDoesNotGive')]
    public function aFolderThePlayerDidNotNameIsLeftAlone(string $name): void
    {
        $this->folder($name, 400 * 24 * self::HOUR);

        self::assertSame([], $this->subject->find($this->directory, [], 0, self::NOW));
    }

    #[Test]
    public function filesAreLeftAlone(): void
    {
        foreach (['7_course', '7_course.zip', self::NEW_FOLDER, '.lms3scormplayer.json', 'index.html'] as $name) {
            file_put_contents($this->directory . '/' . $name, 'x');
            touch($this->directory . '/' . $name, self::NOW - 400 * 24 * self::HOUR);
        }

        self::assertSame([], $this->subject->find($this->directory, [], 0, self::NOW));
    }

    #[Test]
    public function aTemporaryFolderOfAnUnpackingIsUnusedAfterTheGracePeriod(): void
    {
        $this->folder(self::NEW_FOLDER, 25 * self::HOUR);
        $this->folder(self::OLD_FOLDER, 25 * self::HOUR);
        $this->folder('.lms3scormplayer-new-aaaaaaaaaaaaaaaa', 23 * self::HOUR);
        $this->folder('.lms3scormplayer-old-bbbbbbbbbbbbbbbb', 23 * self::HOUR);

        self::assertSame(
            [
                ['name' => self::NEW_FOLDER, 'reason' => 'left behind by an unpacking that broke off'],
                ['name' => self::OLD_FOLDER, 'reason' => 'left behind by an unpacking that broke off'],
            ],
            $this->subject->find($this->directory, [5 => ['5_course']], self::GRACE, self::NOW)
        );
    }

    /**
     * @return iterable<string, array{int, int, bool}>
     */
    public static function agesOfTemporaryFolders(): iterable
    {
        yield 'no grace period, a request may still unpack into it' => [59 * 60, 0, false];
        yield 'no grace period, an hour old' => [self::HOUR, 0, false];
        yield 'no grace period, older than an hour' => [self::HOUR + 1, 0, true];
        yield 'short grace period, older than that but not than an hour' => [45 * 60, 30 * 60, false];
        yield 'two hours of grace, older than an hour' => [self::HOUR + 1, 2 * self::HOUR, false];
        yield 'two hours of grace, older than that' => [2 * self::HOUR + 1, 2 * self::HOUR, true];
    }

    #[Test]
    #[DataProvider('agesOfTemporaryFolders')]
    public function aTemporaryFolderStaysForAnHourAtLeast(int $age, int $grace, bool $unused): void
    {
        $this->folder(self::NEW_FOLDER, $age);

        self::assertSame(
            $unused ? [self::NEW_FOLDER] : [],
            array_column($this->subject->find($this->directory, [], $grace, self::NOW), 'name')
        );
    }

    #[Test]
    public function onlyTheFoldersDirectlyInTheDirectoryAreLookedAt(): void
    {
        $this->folder('5_course', 25 * self::HOUR);
        mkdir($this->directory . '/5_course/7_course');
        mkdir($this->directory . '/5_course/' . self::NEW_FOLDER);
        touch($this->directory . '/5_course/7_course', self::NOW - 400 * 24 * self::HOUR);
        touch($this->directory . '/5_course/' . self::NEW_FOLDER, self::NOW - 400 * 24 * self::HOUR);

        self::assertSame([], $this->subject->find($this->directory, [5 => ['5_course']], 0, self::NOW));
    }

    #[Test]
    public function aDirectoryThatIsNotThereHasNoUnusedFolders(): void
    {
        self::assertSame([], $this->subject->find($this->directory . '/missing', [], 0, self::NOW));
    }

    /**
     * A folder whose own modification time is that many seconds before now
     */
    private function folder(string $name, int $age): void
    {
        mkdir($this->directory . '/' . $name);
        touch($this->directory . '/' . $name, self::NOW - $age);
    }
}
