<?php

declare(strict_types=1);

namespace yii2\framework\starter\runtime\tests\Support;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;

use function is_dir;
use function rmdir;
use function sort;
use function str_replace;
use function strlen;
use function substr;
use function unlink;

use const DIRECTORY_SEPARATOR;

/**
 * Lists and removes directory trees for the tests.
 */
final class FileTree
{
    /**
     * Returns the files below a directory, relative to it, with forward slashes and sorted.
     *
     * @return list<string>
     */
    public static function files(string $directory): array
    {
        $files = [];

        foreach (self::entries($directory, RecursiveIteratorIterator::LEAVES_ONLY) as $entry) {
            $files[] = str_replace(DIRECTORY_SEPARATOR, '/', substr($entry->getPathname(), strlen($directory) + 1));
        }

        sort($files);

        return $files;
    }

    /**
     * Removes a directory with everything below it; a missing directory is left alone.
     *
     * @throws RuntimeException if an entry cannot be removed.
     */
    public static function remove(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }

        foreach (self::entries($directory, RecursiveIteratorIterator::CHILD_FIRST) as $entry) {
            $path = $entry->getPathname();
            $removed = $entry->isDir() && !$entry->isLink() ? rmdir($path) : unlink($path);

            if (!$removed) {
                throw new RuntimeException(
                    "Unable to remove '{$path}'.",
                );
            }
        }

        if (!rmdir($directory)) {
            throw new RuntimeException(
                "Unable to remove '{$directory}'.",
            );
        }
    }

    /**
     * @param int $mode Mode of {@see RecursiveIteratorIterator}.
     *
     * @phpstan-param RecursiveIteratorIterator::LEAVES_ONLY|RecursiveIteratorIterator::CHILD_FIRST $mode
     *
     * @return list<SplFileInfo>
     */
    private static function entries(string $directory, int $mode): array
    {
        $entries = [];

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
            $mode,
        );

        foreach ($iterator as $entry) {
            if ($entry instanceof SplFileInfo) {
                $entries[] = $entry;
            }
        }

        return $entries;
    }
}
