<?php

/**
 * @package     FastComments\Library
 * @copyright   (C) 2026 FastComments. All rights reserved.
 * @license     GNU General Public License version 2 or later
 */

namespace FastComments\Library\Sso;

\defined('_JEXEC') or die;

/**
 * Builds the sso and simpleSSO widget config values.
 */
final class SsoPayload
{
    /**
     * Secure SSO: the user data is signed with HMAC-SHA256 so FastComments can trust it.
     *
     * @param  array<string, mixed>|null  $userData     Null for a guest.
     * @param  string                     $apiSecret
     * @param  string                     $loginUrl
     * @param  string                     $logoutUrl
     * @param  int|float                  $timestampMs  Milliseconds; a float on 32-bit PHP.
     *
     * @return array<string, mixed>
     */
    public static function secure($userData, $apiSecret, $loginUrl, $logoutUrl, $timestampMs)
    {
        $timestamp = sprintf('%.0f', $timestampMs);
        $result    = array(
            'timestamp' => PHP_INT_SIZE >= 8 ? (int) $timestamp : (float) $timestamp,
            'loginURL'  => $loginUrl,
            'logoutURL' => $logoutUrl,
        );

        if (\is_array($userData) && $apiSecret !== '') {
            $json = json_encode($userData);
            if ($json !== false) {
                $userDataJsonBase64 = base64_encode($json);

                $result['userDataJSONBase64'] = $userDataJsonBase64;
                $result['verificationHash']   = hash_hmac('sha256', $timestamp . $userDataJsonBase64, $apiSecret);
            }
        }

        return $result;
    }

    /**
     * Simple SSO: unsigned user data for a logged-in user, a login link for a guest.
     *
     * @param  array<string, mixed>|null  $userData  Null for a guest.
     *
     * @return array<string, mixed>
     */
    public static function simple($userData, $loginUrl)
    {
        if (!\is_array($userData)) {
            return array('loginURL' => $loginUrl);
        }

        $simple = array(
            'username' => isset($userData['username']) ? $userData['username'] : '',
            'email'    => isset($userData['email']) ? $userData['email'] : '',
        );
        if (!empty($userData['avatar'])) {
            $simple['avatar'] = $userData['avatar'];
        }

        return $simple;
    }

    /**
     * @return string
     */
    public static function gravatarUrl($email)
    {
        $email = strtolower(trim((string) $email));
        if ($email === '') {
            return '';
        }

        return 'https://www.gravatar.com/avatar/' . md5($email) . '?s=95&d=mm';
    }
}
