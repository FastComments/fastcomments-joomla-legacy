<?php

/**
 * Boots Joomla 3 for the CLI fixture scripts and returns the database driver.
 * Run inside the test container. Written for PHP 5.6, like the package.
 */

const _JEXEC = 1;
define('JPATH_BASE', '/var/www/html');
require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_LIBRARIES . '/import.legacy.php';
require_once JPATH_LIBRARIES . '/cms.php';
require_once JPATH_CONFIGURATION . '/configuration.php';

error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED & ~E_STRICT);
ini_set('display_errors', '1');

// Tables and the installer ask for an application; a CLI one has no session or router.
JFactory::$application = JApplicationCli::getInstance('JApplicationCli');

return JFactory::getDbo();
