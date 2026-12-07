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
interface DecoderInterface
{
    public function canDecode(string $suspendData): bool;

    /**
     * @param string $packageDir directory the package is extracted to ('' if unknown)
     */
    public function decode(string $suspendData, string $packageDir = ''): ?float;
}
