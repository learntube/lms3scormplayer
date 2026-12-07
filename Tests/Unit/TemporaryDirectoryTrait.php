<?php

declare(strict_types=1);

namespace LMS3\Lms3scormplayer\Tests\Unit;

/**
 * A directory of its own for a test that works with files, removed again after the test
 */
trait TemporaryDirectoryTrait
{
    private string $directory;

    private function createTemporaryDirectory(): void
    {
        $this->directory = sys_get_temp_dir() . '/lms3scormplayer-test-' . bin2hex(random_bytes(6));
        mkdir($this->directory);
    }

    private function removeTemporaryDirectory(): void
    {
        $this->remove($this->directory);
    }

    /**
     * @return list<string> the files below a directory, with their path in it
     */
    private function files(string $directory): array
    {
        $directory = rtrim($directory, '/') . '/';
        $files = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            $files[] = substr($file->getPathname(), strlen($directory));
        }
        sort($files);

        return $files;
    }

    /**
     * @return list<string> what lies directly in a directory
     */
    private function entries(string $directory): array
    {
        return array_values(array_diff(scandir($directory) ?: [], ['.', '..']));
    }

    /**
     * Symbolic links are removed, never what they lead to
     */
    private function remove(string $path): void
    {
        if (is_dir($path) && !is_link($path)) {
            foreach (scandir($path) ?: [] as $entry) {
                if ($entry !== '.' && $entry !== '..') {
                    $this->remove($path . '/' . $entry);
                }
            }
            rmdir($path);
        } elseif (file_exists($path) || is_link($path)) {
            unlink($path);
        }
    }
}
