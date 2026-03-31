<?php
define('SHORTLINK_APP', true);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth.php';
startSession();
logout();
$sitePath = defined('SITE_PATH') ? rtrim(SITE_PATH, '/') : '';
flash('success', 'You have been logged out successfully.');
redirect($sitePath . '/user/login.php');
