<?php
define('SHORTLINK_APP', true);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth.php';
startSession();

$sitePath = defined('SITE_PATH') ? rtrim(SITE_PATH, '/') : '';
$siteName = defined('SITE_NAME') ? SITE_NAME : 'ShortLink';

if (isLoggedIn()) {
    redirect($sitePath . '/user/dashboard.php');
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid request. Please try again.';
    } elseif (!rateLimit('user_login', 10, 300)) {
        $error = 'Too many login attempts. Please wait 5 minutes before trying again.';
    } else {
        $identifier = trim($_POST['identifier'] ?? '');
        $password   = $_POST['password'] ?? '';
        $user = authenticateUser($pdo, $identifier, $password);
        if ($user) {
            recordLogin($pdo, (int)$user['id']);
            loginUser($user);
            $dest = isAdmin() ? $sitePath . '/admin/dashboard.php' : $sitePath . '/user/dashboard.php';
            redirect($dest);
        } else {
            $error = 'Incorrect username/email or password.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Log In — <?= h($siteName) ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="<?= $sitePath ?>/assets/css/style.css">
</head>
<body class="auth-page d-flex align-items-center justify-content-center">
<div class="auth-card card shadow-lg">
    <div class="card-body">
        <div class="text-center mb-4">
            <a href="<?= $sitePath ?>/" class="text-decoration-none">
                <div class="mb-3" style="font-size:2.5rem">🔗</div>
                <h3 class="fw-bold text-dark"><?= h($siteName) ?></h3>
            </a>
            <p class="text-muted">Welcome back! Sign in to manage your links.</p>
        </div>

        <?php foreach (getFlashes() as $f): ?>
        <div class="alert alert-<?= h($f['type']) ?> py-2 auto-dismiss">
            <?= $f['message'] ?>
        </div>
        <?php endforeach; ?>

        <?php if ($error): ?>
        <div class="alert alert-danger py-2">
            <i class="bi bi-exclamation-triangle me-1"></i><?= h($error) ?>
        </div>
        <?php endif; ?>

        <form method="post">
            <?= csrfField() ?>
            <div class="mb-3">
                <label class="form-label fw-semibold">Username or Email</label>
                <div class="input-group">
                    <span class="input-group-text bg-light"><i class="bi bi-person text-muted"></i></span>
                    <input type="text" name="identifier" class="form-control" required autofocus
                           value="<?= h($_POST['identifier'] ?? '') ?>" autocomplete="username">
                </div>
            </div>
            <div class="mb-4">
                <label class="form-label fw-semibold">Password</label>
                <div class="input-group">
                    <span class="input-group-text bg-light"><i class="bi bi-lock text-muted"></i></span>
                    <input type="password" name="password" id="passwordInput" class="form-control" required autocomplete="current-password">
                    <button type="button" class="btn btn-outline-secondary" data-pw-toggle="#passwordInput">
                        <i class="bi bi-eye"></i>
                    </button>
                </div>
            </div>
            <button type="submit" class="btn btn-sl-gradient w-100 btn-lg rounded-3">
                <i class="bi bi-box-arrow-in-right me-2"></i>Log In
            </button>
        </form>

        <hr class="my-4">
        <p class="text-center mb-0">
            Don't have an account?
            <a href="<?= $sitePath ?>/user/register.php" class="fw-semibold">Sign Up Free</a>
        </p>
        <div class="text-center mt-2">
            <a href="<?= $sitePath ?>/" class="text-muted small"><i class="bi bi-arrow-left me-1"></i>Back to Home</a>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= $sitePath ?>/assets/js/main.js"></script>
</body>
</html>
