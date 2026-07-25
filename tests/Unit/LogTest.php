<?php

declare(strict_types=1);

namespace Jcolombo\NinetyApiPhp\Tests\Unit;

use Jcolombo\NinetyApiPhp\Configuration;
use Jcolombo\NinetyApiPhp\Utility\Log;

class LogTest extends TestCase
{
    private ?string $tempDir = null;

    protected function tearDown(): void
    {
        if ($this->tempDir !== null) {
            $this->removeDir($this->tempDir);
            $this->tempDir = null;
        }
        parent::tearDown();
    }

    private function enableLogging(): string
    {
        $this->tempDir = $this->makeTempDir();
        $logFile = $this->tempDir . DIRECTORY_SEPARATOR . 'ninety.log';
        Configuration::set('enabled.logging', true);
        Configuration::set('path.logs', $logFile);
        Log::reset(); // re-read config
        return $logFile;
    }

    public function testLogWritesLineWithTimestampAndContext(): void
    {
        $logFile = $this->enableLogging();

        Log::getInstance()->log('request sent', ['path' => 'teams']);

        $this->assertFileExists($logFile);
        $contents = file_get_contents($logFile);
        $this->assertMatchesRegularExpression('/^\[\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\] request sent \{"path":"teams"\}/', $contents);
    }

    public function testLogAppends(): void
    {
        $logFile = $this->enableLogging();

        Log::getInstance()->log('first');
        Log::getInstance()->log('second');

        $lines = array_filter(explode(PHP_EOL, (string) file_get_contents($logFile)));
        $this->assertCount(2, $lines);
    }

    public function testDisabledLoggingWritesNothing(): void
    {
        $this->tempDir = $this->makeTempDir();
        $logFile = $this->tempDir . DIRECTORY_SEPARATOR . 'ninety.log';
        Configuration::set('enabled.logging', false);
        Configuration::set('path.logs', $logFile);
        Log::reset();

        Log::getInstance()->log('ignored');

        $this->assertFileDoesNotExist($logFile);
    }

    public function testOnlyIfFalseSkipsSingleLogThenRearms(): void
    {
        $logFile = $this->enableLogging();

        Log::onlyIf(false)->log('skipped');
        Log::getInstance()->log('written');

        $contents = (string) file_get_contents($logFile);
        $this->assertStringNotContainsString('skipped', $contents);
        $this->assertStringContainsString('written', $contents);
    }

    public function testOnlyIfTrueLogs(): void
    {
        $logFile = $this->enableLogging();

        Log::onlyIf(true)->log('conditional');

        $this->assertStringContainsString('conditional', (string) file_get_contents($logFile));
    }
}
