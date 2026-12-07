<?php

declare(strict_types=1);

namespace LMS3\Lms3scormplayer\Tests\Unit\Command;

use Doctrine\DBAL\Result;
use LMS3\Lms3scormplayer\Command\CleanupCommand;
use LMS3\Lms3scormplayer\Service\ScormPlayerService;
use LMS3\Lms3scormplayer\Service\UnusedPackageFolders;
use LMS3\Lms3scormplayer\Tests\Unit\TemporaryDirectoryTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;

/**
 * The command removes the folders UnusedPackageFolders names for the package records of
 * the database, inside the public folder only, and reports each of them.
 */
final class CleanupCommandTest extends TestCase
{
    use TemporaryDirectoryTrait;

    private const TABLE = 'tx_lms3scormplayer_domain_model_scormpackage';
    private const TEMPORARY_FOLDER = '.lms3scormplayer-new-0123456789abcdef';

    private mixed $tca;
    private string $publicPath;
    private string $packages;
    /**
     * The statement the command read the package records with, null: it did not read them
     */
    private ?string $sql = null;

    protected function setUp(): void
    {
        $this->tca = $GLOBALS['TCA'] ?? null;
        unset($GLOBALS['TCA']);
        $this->createTemporaryDirectory();
        $this->publicPath = $this->directory . '/public';
        $this->packages = $this->publicPath . '/scorm';
        mkdir($this->packages, 0777, true);
    }

    protected function tearDown(): void
    {
        $this->removeTemporaryDirectory();
        if ($this->tca === null) {
            unset($GLOBALS['TCA']);
        } else {
            $GLOBALS['TCA'] = $this->tca;
        }
    }

    #[Test]
    public function theCommandHasItsNameAndOptions(): void
    {
        $attribute = (new \ReflectionClass(CleanupCommand::class))->getAttributes(AsCommand::class)[0]->newInstance();
        $definition = $this->command([])->getDefinition();

        self::assertSame('lms3scormplayer:cleanup', $attribute->name);
        self::assertSame('lms3scormplayer:cleanup', $this->command([])->getName());
        self::assertFalse($definition->getOption('dry-run')->acceptValue());
        self::assertSame('scorm', $definition->getOption('path')->getDefault());
        self::assertSame('24', $definition->getOption('grace-hours')->getDefault());
    }

    #[Test]
    public function aDryRunReportsTheUnusedFoldersAndRemovesNothing(): void
    {
        $this->packagesAndFolders();

        $tester = $this->runCommand([['uid' => 5, 'identifier' => '/user_upload/course.zip']], ['--dry-run' => true]);

        self::assertSame(
            'Would remove ' . self::TEMPORARY_FOLDER . ' (10 B): left behind by an unpacking that broke off' . "\n"
            . 'Would remove 5_old-course (700 B): package record 5 is played from 5_course now' . "\n"
            . 'Would remove 7_gone (2 KiB): package record 7 does not exist any more' . "\n"
            . '3 folders can be removed, 2 KiB. Nothing was removed (--dry-run).' . "\n",
            $tester->getDisplay(true)
        );
        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertSame(
            [self::TEMPORARY_FOLDER, '5_course', '5_old-course', '7_gone', '8_unpacked-an-hour-ago', 'notes.txt'],
            $this->entries($this->packages)
        );
        self::assertSame(['assets/a.bin', 'index.html'], $this->files($this->packages . '/7_gone'));
    }

    #[Test]
    public function theUnusedFoldersAreRemovedAndReported(): void
    {
        $this->packagesAndFolders();

        $tester = $this->runCommand([['uid' => 5, 'identifier' => '/user_upload/course.zip']]);

        self::assertSame(
            'Removed ' . self::TEMPORARY_FOLDER . ' (10 B): left behind by an unpacking that broke off' . "\n"
            . 'Removed 5_old-course (700 B): package record 5 is played from 5_course now' . "\n"
            . 'Removed 7_gone (2 KiB): package record 7 does not exist any more' . "\n"
            . '3 folders removed, 2 KiB freed.' . "\n",
            $tester->getDisplay(true)
        );
        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertSame(['5_course', '8_unpacked-an-hour-ago', 'notes.txt'], $this->entries($this->packages));
        self::assertSame(['index.html'], $this->files($this->packages . '/5_course'));
    }

