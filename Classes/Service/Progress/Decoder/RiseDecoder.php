<?php

declare(strict_types=1);

namespace LMS3\Lms3scormplayer\Service\Progress\Decoder;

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
 * @author (c) 2026 Stefan Ramaker <sramaker@learntube.de>
 */
class RiseDecoder implements DecoderInterface
{
    public function canDecode(string $suspendData): bool
    {
        $json = json_decode($suspendData, true);
        return isset($json['v']) && isset($json['d']) && is_array($json['d']);
    }

    public function decode(string $suspendData, string $packageDir = ''): ?float
    {
        $progress = null;
        $json = json_decode($suspendData, true);
        if (isset($json['v']) && isset($json['d']) && is_array($json['d'])) {
            $compressed = $json['d'];
            if (empty($compressed)) {
                return null;
            }
            $dict = [];
            for ($i = 0; $i < 256; $i++) {
                $dict[$i] = chr($i);
            }
            $w = chr($compressed[0]);
            $result = $w;
            $dictSize = 256;
            for ($i = 1; $i < count($compressed); $i++) {
                $k = $compressed[$i];
                if (isset($dict[$k])) {
                    $entry = $dict[$k];
                } elseif ($k === $dictSize) {
                    $entry = $w . $w[0];
                } else {
                    return null;
                }
                $result .= $entry;
                // the same quadratic growth as LZString (see there): no course state is this big
                if (strlen($result) > 8388608) {
                    return null;
                }
                $dict[$dictSize++] = $w . $entry[0];
                $w = $entry;
            }

            $lessonCount = 1;
            if ($packageDir !== '') {
                $packageDir = rtrim($packageDir, '/');
                $indexHtmlPath = $packageDir . '/scormcontent/index.html';
                if (!file_exists($indexHtmlPath)) {
                    $indexHtmlPath = $packageDir . '/index.html';
                }
                if (file_exists($indexHtmlPath)) {
                    $content = file_get_contents($indexHtmlPath);
                    if (preg_match("/window\.course\s*=\s*'([^']+)'/i", $content, $matches)) {
                        $base64 = $matches[1];
                        $decoded = base64_decode($base64);
                        $courseData = json_decode($decoded, true);
                        if (isset($courseData['lessons']) && is_array($courseData['lessons'])) {
                            $lessonCount = max(1, count($courseData['lessons']));
                        }
                    }
                }
            }

            $decodedJson = json_decode($result, true);
            if (isset($decodedJson['progress']['p'])) {
                $progress = (float)$decodedJson['progress']['p'];
            } elseif (isset($decodedJson['p'])) {
                $progress = (float)$decodedJson['p'];
            } elseif (isset($decodedJson['progress']['lessons']) && is_array($decodedJson['progress']['lessons'])) {
                $totalProgressSum = 0.0;
                foreach ($decodedJson['progress']['lessons'] as $lessonState) {
                    if (isset($lessonState['p'])) {
                        $totalProgressSum += (float)$lessonState['p'];
                    }
                }
                $progress = round($totalProgressSum / $lessonCount, 2);
            }

            if ($progress !== null) {
                $progress = min(100.0, max(0.0, $progress));
            }
        }
        return $progress;
    }
}
