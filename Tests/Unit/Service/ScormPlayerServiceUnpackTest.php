<?php

declare(strict_types=1);

namespace LMS3\Lms3scormplayer\Tests\Unit\Service;

use LMS3\Lms3scormplayer\Service\ScormPlayerService;
use LMS3\Lms3scormplayer\Tests\Unit\TemporaryDirectoryTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The folder of a package follows its ZIP: an editor can replace the ZIP by a file of the
 * same name, and the learners must get the new content, never a half unpacked folder.
 */
final class ScormPlayerServiceUnpackTest extends TestCase
{
    use TemporaryDirectoryTrait;

    private const UPLOADED = 1700000000;

    private ScormPlayerService $service;
    private mixed $configuration;
    private string $zipFile;
    private string $scormDirectory;
    private string $target;

    protected function setUp(): void
    {
        $this->configuration = $GLOBALS['TYPO3_CONF_VARS'] ?? null;
        $GLOBALS['TYPO3_CONF_VARS'] = [];
        $this->service = new ScormPlayerService();
        $this->createTemporaryDirectory();
        $this->zipFile = $this->directory . '/course.zip';
        $this->scormDirectory = $this->directory . '/scorm';
        mkdir($this->scormDirectory);
        $this->target = $this->scormDirectory . '/5_course/';
    }

    protected function tearDown(): void
    {
        $this->removeTemporaryDirectory();
        if ($this->configuration === null) {
            unset($GLOBALS['TYPO3_CONF_VARS']);
        } else {
            $GLOBALS['TYPO3_CONF_VARS'] = $this->configuration;
        }
    }

    #[Test]
    public function aPackageIsUnpackedWithTheMarkerOfItsZip(): void
    {
        $this->zip(['imsmanifest.xml' => '<manifest/>', 'index.html' => '<html></html>', 'assets/app.js' => 'var a;']);

        $this->service->unpack($this->zipFile, $this->target);

        self::assertSame(
            [ScormPlayerService::MARKER_FILE, 'assets/app.js', 'imsmanifest.xml', 'index.html'],
            $this->files($this->target)
        );
        self::assertSame('var a;', file_get_contents($this->target . 'assets/app.js'));
        self::assertSame(
            ['size' => filesize($this->zipFile), 'mtime' => self::UPLOADED],
            json_decode((string)file_get_contents($this->target . ScormPlayerService::MARKER_FILE), true)
        );
        self::assertSame(['5_course'], $this->entries($this->scormDirectory));
    }

    #[Test]
    public function filesAWebServerRunsOrReadsAreNotUnpackedHereEither(): void
    {
        $this->zip([
            'index.html' => '<html></html>',
            'probe.php' => '<?php echo 1;',
            'assets/.htaccess' => 'AddType application/x-httpd-php .txt',
            '../escape.txt' => 'x',
        ]);

        $this->service->unpack($this->zipFile, $this->target);

        self::assertSame([ScormPlayerService::MARKER_FILE, 'index.html'], $this->files($this->target));
        self::assertFileDoesNotExist($this->scormDirectory . '/escape.txt');
    }

    #[Test]
    public function aPackageWithoutAFileThatMayBeUnpackedGetsAFolderWithTheMarkerOnly(): void
    {
        $this->zip(['probe.php' => '<?php echo 1;']);

        $this->service->unpack($this->zipFile, $this->target);

        self::assertSame([ScormPlayerService::MARKER_FILE], $this->files($this->target));
    }

    #[Test]
    public function aFolderOfAnOlderVersionGetsTheMarkerAndIsNotUnpackedAgain(): void
    {
        mkdir($this->target);
        file_put_contents($this->target . 'kept.txt', 'kept');
        $this->zip(['index.html' => '<html></html>']);

        $this->serviceThatMustNotReadTheZip()->unpack($this->zipFile, $this->target);

        self::assertSame([ScormPlayerService::MARKER_FILE, 'kept.txt'], $this->files($this->target));
        self::assertSame(['size' => filesize($this->zipFile), 'mtime' => self::UPLOADED], $this->marker());
    }

    #[Test]
    public function aFolderOfAnOlderVersionFollowsTheNextZip(): void
    {
        mkdir($this->target);
        file_put_contents($this->target . 'kept.txt', 'kept');
        $this->zip(['index.html' => 'old page']);
        $this->service->unpack($this->zipFile, $this->target);

        $this->zip(['index.html' => 'new page'], self::UPLOADED + 60);
        $this->service->unpack($this->zipFile, $this->target);

        self::assertSame([ScormPlayerService::MARKER_FILE, 'index.html'], $this->files($this->target));
        self::assertSame('new page', file_get_contents($this->target . 'index.html'));
    }

