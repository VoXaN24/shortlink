<?php
define('SHORTLINK_APP', true);

define('SHORTLINK_APP', true);

// Redirect to installer if not configured
if (!file_exists(__DIR__ . '/config.php')) {
    header('Location: install/');
    exit;
}

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/phishing.php';

startSession();

$siteName = defined('SITE_NAME') ? SITE_NAME : 'ShortLink';
$sitePath = defined('SITE_PATH') ? rtrim(SITE_PATH, '/') : '';

// Handle quick-shorten from landing page (requires login)
$shortenError   = '';
$shortenSuccess = '';
$shortenedUrl   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['shorten_url'])) {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        $shortenError = 'Invalid request. Please try again.';
    } elseif (!isLoggedIn()) {
        flash('info', 'Please log in or create a free account to shorten links.');
        redirect($sitePath . '/user/login.php');
    } else {
        $rawUrl = sanitizeUrl($_POST['shorten_url'] ?? '');
        if (!isValidUrl($rawUrl)) {
            $shortenError = 'Please enter a valid URL (starting with http:// or https://).';
        } elseif (isPhishingUrl($rawUrl, $pdo)) {
            $shortenError = 'This URL has been flagged as potentially dangerous (phishing/malware) and cannot be shortened.';
        } else {
            $code  = uniqueShortCode($pdo);
            $title = $_POST['title'] ?? '';
            $stmt  = $pdo->prepare('INSERT INTO links (user_id, original_url, short_code, title) VALUES (?, ?, ?, ?)');
            $stmt->execute([currentUserId(), $rawUrl, $code, $title ?: null]);
            $shortenedUrl   = getShortUrl($code);
            $shortenSuccess = 'Your link has been shortened!';
        }
    }
}

// Fetch stats for homepage
$totalLinks = $pdo->query('SELECT COUNT(*) FROM links WHERE is_active = 1')->fetchColumn();
$totalClicks = $pdo->query('SELECT COALESCE(SUM(clicks), 0) FROM links')->fetchColumn();
$totalUsers  = $pdo->query('SELECT COUNT(*) FROM users WHERE is_active = 1')->fetchColumn();

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="<?= h($siteName) ?> — Fast, secure, and free link shortener with anti-phishing protection.">
    <title><?= h($siteName) ?> — Shorten Links Instantly</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="<?= $sitePath ?>/assets/css/style.css">
</head>
<body>

<!-- Navigation -->
<nav class="navbar navbar-expand-lg sl-navbar sticky-top">
    <div class="container">
        <a class="navbar-brand d-flex align-items-center gap-2" href="<?= $sitePath ?>/">
            <i class="bi bi-link-45deg text-primary fs-4"></i>
            <?= h($siteName) ?>
        </a>
        <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse" data-bs-target="#nav">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="nav">
            <ul class="navbar-nav ms-auto align-items-center gap-2">
                <li class="nav-item"><a class="nav-link" href="#features">Features</a></li>
                <li class="nav-item"><a class="nav-link" href="#how-it-works">How It Works</a></li>
                <?php if (isLoggedIn()): ?>
                    <?php if (isAdmin()): ?>
                    <li class="nav-item"><a class="btn btn-sm btn-outline-primary" href="<?= $sitePath ?>/admin/dashboard.php"><i class="bi bi-shield-lock me-1"></i>Admin Panel</a></li>
                    <?php else: ?>
                    <li class="nav-item"><a class="btn btn-sm btn-primary" href="<?= $sitePath ?>/user/dashboard.php"><i class="bi bi-speedometer2 me-1"></i>Dashboard</a></li>
                    <?php endif; ?>
                    <li class="nav-item"><a class="btn btn-sm btn-outline-secondary" href="<?= $sitePath ?>/user/logout.php">Logout</a></li>
                <?php else: ?>
                    <li class="nav-item"><a class="btn btn-sm btn-outline-primary" href="<?= $sitePath ?>/user/login.php">Log In</a></li>
                    <li class="nav-item"><a class="btn btn-sm btn-primary" href="<?= $sitePath ?>/user/register.php">Sign Up Free</a></li>
                <?php endif; ?>
            </ul>
        </div>
    </div>
</nav>

