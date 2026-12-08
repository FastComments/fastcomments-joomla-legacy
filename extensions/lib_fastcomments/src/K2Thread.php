<?php

/**
 * @package     FastComments\Library
 * @copyright   (C) 2026 FastComments. All rights reserved.
 * @license     GNU General Public License version 2 or later
 */

namespace FastComments\Library;

\defined('_JEXEC') or die;

use Joomla\CMS\Router\Route;

/**
 * The thread identifier (urlId) of a K2 item.
 *
 * By default it is the bare item id, the identifier the Disqus and JComments K2
 * plugins use, so comments imported from them land on the right items.
 */
final class K2Thread
{
    const PREFIX = 'k2-item-';

    /**
     * @param  int  $itemId
     *
     * @return string
     */
    public static function urlId(Settings $settings, $itemId)
    {
        $itemId = (int) $itemId;

        return $settings->k2Identifier() === Settings::K2_IDENTIFIER_PREFIXED ? self::PREFIX . $itemId : (string) $itemId;
    }

    /**
     * The K2 item id an identifier names under the current setting, or null.
     *
     * @return int|null
     */
    public static function itemIdFromUrlId(Settings $settings, $urlId)
    {
        $prefix = $settings->k2Identifier() === Settings::K2_IDENTIFIER_PREFIXED ? preg_quote(self::PREFIX, '/') : '';
        if (!preg_match('/^' . $prefix . '([1-9][0-9]*)$/', (string) $urlId, $m)) {
            return null;
        }

        return (int) $m[1];
    }

    /**
     * A K2 item's canonical, absolute URL, built the way K2 builds its own links.
     *
     * @param  int     $itemId
     * @param  string  $alias
     * @param  int     $categoryId
     * @param  string  $categoryAlias
     *
     * @return string
     */
    public static function url($itemId, $alias, $categoryId, $categoryAlias)
    {
        \JLoader::register('K2HelperRoute', JPATH_SITE . '/components/com_k2/helpers/route.php');
        $route = \K2HelperRoute::getItemRoute(
            (int) $itemId . ':' . urlencode((string) $alias),
            (int) $categoryId . ':' . urlencode((string) $categoryAlias)
        );

        return SiteUrl::absolute(urldecode(Route::link('site', $route, false)));
    }
}