    #[Test]
    public function anUnchangedZipLeavesTheFolderAsItIs(): void
    {
        $this->zip(['index.html' => '<html></html>']);
        $this->service->unpack($this->zipFile, $this->target);
        $marker = (string)file_get_contents($this->target . ScormPlayerService::MARKER_FILE);
        file_put_contents($this->target . 'added.txt', 'added');
        unlink($this->target . 'index.html');
        touch($this->target . ScormPlayerService::MARKER_FILE, self::UPLOADED - 3600);
        touch(rtrim($this->target, '/'), self::UPLOADED - 3600);

        $this->serviceThatMustNotReadTheZip()->unpack($this->zipFile, $this->target);

        clearstatcache();
        self::assertSame([ScormPlayerService::MARKER_FILE, 'added.txt'], $this->files($this->target));
        self::assertSame($marker, file_get_contents($this->target . ScormPlayerService::MARKER_FILE));
        self::assertSame(self::UPLOADED - 3600, filemtime($this->target . ScormPlayerService::MARKER_FILE));
        self::assertSame(self::UPLOADED - 3600, filemtime(rtrim($this->target, '/')));
    }

    /**
     * @return iterable<string, array{array<string, string>, int}>
     */
    public static function replacingZips(): iterable
    {
        $sameSize = ['index.html' => 'new page', 'new.js' => 'var b;'];
        $otherSize = ['index.html' => 'a new page with more text', 'new.js' => 'var b;'];

        yield 'another size, uploaded later' => [$otherSize, 60];
        yield 'another size, the same time' => [$otherSize, 0];
        yield 'the same size, uploaded later' => [$sameSize, 60];
        yield 'the same size, an older file put back' => [$sameSize, -86400];
    }

    /**
     * @param array<string, string> $files
     */
    #[Test]
    #[DataProvider('replacingZips')]
    public function aZipOfTheSameNameThatReplacedTheOtherIsUnpackedInItsPlace(array $files, int $secondsLater): void
    {
        $this->zip(['index.html' => 'old page', 'old.js' => 'var a;']);
        $this->service->unpack($this->zipFile, $this->target);
        $sizeBefore = filesize($this->zipFile);

        $this->zip($files, self::UPLOADED + $secondsLater);
        self::assertSame(strlen($files['index.html']) === strlen('old page'), filesize($this->zipFile) === $sizeBefore);
        $this->service->unpack($this->zipFile, $this->target);

        self::assertSame([ScormPlayerService::MARKER_FILE, 'index.html', 'new.js'], $this->files($this->target));
        self::assertSame($files['index.html'], file_get_contents($this->target . 'index.html'));
        self::assertSame(
            ['size' => filesize($this->zipFile), 'mtime' => self::UPLOADED + $secondsLater],
            $this->marker()
        );
        // neither the folder the ZIP was unpacked into first nor the one it replaced is left
        self::assertSame(['5_course'], $this->entries($this->scormDirectory));
    }

    #[Test]
    public function aReplacingZipThatCannotBeOpenedLeavesThePackageUntouched(): void
    {
        $this->zip(['index.html' => 'old page']);
        $this->service->unpack($this->zipFile, $this->target);
        $marker = $this->marker();
        touch(rtrim($this->target, '/'), self::UPLOADED - 3600);

        file_put_contents($this->zipFile, 'not a zip');
        touch($this->zipFile, self::UPLOADED + 60);
        $this->service->unpack($this->zipFile, $this->target);

        clearstatcache();
        self::assertSame([ScormPlayerService::MARKER_FILE, 'index.html'], $this->files($this->target));
        self::assertSame('old page', file_get_contents($this->target . 'index.html'));
        self::assertSame($marker, $this->marker());
        self::assertSame(self::UPLOADED - 3600, filemtime(rtrim($this->target, '/')));
        self::assertSame(['5_course'], $this->entries($this->scormDirectory));
    }

    #[Test]
    public function aZipThatIsGoneLeavesThePackageUntouched(): void
    {
        $this->zip(['index.html' => 'old page']);
        $this->service->unpack($this->zipFile, $this->target);
        $marker = $this->marker();

        unlink($this->zipFile);
        $this->service->unpack($this->zipFile, $this->target);
        // a package record without a file gives the folder of the files as "ZIP"
        $this->service->unpack($this->directory, $this->target);

        self::assertSame([ScormPlayerService::MARKER_FILE, 'index.html'], $this->files($this->target));
        self::assertSame($marker, $this->marker());
        self::assertSame(['5_course'], $this->entries($this->scormDirectory));
    }

