<?php

declare(strict_types=1);

namespace LMS3\Lms3scormplayer\Tests\Unit\Service;

use LMS3\Lms3scormplayer\Service\ScormPlayerService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * A package is unpacked below the document root: nothing the web server would
 * run or read as its configuration may get there.
 */
final class ScormPlayerServiceTest extends TestCase
{
    private ScormPlayerService $service;
    private string $directory;
    private mixed $configuration;

    protected function setUp(): void
    {
        $this->configuration = $GLOBALS['TYPO3_CONF_VARS'] ?? null;
        $GLOBALS['TYPO3_CONF_VARS'] = [];
        $this->service = new ScormPlayerService();
        $this->directory = sys_get_temp_dir() . '/lms3scormplayer-test-' . bin2hex(random_bytes(6));
        mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        $this->remove($this->directory);
        if ($this->configuration === null) {
            unset($GLOBALS['TYPO3_CONF_VARS']);
        } else {
            $GLOBALS['TYPO3_CONF_VARS'] = $this->configuration;
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function filesOfPackages(): iterable
    {
        foreach ([
            'index.html', 'imsmanifest.xml', 'assets/app.js', 'assets/', 'story_content/5abc.mp4',
            'lib/player-0.0.11.min.js', 'scormcontent/lib/lzwcompress.js', 'a b/ü ö.png', 'data/file.json',
            'adlcp_rootv1p2.xsd', 'fonts/a.woff2', 'meta.xml', '.DS_Store', '__MACOSX/._index.html',
            'php/readme.txt', 'docs/php.html', 'phpinfo.html', 'html5/data/js/data.js', 'a.html.bak',
            'x.inc', 'assets\\img\\a.png', './index.html',
        ] as $entry) {
            yield $entry => [$entry];
        }
    }

    #[Test]
    #[DataProvider('filesOfPackages')]
    public function filesOfPackagesAreUnpacked(string $entry): void
    {
        self::assertTrue($this->service->isAllowedPackageEntry($entry));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function filesAWebServerRunsOrReads(): iterable
    {
        foreach ([
            'probe.php', 'assets/UPPER.PHP', 'a/shell.phtml', 'a/double.php.txt', 'x.php.jpg', 'a/tool.phar',
            'a/x.php5', 'a/x.php8', 'a/x.pht', 'a/x.phpsh', 'a/x.shtml', 'a/x.cgi', 'a/x.pl',
            'a\\b\\shell.php', 'evil.php/readme.txt', 'my.php.d/',
            '.htaccess', 'a/.htaccess', 'a/.HTACCESS', '.htpasswd', '.user.ini', 'sub/.USER.INI', 'php.ini',
            'web.config', 'Web.Config',
        ] as $entry) {
            yield $entry => [$entry];
        }
    }

    #[Test]
    #[DataProvider('filesAWebServerRunsOrReads')]
    public function filesAWebServerRunsOrReadsAreNotUnpacked(string $entry): void
    {
        self::assertFalse($this->service->isAllowedPackageEntry($entry));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function pathsOutOfThePackage(): iterable
    {
        yield 'parent folder' => ['../escape.txt'];
        yield 'parent folder inside the path' => ['a/../../x.txt'];
        yield 'parent folder with backslash' => ['..\\x.txt'];
        yield 'absolute path' => ['/etc/passwd'];
        yield 'drive letter' => ['C:\\x.txt'];
        yield 'drive letter with slash' => ['c:/x.txt'];
        yield 'null byte' => ["a\x00.php"];
        yield 'control character' => ["ctrl\x01.txt"];
        yield 'empty name' => [''];
    }

    #[Test]
    #[DataProvider('pathsOutOfThePackage')]
    public function pathsOutOfThePackageAreNotUnpacked(string $entry): void
    {
        self::assertFalse($this->service->isAllowedPackageEntry($entry));
    }

    #[Test]
    public function anEmptiedPatternOfTheInstallationDoesNotOpenTheFilter(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['BE']['fileDenyPattern'] = '';

        self::assertFalse($this->service->isAllowedPackageEntry('x.php'));
        self::assertFalse($this->service->isAllowedPackageEntry('a/.htaccess'));
    }

    #[Test]
    public function aPatternOfTheInstallationIsUsedOnTopOfTheDefault(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['BE']['fileDenyPattern'] = '\\.exe$';

        self::assertFalse($this->service->isAllowedPackageEntry('a/setup.exe'));
        self::assertFalse($this->service->isAllowedPackageEntry('x.phtml'));
        self::assertTrue($this->service->isAllowedPackageEntry('index.html'));
    }

    #[Test]
    public function unpacksAPackageWithoutTheFilesAWebServerRunsOrReads(): void
    {
        $zipFile = $this->zip([
            'imsmanifest.xml' => '<manifest/>',
            'index.html' => '<html></html>',
            'assets/app.js' => 'var a;',
            'assets/Übung 1/Grüße.txt' => 'x',
            'probe.php' => '<?php echo 1;',
            'assets/UPPER.PHP' => '<?php echo 1;',
            'assets/deep/shell.phtml' => '<?php echo 1;',
            'assets/double.php.txt' => '<?php echo 1;',
            'assets/.htaccess' => 'AddType application/x-httpd-php .txt',
            '.user.ini' => 'auto_prepend_file=probe.php',
            'web.config' => '<configuration/>',
            '../escape.txt' => 'x',
        ]);
        $target = $this->directory . '/unpacked/';

        $this->service->extractPackage($zipFile, $target);

        self::assertSame(
            ['assets/app.js', 'assets/Übung 1/Grüße.txt', 'imsmanifest.xml', 'index.html'],
            $this->files($target)
        );
        self::assertFileDoesNotExist($this->directory . '/escape.txt');
    }

    #[Test]
    public function unpacksEveryFileOfAnOrdinaryPackage(): void
    {
        $files = [
            'imsmanifest.xml' => '<manifest/>',
            'index.html' => '<html></html>',
            'scormcontent/index.html' => '<html></html>',
            'scormcontent/lib/main.bundle.js' => 'var a;',
            'scormcontent/assets/a b.png' => 'png',
            'scormdriver/scormdriver.js' => 'var b;',
        ];
        $target = $this->directory . '/unpacked/';

        $this->service->extractPackage($this->zip($files), $target);

        $expected = array_keys($files);
        sort($expected);
        self::assertSame($expected, $this->files($target));
        self::assertSame('var a;', file_get_contents($target . 'scormcontent/lib/main.bundle.js'));
    }

    #[Test]
    public function aPackageThatIsUnpackedAlreadyStaysAsItIs(): void
    {
        $target = $this->directory . '/unpacked/';
        mkdir($target);
        file_put_contents($target . 'kept.txt', 'kept');

        $this->service->extractPackage($this->zip(['index.html' => '<html></html>']), $target);

        self::assertSame(['kept.txt'], $this->files($target));
    }

    #[Test]
    public function aMissingOrBrokenZipUnpacksNothing(): void
    {
        $broken = $this->directory . '/broken.zip';
        file_put_contents($broken, 'not a zip');

        $this->service->extractPackage($broken, $this->directory . '/a/');
        $this->service->extractPackage($this->directory . '/missing.zip', $this->directory . '/b/');

        self::assertDirectoryDoesNotExist($this->directory . '/a/');
        self::assertDirectoryDoesNotExist($this->directory . '/b/');
    }

    /**
     * @return iterable<string, array{string, string, bool}>
     */
    public static function manifests(): iterable
    {
        $v12 = 'xmlns="http://www.imsproject.org/xsd/imscp_rootv1p1p2" xmlns:adlcp="http://www.adlnet.org/xsd/adlcp_rootv1p2"';
        $v2004 = 'xmlns="http://www.imsglobal.org/xsd/imscp_v1p1" xmlns:adlcp="http://www.adlnet.org/xsd/adlcp_v1p3"'
            . ' xmlns:adlseq="http://www.adlnet.org/xsd/adlseq_v1p3" xmlns:imsss="http://www.imsglobal.org/xsd/imsss"';
        $both = $v12 . ' xmlns:adlcp13="http://www.adlnet.org/xsd/adlcp_v1p3"';

        yield 'SCORM 1.2' => [$v12, '<schemaversion>1.2</schemaversion>', false];
        yield 'SCORM 2004 4th edition' => [$v2004, '<schemaversion>2004 4th Edition</schemaversion>', true];
        yield 'SCORM 2004 3rd edition' => [$v2004, '<schemaversion>2004 3rd Edition</schemaversion>', true];
        yield 'SCORM 2004 2nd edition' => [$v2004, '<schemaversion>CAM 1.3</schemaversion>', true];
        yield 'SCORM 2004 2nd edition, other spelling' => [$v2004, "<schemaversion>\n  cam 1.3 </schemaversion>", true];
        yield 'stated 1.2, also declares a 2004 namespace' => [$both, '<schemaversion>1.2</schemaversion>', false];
        yield 'stated 1.2 in a manifest with 2004 namespaces' => [$v2004, '<schemaversion>1.2</schemaversion>', false];
        yield 'no version stated, 2004 namespaces' => [$v2004, '', true];
        yield 'no version stated, 1.2 namespaces' => [$v12, '', false];
        yield 'no version stated, both namespaces' => [$both, '', false];
        yield 'no version stated, no namespaces' => ['', '', false];
        yield 'another version stated' => [$v2004, '<schemaversion>IMS CP 1.1</schemaversion>', false];
    }

    #[Test]
    #[DataProvider('manifests')]
    public function theVersionTheManifestStatesDecidesBetweenScorm12And2004(
        string $namespaces,
        string $schemaVersion,
        bool $expected2004
    ): void {
        $package = $this->directory . '/package/';
        mkdir($package);
        file_put_contents($package . 'imsmanifest.xml', self::manifest($namespaces, $schemaVersion, 'adlcp:scormType'));

        $version2004 = !$expected2004;
        $startFile = $this->service->resolveStartFile($package, 'https://example.org/scorm/1_p/', $version2004);

        self::assertSame($expected2004, $version2004);
        // a manifest that does not declare the ADL namespace marks no resource as a SCO
        self::assertSame(
            'https://example.org/scorm/1_p/' . ($namespaces === '' ? 'index.html' : 'content/start.html'),
            $startFile
        );
    }

    #[Test]
    public function theStartFileIsTheFirstScoAlsoInAFolderOfThePackage(): void
    {
        $package = $this->directory . '/package/';
        mkdir($package . 'course', 0777, true);
        $namespaces = 'xmlns="http://www.imsproject.org/xsd/imscp_rootv1p1p2" xmlns:adlcp="http://www.adlnet.org/xsd/adlcp_rootv1p2"';
        file_put_contents(
            $package . 'course/imsmanifest.xml',
            self::manifest($namespaces, '<schemaversion>1.2</schemaversion>', 'adlcp:scormtype')
        );

        $version2004 = true;
        $startFile = $this->service->resolveStartFile($package, 'https://example.org/scorm/1_p/', $version2004);

        self::assertFalse($version2004);
        self::assertSame('https://example.org/scorm/1_p/course/content/start.html', $startFile);
    }

    #[Test]
    public function withoutAReadableManifestTheStartFileIsTheIndexPage(): void
    {
        $package = $this->directory . '/package/';
        mkdir($package . 'html', 0777, true);
        file_put_contents($package . 'imsmanifest.xml', '<manifest><broken');
        file_put_contents($package . 'html/index.html', '<html></html>');

        $version2004 = true;
        $startFile = $this->service->resolveStartFile($package, 'https://example.org/scorm/1_p/', $version2004);

        self::assertFalse($version2004);
        self::assertSame('https://example.org/scorm/1_p/html/index.html', $startFile);
    }

    private static function manifest(string $namespaces, string $schemaVersion, string $scormTypeAttribute): string
    {
        $prefix = str_contains($namespaces, 'xmlns:adlcp=') ? $scormTypeAttribute : 'scormtype';

        return '<?xml version="1.0" encoding="UTF-8"?>
<manifest identifier="test" version="1" ' . $namespaces . '>
  <metadata><schema>ADL SCORM</schema>' . $schemaVersion . '</metadata>
  <organizations default="o"><organization identifier="o"><title>Test</title>
    <item identifier="i" identifierref="r"><title>Test</title></item></organization></organizations>
  <resources>
    <resource identifier="assets" type="webcontent" href="assets/style.css"/>
    <resource identifier="r" type="webcontent" ' . $prefix . '="sco" href="content/start.html"/>
  </resources>
</manifest>';
    }

    /**
     * @param array<string, string> $files
     */
    private function zip(array $files): string
    {
        $zipFile = $this->directory . '/package-' . bin2hex(random_bytes(4)) . '.zip';
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($zipFile, \ZipArchive::CREATE));
        foreach ($files as $name => $content) {
            $zip->addFromString($name, $content);
        }
        $zip->close();

        return $zipFile;
    }

    /**
     * @return list<string>
     */
    private function files(string $directory): array
    {
        $files = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            $files[] = substr($file->getPathname(), strlen($directory));
        }
        sort($files);

        return $files;
    }

    private function remove(string $path): void
    {
        if (is_dir($path) && !is_link($path)) {
            foreach (scandir($path) ?: [] as $entry) {
                if ($entry !== '.' && $entry !== '..') {
                    $this->remove($path . '/' . $entry);
                }
            }
            rmdir($path);
        } elseif (file_exists($path) || is_link($path)) {
            unlink($path);
        }
    }
}
