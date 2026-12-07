<?php

declare(strict_types=1);

namespace LMS3\Lms3scormplayer\Builder;

/**
 * The folder a SCORM package is put together in, before ScormPackageWriter writes its manifest and packs it.
 * Paths in the package are relative and use "/".
 *
 * @author (c) 2026 Stefan Ramaker <sramaker@learntube.de>
 */
final class PackageFolder
{
    /**
     * @throws BuildException
     */
    public function __construct(public readonly string $path)
    {
        $this->createDirectory('');
    }

    /**
     * @param string $relative path in the package, '' for the folder itself
     */
    public function path(string $relative = ''): string
    {
        $relative = self::checked($relative);

        return $relative === '' ? $this->path : $this->path . '/' . $relative;
    }

    /**
     * @throws BuildException
     */
    public function createDirectory(string $relative): void
    {
        $directory = $this->path($relative);
        if (!is_dir($directory) && !@mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new BuildException(BuildException::PACKAGE);
        }
    }

    /**
     * @throws BuildException
     */
    public function write(string $relative, string $content): void
    {
        $this->createDirectory(self::parent($relative));
        if (@file_put_contents($this->path($relative), $content) !== strlen($content)) {
            throw new BuildException(BuildException::PACKAGE);
        }
    }

    /**
     * @param string $from a file on the disk
     * @throws BuildException
     */
    public function copy(string $from, string $relative): void
    {
        $this->createDirectory(self::parent($relative));
        if (!is_file($from) || !@copy($from, $this->path($relative))) {
            throw new BuildException(BuildException::PACKAGE);
        }
    }

    /**
     * Everything below a folder on the disk, e.g. the scripts and styles every package of an add-on has
     *
     * @throws BuildException
     */
    public function copyDirectory(string $from, string $relative = ''): void
    {
        $from = rtrim($from, '/');
        if (!is_dir($from)) {
            throw new BuildException(BuildException::PACKAGE);
        }
        $this->createDirectory($relative);
        $target = $this->path($relative);
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($from, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($iterator as $item) {
            $to = $target . '/' . substr($item->getPathname(), strlen($from) + 1);
            if ($item->isDir()) {
                is_dir($to) || @mkdir($to, 0775, true) || is_dir($to) || throw new BuildException(BuildException::PACKAGE);
            } elseif (!@copy($item->getPathname(), $to)) {
                throw new BuildException(BuildException::PACKAGE);
            }
        }
    }

    /**
     * @return list<string> paths of all files in the folder, relative to it, sorted
     */
    public function files(): array
    {
        $files = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->path, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            $files[] = str_replace('\\', '/', substr($file->getPathname(), strlen($this->path) + 1));
        }
        sort($files);

        return $files;
    }

    /**
     * A path in the package may not leave it
     */
    private static function checked(string $relative): string
    {
        $relative = trim(str_replace('\\', '/', $relative), '/');
        if ($relative !== '' && in_array('..', explode('/', $relative), true)) {
            throw new BuildException(BuildException::PACKAGE);
        }

        return $relative;
    }

    private static function parent(string $relative): string
    {
        $parent = dirname(self::checked($relative));

        return $parent === '.' ? '' : $parent;
    }
}
