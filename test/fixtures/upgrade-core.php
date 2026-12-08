<?php

/**
 * Finishes a Joomla core upgrade after the new core files are in place, the way
 * Joomla's own updater does after it unpacks the update package: runs the
 * update model's finalisation (schema updates, the core update script, removal
 * of files the new version no longer has) and purges the update cache.
 *
 *   php /opt/fixtures/upgrade-core.php
 *
 * Then makes Cassiopeia the site template, as a site owner must when leaving
 * Joomla 3, whose templates Joomla 4 removes, and moves the site modules from
 * Protostar's right column to Cassiopeia's.
 */

use Joomla\CMS\Factory;

/** @var Joomla\Database\DatabaseInterface $db */
$db  = require __DIR__ . '/bootstrap.php';
$app = Factory::getApplication();
$app->getLanguage()->load('com_joomlaupdate', JPATH_ADMINISTRATOR);
$app->getLanguage()->load('lib_joomla', JPATH_ADMINISTRATOR);

$model = $app->bootComponent('com_joomlaupdate')->getMVCFactory($app)->createModel('Update', 'Administrator', array('ignore_request' => true));
$finalised = $model->finaliseUpgrade();
foreach ($model->getErrors() as $error) {
    fwrite(STDERR, 'upgrade: ' . (is_object($error) && method_exists($error, 'getMessage') ? $error->getMessage() : print_r($error, true)) . "\n");
}
if (!$finalised) {
    fwrite(STDERR, "upgrade: finaliseUpgrade failed\n");
    exit(1);
}
foreach (array(JPATH_CACHE . '/autoload_psr4.php', JPATH_ROOT . '/joomla.xml') as $file) {
    if (is_file($file)) {
        unlink($file);
    }
}
$model->purge();

$db->setQuery('UPDATE #__template_styles SET home = ' . $db->quote('0') . ' WHERE client_id = 0')->execute();
$db->setQuery(
    'UPDATE #__template_styles SET home = ' . $db->quote('1')
    . ' WHERE client_id = 0 AND template = ' . $db->quote('cassiopeia') . ' ORDER BY id LIMIT 1'
)->execute();
$db->setQuery(
    'UPDATE #__modules SET position = ' . $db->quote('sidebar-right')
    . ' WHERE client_id = 0 AND position = ' . $db->quote('position-7')
)->execute();

echo json_encode(array(
    'version' => JVERSION,
    'errors'  => count($model->getErrors()),
    'schema'  => $db->setQuery(
        'SELECT version_id FROM #__schemas s JOIN #__extensions e ON e.extension_id = s.extension_id'
        . ' WHERE e.type = ' . $db->quote('file') . ' AND e.element = ' . $db->quote('joomla')
    )->loadResult(),
)), "\n";
