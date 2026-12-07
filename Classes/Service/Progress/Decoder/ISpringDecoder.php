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
class ISpringDecoder implements DecoderInterface
{
    public function canDecode(string $suspendData): bool
    {
        return str_starts_with($suspendData, 'N4Ig');
    }

    public function decode(string $suspendData, string $packageDir = ''): ?float
    {
        $progress = null;
        try {
            $decompressed = LZString::decompressFromBase64($suspendData);
            if (!empty($decompressed)) {
                $json = json_decode($decompressed, true);
                if (is_array($json)) {
                    $totalQuestions = 0;
                    $answeredQuestions = 0;
                    if (isset($json['p']['slideStates']) && is_array($json['p']['slideStates'])) {
                        foreach ($json['p']['slideStates'] as $slideState) {
                            if (
                                isset($slideState['quizState']['S']['sp']['q'])
                                && is_array($slideState['quizState']['S']['sp']['q'])
                            ) {
                                $questions = $slideState['quizState']['S']['sp']['q'];
                                $totalQuestions += count($questions);
                                if (
                                    isset($slideState['quizState']['S']['sp']['g'])
                                    && is_array($slideState['quizState']['S']['sp']['g'])
                                ) {
                                    foreach ($slideState['quizState']['S']['sp']['g'] as $quizGroup) {
                                        if (isset($quizGroup['s']) && is_array($quizGroup['s'])) {
                                            foreach ($quizGroup['s'] as $qState) {
                                                if (
                                                    !empty($qState['u'])
                                                    || !empty($qState['v'])
                                                ) {
                                                    $answeredQuestions++;
                                                }
                                            }
                                        }
                                    }
                                }
                            }
                        }
                    }
                    if ($totalQuestions > 0) {
                        $progress = round(($answeredQuestions / $totalQuestions) * 100.0, 2);
                    } else {
                        [$slideCount, $quizCount] = $this->countSlides($packageDir);
                        $visitedCount = 0;
                        if (isset($json['v']) && is_array($json['v'])) {
                            $visitedCount = count($json['v']);
                        } elseif (isset($json['V']) && is_array($json['V'])) {
                            $visitedCount = count($json['V']);
                        }

                        if ($quizCount > 0) {
                            // Progress of a package with a quiz are its answered questions
                            // (above); no question answered yet. Counting visited slides
                            // here reported 100 % as soon as the quiz slide was opened.
                            $progress = 0.0;
                        } elseif ($slideCount > 0) {
                            $progress = $visitedCount <= 1
                                ? 0.0
                                : round((min($visitedCount, $slideCount) / $slideCount) * 100.0, 2);
                        } else {
                            // Package not found: estimate the total from the saved state
                            $totalSlides = 0;
                            if (isset($json['V']) && is_array($json['V'])) {
                                $totalSlides = count($json['V']);
                            } else {
                                $maxSlideIndex = 0;
                                if (isset($json['p']['slideStates']) && is_array($json['p']['slideStates'])) {
                                    $slideKeys = array_keys($json['p']['slideStates']);
                                    if (!empty($slideKeys)) {
                                        $maxSlideIndex = max(array_map('intval', $slideKeys));
                                    }
                                }
                                if (isset($json['l'])) {
                                    $maxSlideIndex = max($maxSlideIndex, (int)$json['l']);
                                }
                                $totalSlides = $maxSlideIndex + 1;
                            }

                            if ($visitedCount <= 1) {
                                $progress = 0.0;
                            } elseif ($totalSlides > 0) {
                                $progress = round(($visitedCount / $totalSlides) * 100.0, 2);
                            }
                        }
                    }
                    if ($progress !== null) {
                        $progress = min(100.0, max(0.0, $progress));
                    }
                }
            }
        } catch (\Exception $e) {
            // Ignore decoding errors
        }
        return $progress;
    }

    /**
     * Slides and quizzes of the package: iSpring publishes one res/data/slideN.js
     * per slide and one res/data/quizN.js per quiz.
     *
     * @return array{0: int, 1: int}
     */
    private function countSlides(string $packageDir): array
    {
        $dataDir = rtrim($packageDir, '/') . '/res/data';
        if ($packageDir === '' || !is_dir($dataDir)) {
            return [0, 0];
        }
        return [
            count(glob($dataDir . '/slide[0-9]*.js') ?: []),
            count(glob($dataDir . '/quiz[0-9]*.js') ?: []),
        ];
    }
}
