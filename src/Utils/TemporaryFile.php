<?php

declare(strict_types=1);

namespace Grpc\Utils;

/**
 * Temporary files that live until PHP shuts down.
 *
 * OpenSSL reads certificates and keys from files, at every new connection. A
 * call may connect after its client and credentials are gone, so these files
 * are kept for the whole process rather than for the life of an object.
 *
 * @internal
 */
final class TemporaryFile
{
    /** @var array<string, string> paths, by SHA-256 of their content */
    private static array $files = [];

    /**
     * Returns the path of a file holding the content, readable by the current user only.
     * The same content always gives the same file, so the number of files stays bounded.
     */
    public static function withContent(string $content): string
    {
        $hash = hash('sha256', $content);
        if (isset(self::$files[$hash]) && is_file(self::$files[$hash])) {
            return self::$files[$hash];
        }

        // tempnam() creates the file with the 0600 mode.
        $path = tempnam(sys_get_temp_dir(), 'grpc-php-');
        if (false === $path || false === file_put_contents($path, $content)) {
            throw new \RuntimeException(\sprintf('Cannot write a temporary file in %s.', sys_get_temp_dir()));
        }

        if ([] === self::$files) {
            register_shutdown_function(self::deleteAll(...));
        }

        return self::$files[$hash] = $path;
    }

    private static function deleteAll(): void
    {
        foreach (self::$files as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
        self::$files = [];
    }
}
