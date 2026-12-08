<?php

namespace FastComments\Tests;

use FastComments\Library\Webhook\CommentNotification;
use FastComments\Library\Webhook\WebhookSignature;
use PHPUnit\Framework\TestCase;

final class WebhookTest extends TestCase
{
    private const NOW = 1_800_000_000;

    public function testSignatureMatchesFastComments(): void
    {
        // FastComments signs "<timestamp>.<body>" with the API secret.
        $body      = '{"id":"c1"}';
        $signature = 'sha256=' . hash_hmac('sha256', '1700000000.' . $body, 'secret');

        $this->assertTrue(WebhookSignature::isValid('secret', '1700000000', $signature, $body));
        $this->assertFalse(WebhookSignature::isValid('other', '1700000000', $signature, $body));
        $this->assertFalse(WebhookSignature::isValid('secret', '1700000001', $signature, $body));
        $this->assertFalse(WebhookSignature::isValid('secret', '1700000000', $signature, $body . ' '));
        $this->assertFalse(WebhookSignature::isValid('', '1700000000', 'sha256=' . hash_hmac('sha256', '1700000000.' . $body, ''), $body));
        $this->assertFalse(WebhookSignature::isValid('secret', null, $signature, $body));
        $this->assertFalse(WebhookSignature::isValid('secret', '1700000000', '', $body));
    }

    private function payload(array $overrides = []): array
    {
        return $overrides + [
            'id'             => 'c1',
            'date'           => gmdate('c', self::NOW - 60),
            'approved'       => true,
            'isSpam'         => false,
            'commenterEmail' => 'reader@example.com',
        ];
    }

    public function testNotifiesARecentApprovedComment(): void
    {
        $this->assertSame('c1', CommentNotification::commentToNotify($this->payload(), self::NOW, 'author@example.com'));
        $this->assertSame('c1', CommentNotification::commentToNotify($this->payload(['approved' => null]), self::NOW, 'author@example.com'));
    }

    public function testSkips(): void
    {
        $skipped = [
            'unapproved'    => ['approved' => false],
            'spam'          => ['isSpam' => true],
            'old'           => ['date' => gmdate('c', self::NOW - CommentNotification::MAX_AGE - 1)],
            'bad date'      => ['date' => 'yesterday-ish'],
            'no date'       => ['date' => null],
            'no id'         => ['id' => ''],
            'numeric id'    => ['id' => 5],
            'own comment'   => ['commenterEmail' => ' AUTHOR@example.com'],
        ];

        foreach ($skipped as $case => $overrides) {
            $this->assertNull(CommentNotification::commentToNotify($this->payload($overrides), self::NOW, 'author@example.com'), $case);
        }
    }
}
