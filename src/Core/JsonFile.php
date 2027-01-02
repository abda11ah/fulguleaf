<?php

declare(strict_types=1);

namespace Pluxleaf\Core;

/**
 * Atomic JSON data file reader/writer (config.json at the project root).
 * Writes a temp file in the same directory, hardens permissions (0600),
 * then renames into place so readers never observe a partial file.
 */
class JsonFile
{
    public function __construct(
        private readonly string $path,
        private readonly int $fileMode = 0600
    ) {
    }

    public function path(): string
    {
        return $this->path;
    }

    /** @return array<string, mixed> */
    public function read(): array
    {
        try {
            return $this->readStrict();
        } catch (\RuntimeException) {
            return [];
        }
    }

    /**
     * Missing/unreadable reads as empty; invalid JSON or non-object content
     * throws RuntimeException.
     *
     * @return array<string, mixed>
     */
    public function readStrict(): array
    {
        if (!is_file($this->path) || !is_readable($this->path)) {
            return [];
        }
        $raw = @file_get_contents($this->path);
        if ($raw === false) {
            throw new \RuntimeException('Cannot read config file: ' . basename($this->path));
        }
        if (trim($raw) === '') {
            return [];
        }
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            throw new \RuntimeException('Cannot parse JSON config file: ' . basename($this->path));
        }
        return $data;
    }

    /** @param array<string, mixed> $values */
    public function write(array $values): void
    {
        $dir = dirname($this->path);
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new \RuntimeException('Cannot create config directory: ' . basename($dir));
        }
        $contents = json_encode($values, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($contents === false) {
            throw new \RuntimeException('Cannot encode JSON config file: ' . basename($this->path));
        }
        $contents .= "\n";
        $tmp = $this->path . '.tmp.' . bin2hex(random_bytes(6));
        if (@file_put_contents($tmp, $contents, LOCK_EX) === false) {
            @unlink($tmp);
            throw new \RuntimeException('Cannot write config file: ' . basename($this->path));
        }
        if (!@chmod($tmp, $this->fileMode)) {
            @unlink($tmp);
            throw new \RuntimeException('Cannot harden config file permissions: ' . basename($this->path));
        }
        if (!@rename($tmp, $this->path)) {
            @unlink($tmp);
            throw new \RuntimeException('Cannot replace config file: ' . basename($this->path));
        }
        if (!@chmod($this->path, $this->fileMode) || ((fileperms($this->path) & 0777) !== $this->fileMode)) {
            throw new \RuntimeException('Config file permissions could not be verified: ' . basename($this->path));
        }
    }
}