    #[Test]
    public function withNothingToRemoveTheSummaryIsAllThereIs(): void
    {
        $this->folder('5_course', 30);

        $tester = $this->runCommand([['uid' => 5, 'identifier' => '/user_upload/course.zip']]);

        self::assertSame('0 folders removed, 0 B freed.' . "\n", $tester->getDisplay(true));
        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
    }

    #[Test]
    public function theFoldersOfAllLanguagesAreNamedAsThePlayerNamesThem(): void
    {
        // record 8 is the translation of record 5, each has its own ZIP
        $this->folder('5_Course One', 30);
        $this->folder('8_Kurs Eins', 30);
        $this->folder('5_Kurs Eins', 30);
        $this->folder('8_Course One', 30);
        $this->folder('5_Course One.zip', 30);

        $tester = $this->runCommand([
            ['uid' => 5, 'identifier' => '/user_upload/Course One.zip'],
            ['uid' => 8, 'identifier' => '/user_upload/de/Kurs Eins.zip'],
        ]);

        self::assertSame(['5_Course One', '8_Kurs Eins'], $this->entries($this->packages));
        self::assertStringContainsString('3 folders removed', $tester->getDisplay(true));
    }

    #[Test]
    public function aRecordWithoutAZipKeepsItsFolders(): void
    {
        $this->folder('6_course', 30);
        $this->folder('6_', 30);

        $tester = $this->runCommand([['uid' => 6, 'identifier' => null]]);

        self::assertSame(['6_', '6_course'], $this->entries($this->packages));
        self::assertSame('0 folders removed, 0 B freed.' . "\n", $tester->getDisplay(true));
    }

    #[Test]
    public function aRecordWithSeveralFilesKeepsTheFolderOfEach(): void
    {
        $this->folder('5_a', 30);
        $this->folder('5_b', 30);
        $this->folder('5_c', 30);

        $this->runCommand([
            ['uid' => 5, 'identifier' => '/user_upload/a.zip'],
            ['uid' => 5, 'identifier' => '/user_upload/b.zip'],
        ]);

        self::assertSame(['5_a', '5_b'], $this->entries($this->packages));
    }

    #[Test]
    public function nothingBehindASymbolicLinkIsRemoved(): void
    {
        $elsewhere = $this->directory . '/elsewhere';
        mkdir($elsewhere . '/7_linked', 0777, true);
        file_put_contents($elsewhere . '/kept.txt', 'kept');
        file_put_contents($elsewhere . '/7_linked/kept.txt', 'kept');
        touch($elsewhere . '/7_linked', time() - 30 * 3600);
        symlink($elsewhere . '/7_linked', $this->packages . '/7_linked');
        mkdir($this->packages . '/7_gone');
        file_put_contents($this->packages . '/7_gone/index.html', '12345');
        symlink($elsewhere, $this->packages . '/7_gone/shared');
        symlink($elsewhere . '/kept.txt', $this->packages . '/7_gone/kept.txt');
        touch($this->packages . '/7_gone', time() - 30 * 3600);

        $tester = $this->runCommand([]);

        self::assertSame(
            'Removed 7_gone (5 B): package record 7 does not exist any more' . "\n"
            . '1 folder removed, 5 B freed.' . "\n",
            $tester->getDisplay(true)
        );
        self::assertSame(['7_linked'], $this->entries($this->packages));
        self::assertTrue(is_link($this->packages . '/7_linked'));
        self::assertSame(['7_linked/kept.txt', 'kept.txt'], $this->files($elsewhere));
    }

