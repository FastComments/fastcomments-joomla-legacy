<?php

/**
 * @package     FastComments\Library
 * @copyright   (C) 2026 FastComments. All rights reserved.
 * @license     GNU General Public License version 2 or later
 */

namespace FastComments\Library;

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\Registry\Registry;

/**
 * Loads the content plugin's settings for the K2 plugin and the modules.
 *
 * Read from the database rather than the plugin helper, which only knows enabled plugins.
 */
final class PluginSettings
{
    /**
     * @var Settings|null
     */
    private static $settings;

    /**
     * @return Settings
     */
    public static function load()
    {
        if (self::$settings !== null) {
            return self::$settings;
        }

        $db    = Factory::getDbo();
        $query = $db->getQuery(true)
            ->select($db->quoteName('params'))
            ->from($db->quoteName('#__extensions'))
            ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
            ->where($db->quoteName('folder') . ' = ' . $db->quote('content'))
            ->where($db->quoteName('element') . ' = ' . $db->quote('fastcomments'));

        $params = (string) $db->setQuery($query)->loadResult();
        $data   = $params === '' ? array() : (new Registry($params))->toArray();

        return self::$settings = new Settings($data);
    }
}
