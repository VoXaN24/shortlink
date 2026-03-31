<?php
/**
 * Application bootstrap
 * Ensures config.php exists before continuing; redirects to installer if not.
 * Include this at the top of every application PHP file instead of config.php directly.
 */
if (!defined('SHORTLINK_APP')) {
    http_response_code(403);
    exit('Direct access not allowed.');
}

$_configFile = dirname(__DIR__) . '/config.php';

if (!file_exists($_configFile)) {
    // Not installed — send the user to the installer
    $proto   = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host    = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $baseDir = rtrim(dirname(dirname($_SERVER['SCRIPT_NAME'])), '/\\');
    header('Location: ' . $proto . '://' . $host . $baseDir . '/install/');
    exit;
}

require_once $_configFile;
unset($_configFile);