    #[Test]
    public function aReplacingZipThatCannotBeUnpackedCompletelyLeavesThePackageUntouched(): void
    {
        $this->zip(['index.html' => 'old page']);
        $this->service->unpack($this->zipFile, $this->target);
        $marker = $this->marker();

        $this->zip(
            ['index.html' => 'new page', self::nameTooLongForAFile() => 'x', 'later.txt' => 'x'],
            self::UPLOADED + 60
        );
        $this->unpackWithoutWarnings($this->zipFile, $this->target);

        self::assertSame([ScormPlayerService::MARKER_FILE, 'index.html'], $this->files($this->target));
        self::assertSame('old page', file_get_contents($this->target . 'index.html'));
        self::assertSame($marker, $this->marker());
        self::assertSame(['5_course'], $this->entries($this->scormDirectory));
    }

    #[Test]
    public function aWarningThatBecomesAnExceptionLeavesThePackageUntouchedToo(): void
    {
        $this->zip(['index.html' => 'old page']);
        $this->service->unpack($this->zipFile, $this->target);
        $this->zip(['index.html' => 'new page', self::nameTooLongForAFile() => 'x'], self::UPLOADED + 60);

        // what the error handler of TYPO3 does in the Development context
        $thrown = null;
        set_error_handler(static fn(int $level, string $message) => throw new \ErrorException($message), E_WARNING);
        try {
            $this->service->unpack($this->zipFile, $this->target);
        } catch (\ErrorException $exception) {
            $thrown = $exception;
        } finally {
            restore_error_handler();
        }

        self::assertNotNull($thrown);
        self::assertSame('old page', file_get_contents($this->target . 'index.html'));
        self::assertSame(['5_course'], $this->entries($this->scormDirectory));
    }

    #[Test]
    public function aMissingOrBrokenZipUnpacksNothing(): void
    {
        file_put_contents($this->zipFile, 'not a zip');

        $this->service->unpack($this->zipFile, $this->target);
        $this->service->unpack($this->directory . '/missing.zip', $this->scormDirectory . '/6_missing/');

        self::assertSame([], $this->entries($this->scormDirectory));
    }

    #[Test]
    public function aZipThatCannotBeUnpackedCompletelyUnpacksNothing(): void
    {
        $this->zip(['index.html' => '<html></html>', self::nameTooLongForAFile() => 'x', 'later.txt' => 'x']);

        $this->unpackWithoutWarnings($this->zipFile, $this->target);

        self::assertSame([], $this->entries($this->scormDirectory));
    }

    #[Test]
    public function aMarkerThatCannotBeReadCountsAsNoMarker(): void
    {
        $this->zip(['index.html' => 'old page']);
        $this->service->unpack($this->zipFile, $this->target);
        file_put_contents($this->target . ScormPlayerService::MARKER_FILE, '{"size":"12","mtime":');

        $this->zip(['index.html' => 'new page'], self::UPLOADED + 60);
        $this->serviceThatMustNotReadTheZip()->unpack($this->zipFile, $this->target);

        self::assertSame('old page', file_get_contents($this->target . 'index.html'));
        self::assertSame(['size' => filesize($this->zipFile), 'mtime' => self::UPLOADED + 60], $this->marker());
    }

    #[Test]
    public function thePackageAnotherRequestPutInPlaceMeanwhileStays(): void
    {
        $this->zip(['index.html' => 'old page']);
        $this->service->unpack($this->zipFile, $this->target);
        $this->zip(['index.html' => 'new page'], self::UPLOADED + 60);

        // Both requests find the old package. The other one is done before this one has unpacked.
        $this->serviceInterruptedBy(function (): void {
            $this->service->unpack($this->zipFile, $this->target);
            file_put_contents($this->target . 'of-the-other-request.txt', 'x');
        })->unpack($this->zipFile, $this->target);

        self::assertSame(
            [ScormPlayerService::MARKER_FILE, 'index.html', 'of-the-other-request.txt'],
            $this->files($this->target)
        );
        self::assertSame('new page', file_get_contents($this->target . 'index.html'));
        self::assertSame(['5_course'], $this->entries($this->scormDirectory));
    }

    #[Test]
    public function theFolderAnotherRequestUnpackedFirstStays(): void
    {
        $this->zip(['index.html' => '<html></html>']);

        // Both requests find no folder. The other one is done before this one has unpacked.
        $this->serviceInterruptedBy(function (): void {
            $this->service->unpack($this->zipFile, $this->target);
            file_put_contents($this->target . 'of-the-other-request.txt', 'x');
        })->unpack($this->zipFile, $this->target);

        self::assertSame(
            [ScormPlayerService::MARKER_FILE, 'index.html', 'of-the-other-request.txt'],
            $this->files($this->target)
        );
        self::assertSame(['5_course'], $this->entries($this->scormDirectory));
    }

