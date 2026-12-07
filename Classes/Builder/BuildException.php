<?php

declare(strict_types=1);

namespace LMS3\Lms3scormplayer\Builder;

/**
 * A SCORM package could not be made or stored. The key names the reason; an add-on that builds packages
 * has a label for each key ("error.package" ...) and shows it to the editor in their language.
 *
 * @author (c) 2026 Stefan Ramaker <sramaker@learntube.de>
 */
final class BuildException extends \RuntimeException
{
    /** a file of the package could not be written, copied or packed */
    public const PACKAGE = 'error.package';
    /** no file storage for the folder the player reads packages from, see PackageStorage */
    public const STORAGE = 'error.storage';
    /** the ZIP could not be put into that storage; argument: the reason */
    public const STORAGE_WRITE = 'error.storageWrite';
    /** the ZIP could not be made the package's file; argument: the reason */
    public const ATTACH = 'error.attach';

    /**
     * @param list<string|int> $arguments
     */
    public function __construct(public readonly string $key, public readonly array $arguments = [], ?\Throwable $previous = null)
    {
        parent::__construct($key . ($arguments !== [] ? ' ' . implode(', ', $arguments) : ''), 0, $previous);
    }
}
