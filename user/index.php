<?php
define('SHORTLINK_APP', true);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth.php';
startSession();
$sitePath = defined('SITE_PATH') ? rtrim(SITE_PATH, '/') : '';
if (isLoggedIn()) {
    redirect($sitePath . '/user/dashboard.php');
} else {
    redirect($sitePath . '/user/login.php');
}
