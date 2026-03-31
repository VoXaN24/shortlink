<?php
/**
 * ShortLink Configuration Sample
 * Copy this to config.php and fill in your values,
 * or run the installer at /install/ to generate it automatically.
 */

define('DB_HOST', 'localhost');
define('DB_NAME', 'your_database_name');
define('DB_USER', 'your_database_user');
define('DB_PASS', 'your_database_password');
define('DB_PORT', '3306');

define('SITE_URL', 'https://yourdomain.com');
define('SITE_NAME', 'ShortLink');
define('SITE_PATH', '/');          // '/' for root, '/shortlink/' for subdirectory

// Optional: Google Safe Browsing API key (leave empty to disable)
define('SAFE_BROWSING_API_KEY', '');

// Optional: PhishTank API key (leave empty to use public API with lower rate limit)
define('PHISHTANK_API_KEY', '');

define('SHORTLINK_INSTALLED', true);
