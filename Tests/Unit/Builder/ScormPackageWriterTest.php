<?php

declare(strict_types=1);

namespace LMS3\Lms3scormplayer\Tests\Unit\Builder;

use LMS3\Lms3scormplayer\Builder\BuildException;
use LMS3\Lms3scormplayer\Builder\PackageFolder;
use LMS3\Lms3scormplayer\Builder\ScormPackageWriter;
use LMS3\Lms3scormplayer\Service\ScormPlayerService;
use LMS3\Lms3scormplayer\Tests\Unit\TemporaryDirectoryTrait;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The folder a package is put together in, its manifest and its ZIP
 */
final class ScormPackageWriterTest extends TestCase
{
    use TemporaryDirectoryTrait;

    protected function setUp(): void
    {
        $this->createTemporaryDirectory();
    }

    protected function tearDown(): void
    {
        $this->removeTemporaryDirectory();
    }

    private function folder(): PackageFolder
    {
        $folder = new PackageFolder($this->directory . '/package');
        $folder->write('index.html', '<!doctype html><title>x</title>');
        $folder->write('lib/app.js', str_repeat('console.log(1);', 200));
        $folder->write('media/photo.JPG', random_bytes(2048));
        $folder->write('media/clip.mp4', random_bytes(2048));

        return $folder;
    }

    #[Test]
    public function aFolderWritesIntoSubfoldersAndListsItsFilesSorted(): void
    {
        $folder = $this->folder();

        self::assertSame(['index.html', 'lib/app.js', 'media/clip.mp4', 'media/photo.JPG'], $folder->files());
        self::assertSame($this->directory . '/package/lib/app.js', $folder->path('/lib/app.js'));
    }

    #[Test]
    public function aPathMayNotLeaveThePackage(): void
    {
        $this->expectException(BuildException::class);
        $this->folder()->write('../outside.txt', 'x');
    }

    #[Test]
    public function aMissingFileToCopyIsAnErrorOfThePackage(): void
    {
        try {
            $this->folder()->copy($this->directory . '/none.jpg', 'media/none.jpg');
            self::fail('no exception');
        } catch (BuildException $exception) {
            self::assertSame(BuildException::PACKAGE, $exception->key);
        }
    }

    #[Test]
    public function aDirectoryIsCopiedWithItsSubfolders(): void
    {
        mkdir($this->directory . '/lib/reveal', 0775, true);
        file_put_contents($this->directory . '/lib/a.css', 'a{}');
        file_put_contents($this->directory . '/lib/reveal/reveal.js', '1');
        $folder = new PackageFolder($this->directory . '/package');
        $folder->copyDirectory($this->directory . '/lib', 'lib');

        self::assertSame(['lib/a.css', 'lib/reveal/reveal.js'], $folder->files());
    }

    #[Test]
    public function theManifestListsEveryFileAndItself(): void
    {
        $folder = $this->folder();
        (new ScormPackageWriter())->write($folder, 'Kurs: Hygiene/1', 3, 'Hygiene & Pflege', $this->directory . '/package.zip');

        $manifest = (string)file_get_contents($folder->path(ScormPackageWriter::MANIFEST));
        $xml = simplexml_load_string($manifest);
        self::assertNotFalse($xml);
        self::assertSame('Kurs--Hygiene-1', (string)$xml['identifier']);
        self::assertSame('3', (string)$xml['version']);
        self::assertSame('1.2', (string)$xml->metadata->schemaversion);
        self::assertSame('Hygiene & Pflege', (string)$xml->organizations->organization->title);
        $files = [];
        foreach ($xml->resources->resource->file as $file) {
            $files[] = (string)$file['href'];
        }
        self::assertSame(['imsmanifest.xml', 'index.html', 'lib/app.js', 'media/clip.mp4', 'media/photo.JPG'], $files);
        self::assertSame('index.html', (string)$xml->resources->resource['href']);
    }

    #[Test]
    public function thePlayerTakesTheManifestForSCORM12(): void
    {
        $folder = $this->folder();
        (new ScormPackageWriter())->write($folder, 'deck-1', 1, 'Deck', $this->directory . '/package.zip');

        $manifest = simplexml_load_file($folder->path(ScormPackageWriter::MANIFEST));
        self::assertNotFalse($manifest);
        $player = (new \ReflectionClass(ScormPlayerService::class))->newInstanceWithoutConstructor();
        self::assertFalse($player->isScorm2004Manifest($manifest));
    }

    #[Test]
    public function compressedMediaAreStoredAndTextIsPacked(): void
    {
        $zipPath = (new ScormPackageWriter())->write($this->folder(), 'deck-1', 1, 'Deck', $this->directory . '/package.zip');

        $zip = new \ZipArchive();
        self::assertTrue($zip->open($zipPath));
        $methods = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            $methods[$stat['name']] = $stat['comp_method'];
        }
        $zip->close();
        ksort($methods);
        self::assertSame([
            'imsmanifest.xml' => \ZipArchive::CM_DEFLATE,
            'index.html' => \ZipArchive::CM_DEFLATE,
            'lib/app.js' => \ZipArchive::CM_DEFLATE,
            'media/clip.mp4' => \ZipArchive::CM_STORE,
            'media/photo.JPG' => \ZipArchive::CM_STORE,
        ], $methods);
    }
}
