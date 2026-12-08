<?php

namespace FastComments\Tests;

use FastComments\Library\Widget\Styles;
use PHPUnit\Framework\TestCase;

final class StylesTest extends TestCase
{
    public function testCollabChatPlusCommentsMountsBoth(): void
    {
        $this->assertSame(
            [
                ['script' => 'embed-collab-chat.min.js', 'fn' => 'FastCommentsCollabChat', 'mode' => 'content'],
                ['script' => 'embed-v2.min.js', 'fn' => 'FastCommentsUI', 'mode' => 'widget'],
            ],
            Styles::steps(Styles::COLLAB_CHAT_COMMENTS)
        );
    }

    public function testUnknownStyleFallsBackToComments(): void
    {
        $this->assertFalse(Styles::exists('nope'));
        $this->assertSame(Styles::steps(Styles::COMMENTS), Styles::steps('nope'));
    }

    public function testNoscriptOnlyForStylesWithAServerRenderedList(): void
    {
        $this->assertTrue(Styles::hasNoscript(Styles::COMMENTS));
        $this->assertTrue(Styles::hasNoscript(Styles::LIVE_CHAT));
        $this->assertTrue(Styles::hasNoscript(Styles::COLLAB_CHAT_COMMENTS));
        $this->assertFalse(Styles::hasNoscript(Styles::COLLAB_CHAT));
        $this->assertFalse(Styles::hasNoscript(Styles::IMAGE_CHAT));
        $this->assertFalse(Styles::hasNoscript(Styles::TOP_PAGES));
    }

    public function testNeedsContent(): void
    {
        $this->assertTrue(Styles::needsContent(Styles::IMAGE_CHAT));
        $this->assertTrue(Styles::needsContent(Styles::COLLAB_CHAT_COMMENTS));
        $this->assertFalse(Styles::needsContent(Styles::COMMENTS));
        $this->assertFalse(Styles::needsContent(Styles::RECENT_COMMENTS));
    }
}
