<?php

declare(strict_types=1);

namespace Jcolombo\NinetyApiPhp\Tests\Unit;

use GuzzleHttp\Psr7\Response;
use Jcolombo\NinetyApiPhp\Configuration;
use Jcolombo\NinetyApiPhp\Enum\RockStatusCode;
use Jcolombo\NinetyApiPhp\Tests\Support\StubFetchOnlyWidget;
use Jcolombo\NinetyApiPhp\Tests\Support\StubWidget;

class AbstractResourceTest extends TestCase
{
    private function widgetBody(array $overrides = []): array
    {
        return array_merge([
            '_id' => '507f1f77bcf86cd799439011',
            'title' => 'First widget',
            'count' => '5',
            'archived' => false,
            'statusCode' => 'ON_TRACK',
            'createdDate' => '2026-01-15',
            'extraServerField' => 'kept-raw',
        ], $overrides);
    }

    // ── Fetch / hydration ───────────────────────────────────────────────

    public function testFetchHydratesAndWashesProps(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([
            new Response(200, [], json_encode($this->widgetBody())),
        ], $history);

        $widget = new StubWidget($ninety);
        $widget->fetch('507f1f77bcf86cd799439011');

        $this->assertCount(1, $history);
        $request = $history[0]['request'];
        $this->assertSame('GET', $request->getMethod());
        $this->assertSame('/v1/widgets/507f1f77bcf86cd799439011', $request->getUri()->getPath());

        $this->assertSame('507f1f77bcf86cd799439011', $widget->id());
        $this->assertSame('First widget', $widget->get('title'));
        $this->assertSame(5, $widget->get('count')); // "5" washed to int
        $this->assertFalse($widget->get('archived'));
        $this->assertSame(RockStatusCode::ON_TRACK, $widget->get('statusCode')); // enum-aware hydration
        $this->assertSame(['extraServerField' => 'kept-raw'], $widget->getUnlisted());
        $this->assertFalse($widget->isDirty());
    }

    public function testHydrateUsesIdFieldConstant(): void
    {
        $widget = new StubWidget();
        $widget->hydrate(['_id' => 'abc123', 'title' => 'X']);
        $this->assertSame('abc123', $widget->id());
        $this->assertSame('abc123', $widget->get('_id'));
    }

    // ── Property access / dirty tracking ────────────────────────────────

    public function testSetAcceptsEnumInstanceOrString(): void
    {
        $widget = new StubWidget();

        $widget->set('statusCode', RockStatusCode::DONE);
        $this->assertSame(RockStatusCode::DONE, $widget->get('statusCode'));

        $widget->set('statusCode', 'OFF_TRACK');
        $this->assertSame(RockStatusCode::OFF_TRACK, $widget->get('statusCode'));
    }

    public function testMagicAccessors(): void
    {
        $widget = new StubWidget();
        $widget->title = 'Magic';
        $this->assertSame('Magic', $widget->title);
        $this->assertTrue(isset($widget->title));
        $this->assertFalse(isset($widget->count));
    }

    public function testDirtyTracking(): void
    {
        $widget = new StubWidget();
        $widget->hydrate($this->widgetBody());
        $this->assertFalse($widget->isDirty());

        // Re-setting the identical enum value is not dirty (singleton identity)
        $widget->set('statusCode', 'ON_TRACK');
        $this->assertFalse($widget->isDirty('statusCode'));

        $widget->set('title', 'Renamed');
        $this->assertTrue($widget->isDirty());
        $this->assertTrue($widget->isDirty('title'));
        $this->assertFalse($widget->isDirty('count'));
        $this->assertSame(['title'], $widget->getDirty());
    }

    public function testClearResetsAllState(): void
    {
        $widget = new StubWidget();
        $widget->hydrate($this->widgetBody());
        $widget->clear();

        $this->assertNull($widget->id());
        $this->assertNull($widget->get('title'));
        $this->assertSame([], $widget->toArray());
        $this->assertSame([], $widget->getUnlisted());
    }

    // ── Create ──────────────────────────────────────────────────────────

    public function testCreateSendsWritableDataOnly(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([
            new Response(201, [], json_encode($this->widgetBody(['title' => 'Created']))),
        ], $history);

        $widget = new StubWidget($ninety);
        $widget->set('title', 'Created')
            ->set('statusCode', RockStatusCode::ON_TRACK)
            ->set('seedValue', 'only-on-create')
            ->set('createdDate', '2026-01-01')  // READONLY — never sent
            ->set('_id', 'should-not-send');    // ID field — never sent
        $widget->create();

        $this->assertCount(1, $history);
        $request = $history[0]['request'];
        $this->assertSame('POST', $request->getMethod());
        $this->assertSame('/v1/widgets', $request->getUri()->getPath());
        $this->assertSame([
            'title' => 'Created',
            'statusCode' => 'ON_TRACK', // enum serialized to raw value
            'seedValue' => 'only-on-create', // CREATEONLY allowed on create
        ], json_decode((string) $request->getBody(), true));

        // Response hydrated back onto the entity
        $this->assertSame('507f1f77bcf86cd799439011', $widget->id());
        $this->assertFalse($widget->isDirty());
    }

    public function testCreateWarnsOnMissingRequiredFields(): void
    {
        Configuration::set('error.handlers.warn', ['echo']);
        $this->expectOutputRegex("/\[WARN\].*missing required field 'title'/");

        $history = [];
        $ninety = $this->makeMockedConnection([
            new Response(201, [], json_encode($this->widgetBody())),
        ], $history);

        (new StubWidget($ninety))->create();
        $this->assertCount(1, $history); // warn only — request still sent
    }

