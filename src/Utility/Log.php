<?php

declare(strict_types=1);

namespace Jcolombo\NinetyApiPhp\Utility;

use Jcolombo\NinetyApiPhp\Configuration;

class Log
{
    private static ?self $instance = null;

    private bool $enabled;

    private ?string $logPath;

    private bool $shouldLog = true;

    private function __construct(bool $enabled, ?string $logPath)
    {
        $this->enabled = $enabled;
        $this->logPath = $logPath;
    }

    public static function onlyIf(bool $condition): self
    {
        $instance = self::getInstance();
        $instance->shouldLog = $condition;
        return $instance;
    }

    public function log(string $message, array $context = []): void
    {
        if ($this->shouldLog && $this->enabled && $this->logPath !== null) {
            $line = '[' . date('Y-m-d H:i:s') . '] ' . $message;
            if (!empty($context)) {
                $line .= ' ' . json_encode($context);
            }
            $dir = dirname($this->logPath);
            if (!is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
            file_put_contents($this->logPath, $line . PHP_EOL, FILE_APPEND);
        }
        $this->shouldLog = true;
    }

    public static function getInstance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self(
                (bool) Configuration::get('enabled.logging', false),
                self::resolveLogPath()
            );
        }
        return self::$instance;
    }

    /**
     * Resolve `path.logs` into a concrete log file path.
     *
     * `path.logs` is documented as a DIRECTORY: the log file written inside it
     * is named by `error.logFilename` (default `ninety.log`). For flexibility,
     * a value that already points at a file (an existing file, or a path
     * ending in `.log`/`.txt`) is used verbatim as the full file path.
     */
    private static function resolveLogPath(): ?string
    {
        $base = Configuration::get('path.logs');
        if (!is_string($base) || $base === '') {
            return null;
        }

        $isFilePath = is_file($base)
            || (!is_dir($base) && preg_match('/\.(log|txt)$/i', $base) === 1);
        if ($isFilePath) {
            return $base;
        }

        $filename = Configuration::get('error.logFilename');
        if (!is_string($filename) || trim($filename) === '') {
            $filename = 'ninety.log';
        }

        return rtrim($base, '/\\') . DIRECTORY_SEPARATOR . $filename;
    }

    public static function reset(): void
    {
        self::$instance = null;
    }
}
