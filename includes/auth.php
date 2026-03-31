<?php
/**
 * Authentication & session management
 */
if (!defined('SHORTLINK_APP')) {
    http_response_code(403);
    exit('Direct access not allowed.');
}

function startSession(): void {
    if (session_status() !== PHP_SESSION_NONE) {
        return;
    }
    $secure   = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    $sameSite = $secure ? 'Strict' : 'Lax';
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => defined('SITE_PATH') ? SITE_PATH : '/',
        'secure'   => $secure,
        'httponly' => true,
        'samesite' => $sameSite,
    ]);
    session_start();
}

function loginUser(array $user): void {
    session_regenerate_id(true);
    $_SESSION['user_id']   = (int)$user['id'];
    $_SESSION['username']  = $user['username'];
    $_SESSION['role']      = $user['role'];
    $_SESSION['logged_in'] = true;
}

function isLoggedIn(): bool {
    return !empty($_SESSION['logged_in']) && $_SESSION['logged_in'] === true;
}

function isAdmin(): bool {
    return isLoggedIn() && ($_SESSION['role'] ?? '') === 'admin';
}

function currentUserId(): int {
    return (int)($_SESSION['user_id'] ?? 0);
}

function currentUsername(): string {
    return (string)($_SESSION['username'] ?? '');
}

function requireLogin(string $redirectTo = ''): void {
    if (!isLoggedIn()) {
        $base = defined('SITE_PATH') ? rtrim(SITE_PATH, '/') : '';
        redirect($base . ($redirectTo ?: '/user/login.php'));
    }
}

function requireAdmin(string $redirectTo = ''): void {
    if (!isAdmin()) {
        $base = defined('SITE_PATH') ? rtrim(SITE_PATH, '/') : '';
        redirect($base . ($redirectTo ?: '/admin/login.php'));
    }
}

function logout(): void {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(), '', time() - 42000,
            $params['path'], $params['domain'],
            $params['secure'], $params['httponly']
        );
    }
    session_destroy();
}

function hashPassword(string $password): string {
    return password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
}

function verifyPassword(string $password, string $hash): bool {
    return password_verify($password, $hash);
}

/**
 * Authenticate a user by username/email and password.
 * Returns the user row on success, or null on failure.
 */
function authenticateUser(PDO $pdo, string $identifier, string $password): ?array {
    $stmt = $pdo->prepare(
        'SELECT id, username, email, password_hash, role, is_active
         FROM users
         WHERE (username = ? OR email = ?) AND is_active = 1
         LIMIT 1'
    );
    $stmt->execute([$identifier, $identifier]);
    $user = $stmt->fetch();
    if (!$user) {
        // Timing-safe: always run verify even on no result
        password_verify($password, '$2y$12$invalid_hash_for_timing_safety_');
        return null;
    }
    if (!verifyPassword($password, $user['password_hash'])) {
        return null;
    }
    return $user;
}

/**
 * Record a successful login (update last_login timestamp).
 */
function recordLogin(PDO $pdo, int $userId): void {
    $stmt = $pdo->prepare('UPDATE users SET last_login = NOW() WHERE id = ?');
    $stmt->execute([$userId]);
}
