<?php
/**
 * ShortLink Installer
 * Multi-step installation wizard
 */
define('SHORTLINK_APP', true);
define('SHORTLINK_INSTALLER', true);

// Block re-installation if already installed (allow step=6 so the success page can show)
$lockFile  = __DIR__ . '/../install/installed.lock';
$configFile = __DIR__ . '/../config.php';

session_start();

$step   = (int)($_GET['step'] ?? 1);

if (file_exists($lockFile) && file_exists($configFile) && $step !== 6) {
    http_response_code(403);
    die(renderInstallerMessage('Already Installed', 'ShortLink is already installed. Remove <code>install/installed.lock</code> to re-run the installer.', 'danger'));
}
$errors = [];
$data   = $_SESSION['install_data'] ?? [];

// ─── Step handlers ────────────────────────────────────────────────────────────

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf']) || $_POST['csrf'] !== ($_SESSION['install_csrf'] ?? '')) {
        die('Invalid CSRF token. Please reload and try again.');
    }

    switch ($step) {
        case 2: // Database
            $data['db_host'] = trim($_POST['db_host'] ?? 'localhost');
            $data['db_port'] = trim($_POST['db_port'] ?? '3306');
            $data['db_name'] = trim($_POST['db_name'] ?? '');
            $data['db_user'] = trim($_POST['db_user'] ?? '');
            $data['db_pass'] = $_POST['db_pass'] ?? '';

            if (!$data['db_name'] || !$data['db_user']) {
                $errors[] = 'Database name and username are required.';
            } else {
                try {
                    $testDsn = 'mysql:host=' . $data['db_host'] . ';port=' . $data['db_port'] . ';charset=utf8mb4';
                    $testPdo = new PDO($testDsn, $data['db_user'], $data['db_pass'], [
                        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    ]);
                    // Try to create database if it doesn't exist
                    $testPdo->exec('CREATE DATABASE IF NOT EXISTS `' . str_replace('`', '', $data['db_name']) . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
                    $testPdo->exec('USE `' . str_replace('`', '', $data['db_name']) . '`');
                    $data['db_ok'] = true;
                } catch (PDOException $e) {
                    $errors[] = 'Database connection failed: ' . htmlspecialchars($e->getMessage());
                }
            }
            break;

        case 3: // Site config
            $data['site_name'] = trim($_POST['site_name'] ?? 'ShortLink');
            $data['site_url']  = rtrim(trim($_POST['site_url'] ?? ''), '/');
            $data['site_path'] = '/' . trim($_POST['site_path'] ?? '', '/');
            if ($data['site_path'] !== '/') {
                $data['site_path'] .= '/';
            }
            $data['gsb_key']  = trim($_POST['gsb_key'] ?? '');
            if (!$data['site_url']) {
                $errors[] = 'Site URL is required.';
            }
            break;

        case 4: // Admin account
            $data['admin_user']  = trim($_POST['admin_user'] ?? '');
            $data['admin_email'] = trim($_POST['admin_email'] ?? '');
            $data['admin_pass']  = $_POST['admin_pass'] ?? '';
            $data['admin_pass2'] = $_POST['admin_pass2'] ?? '';

            if (!$data['admin_user'] || strlen($data['admin_user']) < 3) {
                $errors[] = 'Username must be at least 3 characters.';
            }
            if (!filter_var($data['admin_email'], FILTER_VALIDATE_EMAIL)) {
                $errors[] = 'Please enter a valid email address.';
            }
            if (strlen($data['admin_pass']) < 8) {
                $errors[] = 'Password must be at least 8 characters.';
            }
            if ($data['admin_pass'] !== $data['admin_pass2']) {
                $errors[] = 'Passwords do not match.';
            }
            break;

        case 5: // Run installation
            $installErrors = runInstallation($data);
            if (empty($installErrors)) {
                $_SESSION['install_data'] = [];
                file_put_contents($lockFile, date('Y-m-d H:i:s'));
                header('Location: ?step=6');
                exit;
            } else {
                $errors = $installErrors;
                $step   = 4; // Go back to admin setup
            }
            break;
    }

    if (empty($errors)) {
        $_SESSION['install_data'] = $data;
        header('Location: ?step=' . ($step + 1));
        exit;
    }
    // On error, stay on same step
}

