<?php

/**
 * Turns a plugin on or off: a FastComments plugin by its group, or any plugin as group:element.
 *
 *   php /opt/fixtures/plugin-enabled.php k2 0
 *   php /opt/fixtures/plugin-enabled.php fastcomments:stafflabel 1
 */

/** @var JDatabaseDriver $db */
$db = require __DIR__ . '/bootstrap.php';

$target  = explode(':', isset($argv[1]) ? $argv[1] : '', 2);
$folder  = $target[0];
$element = isset($target[1]) ? $target[1] : 'fastcomments';
$enabled = isset($argv[2]) ? (int) $argv[2] : -1;
if ($folder === '' || !preg_match('/^[a-z0-9_]+$/', $folder . $element) || !in_array($enabled, array(0, 1), true)) {
    fwrite(STDERR, "usage: plugin-enabled.php <group>[:<element>] <0|1>\n");
    exit(1);
}

$db->setQuery(
    'UPDATE #__extensions SET enabled = ' . $enabled
    . ' WHERE type = ' . $db->quote('plugin') . ' AND element = ' . $db->quote($element) . ' AND folder = ' . $db->quote($folder)
)->execute();

echo json_encode(array('folder' => $folder, 'element' => $element, 'enabled' => $enabled)), "\n";
