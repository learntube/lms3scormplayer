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
class CaptivateDecoder implements DecoderInterface
{
    public function canDecode(string $suspendData): bool
    {
        $decoded = urldecode($suspendData);
        return strpos($decoded, '$nP') !== false;
    }

    public function decode(string $suspendData, string $packageDir = ''): ?float
    {
        $progress = null;
        $decoded = urldecode($suspendData);
        $parts = explode('~', $decoded);
        if (!empty($parts[0])) {
            $slidePart = $parts[0];
            $segments = explode('$nP', $slidePart);
            $totalSlides = 0;
            $visitedSlides = 0;
            foreach ($segments as $segment) {
                if (preg_match('/^([A-Z]?)([01])A$/', $segment, $matches)) {
                    $totalSlides++;
                    if ($matches[2] === '1') {
                        $visitedSlides++;
                    }
                }
            }
            if ($totalSlides > 0) {
                $progress = round(($visitedSlides / $totalSlides) * 100.0, 2);
            }
            if ($progress !== null) {
                $progress = min(100.0, max(0.0, $progress));
            }
        }
        return $progress;
    }
}
