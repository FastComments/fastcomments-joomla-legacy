<?php

/**
 * @package     FastComments\Library
 * @copyright   (C) 2026 FastComments. All rights reserved.
 * @license     GNU General Public License version 2 or later
 */

namespace FastComments\Library;

\defined('_JEXEC') or die;

use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;

/**
 * Absolute frontend URLs, built the same way from the site and the administrator.
 */
final class SiteUrl
{
    /**
     * @param  string  $route  An internal URL such as index.php?option=com_content&view=article&id=1.
     *
     * @return string
     */
    public static function route($route)
    {
        // The site router builds paths from the site root even in the administrator.
        return self::absolute(Route::link('site', $route, false));
    }

    /**
     * @param  string  $path  A path from the site root, such as /blog/my-article.
     *
     * @return string
     */
    public static function absolute($path)
    {
        $path = (string) $path;
        if (preg_match('#^https?://#i', $path)) {
            return $path;
        }

        return Uri::getInstance(Uri::root())->toString(array('scheme', 'host', 'port')) . '/' . ltrim($path, '/');
    }
}
