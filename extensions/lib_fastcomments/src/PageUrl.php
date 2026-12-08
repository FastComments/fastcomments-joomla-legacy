<?php

/**
 * @package     FastComments\Library
 * @copyright   (C) 2026 FastComments. All rights reserved.
 * @license     GNU General Public License version 2 or later
 */

namespace FastComments\Library;

\defined('_JEXEC') or die;

/**
 * The page URL a thread is stored under, without tracking parameters, so a link
 * shared with ?utm_source=... still opens the page's own thread.
 */
final class PageUrl
{
    const TRACKING = '/^(utm_.*|fbclid|gclid|gbraid|wbraid|dclid|msclkid|yclid|igshid|twclid|mc_cid|mc_eid|_ga|_gl|_hsenc|_hsmi|mkt_tok)$/i';

    /**
     * @return string
     */
    public static function clean($url)
    {
        $url   = (string) $url;
        $hash  = explode('#', $url, 2);
        $url   = $hash[0];
        $parts = explode('?', $url, 2);
        if (\count($parts) === 1) {
            return $url;
        }

        $kept = array();
        foreach (explode('&', $parts[1]) as $pair) {
            $name = explode('=', $pair, 2);
            if ($pair !== '' && !preg_match(self::TRACKING, urldecode($name[0]))) {
                $kept[] = $pair;
            }
        }

        return $kept === array() ? $parts[0] : $parts[0] . '?' . implode('&', $kept);
    }
}
