<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * The temporary folders of the corpus tool. They hold unpacked sources and links into the recordings, so removing one
 * is guarded: only a folder that carries the name of the tool goes, and no link is ever followed.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class TemporaryDirectory
{
    private const NAME_PREFIX = 'pdfreader-corpus-';
    private const RANDOM_NAME_BYTES = 6;

    /**
     * @return string the path of a new, empty folder; remove it with remove()
     *
     * @throws \RuntimeException when it cannot be made
     */
    public static function create(): string
    {
        $directory = self::parentDirectory() . '/' . self::NAME_PREFIX . bin2hex(random_bytes(self::RANDOM_NAME_BYTES));

        if (!@mkdir($directory, 0700)) {
            throw new \RuntimeException(sprintf('Cannot make the temporary folder "%s": %s', $directory, error_get_last()['message'] ?? 'unknown reason'));
        }

        return $directory;
    }

    /**
     * Removes the folder with its content; a link in it is removed, what it points to stays. A folder that is gone is
     * no error.
     *
     * @throws \LogicException for a folder that create() did not make
     * @throws \UnexpectedValueException when a folder in it cannot be read
     */
    public static function remove(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }

        if (!self::isMadeByCreate($directory)) {
            throw new \LogicException('Only directories made by create() are removed');
        }

        $entries = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);

        foreach ($entries as $entry) {
            $entry->isDir() && !$entry->isLink() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
        }

        rmdir($directory);
    }

    /**
     * create() never makes a link. One with the right name would lead the removal to the files of somebody else.
     */
    private static function isMadeByCreate(string $directory): bool
    {
        $name = basename($directory);

        return str_starts_with($name, self::NAME_PREFIX) && realpath($directory) === self::parentDirectory() . '/' . $name;
    }

    private static function parentDirectory(): string
    {
        return realpath(sys_get_temp_dir()) ?: sys_get_temp_dir();
    }
}
