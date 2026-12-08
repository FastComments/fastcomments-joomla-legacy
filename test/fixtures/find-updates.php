<?php

/**
 * Asks Joomla's updater for FastComments updates, as the Extensions: Update
 * screen does, and prints the update servers and the updates found as JSON.
 * The GitHub update server URLs are pointed at copies of the update manifests
 * in /var/www/html/tmp/updates/<repository>.xml first, so no network is needed.
 *
 *   php /opt/fixtures/find-updates.php
 */

/** @var JDatabaseDriver $db */
$db = require __DIR__ . '/bootstrap.php';

$eid = (int) $db->setQuery(
    'SELECT extension_id FROM #__extensions WHERE type = ' . $db->quote('package') . ' AND element = ' . $db->quote('pkg_fastcomments')
)->loadResult();

$sites = $db->setQuery(
    'SELECT s.update_site_id, s.location FROM #__update_sites s'
    . ' JOIN #__update_sites_extensions e ON e.update_site_id = s.update_site_id'
    . ' WHERE e.extension_id = ' . $eid . ' ORDER BY s.update_site_id'
)->loadObjectList();

$servers = array();
foreach ($sites as $site) {
    $servers[] = $site->location;
    $local     = preg_replace(
        '#^https://github\.com/FastComments/([^/]+)/releases/latest/download/pkg_fastcomments-update\.xml$#',
        'http://localhost/tmp/updates/$1.xml',
        $site->location
    );
    $db->setQuery(
        'UPDATE #__update_sites SET location = ' . $db->quote($local) . ', last_check_timestamp = 0, enabled = 1'
        . ' WHERE update_site_id = ' . (int) $site->update_site_id
    )->execute();
}

$db->setQuery('DELETE FROM #__updates WHERE extension_id = ' . $eid)->execute();

$updaterClass = class_exists('Joomla\\CMS\\Updater\\Updater') ? 'Joomla\\CMS\\Updater\\Updater' : 'JUpdater';
$updaterClass::getInstance()->findUpdates(array($eid), 0);

$updates = $db->setQuery(
    'SELECT version, detailsurl FROM #__updates WHERE extension_id = ' . $eid . ' ORDER BY version'
)->loadObjectList();

// Back to the real URLs, so the site is left as it was.
foreach ($sites as $site) {
    $db->setQuery(
        'UPDATE #__update_sites SET location = ' . $db->quote($site->location) . ' WHERE update_site_id = ' . (int) $site->update_site_id
    )->execute();
}

echo json_encode(array('servers' => $servers, 'updates' => $updates)), "\n";