// Generate CSRF
if (empty($_SESSION['install_csrf'])) {
    $_SESSION['install_csrf'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['install_csrf'];

// ─── Installation logic ───────────────────────────────────────────────────────

function runInstallation(array $data): array {
    $errors = [];

    // Connect to database
    try {
        $pdo = new PDO(
            'mysql:host=' . $data['db_host'] . ';port=' . $data['db_port'] . ';dbname=' . $data['db_name'] . ';charset=utf8mb4',
            $data['db_user'], $data['db_pass'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
        );
    } catch (PDOException $e) {
        return ['Database connection failed: ' . $e->getMessage()];
    }

    // Create tables
    $sql = <<<SQL
CREATE TABLE IF NOT EXISTS `users` (
    `id`            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `username`      VARCHAR(50) NOT NULL UNIQUE,
    `email`         VARCHAR(100) NOT NULL UNIQUE,
    `password_hash` VARCHAR(255) NOT NULL,
    `role`          ENUM('user','admin') NOT NULL DEFAULT 'user',
    `is_active`     TINYINT(1) NOT NULL DEFAULT 1,
    `created_at`    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `last_login`    DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `links` (
    `id`           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id`      INT UNSIGNED NOT NULL,
    `original_url` TEXT NOT NULL,
    `short_code`   VARCHAR(20) NOT NULL UNIQUE,
    `title`        VARCHAR(255) NULL,
    `clicks`       INT UNSIGNED NOT NULL DEFAULT 0,
    `is_active`    TINYINT(1) NOT NULL DEFAULT 1,
    `expires_at`   DATETIME NULL,
    `created_at`   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_short_code` (`short_code`),
    CONSTRAINT `fk_links_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `link_clicks` (
    `id`         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `link_id`    INT UNSIGNED NOT NULL,
    `ip_address` VARCHAR(45) NULL,
    `user_agent` VARCHAR(500) NULL,
    `referer`    VARCHAR(1000) NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_link_id` (`link_id`),
    CONSTRAINT `fk_clicks_link` FOREIGN KEY (`link_id`) REFERENCES `links`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `settings` (
    `key`        VARCHAR(100) NOT NULL PRIMARY KEY,
    `value`      TEXT NULL,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `phishing_cache` (
    `url_hash`    CHAR(64) NOT NULL PRIMARY KEY,
    `url`         TEXT NOT NULL,
    `is_phishing` TINYINT(1) NOT NULL DEFAULT 0,
    `checked_at`  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL;

    try {
        foreach (explode(';', $sql) as $query) {
            $query = trim($query);
            if ($query) {
                $pdo->exec($query);
            }
        }
    } catch (PDOException $e) {
        return ['Failed to create database tables: ' . $e->getMessage()];
    }

    // Insert default settings
    $defaults = [
        'site_name'              => $data['site_name'],
        'registration_enabled'   => '1',
        'max_links_per_user'     => '100',
        'openphish_enabled'      => '1',
        'openphish_last_update'  => '0',
        'default_link_expiry'    => '0',
    ];
    $stmt = $pdo->prepare('INSERT IGNORE INTO settings (`key`, value) VALUES (?, ?)');
    foreach ($defaults as $k => $v) {
        $stmt->execute([$k, $v]);
    }

    // Create admin user
    $passwordHash = password_hash($data['admin_pass'], PASSWORD_BCRYPT, ['cost' => 12]);
    try {
        $stmt = $pdo->prepare(
            'INSERT INTO users (username, email, password_hash, role) VALUES (?, ?, ?, \'admin\')'
        );
        $stmt->execute([$data['admin_user'], $data['admin_email'], $passwordHash]);
    } catch (PDOException $e) {
        return ['Failed to create admin account: ' . $e->getMessage()];
    }

    // Write config.php
    $gsbKey  = addslashes($data['gsb_key'] ?? '');
    $sitePath = addslashes($data['site_path']);
    $siteUrl  = addslashes($data['site_url']);
    $siteName = addslashes($data['site_name']);
    $dbHost   = addslashes($data['db_host']);
    $dbPort   = addslashes($data['db_port']);
    $dbName   = addslashes($data['db_name']);
    $dbUser   = addslashes($data['db_user']);
    $dbPass   = addslashes($data['db_pass']);

    $config = <<<PHP
<?php
define('DB_HOST', '{$dbHost}');
define('DB_PORT', '{$dbPort}');
define('DB_NAME', '{$dbName}');
define('DB_USER', '{$dbUser}');
define('DB_PASS', '{$dbPass}');
define('SITE_URL',  '{$siteUrl}');
define('SITE_NAME', '{$siteName}');
define('SITE_PATH', '{$sitePath}');
define('SAFE_BROWSING_API_KEY', '{$gsbKey}');
define('SHORTLINK_INSTALLED', true);
PHP;

    if (file_put_contents(__DIR__ . '/../config.php', $config) === false) {
        return ['Could not write config.php. Please check directory permissions.'];
    }

    return [];
}

// ─── Requirements check ───────────────────────────────────────────────────────

function checkRequirements(): array {
    $checks = [];
    $checks[] = ['PHP >= 7.4', version_compare(PHP_VERSION, '7.4.0', '>='), PHP_VERSION];
    $checks[] = ['PDO extension', extension_loaded('pdo'), extension_loaded('pdo') ? 'Enabled' : 'Missing'];
    $checks[] = ['PDO MySQL driver', extension_loaded('pdo_mysql'), extension_loaded('pdo_mysql') ? 'Enabled' : 'Missing'];
    $checks[] = ['JSON extension', extension_loaded('json'), extension_loaded('json') ? 'Enabled' : 'Missing'];
    $checks[] = ['OpenSSL extension', extension_loaded('openssl'), extension_loaded('openssl') ? 'Enabled' : 'Missing'];
    $checks[] = ['allow_url_fopen (for phishing feed)', ini_get('allow_url_fopen'), ini_get('allow_url_fopen') ? 'Enabled' : 'Disabled (phishing feed will not auto-update)'];
    $checks[] = ['config.php writable', is_writable(dirname(__DIR__)), is_writable(dirname(__DIR__)) ? 'Yes' : 'No — fix permissions'];
    return $checks;
}

function allRequirementsMet(array $checks): bool {
    foreach ($checks as $c) {
        if (in_array($c[0], ['PHP >= 7.4', 'PDO extension', 'PDO MySQL driver', 'JSON extension']) && !$c[1]) {
            return false;
        }
    }
    return true;
}

// ─── Auto-detect site URL ─────────────────────────────────────────────────────

function detectSiteUrl(): string {
    $proto = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host  = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $path  = rtrim(dirname(dirname($_SERVER['SCRIPT_NAME'])), '/\\');
    return $proto . '://' . $host . ($path ?: '');
}

function detectSitePath(): string {
    $path = rtrim(dirname(dirname($_SERVER['SCRIPT_NAME'])), '/\\');
    return ($path ?: '/') . '/';
}

// ─── Render helpers ───────────────────────────────────────────────────────────

function renderInstallerMessage(string $title, string $message, string $type = 'info'): string {
    return <<<HTML
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>{$title} – ShortLink Installer</title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
</head><body class="bg-light d-flex align-items-center justify-content-center" style="min-height:100vh">
<div class="card shadow p-4" style="max-width:500px;width:100%">
<h4 class="mb-3">{$title}</h4>
<div class="alert alert-{$type}">{$message}</div>
<a href="../" class="btn btn-primary">Go to Home</a>
</div></body></html>
HTML;
}

$requirements = ($step === 1) ? checkRequirements() : [];
$reqOk        = ($step === 1) ? allRequirementsMet($requirements) : true;

// Detect defaults for step 3
$detectedUrl  = detectSiteUrl();
$detectedPath = detectSitePath();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>ShortLink — Installer</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <style>
        body { background: linear-gradient(135deg, #4f46e5 0%, #7c3aed 100%); min-height: 100vh; }
        .installer-card { max-width: 680px; width: 100%; }
        .step-indicator .step { width: 36px; height: 36px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-weight: 600; font-size: 14px; }
        .step.active  { background: #4f46e5; color: #fff; }
        .step.done    { background: #22c55e; color: #fff; }
        .step.pending { background: #e5e7eb; color: #6b7280; }
        .step-line    { flex: 1; height: 3px; background: #e5e7eb; }
        .step-line.done { background: #22c55e; }
        .req-ok   { color: #22c55e; }
        .req-warn { color: #f59e0b; }
        .req-fail { color: #ef4444; }
    </style>
</head>
<body class="d-flex align-items-center justify-content-center py-5">
<div class="installer-card card shadow-lg border-0 rounded-4 overflow-hidden">
    <!-- Header -->
    <div class="p-4 text-white" style="background: linear-gradient(135deg, #4f46e5, #7c3aed)">
        <div class="d-flex align-items-center gap-3">
            <i class="bi bi-link-45deg fs-1"></i>
            <div>
                <h2 class="mb-0 fw-bold">ShortLink</h2>
                <small class="opacity-75">Installation Wizard</small>
            </div>
        </div>
    </div>

    <!-- Step indicator -->
    <?php if ($step < 6): ?>
    <div class="px-4 pt-3 pb-0">
        <div class="d-flex align-items-center step-indicator gap-1">
            <?php
            $steps = ['Requirements', 'Database', 'Site Config', 'Admin Account', 'Install'];
            for ($i = 1; $i <= 5; $i++):
                $class = $i < $step ? 'done' : ($i === $step ? 'active' : 'pending');
                $icon  = $i < $step ? '<i class="bi bi-check-lg"></i>' : $i;
            ?>
            <div class="step <?= $class ?>"><?= $icon ?></div>
            <?php if ($i < 5): ?>
            <div class="step-line <?= $i < $step ? 'done' : '' ?>"></div>
            <?php endif; ?>
            <?php endfor; ?>
        </div>
        <div class="d-flex justify-content-between mt-1 mb-2" style="font-size:11px;color:#6b7280">
            <?php foreach ($steps as $label): ?>
            <span style="flex:1;text-align:center"><?= $label ?></span>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>

    <div class="p-4">
        <!-- Errors -->
        <?php if ($errors): ?>
        <div class="alert alert-danger">
            <strong><i class="bi bi-exclamation-triangle-fill me-1"></i>Please fix the following:</strong>
            <ul class="mb-0 mt-1">
                <?php foreach ($errors as $e): ?>
                <li><?= htmlspecialchars($e) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
        <?php endif; ?>

        <?php if ($step === 1): /* ─── Step 1: Requirements ─── */ ?>
        <h4 class="mb-1">System Requirements</h4>
        <p class="text-muted mb-3">Checking your server configuration…</p>
        <div class="list-group mb-4">
            <?php foreach ($requirements as [$label, $ok, $detail]): ?>
            <div class="list-group-item d-flex justify-content-between align-items-center">
                <span><?= htmlspecialchars($label) ?></span>
                <span class="<?= $ok ? 'req-ok' : ($ok === '0' || $ok === false ? 'req-fail' : 'req-warn') ?>">
                    <i class="bi bi-<?= $ok ? 'check-circle-fill' : 'x-circle-fill' ?> me-1"></i>
                    <?= htmlspecialchars($detail) ?>
                </span>
            </div>
            <?php endforeach; ?>
        </div>
        <?php if ($reqOk): ?>
        <a href="?step=2" class="btn btn-primary w-100"><i class="bi bi-arrow-right me-1"></i>Continue</a>
        <?php else: ?>
        <div class="alert alert-danger">Some required components are missing. Please fix them before continuing.</div>
        <a href="?step=1" class="btn btn-outline-secondary w-100">Recheck Requirements</a>
        <?php endif; ?>

        <?php elseif ($step === 2): /* ─── Step 2: Database ─── */ ?>
        <h4 class="mb-1">Database Configuration</h4>
        <p class="text-muted mb-3">Enter your MySQL database credentials.</p>
        <form method="post" action="?step=2">
            <input type="hidden" name="csrf" value="<?= $csrf ?>">
            <div class="row g-3">
                <div class="col-md-8">
                    <label class="form-label fw-semibold">Database Host</label>
                    <input type="text" name="db_host" class="form-control" value="<?= h($data['db_host'] ?? 'localhost') ?>" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-semibold">Port</label>
                    <input type="number" name="db_port" class="form-control" value="<?= h($data['db_port'] ?? '3306') ?>" required>
                </div>
                <div class="col-12">
                    <label class="form-label fw-semibold">Database Name</label>
                    <input type="text" name="db_name" class="form-control" value="<?= h($data['db_name'] ?? '') ?>" placeholder="shortlink_db" required>
                    <div class="form-text">The database will be created if it doesn't exist.</div>
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Database Username</label>
                    <input type="text" name="db_user" class="form-control" value="<?= h($data['db_user'] ?? '') ?>" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Database Password</label>
                    <input type="password" name="db_pass" class="form-control" value="">
                </div>
            </div>
            <button type="submit" class="btn btn-primary w-100 mt-4"><i class="bi bi-arrow-right me-1"></i>Test & Continue</button>
        </form>

        <?php elseif ($step === 3): /* ─── Step 3: Site Config ─── */ ?>
        <h4 class="mb-1">Site Configuration</h4>
        <p class="text-muted mb-3">Configure your ShortLink instance.</p>
        <form method="post" action="?step=3">
            <input type="hidden" name="csrf" value="<?= $csrf ?>">
            <div class="mb-3">
                <label class="form-label fw-semibold">Site Name</label>
                <input type="text" name="site_name" class="form-control" value="<?= h($data['site_name'] ?? 'ShortLink') ?>" required>
            </div>
            <div class="mb-3">
                <label class="form-label fw-semibold">Site URL <small class="text-muted">(no trailing slash)</small></label>
                <input type="url" name="site_url" class="form-control" value="<?= h($data['site_url'] ?? $detectedUrl) ?>" required>
                <div class="form-text">e.g. <code>https://example.com</code> or <code>https://example.com/shortlink</code></div>
            </div>
            <div class="mb-3">
                <label class="form-label fw-semibold">Site Path</label>
                <input type="text" name="site_path" class="form-control" value="<?= h($data['site_path'] ?? $detectedPath) ?>" required>
                <div class="form-text">Use <code>/</code> if installed at root, or <code>/shortlink/</code> for a subdirectory.</div>
            </div>
            <div class="mb-3">
                <label class="form-label fw-semibold">Google Safe Browsing API Key <span class="badge bg-secondary">Optional</span></label>
                <input type="text" name="gsb_key" class="form-control" value="<?= h($data['gsb_key'] ?? '') ?>" placeholder="Leave blank to disable">
                <div class="form-text">Enhances phishing detection. <a href="https://developers.google.com/safe-browsing/v4/get-started" target="_blank">Get a free key <i class="bi bi-box-arrow-up-right"></i></a></div>
            </div>
            <button type="submit" class="btn btn-primary w-100 mt-2"><i class="bi bi-arrow-right me-1"></i>Continue</button>
        </form>

        <?php elseif ($step === 4): /* ─── Step 4: Admin Account ─── */ ?>
        <h4 class="mb-1">Admin Account</h4>
        <p class="text-muted mb-3">Create your administrator account.</p>
        <form method="post" action="?step=4">
            <input type="hidden" name="csrf" value="<?= $csrf ?>">
            <div class="mb-3">
                <label class="form-label fw-semibold">Admin Username</label>
                <input type="text" name="admin_user" class="form-control" value="<?= h($data['admin_user'] ?? '') ?>" minlength="3" maxlength="50" required>
            </div>
            <div class="mb-3">
                <label class="form-label fw-semibold">Admin Email</label>
                <input type="email" name="admin_email" class="form-control" value="<?= h($data['admin_email'] ?? '') ?>" required>
            </div>
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Password</label>
                    <input type="password" name="admin_pass" class="form-control" minlength="8" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Confirm Password</label>
                    <input type="password" name="admin_pass2" class="form-control" minlength="8" required>
                </div>
            </div>
            <div class="alert alert-info mt-3 mb-0 d-flex gap-2">
                <i class="bi bi-shield-lock-fill mt-1"></i>
                <div>Password must be at least 8 characters. <strong>Store it securely</strong> — there is no password reset feature in the installer.</div>
            </div>
            <button type="submit" class="btn btn-primary w-100 mt-3"><i class="bi bi-arrow-right me-1"></i>Continue</button>
        </form>

        <?php elseif ($step === 5): /* ─── Step 5: Install ─── */ ?>
        <h4 class="mb-1">Ready to Install</h4>
        <p class="text-muted mb-3">Review your settings and click <strong>Install Now</strong>.</p>
        <table class="table table-sm table-bordered mb-4">
            <tr><td class="fw-semibold" style="width:40%">Database</td><td><?= h(($data['db_user'] ?? '?') . '@' . ($data['db_host'] ?? '?') . '/' . ($data['db_name'] ?? '?')) ?></td></tr>
            <tr><td class="fw-semibold">Site URL</td><td><?= h($data['site_url'] ?? '?') ?></td></tr>
            <tr><td class="fw-semibold">Site Name</td><td><?= h($data['site_name'] ?? '?') ?></td></tr>
            <tr><td class="fw-semibold">Admin User</td><td><?= h($data['admin_user'] ?? '?') ?></td></tr>
            <tr><td class="fw-semibold">Safe Browsing</td><td><?= !empty($data['gsb_key']) ? '<span class="text-success">Enabled</span>' : '<span class="text-muted">Disabled</span>' ?></td></tr>
        </table>
        <form method="post" action="?step=5">
            <input type="hidden" name="csrf" value="<?= $csrf ?>">
            <button type="submit" class="btn btn-success w-100 btn-lg">
                <i class="bi bi-rocket-takeoff me-2"></i>Install Now
            </button>
        </form>

        <?php elseif ($step === 6): /* ─── Step 6: Done ─── */ ?>
        <div class="text-center py-3">
            <div class="mb-3" style="font-size:64px">🎉</div>
            <h3 class="fw-bold mb-2">Installation Complete!</h3>
            <p class="text-muted mb-4">ShortLink has been successfully installed and configured.</p>
            <div class="alert alert-warning text-start">
                <i class="bi bi-shield-exclamation me-1"></i>
                <strong>Security:</strong> Please delete or rename the <code>install/</code> directory to prevent re-installation.
            </div>
            <div class="d-grid gap-2">
                <a href="../" class="btn btn-primary btn-lg"><i class="bi bi-house me-1"></i>Go to Home</a>
                <a href="../admin/login.php" class="btn btn-outline-dark"><i class="bi bi-shield-lock me-1"></i>Admin Panel</a>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php
function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }
