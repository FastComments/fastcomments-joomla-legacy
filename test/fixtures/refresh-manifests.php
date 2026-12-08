<?php

/**
 * Refreshes every extension's manifest cache, the last step of Joomla 3's web
 * installer. Joomla's updater reads the core version from it.
 *
 *   php /opt/fixtures/refresh-manifests.php
 */

/** @var JDatabaseDriver $db */
$db = require __DIR__ . '/bootstrap.php';

$installer = JInstaller::getInstance();
$ids       = $db->setQuery('SELECT extension_id FROM #__extensions')->loadColumn();
$refreshed = 0;
foreach ($ids as $id) {
    if ($installer->refreshManifestCache((int) $id)) {
        $refreshed++;
    }
}

$core = json_decode((string) $db->setQuery(
    'SELECT manifest_cache FROM #__extensions WHERE type = ' . $db->quote('file') . ' AND element = ' . $db->quote('joomla')
)->loadResult(), true);

echo json_encode(array('refreshed' => $refreshed, 'of' => count($ids), 'core' => isset($core['version']) ? $core['version'] : null)), "\n";
