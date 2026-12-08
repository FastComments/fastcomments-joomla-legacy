<?php

/**
 * @package     FastComments
 * @copyright   (C) 2026 FastComments. All rights reserved.
 * @license     GNU General Public License version 2 or later
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Installer\InstallerScript;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;

/**
 * Package install script. The class name is the package element plus "InstallerScript".
 */
class Pkg_FastcommentsInstallerScript extends InstallerScript
{
    /**
     * The preflight check refuses older versions before anything is copied.
     */
    protected $minimumJoomla = '3.9.0';

    protected $minimumPhp = '5.6.0';

    /**
     * This build is for Joomla 3. Joomla 4.4, 5 and 6 use the FastComments package
     * from github.com/FastComments/fastcomments-joomla.
     *
     * @param  string  $type    install, update, discover_install or uninstall
     * @param  object  $parent  The installer adapter.
     *
     * @return bool
     */
    public function preflight($type, $parent)
    {
        if ($type !== 'uninstall' && version_compare(JVERSION, '4.0.0', '>=')) {
            $this->loadLanguage($parent);
            Log::add(Text::_('PKG_FASTCOMMENTS_JOOMLA4'), Log::WARNING, 'jerror');

            return false;
        }

        return parent::preflight($type, $parent);
    }

    /**
     * @param  string  $type    install, update, discover_install or uninstall
     * @param  object  $parent  The installer adapter.
     *
     * @return bool
     */
    public function postflight($type, $parent)
    {
        if ($type !== 'install' && $type !== 'discover_install' && $type !== 'update') {
            return true;
        }

        $this->loadLanguage($parent);
        $app = Factory::getApplication();

        $contentId = $this->pluginId('content');
        if ($contentId === 0) {
            return true;
        }

        if ($type === 'update') {
            $app->enqueueMessage(Text::sprintf('PKG_FASTCOMMENTS_POSTUPDATE', (string) $parent->getManifest()->version), 'message');

            return true;
        }

        // Both plugins render nothing until a Tenant ID is set, so enabling them is safe.
        $this->enable($contentId);
        $k2Id = $this->pluginId('k2');
        if ($k2Id !== 0) {
            $this->enable($k2Id);
        }

        $app->enqueueMessage(
            Text::sprintf('PKG_FASTCOMMENTS_POSTINSTALL', 'index.php?option=com_plugins&task=plugin.edit&extension_id=' . $contentId),
            'message'
        );

        return true;
    }

    private function loadLanguage($parent)
    {
        $language = Factory::getLanguage();
        $language->load('pkg_fastcomments.sys', $parent->getParent()->getPath('source'))
            || $language->load('pkg_fastcomments.sys', JPATH_ADMINISTRATOR);
    }

    /**
     * @return int
     */
    private function pluginId($folder)
    {
        $db = Factory::getDbo();

        return (int) $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName('extension_id'))
                ->from($db->quoteName('#__extensions'))
                ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
                ->where($db->quoteName('folder') . ' = ' . $db->quote($folder))
                ->where($db->quoteName('element') . ' = ' . $db->quote('fastcomments'))
        )->loadResult();
    }

    private function enable($extensionId)
    {
        $db = Factory::getDbo();
        $db->setQuery(
            $db->getQuery(true)
                ->update($db->quoteName('#__extensions'))
                ->set($db->quoteName('enabled') . ' = 1')
                ->where($db->quoteName('extension_id') . ' = ' . (int) $extensionId)
        )->execute();
    }
}
