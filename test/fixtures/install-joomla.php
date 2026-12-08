<?php

/**
 * Installs Joomla 3 without the web installer, which the Joomla 3 images leave
 * to the browser. Idempotent. Run inside the test container as root:
 *
 *   php /opt/fixtures/install-joomla.php
 *
 * Imports the core schema, adds the admin user (admin / AdminPass123456),
 * writes configuration.php for the test stack and removes the installation folder.
 */

$root   = '/var/www/html';
$prefix = 'jos_';
$env    = function ($name, $default) {
    $value = getenv($name);

    return $value === false || $value === '' ? $default : $value;
};
$dbHost = $env('JOOMLA_DB_HOST', 'db');
$dbUser = $env('JOOMLA_DB_USER', 'joomla');
$dbPass = $env('JOOMLA_DB_PASSWORD', 'joomlapw');
$dbName = $env('JOOMLA_DB_NAME', 'joomla');

$mysqli = new mysqli($dbHost, $dbUser, $dbPass, $dbName);
if ($mysqli->connect_error) {
    fwrite(STDERR, 'install: ' . $mysqli->connect_error . "\n");
    exit(1);
}
$mysqli->set_charset('utf8mb4');
// Joomla 3's schema uses zero dates, which strict mode rejects.
$mysqli->query("SET SESSION sql_mode = ''");

$installed = $mysqli->query("SHOW TABLES LIKE '{$prefix}extensions'")->num_rows > 0;
if (!$installed) {
    $sql = str_replace('#__', $prefix, file_get_contents($root . '/installation/sql/mysql/joomla.sql'));
    if (!$mysqli->multi_query($sql)) {
        fwrite(STDERR, 'install: ' . $mysqli->error . "\n");
        exit(1);
    }
    do {
        if ($result = $mysqli->store_result()) {
            $result->free();
        }
        if ($mysqli->errno) {
            fwrite(STDERR, 'install: ' . $mysqli->error . "\n");
            exit(1);
        }
    } while ($mysqli->more_results() && $mysqli->next_result());
    if ($mysqli->errno) {
        fwrite(STDERR, 'install: ' . $mysqli->error . "\n");
        exit(1);
    }

    // The core schema version, as the web installer records it: the newest
    // update file. Core updates apply the schema changes that follow it.
    $schema = '';
    foreach (glob($root . '/administrator/components/com_admin/sql/updates/mysql/*.sql') as $file) {
        $version = basename($file, '.sql');
        if ($schema === '' || version_compare($version, $schema, '>')) {
            $schema = $version;
        }
    }
    $mysqli->query(
        "INSERT INTO {$prefix}schemas (extension_id, version_id) SELECT extension_id, '" . $mysqli->real_escape_string($schema) . "'"
        . " FROM {$prefix}extensions WHERE type = 'file' AND element = 'joomla'"
    );

    $password = $mysqli->real_escape_string(password_hash('AdminPass123456', PASSWORD_BCRYPT));
    $mysqli->query(
        "INSERT INTO {$prefix}users (name, username, email, password, block, sendEmail, registerDate, params)"
        . " VALUES ('Site Admin', 'admin', 'admin@example.com', '{$password}', 0, 1, NOW(), '')"
    );
    $adminId = $mysqli->insert_id;
    $mysqli->query("INSERT INTO {$prefix}user_usergroup_map (user_id, group_id) VALUES ({$adminId}, 8)");
}

$settings = array(
    'sitename'        => 'FastComments Test',
    'host'            => $dbHost,
    'user'            => $dbUser,
    'password'        => $dbPass,
    'db'              => $dbName,
    'dbprefix'        => $prefix,
    'secret'          => 'fastcommentstestsecret',
    'tmp_path'        => $root . '/tmp',
    'log_path'        => $root . '/administrator/logs',
    'error_reporting' => 'maximum',
    'mailer'          => 'smtp',
    'mailfrom'        => 'site@example.com',
    'fromname'        => 'FastComments Test',
    'smtphost'        => 'mailpit',
    'smtpport'        => '1025',
    'smtpauth'        => '0',
    'smtpsecure'      => 'none',
    'mailonline'      => '1',
);
$config = file_get_contents($root . '/installation/configuration.php-dist');
if ($config === false) {
    $config = file_get_contents($root . '/configuration.php');
}
foreach ($settings as $key => $value) {
    $config = preg_replace(
        '/public \$' . $key . '\s*=\s*[^;]*;/',
        'public $' . $key . ' = ' . var_export($value, true) . ';',
        $config,
        1
    );
}
file_put_contents($root . '/configuration.php', $config);
chown($root . '/configuration.php', 'www-data');

if (is_dir($root . '/installation')) {
    exec('rm -rf ' . escapeshellarg($root . '/installation'));
}
foreach (array('/tmp', '/administrator/logs', '/cache', '/administrator/cache') as $dir) {
    if (!is_dir($root . $dir)) {
        mkdir($root . $dir, 0775, true);
    }
    exec('chown -R www-data:www-data ' . escapeshellarg($root . $dir));
}

echo $installed ? "already installed\n" : "installed\n";
