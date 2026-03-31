<?php
/**
 * General utility functions
 */
if (!defined('SHORTLINK_APP')) {
    http_response_code(403);
    exit('Direct access not allowed.');
}

// ─── URL Helpers ─────────────────────────────────────────────────────────────

function sanitizeUrl(string $url): string {
    $url = trim($url);
    if (!preg_match('/^https?:\/\//i', $url)) {
        $url = 'https://' . $url;
    }
    return filter_var($url, FILTER_SANITIZE_URL);
}

function isValidUrl(string $url): bool {
    return filter_var($url, FILTER_VALIDATE_URL) !== false
        && preg_match('/^https?:\/\//i', $url);
}

function generateShortCode(int $length = 6): string {
    $chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
    $code  = '';
    for ($i = 0; $i < $length; $i++) {
        $code .= $chars[random_int(0, strlen($chars) - 1)];
    }
    return $code;
}

function uniqueShortCode(PDO $pdo, int $length = 6): string {
    do {
        $code = generateShortCode($length);
        $stmt = $pdo->prepare('SELECT id FROM links WHERE short_code = ?');
        $stmt->execute([$code]);
    } while ($stmt->fetch());
    return $code;
}

function getShortUrl(string $code): string {
    $base = rtrim(SITE_URL, '/') . rtrim(SITE_PATH, '/');
    return $base . '/' . $code;
}

// ─── CSRF Protection ─────────────────────────────────────────────────────────

function csrfToken(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrfField(): string {
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrfToken()) . '">';
}

function verifyCsrf(?string $token): bool {
    return !empty($token)
        && !empty($_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $token);
}

function csrfError(): void {
    http_response_code(403);
    exit('Invalid or missing CSRF token. Please go back and try again.');
}

// ─── HTTP Helpers ─────────────────────────────────────────────────────────────

function redirect(string $url): never {
    header('Location: ' . $url);
    exit;
}

function flash(string $type, string $message): void {
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function getFlashes(): array {
    $flashes = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $flashes;
}

function renderFlashes(): string {
    $html = '';
    foreach (getFlashes() as $f) {
        $type = htmlspecialchars($f['type']);
        $msg  = htmlspecialchars($f['message']);
        $html .= "<div class=\"alert alert-{$type} alert-dismissible fade show\" role=\"alert\">"
               . "{$msg}"
               . '<button type="button" class="btn-close" data-bs-dismiss="alert"></button>'
               . '</div>';
    }
    return $html;
}

// ─── Settings ─────────────────────────────────────────────────────────────────

function getSetting(PDO $pdo, string $key, string $default = ''): string {
    static $cache = [];
    if (!isset($cache[$key])) {
        $stmt = $pdo->prepare('SELECT value FROM settings WHERE `key` = ?');
        $stmt->execute([$key]);
        $row = $stmt->fetch();
        $cache[$key] = ($row !== false) ? (string)$row['value'] : $default;
    }
    return $cache[$key];
}

function setSetting(PDO $pdo, string $key, string $value): void {
    $stmt = $pdo->prepare('INSERT INTO settings (`key`, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)');
    $stmt->execute([$key, $value]);
}

// ─── Rate Limiting (session-based) ────────────────────────────────────────────

function rateLimit(string $action, int $limit = 5, int $windowSeconds = 300): bool {
    $key = 'rl_' . $action . '_' . md5($_SERVER['REMOTE_ADDR'] ?? '');
    $now = time();
    if (!isset($_SESSION[$key]) || $now > $_SESSION[$key]['reset']) {
        $_SESSION[$key] = ['count' => 0, 'reset' => $now + $windowSeconds];
    }
    $_SESSION[$key]['count']++;
    return $_SESSION[$key]['count'] <= $limit;
}

// ─── Miscellaneous ────────────────────────────────────────────────────────────

function h(string $str): string {
    return htmlspecialchars($str, ENT_QUOTES, 'UTF-8');
}

function getClientIp(): string {
    $headers = ['HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR'];
    foreach ($headers as $header) {
        if (!empty($_SERVER[$header])) {
            $ip = trim(explode(',', $_SERVER[$header])[0]);
            if (filter_var($ip, FILTER_VALIDATE_IP)) {
                return $ip;
            }
        }
    }
    return '0.0.0.0';
}

function timeAgo(string $datetime): string {
    $now  = new DateTime();
    $then = new DateTime($datetime);
    $diff = $now->diff($then);
    if ($diff->y > 0)  return $diff->y . ' year' . ($diff->y > 1 ? 's' : '') . ' ago';
    if ($diff->m > 0)  return $diff->m . ' month' . ($diff->m > 1 ? 's' : '') . ' ago';
    if ($diff->d > 0)  return $diff->d . ' day' . ($diff->d > 1 ? 's' : '') . ' ago';
    if ($diff->h > 0)  return $diff->h . ' hour' . ($diff->h > 1 ? 's' : '') . ' ago';
    if ($diff->i > 0)  return $diff->i . ' minute' . ($diff->i > 1 ? 's' : '') . ' ago';
    return 'just now';
}

function paginate(int $total, int $perPage, int $current): array {
    $totalPages = max(1, (int)ceil($total / $perPage));
    $current    = max(1, min($current, $totalPages));
    return [
        'total'       => $total,
        'per_page'    => $perPage,
        'current'     => $current,
        'total_pages' => $totalPages,
        'offset'      => ($current - 1) * $perPage,
        'has_prev'    => $current > 1,
        'has_next'    => $current < $totalPages,
    ];
}
