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

// Check if registration is enabled
$regEnabled = getSetting($pdo, 'registration_enabled', '1') === '1';

$error  = '';
$fields = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid request. Please try again.';
    } elseif (!$regEnabled) {
        $error = 'New registrations are currently disabled. Please contact the administrator.';
    } elseif (!rateLimit('register', 3, 600)) {
        $error = 'Too many registration attempts. Please try again in 10 minutes.';
    } else {
        $fields['username'] = trim($_POST['username'] ?? '');
        $fields['email']    = trim($_POST['email'] ?? '');
        $password           = $_POST['password'] ?? '';
        $password2          = $_POST['password2'] ?? '';

        // Validate
        $errors = [];
        if (!preg_match('/^[a-zA-Z0-9_]{3,50}$/', $fields['username'])) {
            $errors[] = 'Username must be 3–50 characters and contain only letters, numbers, and underscores.';
        }
        if (!filter_var($fields['email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Please enter a valid email address.';
        }
        if (strlen($password) < 8) {
            $errors[] = 'Password must be at least 8 characters.';
        }
        if ($password !== $password2) {
            $errors[] = 'Passwords do not match.';
        }

        if (empty($errors)) {
            // Check uniqueness
            $stmt = $pdo->prepare('SELECT id FROM users WHERE username = ? OR email = ?');
            $stmt->execute([$fields['username'], $fields['email']]);
            if ($stmt->fetch()) {
                $errors[] = 'Username or email is already taken.';
            }
        }

        if (empty($errors)) {
            $stmt = $pdo->prepare(
                "INSERT INTO users (username, email, password_hash, role) VALUES (?, ?, ?, 'user')"
            );
            $stmt->execute([$fields['username'], $fields['email'], hashPassword($password)]);
            $userId = (int)$pdo->lastInsertId();

            // Auto-login
            loginUser([
                'id'       => $userId,
                'username' => $fields['username'],
                'role'     => 'user',
            ]);
            flash('success', 'Welcome to ' . $siteName . '! Your account has been created.');
            redirect($sitePath . '/user/dashboard.php');
        } else {
            $error = implode(' ', $errors);
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Create Account — <?= h($siteName) ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="<?= $sitePath ?>/assets/css/style.css">
</head>
<body class="auth-page d-flex align-items-center justify-content-center py-4">
<div class="auth-card card shadow-lg" style="max-width:440px">
    <div class="card-body">
        <div class="text-center mb-4">
            <a href="<?= $sitePath ?>/" class="text-decoration-none">
                <div class="mb-2" style="font-size:2.5rem">🔗</div>
                <h3 class="fw-bold text-dark"><?= h($siteName) ?></h3>
            </a>
            <p class="text-muted">Create your free account</p>
        </div>

        <?php if (!$regEnabled): ?>
        <div class="alert alert-warning text-center">
            <i class="bi bi-lock-fill me-1"></i>
            Registrations are currently <strong>disabled</strong>.
        </div>
        <?php else: ?>

        <?php if ($error): ?>
        <div class="alert alert-danger py-2">
            <i class="bi bi-exclamation-triangle me-1"></i><?= h($error) ?>
        </div>
        <?php endif; ?>

        <form method="post">
            <?= csrfField() ?>
            <div class="mb-3">
                <label class="form-label fw-semibold">Username</label>
                <div class="input-group">
                    <span class="input-group-text bg-light"><i class="bi bi-person text-muted"></i></span>
                    <input type="text" name="username" class="form-control" required
                           pattern="[a-zA-Z0-9_]{3,50}" minlength="3" maxlength="50"
                           value="<?= h($fields['username'] ?? '') ?>" autocomplete="username">
                </div>
                <div class="form-text">Letters, numbers, and underscores only (3–50 chars).</div>
            </div>
            <div class="mb-3">
                <label class="form-label fw-semibold">Email Address</label>
                <div class="input-group">
                    <span class="input-group-text bg-light"><i class="bi bi-envelope text-muted"></i></span>
                    <input type="email" name="email" class="form-control" required
                           value="<?= h($fields['email'] ?? '') ?>" autocomplete="email">
                </div>
            </div>
            <div class="mb-3">
                <label class="form-label fw-semibold">Password</label>
                <div class="input-group">
                    <span class="input-group-text bg-light"><i class="bi bi-lock text-muted"></i></span>
                    <input type="password" name="password" id="passwordInput" class="form-control" minlength="8" required autocomplete="new-password">
                    <button type="button" class="btn btn-outline-secondary" data-pw-toggle="#passwordInput">
                        <i class="bi bi-eye"></i>
                    </button>
                </div>
                <!-- Password strength indicator -->
                <div class="mt-1">
                    <div class="progress" style="height:4px">
                        <div id="strengthBar" class="progress-bar" style="width:0%;transition:width .3s"></div>
                    </div>
                    <small id="strengthLabel" class="text-muted"></small>
                </div>
            </div>
            <div class="mb-4">
                <label class="form-label fw-semibold">Confirm Password</label>
                <div class="input-group">
                    <span class="input-group-text bg-light"><i class="bi bi-lock-fill text-muted"></i></span>
                    <input type="password" name="password2" class="form-control" minlength="8" required autocomplete="new-password">
                </div>
            </div>
            <button type="submit" class="btn btn-sl-gradient w-100 btn-lg rounded-3">
                <i class="bi bi-person-plus me-2"></i>Create Account
            </button>
        </form>

        <hr class="my-4">
        <p class="text-center mb-0">
            Already have an account?
            <a href="<?= $sitePath ?>/user/login.php" class="fw-semibold">Log In</a>
        </p>
        <?php endif; ?>

        <div class="text-center mt-2">
            <a href="<?= $sitePath ?>/" class="text-muted small"><i class="bi bi-arrow-left me-1"></i>Back to Home</a>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= $sitePath ?>/assets/js/main.js"></script>
</body>
</html>