<!-- Hero Section -->
<section class="hero d-flex align-items-center">
    <div class="container py-5 position-relative" style="z-index:1">
        <div class="row align-items-center g-5">
            <div class="col-lg-6 text-white">
                <div class="mb-3">
                    <span class="badge" style="background:rgba(255,255,255,.2);color:#fff;border-radius:999px;padding:.35rem .85rem">
                        <i class="bi bi-shield-check me-1"></i>Anti-Phishing Protected
                    </span>
                </div>
                <h1 class="hero-title mb-3">
                    Shorten Links.<br>
                    <span style="color:#c4b5fd">Stay Safe.</span>
                </h1>
                <p class="hero-subtitle mb-4">
                    Create short, shareable links in seconds. Every URL is automatically scanned against phishing databases to keep your audience safe.
                </p>
                <div class="d-flex gap-3 flex-wrap">
                    <a href="<?= $sitePath ?>/user/register.php" class="btn btn-lg btn-shorten px-4">
                        <i class="bi bi-rocket-takeoff me-2"></i>Get Started Free
                    </a>
                    <a href="#features" class="btn btn-lg" style="color:#fff;border:2px solid rgba(255,255,255,.4);border-radius:.75rem">
                        <i class="bi bi-play-circle me-2"></i>Learn More
                    </a>
                </div>
            </div>

            <div class="col-lg-6">
                <div class="shortener-box">
                    <?php if ($shortenError): ?>
                    <div class="alert alert-danger py-2 mb-3">
                        <i class="bi bi-exclamation-triangle me-1"></i><?= h($shortenError) ?>
                    </div>
                    <?php endif; ?>
                    <?php if ($shortenSuccess && $shortenedUrl): ?>
                    <div class="alert alert-success py-2 mb-3">
                        <i class="bi bi-check-circle me-1"></i><?= h($shortenSuccess) ?>
                    </div>
                    <div class="d-flex gap-2 mb-3">
                        <div class="flex-grow-1 bg-white rounded p-2 text-truncate" style="font-family:monospace;border:2px solid #22c55e">
                            <?= h($shortenedUrl) ?>
                        </div>
                        <button class="btn btn-success" data-copy="<?= h($shortenedUrl) ?>">
                            <i class="bi bi-clipboard"></i>
                        </button>
                    </div>
                    <?php endif; ?>
                    <form method="post" id="shortenForm">
                        <?= csrfField() ?>
                        <div class="mb-3">
                            <label class="form-label text-white fw-semibold">Paste your long URL</label>
                            <input type="url" name="shorten_url" id="urlInput" class="form-control form-control-lg"
                                   placeholder="https://example.com/very-long-url..." required
                                   value="<?= h($_POST['shorten_url'] ?? '') ?>">
                            <div class="invalid-feedback">Please enter a valid URL.</div>
                        </div>
                        <div class="mb-3">
                            <input type="text" name="title" class="form-control" placeholder="Custom title (optional)" maxlength="255">
                        </div>
                        <button type="submit" class="btn btn-shorten w-100 btn-lg">
                            <i class="bi bi-scissors me-2"></i>Shorten Link
                        </button>
                        <?php if (!isLoggedIn()): ?>
                        <p class="text-center mt-2 mb-0" style="color:rgba(255,255,255,.7);font-size:.85rem">
                            <a href="<?= $sitePath ?>/user/login.php" style="color:#c4b5fd">Log in</a> or
                            <a href="<?= $sitePath ?>/user/register.php" style="color:#c4b5fd">register</a> to track and manage your links.
                        </p>
                        <?php endif; ?>
                    </form>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Stats Bar -->
<section class="stats-bar py-4">
    <div class="container">
        <div class="row g-4 text-center">
            <div class="col-4 stat-item">
                <div class="stat-number"><?= number_format((int)$totalLinks) ?>+</div>
                <div class="stat-label">Links Created</div>
            </div>
            <div class="col-4 stat-item">
                <div class="stat-number"><?= number_format((int)$totalClicks) ?>+</div>
                <div class="stat-label">Total Clicks</div>
            </div>
            <div class="col-4 stat-item">
                <div class="stat-number"><?= number_format((int)$totalUsers) ?>+</div>
                <div class="stat-label">Users</div>
            </div>
        </div>
    </div>
</section>

