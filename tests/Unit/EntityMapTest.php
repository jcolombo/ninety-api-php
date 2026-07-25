<?php

declare(strict_types=1);

namespace Jcolombo\NinetyApiPhp\Tests\Unit;

use Jcolombo\NinetyApiPhp\Configuration;
use Jcolombo\NinetyApiPhp\Entity\EntityMap;
use Jcolombo\NinetyApiPhp\Tests\Support\StubBareCollection;
use Jcolombo\NinetyApiPhp\Tests\Support\StubItem;
use Jcolombo\NinetyApiPhp\Tests\Support\StubWidget;

class EntityMapTest extends TestCase
{
    public function testResourceLookupBySingularKey(): void
    {
        $this->assertSame(
            'Jcolombo\\NinetyApiPhp\\Entity\\Resource\\Issue',
            EntityMap::resource('issue')
        );
        $this->assertNull(EntityMap::resource('issues')); // collection entry, wrong type
        $this->assertNull(EntityMap::resource('nonexistent'));
    }

    public function testCollectionLookupByPluralKey(): void
    {
        $this->assertSame(
            'Jcolombo\\NinetyApiPhp\\Entity\\Collection\\IssueCollection',
            EntityMap::collection('issues')
        );
        $this->assertNull(EntityMap::collection('issue')); // resource entry, wrong type
        $this->assertNull(EntityMap::collection('nonexistent'));
    }

    public function testCollectionTrueResolvesToDefaultCollection(): void
    {
        Configuration::set('classMap.entity.things', ['type' => 'collection', 'collection' => true]);

        $this->assertSame(
            Configuration::get('classMap.defaultCollection'),
            EntityMap::collection('things')
        );
    }

    public function testEntityAndExists(): void
    {
        $entry = EntityMap::entity('rock');
        $this->assertIsArray($entry);
        $this->assertSame('resource', $entry['type']);
        $this->assertSame('rocks', $entry['collectionKey']);

        $this->assertTrue(EntityMap::exists('kpi'));
        $this->assertFalse(EntityMap::exists('nonexistent'));
    }

    public function testMapKeysCoversAllConfiguredDomains(): void
    {
        $keys = EntityMap::mapKeys();
        foreach ([
            'issue', 'issues', 'todo', 'todos', 'rock', 'rocks', 'milestone',
            'kpi', 'kpis', 'team', 'teams', 'user', 'score', 'note',
        ] as $expected) {
            $this->assertContains($expected, $keys);
        }
    }

    public function testExtractKeyReverseLookup(): void
    {
        $this->assertSame(
            'issue',
            EntityMap::extractKey('Jcolombo\\NinetyApiPhp\\Entity\\Resource\\Issue')
        );
        $this->assertNull(EntityMap::extractKey('Vendor\\Unknown\\ClassName'));
    }

    public function testOverloadReplacesResourceClass(): void
    {
        EntityMap::overload('issue', StubWidget::class);
        $this->assertSame(StubWidget::class, EntityMap::resource('issue'));
    }

    public function testOverloadReplacesCollectionClass(): void
    {
        EntityMap::overload('issues', StubBareCollection::class, 'collection');
        $this->assertSame(StubBareCollection::class, EntityMap::collection('issues'));
    }

    public function testOverloadWithoutDevModeSkipsValidation(): void
    {
        EntityMap::overload('issue', 'Vendor\\Not\\Real');
        $this->assertSame('Vendor\\Not\\Real', EntityMap::resource('issue'));
    }

    public function testDevModeOverloadRejectsNonResourceSubclass(): void
    {
        Configuration::set('devMode', true);
        Configuration::set('error.handlers.warn', ['echo']);
        $this->expectOutputRegex('/\[WARN\].*not a subclass of AbstractResource/');

        $original = EntityMap::resource('issue');
        EntityMap::overload('issue', \stdClass::class);

        $this->assertSame($original, EntityMap::resource('issue')); // unchanged
    }

    public function testDevModeOverloadRejectsNonCollectionSubclass(): void
    {
        Configuration::set('devMode', true);
        Configuration::set('error.handlers.warn', ['echo']);
        $this->expectOutputRegex('/\[WARN\].*not a subclass of AbstractCollection/');

        $original = EntityMap::collection('issues');
        EntityMap::overload('issues', StubItem::class, 'collection');

        $this->assertSame($original, EntityMap::collection('issues'));
    }

    public function testDevModeOverloadAcceptsValidSubclass(): void
    {
        Configuration::set('devMode', true);

        EntityMap::overload('issue', StubWidget::class);
        $this->assertSame(StubWidget::class, EntityMap::resource('issue'));
    }
}
