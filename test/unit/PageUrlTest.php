<?php

namespace FastComments\Tests;

use FastComments\Library\PageUrl;
use PHPUnit\Framework\TestCase;

final class PageUrlTest extends TestCase
{
    public function testKeepsThePathAndMeaningfulQuery(): void
    {
        $this->assertSame('https://example.com/contact', PageUrl::clean('https://example.com/contact'));
        $this->assertSame(
            'https://example.com/index.php?option=com_contact&view=contact&id=1',
            PageUrl::clean('https://example.com/index.php?option=com_contact&view=contact&id=1')
        );
    }

    public function testDropsTrackingParametersAndTheFragment(): void
    {
        $this->assertSame(
            'https://example.com/index.php?option=com_contact&id=1',
            PageUrl::clean('https://example.com/index.php?utm_source=news&option=com_contact&fbclid=x&id=1&gclid=y&UTM_Medium=z#top')
        );
        $this->assertSame('https://example.com/blog', PageUrl::clean('https://example.com/blog?utm_campaign=a&mc_cid=b&_ga=c&msclkid=d'));
    }
}
