<?php

namespace FastComments\Tests;

use FastComments\Library\K2Thread;
use FastComments\Library\Settings;
use PHPUnit\Framework\TestCase;

final class K2ThreadTest extends TestCase
{
    public function testDefaultsToTheBareItemIdLikeTheDisqusK2Plugin(): void
    {
        $settings = new Settings([]);

        $this->assertSame('id', $settings->k2Identifier());
        $this->assertSame('9263', K2Thread::urlId($settings, 9263));
        $this->assertSame(9263, K2Thread::itemIdFromUrlId($settings, '9263'));
    }

    public function testPrefixedIdentifiers(): void
    {
        $settings = new Settings(['k2_identifier' => 'prefixed']);

        $this->assertSame('k2-item-12', K2Thread::urlId($settings, 12));
        $this->assertSame(12, K2Thread::itemIdFromUrlId($settings, 'k2-item-12'));
        $this->assertNull(K2Thread::itemIdFromUrlId($settings, '12'));
    }

    public function testOnlyIdentifiersOfTheCurrentSchemeMapToItems(): void
    {
        $settings = new Settings([]);

        $this->assertNull(K2Thread::itemIdFromUrlId($settings, 'k2-item-12'));
        $this->assertNull(K2Thread::itemIdFromUrlId($settings, 'joomla-article-12'));
        $this->assertNull(K2Thread::itemIdFromUrlId($settings, '012'));
        $this->assertNull(K2Thread::itemIdFromUrlId($settings, '12abc'));
        $this->assertNull(K2Thread::itemIdFromUrlId($settings, ''));
    }

    public function testUnknownSchemeFallsBackToItemId(): void
    {
        $this->assertSame('5', K2Thread::urlId(new Settings(['k2_identifier' => 'other']), 5));
    }
}
