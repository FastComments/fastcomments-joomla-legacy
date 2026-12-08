<?php

/**
 * Merges JSON into the Content - FastComments plugin's params.
 *
 *   php /opt/fixtures/plugin-params.php '{"access": 2}'
 */

/** @var JDatabaseDriver $db */
$db = require __DIR__ . '/bootstrap.php';

$changes = json_decode(isset($argv[1]) ? $argv[1] : '', true);
if (!is_array($changes)) {
    fwrite(STDERR, "usage: plugin-params.php '<json object>'\n");
    exit(1);
}

$where = ' WHERE type = ' . $db->quote('plugin') . ' AND element = ' . $db->quote('fastcomments') . ' AND folder = ' . $db->quote('content');

$params = new Joomla\Registry\Registry((string) $db->setQuery('SELECT params FROM #__extensions' . $where)->loadResult());
foreach ($changes as $key => $value) {
    $params->set($key, $value);
}
$db->setQuery('UPDATE #__extensions SET params = ' . $db->quote($params->toString()) . $where)->execute();

echo $params->toString(), "\n";
