<?php

declare(strict_types=1);

namespace LMS3\Lms3scormplayer\Service\Progress\Decoder;

/**
 * Progress of a learning module built with Builder\ModuleShell (the Creator): pages seen of all pages, 100
 * once completed. The format is written by Resources/Private/Builder/Shell/shell.js:
 * "lms3module|v=3|n=12|s=fff|c=0|p=12". The score (r=), passed/failed (g=) and data of the add-on (other keys)
 * that may follow do not change the progress; a passed module is completed (c=1) already.
 *
 * @author (c) 2026 Stefan Ramaker <sramaker@learntube.de>
 */
class ModuleDecoder implements DecoderInterface
{
    private const PREFIX = 'lms3module|';

    public function canDecode(string $suspendData): bool
    {
        return str_starts_with($suspendData, self::PREFIX);
    }

    public function decode(string $suspendData, string $packageDir = ''): ?float
    {
        if (!$this->canDecode($suspendData)) {
            return null;
        }
        $parts = [];
        foreach (explode('|', substr($suspendData, strlen(self::PREFIX))) as $part) {
            [$key, $value] = array_pad(explode('=', $part, 2), 2, '');
            $parts[$key] = $value;
        }
        if (($parts['c'] ?? '') === '1') {
            return 100.0;
        }
        $total = (int)($parts['n'] ?? 0);
        $hex = (string)($parts['s'] ?? '');
        if ($total <= 0 || preg_match('/^[0-9a-f]*$/', $hex) !== 1) {
            return null;
        }
        $seen = 0;
        foreach (str_split($hex) as $i => $digit) {
            $nibble = (int)hexdec($digit);
            for ($bit = 0; $bit < 4; $bit++) {
                if ($i * 4 + $bit < $total && (($nibble >> (3 - $bit)) & 1) === 1) {
                    $seen++;
                }
            }
        }

        return round(min(100.0, $seen / $total * 100), 2);
    }
}
