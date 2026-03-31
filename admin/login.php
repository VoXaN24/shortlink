<?php
define('SHORTLINK_APP', true);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth.php';
startSession();

$sitePath = defined('SITE_PATH') ? rtrim(SITE_PATH, '/') : '';
$siteName = defined('SITE_NAME') ? SITE_NAME : 'ShortLink';

// Already logged in as admin
if (isAdmin()) {
    redirect($sitePath . '/admin/dashboard.php');
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid request. Please try again.';
    } elseif (!rateLimit('admin_login', 5, 300)) {
        $error = 'Too many login attempts. Please wait 5 minutes before trying again.';
    } else {
        $identifier = trim($_POST['identifier'] ?? '');
        $password   = $_POST['password'] ?? '';

        $user = authenticateUser($pdo, $identifier, $password);

        if ($user && $user['role'] === 'admin') {
            recordLogin($pdo, (int)$user['id']);
            loginUser($user);
            redirect($sitePath . '/admin/dashboard.php');
        } else {
            $error = 'Invalid credentials or insufficient permissions.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Admin Login — <?= h($siteName) ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="<?= $sitePath ?>/assets/css/style.css">
</head>
<body class="auth-page d-flex align-items-center justify-content-center">
<div class="auth-card card shadow-lg">
    <div class="card-body">
        <div class="text-center mb-4">
            <div class="mb-3">
                <span style="background:linear-gradient(135deg,#4f46e5,#7c3aed);width:56px;height:56px;border-radius:1rem;display:inline-flex;align-items:center;justify-content:center">
                    <i class="bi bi-shield-lock text-white fs-3"></i>
                </span>
            </div>
            <h3 class="fw-bold">Admin Panel</h3>
            <p class="text-muted">Sign in with your administrator account</p>
        </div>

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
                    <span class="input-group-text"><i class="bi bi-person"></i></span>
                    <input type="text" name="identifier" class="form-control" required autofocus
                           value="<?= h($_POST['identifier'] ?? '') ?>" autocomplete="username">
                </div>
            </div>
            <div class="mb-4">
                <label class="form-label fw-semibold">Password</label>
                <div class="input-group">
                    <span class="input-group-text"><i class="bi bi-lock"></i></span>
                    <input type="password" name="password" id="passwordInput" class="form-control" required autocomplete="current-password">
                    <button type="button" class="btn btn-outline-secondary" data-pw-toggle="#passwordInput">
                        <i class="bi bi-eye"></i>
                    </button>
                </div>
            </div>
            <button type="submit" class="btn btn-sl-gradient w-100 btn-lg rounded-3">
                <i class="bi bi-shield-lock me-2"></i>Sign In to Admin
            </button>
        </form>

        <hr class="my-3">
        <div class="text-center">
            <a href="<?= $sitePath ?>/" class="text-muted small"><i class="bi bi-arrow-left me-1"></i>Back to Home</a>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= $sitePath ?>/assets/js/main.js"></script>
</body>
</html>
