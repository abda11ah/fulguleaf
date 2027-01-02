<?php

declare(strict_types=1);

namespace Pluxleaf\Core;

/**
 * Atomic, safely-serialised PHP data file reader/writer shared by secrets,
 * database configuration and translation files.
 *
 * On any failure the previous file is left untouched, temp files are removed,
 * and an actionable exception is thrown. Permission hardening failure is an
 * error, never silently accepted.
 */
class DataFile
{
    private readonly string $path;
    private readonly int $fileMode;
    private readonly int $dirMode;

    public function __construct(string $path, int $fileMode = 0600, int $dirMode = 0700)
    {
        $this->path = $path;
        $this->fileMode = $fileMode;
        $this->dirMode = $dirMode;
    }

    public function path(): string
    {
        return $this->path;
    }

    /**
     * Reads a PHP data file (var_export data-only files or shipped lang files).
     * Paths are app-fixed; never use this for attacker-writable or user-named paths.
     *
     * @return array<string, mixed>
     */
    public function read(): array
    {
        try {
            return $this->readStrict();
        } catch (\RuntimeException) {
            return [];
        }
    }

    /**
     * Strict read: missing/unreadable file reads as empty; unparseable or
     * non-array content throws RuntimeException.
     *
     * @return array<string, mixed>
     */
    public function readStrict(): array
    {
        if (!is_file($this->path) || !is_readable($this->path)) {
            return [];
        }
        if (function_exists('opcache_invalidate')) {
            // Data files are rewritten at runtime (config/secrets/lang); never
            // let a stale opcache entry mask the freshly written array.
            @opcache_invalidate($this->path, true);
        }
        try {
            $data = @include $this->path;
        } catch (\Throwable) {
            throw new \RuntimeException('Cannot parse data file: ' . basename($this->path));
        }
        if (!is_array($data)) {
            throw new \RuntimeException('Data file does not return an array: ' . basename($this->path));
        }
        return $data;
    }

    /**
     * @param array<string, mixed> $values
     * @param string|null $headerLine Optional second line (without "// ") replacing the default generated-by comment.
     * @param string|null $arrayComment Optional comment line inserted right after "return array (".
     */
    public function write(array $values, ?string $headerLine = null, ?string $arrayComment = null): void
    {
        $dir = dirname($this->path);
        if (!is_dir($dir) && !@mkdir($dir, $this->dirMode, true) && !is_dir($dir)) {
            throw new \RuntimeException('Cannot create data directory: ' . basename($dir));
        }
        if (!@chmod($dir, $this->dirMode)) {
            throw new \RuntimeException('Cannot harden data directory permissions: ' . basename($dir));
        }
        $header = $headerLine ?? 'Generated data file; do not edit the PHP wrapper.';
        $exported = var_export($values, true);
        if ($arrayComment !== null && $arrayComment !== '') {
            $exported = preg_replace('/^array \(\n/', "array (\n  // " . str_replace(["\r", "\n"], ' ', $arrayComment) . "\n", $exported, 1) ?? $exported;
        }
        $contents = "<?php\n// " . str_replace(["\r", "\n"], ' ', $header) . "\nreturn "
            . $exported . ";\n";
        $tmp = $this->path . '.tmp.' . bin2hex(random_bytes(6));
        if (file_put_contents($tmp, $contents, LOCK_EX) === false) {
            @unlink($tmp);
            throw new \RuntimeException('Cannot write data file: ' . basename($this->path));
        }
        if (!@chmod($tmp, $this->fileMode)) {
            @unlink($tmp);
            throw new \RuntimeException('Cannot harden data file permissions: ' . basename($this->path));
        }
        if (!@rename($tmp, $this->path)) {
            @unlink($tmp);
            throw new \RuntimeException('Cannot replace data file: ' . basename($this->path));
        }
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($this->path, true);
        }
        if (!@chmod($this->path, $this->fileMode) || ((fileperms($this->path) & 0777) !== $this->fileMode)) {
            throw new \RuntimeException('Data file permissions could not be verified: ' . basename($this->path));
        }
    }
}
