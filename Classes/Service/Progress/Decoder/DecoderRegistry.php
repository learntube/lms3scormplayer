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

use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * @author (c) 2026 Stefan Ramaker <sramaker@learntube.de>
 */
class DecoderRegistry
{
    /**
     * @var string[]
     */
    protected array $decoders = [
        RiseDecoder::class,
        ISpringDecoder::class,
        CaptivateDecoder::class,
        ViwisDecoder::class,
        ModuleDecoder::class,
    ];

    /**
     * @return string[]
     */
    public function getDecoders(): array
    {
        // Further decoders of other extensions (ext_localconf.php):
        // $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['lms3scormplayer']['progressDecoders'][] = MyDecoder::class;
        $registered = array_values(array_filter(
            (array)($GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['lms3scormplayer']['progressDecoders'] ?? []),
            static fn(mixed $class): bool => is_string($class) && is_a($class, DecoderInterface::class, true)
        ));

        return array_values(array_unique([...$this->decoders, ...$registered]));
    }

    /**
     * @return array{0: DecoderInterface, 1: string}|null
     */
    public function findDecoder(string $suspendData): ?array
    {
        foreach ($this->getDecoders() as $decoderClass) {
            /** @var DecoderInterface $decoder */
            $decoder = GeneralUtility::makeInstance($decoderClass);
            if ($decoder->canDecode($suspendData)) {
                return [$decoder, $decoderClass];
            }
        }
        return null;
    }
}
