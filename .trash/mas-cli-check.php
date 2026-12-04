<?php

$lines = [
    'PHP_VERSION=' . PHP_VERSION,
    'PHP_SAPI=' . PHP_SAPI,
    'PHP_BINARY=' . PHP_BINARY,
    'SHELL_EXEC=' . (function_exists('shell_exec') ? 'yes' : 'no'),
    'PROC_OPEN=' . (function_exists('proc_open') ? 'yes' : 'no'),
    'PHAR=' . (class_exists('Phar') ? 'yes' : 'no'),
    'ZIP=' . (extension_loaded('zip') ? 'yes' : 'no'),
    'CURL=' . (extension_loaded('curl') ? 'yes' : 'no'),
    'OPENSSL=' . (extension_loaded('openssl') ? 'yes' : 'no'),
    'PDO_MYSQL=' . (extension_loaded('pdo_mysql') ? 'yes' : 'no'),
];

if (function_exists('shell_exec')) {
    $composer = trim((string) @shell_exec('command -v composer 2>&1'));
    $lines[] = 'COMPOSER_PATH=' . ($composer !== '' ? $composer : 'not found');

    if ($composer !== '') {
        $version = trim((string) @shell_exec('composer --version 2>&1'));
        $lines[] = 'COMPOSER_VERSION=' . ($version !== '' ? $version : 'unavailable');
    }
}

$report = implode(PHP_EOL, $lines);

file_put_contents(
    '/home/mastim/public_html/mas-cli-capabilities.txt',
    $report
);