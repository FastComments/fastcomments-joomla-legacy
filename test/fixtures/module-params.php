<?php

/**
 * Merges JSON into a module's params.
 *
 *   php /opt/fixtures/module-params.php <module id> '{"identifier": ""}'
 */

/** @var JDatabaseDriver $db */
$db = require __DIR__ . '/bootstrap.php';

$id      = isset($argv[1]) ? (int) $argv[1] : 0;
$changes = json_decode(isset($argv[2]) ? $argv[2] : '', true);
if ($id <= 0 || !is_array($changes)) {
    fwrite(STDERR, "usage: module-params.php <module id> '<json object>'\n");
    exit(1);
}

$params = new Joomla\Registry\Registry((string) $db->setQuery('SELECT params FROM #__modules WHERE id = ' . $id)->loadResult());
foreach ($changes as $key => $value) {
    $params->set($key, $value);
}
$db->setQuery('UPDATE #__modules SET params = ' . $db->quote($params->toString()) . ' WHERE id = ' . $id)->execute();

echo $params->toString(), "\n";
