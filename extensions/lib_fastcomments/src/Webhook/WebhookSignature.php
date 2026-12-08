<?php

/**
 * @package     FastComments\Library
 * @copyright   (C) 2026 FastComments. All rights reserved.
 * @license     GNU General Public License version 2 or later
 */

namespace FastComments\Library\Webhook;

\defined('_JEXEC') or die;

/**
 * Verifies the HMAC-SHA256 signature FastComments puts on every webhook.
 */
final class WebhookSignature
{
    /**
     * @return string
     */
    public static function sign($apiSecret, $timestamp, $body)
    {
        return 'sha256=' . hash_hmac('sha256', $timestamp . '.' . $body, $apiSecret);
    }

    /**
     * @return bool
     */
    public static function isValid($apiSecret, $timestamp, $signature, $body)
    {
        if ((string) $apiSecret === '' || (string) $timestamp === '' || (string) $signature === '') {
            return false;
        }

        return hash_equals(self::sign($apiSecret, (string) $timestamp, (string) $body), (string) $signature);
    }
}
