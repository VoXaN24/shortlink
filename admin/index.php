<?php
define('SHORTLINK_APP', true);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth.php';
startSession();
$sitePath = defined('SITE_PATH') ? rtrim(SITE_PATH, '/') : '';
if (isAdmin()) {
    redirect($sitePath . '/admin/dashboard.php');
} else {
    redirect($sitePath . '/admin/login.php');
}
