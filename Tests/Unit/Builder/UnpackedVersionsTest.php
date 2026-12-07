<?php

declare(strict_types=1);

namespace LMS3\Lms3scormplayer\Tests\Unit\Builder;

use LMS3\Lms3scormplayer\Builder\UnpackedVersions;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The unpacked folders of earlier versions of a built package, when a new package is created.
 */
final class UnpackedVersionsTest extends TestCase
{
    private const NOW = 1800000000;

    private string $directory = '';

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/lms3scormplayer-unpacked-' . bin2hex(random_bytes(6));
        mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->directory, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($items as $item) {
            $item->isDir() && !$item->isLink() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($this->directory);
    }

    #[Test]
    public function theVersionThatWasPlayedUntilNowStaysAndItsDayStarts(): void
    {
        $this->folder('9_deck-9-v4', self::NOW - 40 * 86400);
        $this->folder('9_deck-9-v5', self::NOW);

        $removed = (new UnpackedVersions())->tidy($this->directory, 9, 'deck-9-v5.zip', ['deck-9-v4.zip'], self::NOW);

        self::assertSame([], $removed);
        self::assertFileExists($this->directory . '/9_deck-9-v4/slides/slide-001.jpg');
        clearstatcache();
        self::assertSame(self::NOW, filemtime($this->directory . '/9_deck-9-v4'));
    }

    #[Test]
    public function aVersionReplacedWithinTheLastDayStays(): void
    {
        // v4 was replaced an hour ago (its time was set then), now v6 replaces v5
        $this->folder('9_deck-9-v4', self::NOW - 3600);
        $this->folder('9_deck-9-v5', self::NOW - 3600);

        $removed = (new UnpackedVersions())->tidy($this->directory, 9, 'deck-9-v6.zip', ['deck-9-v5.zip'], self::NOW);

        self::assertSame([], $removed);
        self::assertDirectoryExists($this->directory . '/9_deck-9-v4');
        self::assertDirectoryExists($this->directory . '/9_deck-9-v5');
    }

    #[Test]
    public function aVersionReplacedMoreThanADayAgoGoes(): void
    {
        $this->folder('9_deck-9-v3', self::NOW - UnpackedVersions::GRACE_SECONDS - 60);
        $this->folder('9_deck-9-v4', self::NOW - UnpackedVersions::GRACE_SECONDS + 60);
        $this->folder('9_deck-9-v5', self::NOW - 30 * 86400);

        $removed = (new UnpackedVersions())->tidy($this->directory, 9, 'deck-9-v6.zip', ['deck-9-v5.zip'], self::NOW);

        self::assertSame(['9_deck-9-v3'], $removed);
        self::assertDirectoryDoesNotExist($this->directory . '/9_deck-9-v3');
        self::assertDirectoryExists($this->directory . '/9_deck-9-v4');
        self::assertDirectoryExists($this->directory . '/9_deck-9-v5');
    }

    #[Test]
    public function theNewPackageAndFoldersOfOtherRecordsAreLeftAlone(): void
    {
        $old = self::NOW - 90 * 86400;
        $this->folder('9_deck-9-v6', $old);
        $this->folder('90_deck-90-v1', $old);
        $this->folder('19_deck-19-v1', $old);
        $this->folder('9_uploaded-package', $old);
        file_put_contents($this->directory . '/9_notes-v1.txt', 'a file, not a folder');

        $removed = (new UnpackedVersions())->tidy($this->directory, 9, 'deck-9-v6.zip', [], self::NOW);

        self::assertSame([], $removed);
        foreach (['9_deck-9-v6', '90_deck-90-v1', '19_deck-19-v1', '9_uploaded-package'] as $name) {
            self::assertDirectoryExists($this->directory . '/' . $name);
        }
        self::assertFileExists($this->directory . '/9_notes-v1.txt');
    }

    #[Test]
    public function aLinkIsNeverFollowedOrRemoved(): void
    {
        $outside = $this->directory . '/elsewhere';
        mkdir($outside);
        file_put_contents($outside . '/keep.txt', 'x');
        touch($outside, self::NOW - 90 * 86400);
        symlink($outside, $this->directory . '/9_deck-9-v1');

        $removed = (new UnpackedVersions())->tidy($this->directory, 9, 'deck-9-v6.zip', [], self::NOW);

        self::assertSame([], $removed);
        self::assertFileExists($outside . '/keep.txt');
        self::assertTrue(is_link($this->directory . '/9_deck-9-v1'));
    }

    #[Test]
    public function aFolderThatIsNotThereIsNoError(): void
    {
        self::assertSame([], (new UnpackedVersions())->tidy($this->directory . '/none', 9, 'deck-9-v6.zip', ['deck-9-v5.zip'], self::NOW));
    }

    private function folder(string $name, int $modified): void
    {
        mkdir($this->directory . '/' . $name . '/slides', 0777, true);
        file_put_contents($this->directory . '/' . $name . '/slides/slide-001.jpg', 'x');
        file_put_contents($this->directory . '/' . $name . '/index.html', 'x');
        touch($this->directory . '/' . $name, $modified);
    }
}
