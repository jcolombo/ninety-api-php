<?php

declare(strict_types=1);

namespace Jcolombo\NinetyApiPhp\Tests\Unit;

use Jcolombo\NinetyApiPhp\Utility\HttpMethod;
use Jcolombo\NinetyApiPhp\Utility\RequestAbstraction;
use Jcolombo\NinetyApiPhp\Utility\RequestResponse;

class RequestResponseTest extends TestCase
{
    private function makeResponse(?array $body, int $code = 200): RequestResponse
    {
        return new RequestResponse(
            success: $code >= 200 && $code < 300,
            body: $body,
            headers: [],
            responseCode: $code,
            responseReason: 'OK',
            responseTime: 0.01,
            request: new RequestAbstraction(HttpMethod::GET, 'issues/abc'),
        );
    }

    public function testValidBody(): void
    {
        $response = $this->makeResponse(['items' => [['id' => '1'], ['id' => '2']], 'totalCount' => 2]);

        $this->assertTrue($response->validBody('items'));
        $this->assertTrue($response->validBody('items', 2));
        $this->assertFalse($response->validBody('items', 3));
        $this->assertFalse($response->validBody('missing'));
    }

    public function testValidBodyWithNullBody(): void
    {
        $this->assertFalse($this->makeResponse(null, 204)->validBody('items'));
    }

    public function testIsListBodyForBareArrayEnvelopes(): void
    {
        // POST /todos/query and GET /teams return bare arrays.
        $this->assertTrue($this->makeResponse([['id' => 'a'], ['id' => 'b']])->isListBody());
        // Rocks query returns a teamId-keyed map — not a list.
        $this->assertFalse($this->makeResponse(['team1' => [], 'team2' => []])->isListBody());
        // 204 empty body — not a list.
        $this->assertFalse($this->makeResponse(null, 204)->isListBody());
        // Empty array counts as a list (empty bare-array result).
        $this->assertTrue($this->makeResponse([])->isListBody());
    }

    public function testReadonlyProperties(): void
    {
        $response = $this->makeResponse(['id' => 'x']);
        $this->expectException(\Error::class);
        /** @phpstan-ignore-next-line intentional readonly violation */
        $response->success = false;
    }
}
