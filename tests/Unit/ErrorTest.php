<?php

declare(strict_types=1);

namespace Jcolombo\NinetyApiPhp\Tests\Unit;

use Jcolombo\NinetyApiPhp\Configuration;
use Jcolombo\NinetyApiPhp\Utility\Error;
use Jcolombo\NinetyApiPhp\Utility\ErrorSeverity;
use Jcolombo\NinetyApiPhp\Utility\HttpMethod;
use Jcolombo\NinetyApiPhp\Utility\RequestAbstraction;
use Jcolombo\NinetyApiPhp\Utility\RequestResponse;

class ErrorTest extends TestCase
{
    private function makeErrorResponse(?array $body, int $code = 400, string $reason = 'Bad Request'): RequestResponse
    {
        return new RequestResponse(
            success: false,
            body: $body,
            headers: [],
            responseCode: $code,
            responseReason: $reason,
            responseTime: 0.01,
            request: new RequestAbstraction(HttpMethod::POST, 'issues'),
        );
    }

    private function useEchoHandlers(): void
    {
        Configuration::set('error.handlers.notice', ['echo']);
        Configuration::set('error.handlers.warn', ['echo']);
        Configuration::set('error.handlers.fatal', ['echo']);
    }

    public function testHandleEchoesWithSeverityLabel(): void
    {
        $this->useEchoHandlers();
        $this->expectOutputString('[WARN] something odd' . PHP_EOL);
        Error::handle(ErrorSeverity::WARN, 'something odd');
    }

    public function testHandleAcceptsStringSeverity(): void
    {
        $this->useEchoHandlers();
        $this->expectOutputString('[NOTICE] fyi' . PHP_EOL);
        Error::handle('notice', 'fyi');
    }

    public function testHandleIncludesContext(): void
    {
        $this->useEchoHandlers();
        $this->expectOutputString('[FATAL] boom {"id":"abc"}' . PHP_EOL);
        Error::handle(ErrorSeverity::FATAL, 'boom', ['id' => 'abc']);
    }

    public function testDisabledErrorsAreSilent(): void
    {
        $this->useEchoHandlers();
        Configuration::set('error.enabled', false);
        $this->expectOutputString('');
        Error::handle(ErrorSeverity::FATAL, 'should not appear');
    }

    public function testHandleApiErrorUsesStringMessage(): void
    {
        $this->useEchoHandlers();
        $this->expectOutputString('[FATAL] Issue not found' . PHP_EOL);
        Error::handleApiError($this->makeErrorResponse(
            ['statusCode' => 404, 'message' => 'Issue not found', 'error' => 'Not Found'],
            404,
            'Not Found'
        ));
    }

    public function testHandleApiErrorJoinsNestValidationMessageArray(): void
    {
        // NestJS validation errors return message as an array of strings.
        $this->useEchoHandlers();
        $this->expectOutputString('[FATAL] title should not be empty; teamId must be a string' . PHP_EOL);
        Error::handleApiError($this->makeErrorResponse([
            'statusCode' => 400,
            'message' => ['title should not be empty', 'teamId must be a string'],
            'error' => 'Bad Request',
        ]));
    }

    public function testHandleApiErrorFallsBackToErrorField(): void
    {
        $this->useEchoHandlers();
        $this->expectOutputString('[FATAL] Unauthorized' . PHP_EOL);
        Error::handleApiError($this->makeErrorResponse(['error' => 'Unauthorized'], 401, 'Unauthorized'));
    }

    public function testHandleApiErrorWithNullBodyUsesHttpStatus(): void
    {
        $this->useEchoHandlers();
        $this->expectOutputString('[FATAL] HTTP 500: Internal Server Error' . PHP_EOL);
        Error::handleApiError($this->makeErrorResponse(null, 500, 'Internal Server Error'));
    }

    public function testHandleApiErrorWithUnknownShapeUsesHttpStatus(): void
    {
        $this->useEchoHandlers();
        $this->expectOutputString('[FATAL] HTTP 400: Bad Request' . PHP_EOL);
        Error::handleApiError($this->makeErrorResponse(['weird' => 'shape']));
    }

    public function testTriggerPhpErrorsWhenConfigured(): void
    {
        Configuration::set('error.handlers.warn', []);
        Configuration::set('error.triggerPhpErrors', true);

        $caught = null;
        set_error_handler(function (int $errno, string $errstr) use (&$caught): bool {
            $caught = [$errno, $errstr];
            return true;
        });
        try {
            Error::handle(ErrorSeverity::WARN, 'php-level warning');
        } finally {
            restore_error_handler();
        }

        $this->assertSame([E_USER_WARNING, 'php-level warning'], $caught);
    }
}
