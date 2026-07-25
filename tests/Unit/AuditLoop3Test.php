<?php

declare(strict_types=1);

namespace Jcolombo\NinetyApiPhp\Tests\Unit;

use Jcolombo\NinetyApiPhp\Configuration;
use Jcolombo\NinetyApiPhp\Entity\Collection\IssueCollection;
use Jcolombo\NinetyApiPhp\Entity\Collection\TodoCollection;
use Jcolombo\NinetyApiPhp\Entity\EntityMap;
use Jcolombo\NinetyApiPhp\Entity\Resource\Issue;
use Jcolombo\NinetyApiPhp\Entity\Resource\Todo;
use Jcolombo\NinetyApiPhp\Utility\Log;

/**
 * Regression coverage for audit-loop-3 fixes (see the task's audit-loop-3.md):
 * classMap-aware collection hydration, `path.logs` directory semantics with
 * `error.logFilename`, and removal of inert default-config keys.
 */
class AuditLoop3Test extends TestCase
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

    // ── classMap resource overloads reach collection hydration ──────────

    public function testResourceOverloadIsHydratedByMatchingCollection(): void
    {
        EntityMap::overload('issue', AuditLoop3Issue::class);

        $collection = new IssueCollection();

        $this->assertSame(AuditLoop3Issue::class, $this->resourceClassOf($collection));
    }

    public function testCollectionSubclassStillResolvesMappedResource(): void
    {
        EntityMap::overload('issue', AuditLoop3Issue::class);

        $collection = new AuditLoop3IssueCollection();

        $this->assertSame(AuditLoop3Issue::class, $this->resourceClassOf($collection));
    }

    public function testExplicitConstructorResourceClassBeatsClassMap(): void
    {
        EntityMap::overload('issue', AuditLoop3Issue::class);

        $collection = new IssueCollection(null, Issue::class);

        $this->assertSame(Issue::class, $this->resourceClassOf($collection));
    }

    public function testUnmappedCollectionFallsBackToResourceClassConstant(): void
    {
        // No overload — the classMap default already points at Todo, and the
        // constant fallback must agree.
        $collection = new TodoCollection();

        $this->assertSame(Todo::class, $this->resourceClassOf($collection));
    }

    public function testInvalidMappedResourceWarnsAndFallsBackToConstant(): void
    {
        Configuration::set('classMap.entity.issue.resource', \stdClass::class);
        Configuration::set('error.handlers.warn', []); // silence the WARN echo path

        $collection = new IssueCollection();

        $this->assertSame(Issue::class, $this->resourceClassOf($collection));
    }

    public function testFacadeWithInvalidMappedResourceAlsoFallsBack(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([], $history);
        Configuration::set('classMap.entity.issue.resource', \stdClass::class);
        Configuration::set('error.handlers.warn', []);

        // Ninety::entity() must not pass the invalid mapped class explicitly —
        // the collection's own resolution WARNs and falls back to Issue.
        $collection = $ninety->issues();

        $this->assertSame(Issue::class, $this->resourceClassOf($collection));
    }

    // ── path.logs directory semantics + error.logFilename ───────────────

    public function testPathLogsDirectoryJoinsErrorLogFilename(): void
    {
        $this->tempDir = $this->makeTempDir();
        Configuration::set('enabled.logging', true);
        Configuration::set('path.logs', $this->tempDir);
        Log::reset();

        Log::getInstance()->log('dir semantics');

        $this->assertFileExists($this->tempDir . DIRECTORY_SEPARATOR . 'ninety.log');
    }

    public function testPathLogsDirectoryHonorsCustomLogFilename(): void
    {
        $this->tempDir = $this->makeTempDir();
        Configuration::set('enabled.logging', true);
        Configuration::set('path.logs', $this->tempDir);
        Configuration::set('error.logFilename', 'custom-sdk.log');
        Log::reset();

        Log::getInstance()->log('custom filename');

        $this->assertFileExists($this->tempDir . DIRECTORY_SEPARATOR . 'custom-sdk.log');
    }

    public function testPathLogsExplicitLogFileUsedVerbatim(): void
    {
        $this->tempDir = $this->makeTempDir();
        $file = $this->tempDir . DIRECTORY_SEPARATOR . 'exact-file.log';
        Configuration::set('enabled.logging', true);
        Configuration::set('path.logs', $file);
        Log::reset();

        Log::getInstance()->log('file semantics');

        $this->assertFileExists($file);
    }

    // ── default config carries no inert keys ─────────────────────────────

    public function testInertDefaultConfigKeysRemoved(): void
    {
        $this->assertNull(Configuration::get('connection.defaultName'));
        $this->assertNull(Configuration::get('error.formatting'));
        $this->assertNull(Configuration::get('testing.modes'));
        $this->assertNull(Configuration::get('testing.anchors'));
        $this->assertNull(Configuration::get('testing.prefix'));

        // The keys that ARE honored survive.
        $this->assertSame('ninety.log', Configuration::get('error.logFilename'));
        $this->assertTrue(Configuration::has('testing.token'));
    }

    // ── failed requests count against the rate limiter ───────────────────

    public function testClientErrorRecordsAgainstRateLimiter(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([
            new \GuzzleHttp\Psr7\Response(404, [], '{"statusCode":404,"message":"Not found"}'),
        ], $history);
        Configuration::set('error.handlers.warn', []);
        Configuration::set('error.handlers.fatal', []);

        $ninety->get('issues/missing');

        $this->assertSame(1, $this->limiterRequestCount('test-token-abc12'));
    }

    public function testServerErrorRecordsAgainstRateLimiter(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([
            new \GuzzleHttp\Psr7\Response(500, [], 'oops'),
        ], $history);
        Configuration::set('error.handlers.warn', []);
        Configuration::set('error.handlers.fatal', []);

        $ninety->get('teams');

        $this->assertSame(1, $this->limiterRequestCount('test-token-abc12'));
    }

    // ── EntityMap::extractKey() walks parents ────────────────────────────

    public function testListWorksForUnregisteredResourceSubclass(): void
    {
        $collection = AuditLoop3Issue::list();

        $this->assertInstanceOf(IssueCollection::class, $collection);
        $this->assertSame(AuditLoop3Issue::class, $this->resourceClassOf($collection));
    }

    // ── `collection: true` shorthand in Ninety::entity() ─────────────────

    public function testCollectionTrueShorthandResolvesDefaultCollection(): void
    {
        $history = [];
        $ninety = $this->makeMockedConnection([], $history);
        Configuration::set('classMap.entity.issues.collection', true);

        $collection = $ninety->issues();

        $this->assertInstanceOf(
            \Jcolombo\NinetyApiPhp\Entity\Collection\EntityCollection::class,
            $collection
        );
        $this->assertSame(Issue::class, $this->resourceClassOf($collection));
    }

    // ── devMode REQUIRED_CONSTANTS validation flags placeholders ─────────

    public function testDevModeWarnsOnEmptyRequiredConstant(): void
    {
        Configuration::set('devMode', true);
        Configuration::set('error.handlers.warn', ['echo']);

        ob_start();
        new AuditLoop3EmptyPathResource();
        $output = (string) ob_get_clean();

        $this->assertStringContainsString('API_PATH', $output);
        $this->assertStringContainsString('is empty', $output);
    }

    public function testDevModeQuietForProperlyDeclaredResource(): void
    {
        Configuration::set('devMode', true);
        Configuration::set('error.handlers.warn', ['echo']);

        ob_start();
        new Issue();
        new IssueCollection();
        $output = (string) ob_get_clean();

        $this->assertSame('', $output);
    }

    // ── helpers ──────────────────────────────────────────────────────────

    private function limiterRequestCount(string $token): int
    {
        $prop = new \ReflectionProperty(\Jcolombo\NinetyApiPhp\Utility\RateLimiter::class, 'state');
        $prop->setAccessible(true);
        $state = $prop->getValue();

        return count($state[$token]['timestamps'] ?? []);
    }

    private function resourceClassOf(object $collection): string
    {
        $prop = new \ReflectionProperty($collection, 'resourceClass');
        $prop->setAccessible(true);

        return $prop->getValue($collection);
    }
}

class AuditLoop3Issue extends Issue
{
}

class AuditLoop3IssueCollection extends IssueCollection
{
}

class AuditLoop3EmptyPathResource extends \Jcolombo\NinetyApiPhp\Entity\AbstractResource
{
    public const LABEL = 'EmptyPath';
    // API_PATH intentionally NOT overridden — stays the '' placeholder.
    public const ID_FIELD = 'id';
    public const PROP_TYPES = ['id' => 'string'];
}
