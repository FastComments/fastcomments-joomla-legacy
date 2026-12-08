<?php

/**
 * @package     FastComments\Library
 * @copyright   (C) 2026 FastComments. All rights reserved.
 * @license     GNU General Public License version 2 or later
 */

namespace FastComments\Library\Webhook;

\defined('_JEXEC') or die;

/**
 * Decides whether a comment webhook should email the author of the article or K2 item.
 *
 * Created and updated comments arrive with the same method and body shape, and
 * votes count as updates, so a comment is new when it is recent and has not
 * been notified yet. Unapproved and spam comments wait: their approval arrives
 * as an update, and that update notifies.
 */
final class CommentNotification
{
    /**
     * Seconds after its creation that a comment still counts as new. Leaves room
     * for deliveries retried after an outage, and for moderation.
     */
    const MAX_AGE = 86400;

    /**
     * @param  array<string, mixed>  $payload      The decoded webhook body.
     * @param  int                   $now          Unix time.
     * @param  string                $authorEmail  The author's email.
     *
     * @return string|null  The comment id to claim, or null to skip.
     */
    public static function commentToNotify(array $payload, $now, $authorEmail)
    {
        $id   = isset($payload['id']) ? $payload['id'] : null;
        $date = isset($payload['date']) ? $payload['date'] : null;
        if (!\is_string($id) || $id === '' || !\is_string($date)) {
            return null;
        }

        $created = strtotime($date);
        if ($created === false || $created < $now - self::MAX_AGE) {
            return null;
        }

        if ((\array_key_exists('approved', $payload) && $payload['approved'] === false) || !empty($payload['isSpam'])) {
            return null;
        }

        $commenterEmail = isset($payload['commenterEmail']) ? $payload['commenterEmail'] : '';
        if (\is_string($commenterEmail) && $commenterEmail !== '' && strcasecmp(trim($commenterEmail), trim((string) $authorEmail)) === 0) {
            return null;
        }

        return $id;
    }
}
