<?php

declare(strict_types=1);

namespace LMS3\Lms3scormplayer\Service;

/* * *************************************************************
 *
 *  Copyright notice
 *
 *  All rights reserved
 *
 *  This script is part of the TYPO3 project. The TYPO3 project is
 *  free software; you can redistribute it and/or modify
 *  it under the terms of the GNU General Public License as published by
 *  the Free Software Foundation; either version 2 of the License, or
 *  (at your option) any later version.
 *
 *  The GNU General Public License can be found at
 *  http://www.gnu.org/copyleft/gpl.html.
 *
 *  This script is distributed in the hope that it will be useful,
 *  but WITHOUT ANY WARRANTY; without even the implied warranty of
 *  MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 *  GNU General Public License for more details.
 *
 *  This copyright notice MUST APPEAR in all copies of the script!
 * ************************************************************* */

/**
 * State of a guest (player without login) in its two cookies: the visited
 * lesson locations and the suspend data of the module.
 *
 * The cookies come from the browser, so they are never passed to
 * unserialize(). They are written as JSON. Cookies written before that
 * (PHP serialize format: a list of strings, or one string) are still read,
 * by a parser that accepts exactly these two shapes and nothing else; they
 * expire 30 days after their last save.
 */
final class GuestStateCodec
{
    private const JSON_FLAGS = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE;

    /**
     * @param array<int|string, mixed> $locations
     */
    public static function encodeLocations(array $locations): string
    {
        return (string)json_encode(self::stringList($locations), self::JSON_FLAGS);
    }

    /**
     * @return list<string>
     */
    public static function decodeLocations(mixed $cookie): array
    {
        if (!is_string($cookie) || $cookie === '') {
            return [];
        }
        if ($cookie[0] === '[') {
            $decoded = json_decode($cookie, true, 2);
            return is_array($decoded) ? self::stringList($decoded) : [];
        }

        return self::parseSerializedStringList($cookie);
    }

    public static function encodeSuspendData(string $suspendData): string
    {
        return (string)json_encode($suspendData, self::JSON_FLAGS);
    }

    public static function decodeSuspendData(mixed $cookie): string
    {
        if (!is_string($cookie) || $cookie === '') {
            return '';
        }
        if ($cookie[0] === '"') {
            $decoded = json_decode($cookie, true, 1);
            return is_string($decoded) ? $decoded : '';
        }

        return self::parseSerializedString($cookie) ?? '';
    }

    /**
     * @param array<int|string, mixed> $values
     * @return list<string>
     */
    private static function stringList(array $values): array
    {
        $list = [];
        foreach ($values as $value) {
            if (is_string($value) || is_int($value) || is_float($value)) {
                $list[] = (string)$value;
            }
        }

        return $list;
    }

    /**
     * s:<bytes>:"<value>";
     */
    private static function parseSerializedString(string $serialized): ?string
    {
        if (preg_match('/^s:(\d{1,7}):"/', $serialized, $match) !== 1) {
            return null;
        }
        $length = (int)$match[1];
        $start = strlen($match[0]);
        if (strlen($serialized) !== $start + $length + 2 || substr($serialized, $start + $length) !== '";') {
            return null;
        }

        return substr($serialized, $start, $length);
    }

    /**
     * a:<count>:{i:<key>;s:<bytes>:"<value>";...}
     *
     * @return list<string>
     */
    private static function parseSerializedStringList(string $serialized): array
    {
        if (preg_match('/^a:(\d{1,4}):\{/', $serialized, $match) !== 1) {
            return [];
        }
        $count = (int)$match[1];
        $offset = strlen($match[0]);
        $list = [];
        for ($i = 0; $i < $count; $i++) {
            if (preg_match('/\Gi:\d{1,9};s:(\d{1,7}):"/', $serialized, $match, 0, $offset) !== 1) {
                return [];
            }
            $length = (int)$match[1];
            $offset += strlen($match[0]);
            if (substr($serialized, $offset + $length, 2) !== '";') {
                return [];
            }
            $list[] = substr($serialized, $offset, $length);
            $offset += $length + 2;
        }

        return substr($serialized, $offset) === '}' ? $list : [];
    }
}
