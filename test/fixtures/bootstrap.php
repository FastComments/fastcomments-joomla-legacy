<?php

/**
 * Boots Joomla for the CLI fixture scripts and returns the database driver.
 * Run inside the test container. Written for PHP 5.6, like the package.
 *
 * Handles Joomla 3, and Joomla 4 for the upgrade test, which moves a site from
 * one to the other.
 */

const _JEXEC = 1;
define('JPATH_BASE', '/var/www/html');
require_once JPATH_BASE . '/includes/defines.php';

error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED & ~E_STRICT);
ini_set('display_errors', '1');

// Joomla 3 files linger after the Joomla 4 files are copied over them, until the
// upgrade's cleanup, so the version decides rather than which files exist.
preg_match('/MAJOR_VERSION\s*=\s*(\d+)/', (string) file_get_contents(JPATH_LIBRARIES . '/src/Version.php'), $major);

if (isset($major[1]) && (int) $major[1] === 3) {
    require_once JPATH_LIBRARIES . '/import.legacy.php';
    require_once JPATH_LIBRARIES . '/cms.php';
    require_once JPATH_CONFIGURATION . '/configuration.php';

    // Tables and the installer ask for an application; a CLI one has no session or router.
    JFactory::$application = JApplicationCli::getInstance('JApplicationCli');

    return JFactory::getDbo();
}

// Booting a component builds the site router, which parses a request URL made
// from the host and script path; this script's absolute path has no host.
$_SERVER['HTTP_HOST'] = 'localhost';

require_once JPATH_BASE . '/includes/framework.php';

$container = Joomla\CMS\Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias('Joomla\\CMS\\Session\\Session', 'session.cli')
    ->alias('Joomla\\Session\\Session', 'session.cli')
    ->alias('Joomla\\Session\\SessionInterface', 'session.cli');
Joomla\CMS\Factory::$application = $container->get('Joomla\\Console\\Application');
// The console application builds the extension namespace map when it runs a
// command; right after an upgrade there is none yet.
Joomla\CMS\Factory::$application->createExtensionNamespaceMap();

return $container->get('Joomla\\Database\\DatabaseInterface');
