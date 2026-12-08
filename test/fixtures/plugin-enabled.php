<?php

/**
 * Turns a FastComments plugin on or off.
 *
 *   php /opt/fixtures/plugin-enabled.php k2 0
 */

/** @var JDatabaseDriver $db */
$db = require __DIR__ . '/bootstrap.php';

$folder  = isset($argv[1]) ? $argv[1] : '';
$enabled = isset($argv[2]) ? (int) $argv[2] : -1;
if (!in_array($folder, array('content', 'k2'), true) || !in_array($enabled, array(0, 1), true)) {
    fwrite(STDERR, "usage: plugin-enabled.php <content|k2> <0|1>\n");
    exit(1);
}

$db->setQuery(
    'UPDATE #__extensions SET enabled = ' . $enabled
    . ' WHERE type = ' . $db->quote('plugin') . ' AND element = ' . $db->quote('fastcomments') . ' AND folder = ' . $db->quote($folder)
)->execute();

echo json_encode(array('folder' => $folder, 'enabled' => $enabled)), "\n";
