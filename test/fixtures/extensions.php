<?php

/**
 * Prints the installed FastComments and K2 extensions as JSON: element, folder, enabled and version.
 *
 *   php /opt/fixtures/extensions.php
 */

/** @var JDatabaseDriver $db */
$db = require __DIR__ . '/bootstrap.php';

$rows = $db->setQuery(
    'SELECT type, element, folder, enabled, manifest_cache FROM #__extensions'
    . ' WHERE element IN (' . implode(',', array_map(array($db, 'quote'), array(
        'pkg_fastcomments', 'fastcomments', 'mod_fastcomments', 'mod_fastcomments_recent_comments',
        'mod_fastcomments_recent_discussions', 'mod_fastcomments_top_pages', 'com_k2',
    ))) . ') ORDER BY type, folder, element'
)->loadObjectList();

$out = array();
foreach ($rows as $row) {
    $manifest = json_decode($row->manifest_cache, true);
    $out[]    = array(
        'type'    => $row->type,
        'element' => $row->element,
        'folder'  => $row->folder,
        'enabled' => (int) $row->enabled,
        'version' => isset($manifest['version']) ? $manifest['version'] : null,
    );
}

echo json_encode($out), "\n";
