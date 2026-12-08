<?php

namespace FastComments\Tests;

use FastComments\Library\Sso\SsoPayload;
use PHPUnit\Framework\TestCase;

final class SsoPayloadTest extends TestCase
{
    private const USER = [
        'id'                   => '7',
        'email'                => 'jane@example.com',
        'username'             => 'Jane',
        'isAdmin'              => false,
        'optedInNotifications' => true,
        'avatar'               => 'https://www.gravatar.com/avatar/x',
    ];

    public function testSecureSignsTheUserData(): void
    {
        $sso = SsoPayload::secure(self::USER, 'secret', 'https://site/login', 'https://site/logout', 1700000000000);

        $this->assertSame(1700000000000, $sso['timestamp']);
        $this->assertSame('https://site/login', $sso['loginURL']);
        $this->assertSame('https://site/logout', $sso['logoutURL']);
        $this->assertSame(self::USER, json_decode(base64_decode($sso['userDataJSONBase64']), true));
        $this->assertSame(hash_hmac('sha256', '1700000000000' . $sso['userDataJSONBase64'], 'secret'), $sso['verificationHash']);
    }

    public function testSecureForAGuestOrWithoutSecretCarriesNoIdentity(): void
    {
        foreach ([[null, 'secret'], [self::USER, '']] as [$user, $secret]) {
            $sso = SsoPayload::secure($user, $secret, 'l', 'o', 1);
            $this->assertSame(['timestamp' => 1, 'loginURL' => 'l', 'logoutURL' => 'o'], $sso);
        }
    }

    public function testSimple(): void
    {
        $this->assertSame(['loginURL' => 'l'], SsoPayload::simple(null, 'l'));
        $this->assertSame(
            ['username' => 'Jane', 'email' => 'jane@example.com', 'avatar' => 'https://www.gravatar.com/avatar/x'],
            SsoPayload::simple(self::USER, 'l')
        );
        $this->assertArrayNotHasKey('avatar', SsoPayload::simple(['username' => 'Jane', 'email' => 'j@x'], 'l'));
    }

    public function testGravatarUrlNormalisesTheEmail(): void
    {
        $this->assertSame('https://www.gravatar.com/avatar/' . md5('jane@example.com') . '?s=95&d=mm', SsoPayload::gravatarUrl(' Jane@Example.com '));
        $this->assertSame('', SsoPayload::gravatarUrl(''));
    }
}
