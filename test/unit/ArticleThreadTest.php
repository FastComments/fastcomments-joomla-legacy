<?php

namespace FastComments\Tests;

use FastComments\Library\ArticleThread;
use FastComments\Library\Settings;
use PHPUnit\Framework\TestCase;

final class ArticleThreadTest extends TestCase
{
    public function testDefaultAndCustomIdentifiers(): void
    {
        $this->assertSame('joomla-article-42', ArticleThread::urlId(42));
        $this->assertSame('joomla-article-42', ArticleThread::urlId(42, ['fastcomments_identifier' => '  ']));
        $this->assertSame('legacy-42', ArticleThread::urlId(42, ['fastcomments_identifier' => ' legacy-42 ']));
    }

    public function testArticleIdFromUrlId(): void
    {
        $this->assertSame(42, ArticleThread::articleIdFromUrlId('joomla-article-42'));
        $this->assertNull(ArticleThread::articleIdFromUrlId('joomla-article-042'));
        $this->assertNull(ArticleThread::articleIdFromUrlId('joomla-article-'));
        $this->assertNull(ArticleThread::articleIdFromUrlId('joomla-article-42-x'));
        $this->assertNull(ArticleThread::articleIdFromUrlId('legacy-42'));
    }

    public function testAllCategoriesByDefault(): void
    {
        $this->assertTrue(ArticleThread::isEnabled(new Settings([]), 5));
    }

    public function testIncludeAndExcludeModes(): void
    {
        $include = new Settings(['category_mode' => 'include', 'categories' => [5]]);
        $exclude = new Settings(['category_mode' => 'exclude', 'categories' => [5]]);

        $this->assertTrue(ArticleThread::isEnabled($include, 5));
        $this->assertFalse(ArticleThread::isEnabled($include, 6));
        $this->assertFalse(ArticleThread::isEnabled($exclude, 5));
        $this->assertTrue(ArticleThread::isEnabled($exclude, 6));
    }

    public function testArticleChoiceWinsOverCategoryRules(): void
    {
        $exclude = new Settings(['category_mode' => 'exclude', 'categories' => [5]]);

        $this->assertTrue(ArticleThread::isEnabled($exclude, 5, ['fastcomments_enabled' => '1']));
        $this->assertFalse(ArticleThread::isEnabled(new Settings([]), 5, ['fastcomments_enabled' => '0']));
        $this->assertFalse(ArticleThread::isEnabled(new Settings([]), 5, ['fastcomments_enabled' => 0]));
        $this->assertTrue(ArticleThread::isEnabled(new Settings([]), 5, ['fastcomments_enabled' => '']));
    }
}
