<?php
/**
 * URL Redirect Handler
 * Handles /{short_code} redirects routed here by .htaccess
 */
define('SHORTLINK_APP', true);

if (!file_exists(__DIR__ . '/config.php')) {
    header('Location: install/');
    exit;
}

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';

$code = trim($_GET['code'] ?? '');

// Validate code format
if (!$code || !preg_match('/^[a-zA-Z0-9_-]{1,20}$/', $code)) {
    http_response_code(404);
    include404();
    exit;
}

// Look up the short code
$stmt = $pdo->prepare(
    'SELECT id, original_url, is_active, expires_at
     FROM links
     WHERE short_code = ?
     LIMIT 1'
);
$stmt->execute([$code]);
$link = $stmt->fetch();

if (!$link) {
    http_response_code(404);
    include404();
    exit;
}

if (!$link['is_active']) {
    http_response_code(410);
    includeGone();
    exit;
}

if ($link['expires_at'] && strtotime($link['expires_at']) < time()) {
    // Mark as inactive
    $pdo->prepare('UPDATE links SET is_active = 0 WHERE id = ?')->execute([$link['id']]);
    http_response_code(410);
    includeGone();
    exit;
}

// Record click
try {
    $stmt = $pdo->prepare(
        'INSERT INTO link_clicks (link_id, ip_address, user_agent, referer)
         VALUES (?, ?, ?, ?)'
    );
    $stmt->execute([
        $link['id'],
        getClientIp(),
        substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500),
        substr($_SERVER['HTTP_REFERER']    ?? '', 0, 1000),
    ]);

    $pdo->prepare('UPDATE links SET clicks = clicks + 1 WHERE id = ?')
        ->execute([$link['id']]);
} catch (Exception $e) {
    error_log('Click recording error: ' . $e->getMessage());
}

// Redirect
header('Location: ' . $link['original_url'], true, 301);
exit;

// ─── Error pages ──────────────────────────────────────────────────────────────

function include404(): void {
    $siteName = defined('SITE_NAME') ? SITE_NAME : 'ShortLink';
    $sitePath = defined('SITE_PATH') ? rtrim(SITE_PATH, '/') : '';
    echo <<<HTML
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>404 — Link Not Found | {$siteName}</title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
</head><body class="bg-light d-flex align-items-center justify-content-center" style="min-height:100vh">
<div class="text-center p-4">
<div style="font-size:6rem;line-height:1">🔗</div>
<h1 class="fw-bold mt-3">404 — Link Not Found</h1>
<p class="text-muted fs-5 mb-4">This short link doesn't exist or has been removed.</p>
<a href="{$sitePath}/" class="btn btn-primary btn-lg px-5">
  <i class="bi bi-house me-2"></i>Go Home
</a>
</div></body></html>
HTML;
}

function includeGone(): void {
    $siteName = defined('SITE_NAME') ? SITE_NAME : 'ShortLink';
    $sitePath = defined('SITE_PATH') ? rtrim(SITE_PATH, '/') : '';
    echo <<<HTML
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>410 — Link Expired | {$siteName}</title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
</head><body class="bg-light d-flex align-items-center justify-content-center" style="min-height:100vh">
<div class="text-center p-4">
<div style="font-size:6rem;line-height:1">⏰</div>
<h1 class="fw-bold mt-3">Link Expired or Disabled</h1>
<p class="text-muted fs-5 mb-4">This short link has expired or been deactivated by its owner.</p>
<a href="{$sitePath}/" class="btn btn-primary btn-lg px-5">
  <i class="bi bi-house me-2"></i>Go Home
</a>
</div></body></html>
HTML;
}

function getClientIp(): string {
    $headers = ['HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR'];
    foreach ($headers as $h) {
        if (!empty($_SERVER[$h])) {
            $ip = trim(explode(',', $_SERVER[$h])[0]);
            if (filter_var($ip, FILTER_VALIDATE_IP)) return $ip;
        }
    }
    return '0.0.0.0';
}
