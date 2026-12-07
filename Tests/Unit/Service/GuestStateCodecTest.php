<?php

declare(strict_types=1);

namespace LMS3\Lms3scormplayer\Tests\Unit\Service;

use LMS3\Lms3scormplayer\Service\GuestStateCodec;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The cookies of a guest come from the browser: whatever they hold, the codec
 * returns plain strings or nothing, and never instantiates anything.
 */
final class GuestStateCodecTest extends TestCase
{
    #[Test]
    public function locationsAreWrittenAsJsonAndReadBack(): void
    {
        $locations = ['a', 'ü/"x"', '', 'p;4'];

        self::assertSame('["page-3","page-5"]', GuestStateCodec::encodeLocations(['page-3', 'page-5']));
        self::assertSame($locations, GuestStateCodec::decodeLocations(GuestStateCodec::encodeLocations($locations)));
    }

    #[Test]
    public function onlyScalarLocationsAreWritten(): void
    {
        self::assertSame('["a","5"]', GuestStateCodec::encodeLocations(['a', ['x'], null, new \stdClass(), 5]));
    }

    #[Test]
    public function numbersInAJsonListBecomeStrings(): void
    {
        self::assertSame(['3', '4.5'], GuestStateCodec::decodeLocations('[3,4.5]'));
    }

    /**
     * @return iterable<string, array{list<string>}>
     */
    public static function listsOfTheOldPlayer(): iterable
    {
        yield 'empty list' => [[]];
        yield 'one empty location' => [['']];
        yield 'one location' => [['page-3']];
        yield 'two locations' => [['page-3', 'page-5']];
        yield 'serialize syntax inside a value' => [['a";i:1;s:1:"b', 'ü', "line\nbreak", 'x}']];
        yield 'many locations' => [array_map('strval', range(1, 60))];
    }

    /**
     * @param list<string> $locations
     */
    #[Test]
    #[DataProvider('listsOfTheOldPlayer')]
    public function locationsOfTheOldPlayerAreStillRead(array $locations): void
    {
        self::assertSame($locations, GuestStateCodec::decodeLocations(serialize($locations)));
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function craftedLocationCookies(): iterable
    {
        yield 'object' => ['O:8:"stdClass":1:{s:1:"a";s:1:"b";}'];
        yield 'class that refuses to be unserialized' => ['O:7:"Closure":0:{}'];
        yield 'custom serialized object' => ['C:11:"ArrayObject":21:{x:i:0;a:0:{};m:a:0:{}}'];
        yield 'object inside a list' => ['a:1:{i:0;O:8:"stdClass":0:{}}'];
        yield 'list inside a list' => ['a:1:{i:0;a:1:{i:0;s:1:"x";}}'];
        yield 'fewer items than announced' => ['a:2:{i:0;s:1:"x";}'];
        yield 'wrong length of a value' => ['a:1:{i:0;s:5:"x";}'];
        yield 'text after the list' => ['a:1:{i:0;s:1:"x";}trailing'];
        yield 'string key' => ['a:1:{s:1:"k";s:1:"x";}'];
        yield 'integer value' => ['a:1:{i:0;i:5;}'];
        yield 'huge count' => ['a:99999999:{'];
        yield 'serialized boolean' => ['b:1;'];
        yield 'serialized null' => ['N;'];
        yield 'serialized string' => ['s:1:"x";'];
        yield 'json list inside a list' => ['[["a"]]'];
        yield 'json object inside a list' => ['[{"a":1}]'];
        yield 'broken json' => ['["a",'];
        yield 'plain text' => ['x'];
        yield 'empty' => [''];
        yield 'not a string' => [['x']];
        yield 'null' => [null];
    }

    #[Test]
    #[DataProvider('craftedLocationCookies')]
    public function anyOtherLocationCookieIsIgnored(mixed $cookie): void
    {
        self::assertSame([], GuestStateCodec::decodeLocations($cookie));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function suspendData(): iterable
    {
        yield 'empty' => [''];
        yield 'plain' => ['abc'];
        yield 'slideshow' => ['lms3slides|v=1|n=24|s=c00000|c=0'];
        yield 'quotes, backslash, tags, umlauts' => ['ü"\'\\</script>'];
        yield 'json' => ['{"v":2,"d":[1,2,3]}'];
        yield 'line break' => ["a\nb"];
        yield 'long' => [str_repeat('x', 3000)];
        yield 'looks serialized' => ['s:3:"abc";'];
        yield 'serialize syntax inside' => ['"; x'];
    }

    #[Test]
    #[DataProvider('suspendData')]
    public function suspendDataIsWrittenAsJsonAndReadBack(string $suspendData): void
    {
        $cookie = GuestStateCodec::encodeSuspendData($suspendData);

        self::assertStringStartsWith('"', $cookie);
        self::assertSame($suspendData, GuestStateCodec::decodeSuspendData($cookie));
    }

    #[Test]
    #[DataProvider('suspendData')]
    public function suspendDataOfTheOldPlayerIsStillRead(string $suspendData): void
    {
        self::assertSame($suspendData, GuestStateCodec::decodeSuspendData(serialize($suspendData)));
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function craftedSuspendDataCookies(): iterable
    {
        yield 'object' => ['O:8:"stdClass":0:{}'];
        yield 'class that refuses to be unserialized' => ['O:7:"Closure":0:{}'];
        yield 'serialized list' => ['a:1:{i:0;s:1:"x";}'];
        yield 'wrong length' => ['s:5:"abc";'];
        yield 'text after the string' => ['s:3:"abc";x'];
        yield 'missing end' => ['s:3:"abc"'];
        yield 'negative length' => ['s:-1:"";'];
        yield 'serialized integer' => ['i:5;'];
        yield 'serialized boolean' => ['b:1;'];
        yield 'broken json string' => ['"abc'];
        yield 'json list' => ['["a"]'];
        yield 'json object' => ['{"a":1}'];
        yield 'plain text' => ['abc'];
        yield 'not a string' => [['x']];
        yield 'null' => [null];
    }

    #[Test]
    #[DataProvider('craftedSuspendDataCookies')]
    public function anyOtherSuspendDataCookieIsIgnored(mixed $cookie): void
    {
        self::assertSame('', GuestStateCodec::decodeSuspendData($cookie));
    }
}