    #[Test]
    public function aFolderADeploymentLinksToASharedPlaceIsCleanedUp(): void
    {
        // releases/current/public/scorm -> shared/Data/scorm: the folder of the packages is a link
        $shared = $this->directory . '/shared/Data/scorm';
        mkdir($shared . '/7_gone', 0777, true);
        file_put_contents($shared . '/7_gone/index.html', '12345');
        touch($shared . '/7_gone', time() - 30 * 3600);
        mkdir($shared . '/8_current');
        symlink($shared, $this->publicPath . '/linked-scorm');

        $tester = $this->runCommand([['uid' => 8, 'identifier' => '/scorm/current.zip']], ['--path' => 'linked-scorm']);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertSame(
            'Removed 7_gone (5 B): package record 7 does not exist any more' . "\n"
            . '1 folder removed, 5 B freed.' . "\n",
            $tester->getDisplay(true)
        );
        self::assertSame(['8_current'], $this->entries($shared));
        self::assertTrue(is_link($this->publicPath . '/linked-scorm'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function pathsThatAreNoFolderInsideThePublicFolder(): iterable
    {
        yield 'no such folder' => ['nothing'];
        yield 'a file' => ['notes.txt'];
        yield 'empty' => [''];
        yield 'the public folder' => ['.'];
        yield 'the public folder as a slash' => ['/'];
        yield 'the folder above' => ['..'];
        yield 'a folder next to the public folder' => ['../other'];
        yield 'out of the public folder through a folder in it' => ['scorm/../../other'];
        yield 'back to the same folder through the folder above' => ['scorm/../scorm'];
        yield 'a symbolic link to the folder that holds the public folder' => ['above'];
        yield 'a symbolic link to the public folder itself' => ['itself'];
    }

    #[Test]
    #[DataProvider('pathsThatAreNoFolderInsideThePublicFolder')]
    public function aPathThatIsNoFolderInsideThePublicFolderStopsTheCommand(string $path): void
    {
        file_put_contents($this->publicPath . '/notes.txt', 'x');
        mkdir($this->directory . '/other/7_gone', 0777, true);
        touch($this->directory . '/other/7_gone', time() - 30 * 3600);
        symlink($this->directory . '/other', $this->publicPath . '/linked');
        symlink(dirname($this->publicPath), $this->publicPath . '/above');
        symlink($this->publicPath, $this->publicPath . '/itself');
        mkdir($this->publicPath . '/7_gone');
        touch($this->publicPath . '/7_gone', time() - 30 * 3600);

        $tester = $this->runCommand([], ['--path' => $path]);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertSame(
            '"' . $path . '" is not a folder inside the public folder.' . "\n",
            $tester->getDisplay(true)
        );
        self::assertNull($this->sql);
        self::assertDirectoryExists($this->directory . '/other/7_gone');
        self::assertDirectoryExists($this->publicPath . '/7_gone');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function pathsOfFoldersInsideThePublicFolder(): iterable
    {
        yield 'a folder in a folder' => ['fileadmin/packages'];
        yield 'with slashes around it' => ['/fileadmin/packages/'];
        yield 'a symbolic link to a folder in the public folder' => ['packages'];
    }

    #[Test]
    #[DataProvider('pathsOfFoldersInsideThePublicFolder')]
    public function anotherFolderInsideThePublicFolderCanBeGiven(string $path): void
    {
        mkdir($this->publicPath . '/fileadmin/packages/7_gone', 0777, true);
        touch($this->publicPath . '/fileadmin/packages/7_gone', time() - 30 * 3600);
        symlink($this->publicPath . '/fileadmin/packages', $this->publicPath . '/packages');
        $this->folder('7_gone', 30);

        $tester = $this->runCommand([], ['--path' => $path]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertSame([], $this->entries($this->publicPath . '/fileadmin/packages'));
        // the folder of the default path is not looked at then
        self::assertSame(['7_gone'], $this->entries($this->packages));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function gracePeriodsThatAreNoNumberOfHours(): iterable
    {
        yield 'negative' => ['-1'];
        yield 'a fraction' => ['1.5'];
        yield 'a word' => ['soon'];
        yield 'empty' => [''];
        yield 'a number with a unit' => ['24h'];
        yield 'more hours than a number holds' => ['99999999999999999999'];
    }

    #[Test]
    #[DataProvider('gracePeriodsThatAreNoNumberOfHours')]
    public function aGracePeriodThatIsNoNumberOfHoursStopsTheCommand(string $graceHours): void
    {
        $this->folder('7_gone', 30);

        $tester = $this->runCommand([], ['--grace-hours' => $graceHours]);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertSame('--grace-hours takes a whole number of hours, 0 or more.' . "\n", $tester->getDisplay(true));
        self::assertNull($this->sql);
        self::assertSame(['7_gone'], $this->entries($this->packages));
    }

    #[Test]
    public function theGracePeriodIsCountedInHoursFromNow(): void
    {
        mkdir($this->packages . '/7_gone');
        touch($this->packages . '/7_gone', time() - 2 * 3600 - 60);
        mkdir($this->packages . '/9_gone');
        touch($this->packages . '/9_gone', time() - 60);

        $this->runCommand([], ['--grace-hours' => '3']);
        self::assertSame(['7_gone', '9_gone'], $this->entries($this->packages));

        $this->runCommand([], ['--grace-hours' => '2']);
        self::assertSame(['9_gone'], $this->entries($this->packages));

        $this->runCommand([], ['--grace-hours' => '0']);
        self::assertSame([], $this->entries($this->packages));
    }

    #[Test]
    public function allPackageRecordsAreReadWithTheirFiles(): void
    {
        $this->runCommand([]);

        self::assertStringContainsString(self::TABLE . ' sp', (string)$this->sql);
        self::assertStringContainsString("r.tablenames = '" . self::TABLE . "'", (string)$this->sql);
        self::assertStringContainsString("r.fieldname = 'zip_file'", (string)$this->sql);
        self::assertStringNotContainsString('WHERE', (string)$this->sql);
    }

    #[Test]
    public function deletedPackageRecordsAreNotReadWhenTheTableKeepsThem(): void
    {
        $GLOBALS['TCA'][self::TABLE]['ctrl']['delete'] = 'deleted';

        $this->runCommand([]);

        self::assertStringContainsString('WHERE sp.`deleted` = 0', (string)$this->sql);
    }

    /**
     * What a folder of packages looks like after a while: record 5 got another ZIP, record 7
     * was deleted, record 8 was deleted an hour after it was unpacked, an unpacking broke off
     */
    private function packagesAndFolders(): void
    {
        $this->folder('5_course', 30, ['index.html' => 100]);
        $this->folder('5_old-course', 1, ['index.html' => 600, 'assets/app.js' => 100]);
        $this->folder('7_gone', 30, ['index.html' => 1024, 'assets/a.bin' => 1024]);
        $this->folder('8_unpacked-an-hour-ago', 1, ['index.html' => 100]);
        $this->folder(self::TEMPORARY_FOLDER, 30, ['index.html' => 10]);
        file_put_contents($this->packages . '/notes.txt', 'x');
    }

    /**
     * A folder of the default path whose own modification time is that many hours ago
     *
     * @param array<string, int> $files path in the folder => bytes
     */
    private function folder(string $name, int $hoursAgo, array $files = []): void
    {
        $folder = $this->packages . '/' . $name;
        mkdir($folder);
        foreach ($files as $path => $bytes) {
            if (!is_dir(dirname($folder . '/' . $path))) {
                mkdir(dirname($folder . '/' . $path), 0777, true);
            }
            file_put_contents($folder . '/' . $path, str_repeat('x', $bytes));
        }
        touch($folder, time() - $hoursAgo * 3600);
    }

    /**
     * @param list<array{uid: int, identifier: ?string}> $packageRecords what the database returns
     */
    private function command(array $packageRecords): CleanupCommand
    {
        $result = $this->createStub(Result::class);
        $result->method('fetchAllAssociative')->willReturn($packageRecords);
        $connection = $this->createStub(Connection::class);
        $connection->method('executeQuery')->willReturnCallback(function (string $sql) use ($result): Result {
            $this->sql = $sql;

            return $result;
        });
        $connection->method('quoteIdentifier')->willReturnCallback(
            static fn(string $identifier): string => '`' . $identifier . '`'
        );
        $connectionPool = $this->createStub(ConnectionPool::class);
        $connectionPool->method('getConnectionForTable')->willReturn($connection);

        return new CleanupCommand(
            $connectionPool,
            new ScormPlayerService(),
            new UnusedPackageFolders(),
            $this->publicPath
        );
    }

    /**
     * @param list<array{uid: int, identifier: ?string}> $packageRecords
     * @param array<string, string|bool> $options
     */
    private function runCommand(array $packageRecords, array $options = []): CommandTester
    {
        $this->sql = null;
        $tester = new CommandTester($this->command($packageRecords));
        $tester->execute($options);

        return $tester;
    }
}