    public function testCreateHydratesFirstElementOfListBody(): void
    {
        // Rock-style create: 201 → array of entities
        $history = [];
        $ninety = $this->makeMockedConnection([
            new Response(201, [], json_encode([$this->widgetBody(['_id' => 'rock1'])])),
        ], $history);

        $widget = new StubWidget($ninety);
        $widget->set('title', 'From list');
        $widget->create();

        $this->assertSame('rock1', $widget->id());
    }

    // ── Update ──────────────────────────────────────────────────────────

    public function testUpdateSendsOnlyDirtyFieldsViaPatch(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([
            new Response(200, [], json_encode($this->widgetBody(['title' => 'Renamed']))),
        ], $history);

        $widget = new StubWidget($ninety);
        $widget->hydrate($this->widgetBody());
        $widget->set('title', 'Renamed');
        $widget->set('seedValue', 'ignored'); // CREATEONLY — excluded on update
        $widget->update();

        $this->assertCount(1, $history);
        $request = $history[0]['request'];
        $this->assertSame('PATCH', $request->getMethod());
        $this->assertSame('/v1/widgets/507f1f77bcf86cd799439011', $request->getUri()->getPath());
        $this->assertSame(['title' => 'Renamed'], json_decode((string) $request->getBody(), true));

        $this->assertFalse($widget->isDirty()); // response re-hydrated
    }

    public function testUpdateWithNothingDirtyMakesNoRequest(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([], $history);

        $widget = new StubWidget($ninety);
        $widget->hydrate($this->widgetBody());
        $widget->update();

        $this->assertCount(0, $history);
    }

    public function testUpdateWithoutIdWarnsAndMakesNoRequest(): void
    {
        Configuration::set('error.handlers.warn', ['echo']);
        $this->expectOutputRegex('/\[WARN\].*update: no ID set/');

        $history = [];
        $ninety = $this->makeMockedConnection([], $history);

        $widget = new StubWidget($ninety);
        $widget->set('title', 'No id yet');
        $widget->update();

        $this->assertCount(0, $history);
    }

    // ── Delete ──────────────────────────────────────────────────────────

    public function testDelete204ReturnsTrue(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([new Response(204, [], '')], $history);

        $widget = new StubWidget($ninety);
        $widget->hydrate(['_id' => 'del-me', 'title' => 'Doomed']);

        $this->assertTrue($widget->delete());
        $request = $history[0]['request'];
        $this->assertSame('DELETE', $request->getMethod());
        $this->assertSame('/v1/widgets/del-me', $request->getUri()->getPath());
        $this->assertSame('Doomed', $widget->get('title')); // state retained
    }

    public function testDeleteWithEntityBodyHydratesDeletedState(): void
    {
        // Rock-style delete: 200 → the deleted entity
        $history = [];
        $ninety = $this->makeMockedConnection([
            new Response(200, [], json_encode($this->widgetBody(['archived' => true]))),
        ], $history);

        $widget = new StubWidget($ninety);
        $widget->hydrate(['_id' => '507f1f77bcf86cd799439011']);

        $this->assertTrue($widget->delete());
        $this->assertTrue($widget->get('archived'));
        $this->assertSame('First widget', $widget->get('title'));
    }

    public function testDeleteWithoutIdWarnsAndMakesNoRequest(): void
    {
        Configuration::set('error.handlers.warn', ['echo']);
        $this->expectOutputRegex('/\[WARN\].*delete: no ID set/');

        $history = [];
        $ninety = $this->makeMockedConnection([], $history);

        $this->assertFalse((new StubWidget($ninety))->delete());
        $this->assertCount(0, $history);
    }

    // ── Unsupported operation guard ─────────────────────────────────────

    public function testUnsupportedOperationErrorsAndNeverHitsNetwork(): void
    {
        Configuration::set('error.handlers.fatal', ['echo']);
        $this->expectOutputRegex('/\[FATAL\].*FetchOnlyWidget does not support create\(\)/');

        $history = [];
        $ninety = $this->makeMockedConnection([], $history);

        $widget = new StubFetchOnlyWidget($ninety);
        $widget->set('title', 'Nope');
        $result = $widget->create();

        $this->assertSame($widget, $result);
        $this->assertCount(0, $history);
    }

    public function testUnsupportedDeleteReturnsFalseWithoutNetwork(): void
    {
        Configuration::set('error.handlers.fatal', ['echo']);
        $this->expectOutputRegex('/\[FATAL\].*does not support delete\(\)/');

        $history = [];
        $ninety = $this->makeMockedConnection([], $history);

        $widget = new StubFetchOnlyWidget($ninety);
        $widget->hydrate(['_id' => 'x1']);

        $this->assertFalse($widget->delete());
        $this->assertCount(0, $history);
    }

    // ── Serialization ───────────────────────────────────────────────────

    public function testToArrayAndToJson(): void
    {
        $widget = new StubWidget();
        $widget->hydrate(['_id' => 'j1', 'title' => 'Json', 'statusCode' => 'DONE']);

        $array = $widget->toArray();
        $this->assertSame('j1', $array['_id']);
        $this->assertSame(RockStatusCode::DONE, $array['statusCode']);

        $decoded = json_decode($widget->toJson(), true);
        $this->assertSame(
            ['_id' => 'j1', 'title' => 'Json', 'statusCode' => 'DONE'],
            $decoded
        );
    }

    public function testDevModeWarnsOnUnknownEnumValueDuringHydration(): void
    {
        Configuration::set('devMode', true);
        Configuration::set('error.handlers.warn', ['echo']);
        $this->expectOutputRegex('/\[WARN\].*MYSTERY.*RockStatusCode/');

        $widget = new StubWidget();
        $widget->hydrate(['_id' => 'e1', 'statusCode' => 'MYSTERY']);

        // Unknown value passes through raw — API remains the validator
        $this->assertSame('MYSTERY', $widget->get('statusCode'));
    }
}