    #[Test]
    public function extractPackageStillUnpacksWithoutAMarker(): void
    {
        $this->zip(['index.html' => '<html></html>']);

        $this->service->extractPackage($this->zipFile, $this->target);

        self::assertSame(['index.html'], $this->files($this->target));
    }

    /**
     * @return iterable<string, array{int, string, string}>
     */
    public static function zipsOfPackageRecords(): iterable
    {
        yield 'file in a folder' => [5, '/user_upload/scorm/course.zip', '5_course'];
        yield 'file in the root folder' => [12, '/course.zip', '12_course'];
        yield 'spaces and umlauts' => [7, '/kurse/Übung 1 (neu).zip', '7_Übung 1 (neu)'];
        yield 'dots in the name' => [7, '/kurse/course.v2.zip', '7_course.v2'];
        yield 'extension in capitals' => [7, '/kurse/COURSE.ZIP', '7_COURSE.ZIP'];
        yield 'record without a file' => [7, '', '7_'];
    }

    #[Test]
    #[DataProvider('zipsOfPackageRecords')]
    public function theFolderOfAPackageIsNamedByTheUidOfItsRecordAndItsZip(
        int $uid,
        string $identifier,
        string $expected
    ): void {
        self::assertSame($expected, $this->service->getExtractFolderName($uid, $identifier));
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function folderNames(): iterable
    {
        yield 'unpacked, not in place yet' => ['.lms3scormplayer-new-0123456789abcdef', true];
        yield 'replaced, not removed yet' => ['.lms3scormplayer-old-fedcba9876543210', true];
        yield 'folder of a package' => ['5_course', false];
        yield 'folder of a package named like a temporary folder' => ['5_.lms3scormplayer-new-0123456789abcdef', false];
        yield 'the marker' => [ScormPlayerService::MARKER_FILE, false];
        yield 'another purpose' => ['.lms3scormplayer-tmp-0123456789abcdef', false];
        yield 'another length' => ['.lms3scormplayer-new-0123', false];
        yield 'something after the name' => ['.lms3scormplayer-new-0123456789abcdef.bak', false];
        yield 'not hidden' => ['lms3scormplayer-new-0123456789abcdef', false];
    }

    #[Test]
    #[DataProvider('folderNames')]
    public function onlyTheFoldersUnpackWorksWithAreTemporaryFolders(string $name, bool $expected): void
    {
        self::assertSame($expected, ScormPlayerService::isTemporaryFolder($name));
    }

    /**
     * Writes the ZIP of the package, in place of the one that is there
     *
     * @param array<string, string> $files
     */
    private function zip(array $files, int $modified = self::UPLOADED): void
    {
        if (file_exists($this->zipFile)) {
            unlink($this->zipFile);
        }
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($this->zipFile, \ZipArchive::CREATE));
        foreach ($files as $name => $content) {
            $zip->addFromString($name, $content);
        }
        $zip->close();
        touch($this->zipFile, $modified);
    }

    /**
     * @return array{size: int, mtime: int}
     */
    private function marker(): array
    {
        return json_decode((string)file_get_contents($this->target . ScormPlayerService::MARKER_FILE), true);
    }

    /**
     * Longer than the 255 bytes the usual file systems take for the name of a file
     */
    private static function nameTooLongForAFile(): string
    {
        return str_repeat('n', 300) . '.txt';
    }

    /**
     * ZipArchive warns about a file it cannot write; the warning is not what is tested here
     */
    private function unpackWithoutWarnings(string $zipFile, string $extractPath): void
    {
        set_error_handler(static fn(): bool => true, E_WARNING);
        try {
            $this->service->unpack($zipFile, $extractPath);
        } finally {
            restore_error_handler();
        }
    }

    /**
     * Not unpacking again is more than ending up with the same folder: the ZIP is not looked into
     */
    private function serviceThatMustNotReadTheZip(): ScormPlayerService
    {
        return $this->serviceInterruptedBy(static fn() => self::fail('The ZIP was unpacked again'));
    }

    /**
     * A service that runs something once after it has decided to unpack and before it unpacks:
     * the place where another request gets ahead of it
     */
    private function serviceInterruptedBy(\Closure $otherRequest): ScormPlayerService
    {
        return new class ($otherRequest) extends ScormPlayerService {
            public function __construct(private ?\Closure $otherRequest) {}

            public function isAllowedPackageEntry(string $entryName): bool
            {
                $otherRequest = $this->otherRequest;
                $this->otherRequest = null;
                if ($otherRequest !== null) {
                    $otherRequest();
                }

                return parent::isAllowedPackageEntry($entryName);
            }
        };
    }
}
