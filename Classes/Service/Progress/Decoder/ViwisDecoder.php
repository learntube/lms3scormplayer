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

use LMS3\Lms3scormplayer\Service\Progress\LZCompressor\LZString;

/**
 * @author (c) 2026 Stefan Ramaker <sramaker@learntube.de>
 */
class ViwisDecoder implements DecoderInterface
{
    public function canDecode(string $suspendData): bool
    {
        if (strpos($suspendData, 'lz') !== 0) {
            return false;
        }

        $stripped = substr($suspendData, 2);
        try {
            $decompressed = LZString::decompressFromEncodedURIComponent($stripped);
            return $decompressed !== null && strpos($decompressed, '"s8"') !== false;
        } catch (\Exception $e) {
            return false;
        }
    }

    public function decode(string $suspendData, string $packageDir = ''): ?float
    {
        if (strpos($suspendData, 'lz') !== 0) {
            return null;
        }

        $stripped = substr($suspendData, 2);
        try {
            $decompressed = LZString::decompressFromEncodedURIComponent($stripped);
            if (empty($decompressed)) {
                return null;
            }

            // Reverse custom compression used by the VIWIS Viversa player
            $restored = str_replace('{"s8":{', '{"scoStatus":{', $decompressed);
            $restored = preg_replace('/<(\d+)>/', '],"ITEM_$1":[', $restored);
            $restored = str_replace('n,', 'null,', $restored);
            $restored = str_replace(',f', ',false', $restored);
            $restored = str_replace(',t', ',true', $restored);

            $json = json_decode($restored, true);
            if (!is_array($json) || empty($json['scoStatus']) || !is_array($json['scoStatus'])) {
                return null;
            }

            $scoStatus = $json['scoStatus'];
            $wbtDataPath = rtrim($packageDir, '/') . '/content/wbtData.js';
            if ($packageDir === '' || !file_exists($wbtDataPath)) {
                return null;
            }

            $wbt = $this->parseWbtData($wbtDataPath);
            $leaves = $wbt['leaves'];
            $parents = $wbt['parents'];

            if (empty($leaves)) {
                return null;
            }

            $completedCount = 0;
            foreach ($leaves as $leafId) {
                $curr = $leafId;
                $isLeafCompleted = false;

                // A leaf page is completed if it is directly completed (status 2)
                // or if any of its parent/ancestor folders is completed (status 2).
                while ($curr !== null) {
                    if (isset($scoStatus[$curr])) {
                        $statusVal = (int)($scoStatus[$curr][0] ?? 0);
                        if ($statusVal === 2) {
                            $isLeafCompleted = true;
                            break;
                        }
                    }
                    $curr = $parents[$curr] ?? null;
                }

                if ($isLeafCompleted) {
                    $completedCount++;
                }
            }

            $total = count($leaves);
            if ($total > 0) {
                $progress = round(($completedCount / $total) * 100.0, 2);
                return min(100.0, max(0.0, $progress));
            }
        } catch (\Exception $e) {
            return null;
        }

        return null;
    }

    private function parseWbtData(string $filePath): array
    {
        $content = file_get_contents($filePath);
        $content = preg_replace('!/\*.*?\*/!s', '', $content);
        $content = preg_replace('!//.*?$!m', '', $content);
        $content = str_replace('"', "'", $content);

        $startPos = strpos($content, '{');
        if ($startPos !== false) {
            $content = substr($content, $startPos);
        }

        preg_match_all("/(id\s*:\s*'[^']+'|trackable\s*:\s*false|children\s*:\s*\[|\{|\}|\[|\])/i", $content, $matches);
        $tokens = $matches[0];

        $stack = [[]];
        $currentItem = null;
        $idStack = [];
        $parentIdMap = [];
        $trackableLeaves = [];

        foreach ($tokens as $token) {
            if ($token === '{') {
                $currentItem = ['trackable' => true, 'isFolder' => false];
            } elseif ($token === '}') {
                if ($currentItem !== null) {
                    if (
                        !$currentItem['isFolder']
                        && $currentItem['trackable']
                        && isset($currentItem['id'])
                        && $currentItem['id'] !== 'MANIFEST28508'
                    ) {
                        $trackableLeaves[] = $currentItem['id'];
                    }

                    if (!empty($idStack) && isset($currentItem['id'])) {
                        $parentIdMap[$currentItem['id']] = end($idStack);
                    }

                    $stack[count($stack) - 1][] = $currentItem;
                    $currentItem = null;
                }
            } elseif ($token === '[') {
                // array start
            } elseif ($token === ']') {
                if (count($stack) > 1) {
                    array_pop($stack);
                    array_pop($idStack);
                    if ($currentItem !== null) {
                        $currentItem['isFolder'] = true;
                    }
                }
            } elseif (strpos($token, 'id:') === 0) {
                if ($currentItem !== null) {
                    preg_match("/id\s*:\s*'([^']+)'/i", $token, $m);
                    $currentItem['id'] = $m[1];
                }
            } elseif (strpos($token, 'trackable:') === 0) {
                if ($currentItem !== null) {
                    $currentItem['trackable'] = false;
                }
            } elseif (strpos($token, 'children:') === 0) {
                $stack[] = [];
                if ($currentItem !== null && isset($currentItem['id'])) {
                    $idStack[] = $currentItem['id'];
                } else {
                    $idStack[] = 'UNKNOWN';
                }
            }
        }

        return [
            'leaves' => $trackableLeaves,
            'parents' => $parentIdMap
        ];
    }
}
