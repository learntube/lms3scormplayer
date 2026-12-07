<?php

declare(strict_types=1);

namespace LMS3\Lms3scormplayer\Tests\Unit\Service\Progress\Decoder;

use LMS3\Lms3scormplayer\Service\Progress\Decoder\DecoderRegistry;
use LMS3\Lms3scormplayer\Service\Progress\Decoder\ModuleDecoder;
use LMS3\Lms3scormplayer\Service\ScormPlayerService;
use LMS3\Lms3scormplayer\Tests\Unit\TemporaryDirectoryTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The state a learning module of the shell saves ("lms3module|v=<version>|n=<pages>|s=<pages seen, hex>|c=<0|1>|p=<page>",
 * then r=<score>, g=<p|f> and data of the add-on, written by Resources/Private/Builder/Shell/shell.js) as the
 * progress the SCORM player shows
 */
final class ModuleDecoderTest extends TestCase
{
    use TemporaryDirectoryTrait;

    private ModuleDecoder $decoder;

    protected function setUp(): void
    {
        $this->decoder = new ModuleDecoder();
    }

    #[Test]
    public function decodesOnlyTheStateOfAModule(): void
    {
        self::assertTrue($this->decoder->canDecode('lms3module|v=1|n=10|s=800|c=0|p=1'));
        self::assertFalse($this->decoder->canDecode(''));
        self::assertFalse($this->decoder->canDecode('lms3slides|v=1|n=10|s=800|c=0'));
        self::assertFalse($this->decoder->canDecode('{"v":2,"d":[1,2,3]}'));
        self::assertFalse($this->decoder->canDecode('x lms3module|v=1'));
        self::assertNull($this->decoder->decode('lms3slides|v=1|n=10|s=800|c=0'));
    }

    /**
     * @return iterable<string, array{string, float}>
     */
    public static function states(): iterable
    {
        yield 'first page of ten' => ['lms3module|v=1|n=10|s=800|c=0|p=1', 10.0];
        yield 'three pages of ten, back on the second' => ['lms3module|v=1|n=10|s=e00|c=0|p=2', 30.0];
        yield 'pages 1, 2, 5 and 6 of ten' => ['lms3module|v=1|n=10|s=cc0|c=0|p=6', 40.0];
        yield 'one page of three' => ['lms3module|v=1|n=3|s=8|c=0|p=1', 33.33];
        yield 'all pages seen' => ['lms3module|v=1|n=10|s=ffc|c=0|p=10', 100.0];
        yield 'bits after the last page do not count' => ['lms3module|v=1|n=10|s=fff|c=0', 100.0];
        yield 'nothing seen' => ['lms3module|v=1|n=10|s=000|c=0', 0.0];
        yield 'no pages seen recorded' => ['lms3module|v=1|n=10|c=0', 0.0];
        yield 'completed counts as all' => ['lms3module|v=2|n=10|s=800|c=1|p=10', 100.0];
        yield 'completed without any other part' => ['lms3module|c=1', 100.0];
        yield 'other order of the parts' => ['lms3module|p=3|s=e00|c=0|n=10|v=7', 30.0];
        // score, passed/failed and data of the add-on do not change the progress
        yield 'failed with a score, pages seen count' => ['lms3module|v=1|n=10|s=e00|c=0|p=3|r=40|g=f', 30.0];
        yield 'passed is completed' => ['lms3module|v=1|n=10|s=800|c=1|p=1|r=90|g=p', 100.0];
        yield 'data of the add-on' => ['lms3module|v=1|n=4|s=8|c=0|p=1|quiz=q12%3Da45%7Cq13%3Dt|x=%25', 25.0];
        yield 'data of the add-on in front of the parts of the shell' => ['lms3module|quiz=n%3D1|v=1|n=4|s=c|c=0|p=2', 50.0];
    }

    #[Test]
    #[DataProvider('states')]
    public function progressIsTheShareOfPagesSeen(string $suspendData, float $progress): void
    {
        self::assertSame($progress, $this->decoder->decode($suspendData));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function statesWithoutProgress(): iterable
    {
        yield 'no number of pages' => ['lms3module|v=1|s=800|c=0'];
        yield 'zero pages' => ['lms3module|v=1|n=0|s=800|c=0'];
        yield 'pages seen are not hex' => ['lms3module|v=1|n=10|s=xyz|c=0'];
        yield 'upper case hex' => ['lms3module|v=1|n=10|s=E00|c=0'];
    }

    #[Test]
    #[DataProvider('statesWithoutProgress')]
    public function aStateItCannotReadGivesNoProgress(string $suspendData): void
    {
        self::assertNull($this->decoder->decode($suspendData));
    }

    #[Test]
    public function theDecoderIsOneOfThePlayer(): void
    {
        $configuration = $GLOBALS['TYPO3_CONF_VARS'] ?? null;
        $GLOBALS['TYPO3_CONF_VARS'] = [];
        try {
            $match = (new DecoderRegistry())->findDecoder('lms3module|v=1|n=4|s=c|c=0|p=2');
            self::assertSame(ModuleDecoder::class, $match[1] ?? null);

            $detected = null;
            self::assertSame(50.0, (new ScormPlayerService())->decodeSuspendData('lms3module|v=1|n=4|s=c|c=0|p=2', $detected));
            self::assertSame(ModuleDecoder::class, $detected);
        } finally {
            if ($configuration === null) {
                unset($GLOBALS['TYPO3_CONF_VARS']);
            } else {
                $GLOBALS['TYPO3_CONF_VARS'] = $configuration;
            }
        }
    }

    #[Test]
    public function aModulePackageIsKnownByTheScriptOfItsShell(): void
    {
        $this->createTemporaryDirectory();
        try {
            $service = new ScormPlayerService();
            file_put_contents($this->directory . '/index.html', '<!doctype html>');
            self::assertNull($service->detectDecoder($this->directory));

            mkdir($this->directory . '/lib');
            file_put_contents($this->directory . '/lib/shell.js', '');
            self::assertSame(ModuleDecoder::class, $service->detectDecoder($this->directory));
        } finally {
            $this->removeTemporaryDirectory();
        }
    }
}
