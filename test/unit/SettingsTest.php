<?php

namespace FastComments\Tests;

use FastComments\Library\Settings;
use FastComments\Library\Widget\Styles;
use PHPUnit\Framework\TestCase;

final class SettingsTest extends TestCase
{
    public function testDefaults(): void
    {
        $settings = new Settings([]);

        $this->assertSame('', $settings->tenantId());
        $this->assertSame('', $settings->apiSecret());
        $this->assertSame('us', $settings->region());
        $this->assertSame('https://cdn.fastcomments.com', $settings->cdnUrl());
        $this->assertSame('https://fastcomments.com', $settings->siteUrl());
        $this->assertSame('none', $settings->ssoMode());
        $this->assertSame('name', $settings->ssoDisplayName());
        $this->assertTrue($settings->gravatarEnabled());
        $this->assertSame(Styles::COMMENTS, $settings->commentStyle());
        $this->assertFalse($settings->showCounts());
        $this->assertSame(1, $settings->accessLevel());
        $this->assertSame('all', $settings->categoryMode());
        $this->assertSame([], $settings->categories());
        $this->assertTrue($settings->syncPages());
        $this->assertFalse($settings->emailNotifications());
    }

    public function testEuRegion(): void
    {
        $settings = new Settings(['region' => 'eu']);

        $this->assertSame('https://cdn-eu.fastcomments.com', $settings->cdnUrl());
        $this->assertSame('https://eu.fastcomments.com', $settings->siteUrl());
    }

    public function testCustomRegionUsesItsUrlsWithoutTrailingSlashes(): void
    {
        $settings = new Settings(['region' => 'custom', 'cdn_url' => 'https://cdn.example.com/', 'site_url' => 'http://api.example.com:9000/']);

        $this->assertSame('https://cdn.example.com', $settings->cdnUrl());
        $this->assertSame('http://api.example.com:9000', $settings->siteUrl());
    }

    public function testCustomRegionWithoutValidUrlsFallsBackToUs(): void
    {
        $settings = new Settings(['region' => 'custom', 'cdn_url' => 'javascript:alert(1)', 'site_url' => '']);

        $this->assertSame('https://cdn.fastcomments.com', $settings->cdnUrl());
        $this->assertSame('https://fastcomments.com', $settings->siteUrl());
    }

    public function testUnknownValuesFallBackToDefaults(): void
    {
        $settings = new Settings([
            'region'           => 'mars',
            'sso_mode'         => 'magic',
            'sso_display_name' => 'email',
            'comment_style'    => 'recent_comments',
            'category_mode'    => 'some',
            'access'           => '0',
        ]);

        $this->assertSame('us', $settings->region());
        $this->assertSame('none', $settings->ssoMode());
        $this->assertSame('name', $settings->ssoDisplayName());
        $this->assertSame(Styles::COMMENTS, $settings->commentStyle());
        $this->assertSame('all', $settings->categoryMode());
        $this->assertSame(1, $settings->accessLevel());
    }

    public function testSecureSsoWithoutAnApiSecretFallsBackToNone(): void
    {
        // Unsigned Secure SSO shows "Log in" instead of the comment form, even to logged-in users.
        $this->assertSame('none', (new Settings(['sso_mode' => 'secure']))->ssoMode());
        $this->assertSame('none', (new Settings(['sso_mode' => 'secure', 'api_secret' => '  ']))->ssoMode());
        $this->assertSame('secure', (new Settings(['sso_mode' => 'secure', 'api_secret' => 's']))->ssoMode());
        $this->assertSame('simple', (new Settings(['sso_mode' => 'simple']))->ssoMode());
    }

    public function testSwitchesReadStringsAndIntegers(): void
    {
        $settings = new Settings(['show_counts' => '1', 'sso_gravatar' => 0, 'sync_pages' => '0', 'email_notifications' => 1]);

        $this->assertTrue($settings->showCounts());
        $this->assertFalse($settings->gravatarEnabled());
        $this->assertFalse($settings->syncPages());
        $this->assertTrue($settings->emailNotifications());
    }

    public function testCategoriesAcceptAListOrOneValue(): void
    {
        $this->assertSame([3, 9], (new Settings(['categories' => ['3', 9, '', 'x', -2]]))->categories());
        $this->assertSame([7], (new Settings(['categories' => '7']))->categories());
        $this->assertSame([], (new Settings(['categories' => '']))->categories());
    }

    public function testWithTenantIdOverridesOnlyWhenSet(): void
    {
        $settings = new Settings(['tenant_id' => 'plugin-tenant', 'region' => 'eu']);

        $this->assertSame('module-tenant', $settings->withTenantId(' module-tenant ')->tenantId());
        $this->assertSame('https://eu.fastcomments.com', $settings->withTenantId('module-tenant')->siteUrl());
        $this->assertSame('plugin-tenant', $settings->withTenantId('  ')->tenantId());
    }

    public function testNonScalarValuesAreIgnored(): void
    {
        $this->assertSame('', (new Settings(['tenant_id' => ['a']]))->tenantId());
    }
}