<!-- Features Section -->
<section id="features" class="py-6" style="padding:4rem 0;background:#fff">
    <div class="container">
        <div class="text-center mb-5">
            <h2 class="fw-bold fs-1">Everything You Need</h2>
            <p class="text-muted fs-5">Powerful link management with security built in</p>
        </div>
        <div class="row g-4">
            <?php
            $features = [
                ['bi-shield-check',     'Anti-Phishing',        'Every URL is checked against the OpenPhish community database before shortening. Dangerous links are blocked automatically.'],
                ['bi-lightning-charge', 'Lightning Fast',       'Redirects happen in milliseconds. Our optimized database ensures your audience gets to their destination instantly.'],
                ['bi-bar-chart-line',   'Click Analytics',      'Track every click with detailed analytics including time, referrer data, and more. Understand your link performance.'],
                ['bi-person-check',     'User Accounts',        'Create a free account to manage all your links in one place, set expiry dates, and view click statistics.'],
                ['bi-gear',             'Admin Control',        'Full admin panel to manage users, monitor all links, configure settings, and maintain your instance.'],
                ['bi-clock-history',    'Link Expiry',          'Set custom expiry dates on your links. Expired links automatically deactivate, keeping your content controlled.'],
            ];
            foreach ($features as [$icon, $title, $desc]):
            ?>
            <div class="col-md-6 col-lg-4">
                <div class="feature-card card p-4 h-100">
                    <div class="feature-icon mb-3">
                        <i class="bi <?= $icon ?>"></i>
                    </div>
                    <h5 class="fw-bold"><?= $title ?></h5>
                    <p class="text-muted mb-0"><?= $desc ?></p>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- How It Works -->
<section id="how-it-works" style="padding:4rem 0;background:#f8fafc">
    <div class="container">
        <div class="text-center mb-5">
            <h2 class="fw-bold fs-1">How It Works</h2>
            <p class="text-muted fs-5">Three simple steps to shorter, safer links</p>
        </div>
        <div class="row g-4 justify-content-center">
            <?php
            $steps = [
                ['1', 'bi-person-plus', 'Create an Account', 'Sign up for free in seconds. No credit card required.'],
                ['2', 'bi-scissors',    'Paste Your URL',    'Enter any long URL. We\'ll scan it for safety and shorten it instantly.'],
                ['3', 'bi-share',       'Share & Track',     'Copy your short link and share it anywhere. Monitor clicks in real-time.'],
            ];
            foreach ($steps as [$n, $icon, $title, $desc]):
            ?>
            <div class="col-md-4 text-center">
                <div class="mb-3 position-relative d-inline-block">
                    <div style="width:72px;height:72px;background:linear-gradient(135deg,#4f46e5,#7c3aed);border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto">
                        <i class="bi <?= $icon ?> text-white fs-3"></i>
                    </div>
                    <span class="position-absolute top-0 end-0 badge rounded-pill" style="background:#22c55e;transform:translate(30%,-30%)"><?= $n ?></span>
                </div>
                <h5 class="fw-bold mt-2"><?= $title ?></h5>
                <p class="text-muted"><?= $desc ?></p>
            </div>
            <?php endforeach; ?>
        </div>
        <div class="text-center mt-4">
            <a href="<?= $sitePath ?>/user/register.php" class="btn btn-lg btn-sl-gradient px-5 py-3 rounded-pill">
                <i class="bi bi-rocket-takeoff me-2"></i>Start Shortening for Free
            </a>
        </div>
    </div>
</section>

<!-- Footer -->
<footer class="sl-footer">
    <div class="container">
        <div class="row g-4 mb-4">
            <div class="col-md-4">
                <div class="brand mb-2"><i class="bi bi-link-45deg me-1"></i><?= h($siteName) ?></div>
                <p class="mb-0" style="font-size:.9rem">Fast, secure, and free URL shortener with anti-phishing protection built in.</p>
            </div>
            <div class="col-md-2 offset-md-2">
                <div class="fw-bold text-white mb-2">Account</div>
                <ul class="list-unstyled mb-0">
                    <li><a href="<?= $sitePath ?>/user/login.php">Log In</a></li>
                    <li><a href="<?= $sitePath ?>/user/register.php">Register</a></li>
                    <li><a href="<?= $sitePath ?>/user/dashboard.php">Dashboard</a></li>
                </ul>
            </div>
            <div class="col-md-2">
                <div class="fw-bold text-white mb-2">Admin</div>
                <ul class="list-unstyled mb-0">
                    <li><a href="<?= $sitePath ?>/admin/login.php">Admin Panel</a></li>
                </ul>
            </div>
        </div>
        <hr style="border-color:rgba(255,255,255,.1)">
        <div class="text-center" style="font-size:.82rem">
            &copy; <?= date('Y') ?> <?= h($siteName) ?>. Built with <i class="bi bi-heart-fill text-danger"></i> &amp; PHP.
            <span class="ms-2"><i class="bi bi-shield-check text-success me-1"></i>Anti-phishing enabled</span>
        </div>
    </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= $sitePath ?>/assets/js/main.js"></script>
</body>
</html>
