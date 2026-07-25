<?php

declare(strict_types=1);

namespace Jcolombo\NinetyApiPhp\Tests\Unit;

use GuzzleHttp\Psr7\Response;
use Jcolombo\NinetyApiPhp\Entity\Collection\TodoCollection;
use Jcolombo\NinetyApiPhp\Entity\Resource\Todo;

/**
 * Exact-spec coverage for the 5 To-Dos operations:
 *   POST /todos/query, POST /todos, GET/PATCH/DELETE /todos/{id}
 *
 * To-Dos are the API's odd domain: the query response is a BARE JSON array
 * (no envelope), pagination is 1-based `page`, and sorting uses lowercase
 * `sort`/`order`.
 */
class TodoResourceTest extends TestCase
{
    private function todoBody(array $overrides = []): array
    {
        return array_merge([
            'id' => '507f1f77bcf86cd799439011',
            'title' => 'Follow up with client',
            'description' => 'Send the Q2 proposal',
            'dueDate' => '2024-03-15T00:00:00.000Z',
            'isPersonal' => false,
            'completed' => false,
            'archived' => false,
            'teamId' => '507f1f77bcf86cd799439012',
            'teamName' => 'Leadership',
            'userId' => '507f1f77bcf86cd799439013',
            'companyId' => '507f1f77bcf86cd799439014',
            'createdDate' => '2024-01-15T09:00:00.000Z',
            'updatedDate' => '2024-02-01T14:30:00.000Z',
        ], $overrides);
    }

    // ── POST /todos/query (bare-array response) ─────────────────────────

    public function testQueryUsesPageAndLowercaseOrderAndIngestsBareArray(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([
            new Response(200, [], json_encode([
                $this->todoBody(),
                $this->todoBody(['id' => '507f1f77bcf86cd799439022', 'title' => 'Second task']),
            ])),
        ], $history);

        $todos = $ninety->todos();
        $this->assertInstanceOf(TodoCollection::class, $todos);

        $todos->where('teamId', '507f1f77bcf86cd799439012')
            ->where('completed', false)
            ->search('follow up')
            ->sort('dueDate', 'ASC')
            ->limit(2, 50)
            ->fetch();

        $this->assertCount(1, $history);
        $request = $history[0]['request'];
        $this->assertSame('POST', $request->getMethod());
        $this->assertSame('/v1/todos/query', $request->getUri()->getPath());
        $this->assertSame([
            'teamId' => '507f1f77bcf86cd799439012',
            'completed' => false,
            'searchText' => 'follow up',
            'sort' => 'dueDate',   // lowercase style — not sortField
            'order' => 'asc',      // direction lowercased for To-Dos
            'page' => 2,           // 1-based page — not pageIndex
            'pageSize' => 50,
        ], json_decode((string) $request->getBody(), true));

        $this->assertCount(2, $todos);
        $first = $todos['507f1f77bcf86cd799439011'];
        $this->assertInstanceOf(Todo::class, $first);
        $this->assertSame('Follow up with client', $first->get('title'));
        $this->assertSame('Leadership', $first->get('teamName'));
        $this->assertFalse($first->get('isPersonal'));
    }

    // ── POST /todos (201) ───────────────────────────────────────────────

    public function testCreateSendsCreateDtoFields(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([
            new Response(201, [], json_encode($this->todoBody())),
        ], $history);

        $todo = new Todo($ninety);
        $todo->set('title', 'Follow up with client')
            ->set('description', 'Send the Q2 proposal')
            ->set('dueDate', '2024-03-15') // create documents YYYY-MM-DD
            ->set('teamId', '507f1f77bcf86cd799439012')
            ->set('repeat', 'weekly')
            ->set('userId', '507f1f77bcf86cd799439013')
            ->set('teamName', 'Sneaky'); // READONLY — never sent
        $todo->create();

        $this->assertCount(1, $history);
        $request = $history[0]['request'];
        $this->assertSame('POST', $request->getMethod());
        $this->assertSame('/v1/todos', $request->getUri()->getPath());
        $this->assertSame([
            'title' => 'Follow up with client',
            'description' => 'Send the Q2 proposal',
            'dueDate' => '2024-03-15',
            'teamId' => '507f1f77bcf86cd799439012',
            'repeat' => 'weekly',
            'userId' => '507f1f77bcf86cd799439013',
        ], json_decode((string) $request->getBody(), true));

        $this->assertSame('507f1f77bcf86cd799439011', $todo->id());
        $this->assertFalse($todo->isDirty());
    }

    // ── GET /todos/{id} ─────────────────────────────────────────────────

    public function testFetchHydratesResponseDto(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([
            new Response(200, [], json_encode($this->todoBody())),
        ], $history);

        $todo = (new Todo($ninety))->fetch('507f1f77bcf86cd799439011');

        $request = $history[0]['request'];
        $this->assertSame('GET', $request->getMethod());
        $this->assertSame('/v1/todos/507f1f77bcf86cd799439011', $request->getUri()->getPath());

        $this->assertSame('507f1f77bcf86cd799439011', $todo->id());
        $this->assertSame('Follow up with client', $todo->get('title'));
        $this->assertSame('2024-03-15T00:00:00.000Z', $todo->get('dueDate')); // date strings pass through
        $this->assertFalse($todo->get('completed'));
        $this->assertInstanceOf(\DateTimeImmutable::class, $todo->get('updatedDate'));
        $this->assertFalse($todo->isDirty());
    }

    // ── PATCH /todos/{id} ───────────────────────────────────────────────

    public function testUpdatePatchesOnlyDirtyFields(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([
            new Response(200, [], json_encode($this->todoBody(['completed' => true]))),
        ], $history);

        $todo = new Todo($ninety);
        $todo->hydrate($this->todoBody());
        $todo->set('completed', true);
        $todo->update();

        $this->assertCount(1, $history);
        $request = $history[0]['request'];
        $this->assertSame('PATCH', $request->getMethod());
        $this->assertSame('/v1/todos/507f1f77bcf86cd799439011', $request->getUri()->getPath());
        $this->assertSame(
            ['completed' => true],
            json_decode((string) $request->getBody(), true)
        );

        $this->assertTrue($todo->get('completed'));
        $this->assertFalse($todo->isDirty());
    }

    // ── DELETE /todos/{id} (204) ────────────────────────────────────────

    public function testDelete204ReturnsTrue(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([new Response(204, [], '')], $history);

        $todo = new Todo($ninety);
        $todo->hydrate($this->todoBody());

        $this->assertTrue($todo->delete());

        $request = $history[0]['request'];
        $this->assertSame('DELETE', $request->getMethod());
        $this->assertSame('/v1/todos/507f1f77bcf86cd799439011', $request->getUri()->getPath());
        $this->assertSame('', (string) $request->getBody());
    }

    // ── classMap wiring ─────────────────────────────────────────────────

    public function testListResolvesTodoCollectionThroughEntityMap(): void
    {
        $collection = Todo::list();
        $this->assertInstanceOf(TodoCollection::class, $collection);
        $this->assertSame('todos', $collection->apiPath());
    }
}
