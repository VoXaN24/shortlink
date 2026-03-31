<?php
/**
 * Database connection using PDO
 */
if (!defined('SHORTLINK_APP')) {
    http_response_code(403);
    exit('Direct access not allowed.');
}

if (!defined('SHORTLINK_INSTALLED') || !SHORTLINK_INSTALLED) {
    header('Location: ' . (defined('SITE_PATH') ? SITE_PATH : '/') . 'install/');
    exit;
}

try {
    $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4';
    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
} catch (PDOException $e) {
    error_log('DB connection failed: ' . $e->getMessage());
    http_response_code(503);
    exit('Database connection failed. Please check your configuration or contact the administrator.');
}
