<?php
define('SHORTLINK_APP', true);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth.php';
startSession();
requireAdmin();

$sitePath = defined('SITE_PATH') ? rtrim(SITE_PATH, '/') : '';
$siteName = defined('SITE_NAME') ? SITE_NAME : 'ShortLink';

$settingKeys = [
    'site_name'            => ['Site Name',                  'text',   'The display name of your ShortLink instance.'],
    'registration_enabled' => ['Allow New Registrations',    'toggle', 'When disabled, new users cannot register.'],
    'max_links_per_user'   => ['Max Links Per User',          'number', 'Maximum links a regular user can create (0 = unlimited).'],
    'openphish_enabled'    => ['Enable OpenPhish Protection', 'toggle', 'Check submitted URLs against the OpenPhish phishing database.'],
    'default_link_expiry'  => ['Default Link Expiry (days)',  'number', '0 = never expire. Users can override this per link.'],
];

// Handle form save
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        csrfError();
    }

    $action = $_POST['action'] ?? 'save_settings';

    if ($action === 'save_settings') {
        foreach ($settingKeys as $key => [$label, $type]) {
            $value = $_POST[$key] ?? '';
            if ($type === 'toggle') {
                $value = isset($_POST[$key]) ? '1' : '0';
            }
            setSetting($pdo, $key, trim($value));
        }
        flash('success', 'Settings saved successfully.');
    } elseif ($action === 'purge_phishing_cache') {
        $pdo->exec('TRUNCATE TABLE phishing_cache');
        setSetting($pdo, 'openphish_last_update', '0');
        @unlink(dirname(__DIR__) . '/data/phishing_feed.txt');
        @unlink(dirname(__DIR__) . '/data/phishing_domains.txt');
        flash('success', 'Phishing cache cleared. Feed will be re-downloaded on next URL check.');
    } elseif ($action === 'purge_click_history') {
        $days = max(1, (int)($_POST['purge_days'] ?? 90));
        $pdo->prepare('DELETE FROM link_clicks WHERE created_at < DATE_SUB(NOW(), INTERVAL ? DAY)')
            ->execute([$days]);
        flash('success', 'Click history older than ' . $days . ' days has been purged.');
    }

    redirect($sitePath . '/admin/settings.php');
}

// Load current settings
$settings = [];
foreach ($settingKeys as $key => $_) {
    $settings[$key] = getSetting($pdo, $key, '');
}

// Stats
$cacheCount   = (int)$pdo->query('SELECT COUNT(*) FROM phishing_cache')->fetchColumn();
$lastUpdate   = getSetting($pdo, 'openphish_last_update', '0');
$domainCount  = 0;
$domainFile   = dirname(__DIR__) . '/data/phishing_domains.txt';
if (file_exists($domainFile)) {
    $domainCount = substr_count(file_get_contents($domainFile), "\n") + 1;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Settings — Admin | <?= h($siteName) ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="<?= $sitePath ?>/assets/css/style.css">
</head>
<body>
<div class="admin-wrapper">
    <?php include __DIR__ . '/partials/sidebar.php'; ?>
    <div class="admin-content">
        <div class="admin-topbar">
            <div class="d-flex align-items-center gap-3">
                <button class="btn btn-sm btn-outline-secondary d-lg-none" id="sidebarToggle"><i class="bi bi-list"></i></button>
                <h1><i class="bi bi-gear me-2 text-primary"></i>Settings</h1>
            </div>
        </div>
        <div class="admin-main">
            <?= renderFlashes() ?>

            <div class="row g-4">
                <!-- General settings -->
                <div class="col-lg-8">
                    <div class="sl-card card mb-4">
                        <div class="card-header"><i class="bi bi-sliders me-2 text-primary"></i>General Settings</div>
                        <div class="card-body">
                            <form method="post">
                                <?= csrfField() ?>
                                <input type="hidden" name="action" value="save_settings">
                                <?php foreach ($settingKeys as $key => [$label, $type, $desc]): ?>
                                <div class="mb-3">
                                    <?php if ($type === 'toggle'): ?>
                                    <div class="form-check form-switch">
                                        <input class="form-check-input" type="checkbox" name="<?= $key ?>" id="<?= $key ?>"
                                               <?= ($settings[$key] ?? '1') === '1' ? 'checked' : '' ?> role="switch">
                                        <label class="form-check-label fw-semibold" for="<?= $key ?>"><?= h($label) ?></label>
                                    </div>
                                    <?php else: ?>
                                    <label class="form-label fw-semibold" for="<?= $key ?>"><?= h($label) ?></label>
                                    <input type="<?= $type ?>" name="<?= $key ?>" id="<?= $key ?>" class="form-control"
                                           value="<?= h($settings[$key] ?? '') ?>"
                                           <?= $type === 'number' ? 'min="0"' : '' ?>>
                                    <?php endif; ?>
                                    <div class="form-text"><?= h($desc) ?></div>
                                </div>
                                <?php endforeach; ?>
                                <button type="submit" class="btn btn-primary">
                                    <i class="bi bi-save me-2"></i>Save Settings
                                </button>
                            </form>
                        </div>
                    </div>

                    <!-- Maintenance -->
                    <div class="sl-card card">
                        <div class="card-header"><i class="bi bi-tools me-2 text-warning"></i>Maintenance</div>
                        <div class="card-body">
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <div class="border rounded p-3">
                                        <h6 class="fw-bold"><i class="bi bi-shield-x me-1 text-danger"></i>Phishing Cache</h6>
                                        <p class="text-muted small mb-2">Cached URL checks: <strong><?= number_format($cacheCount) ?></strong></p>
                                        <form method="post">
                                            <?= csrfField() ?>
                                            <input type="hidden" name="action" value="purge_phishing_cache">
                                            <button type="submit" class="btn btn-sm btn-outline-danger"
                                                    data-confirm="Clear phishing cache? The feed will be re-downloaded on next check.">
                                                <i class="bi bi-trash me-1"></i>Clear Cache
                                            </button>
                                        </form>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="border rounded p-3">
                                        <h6 class="fw-bold"><i class="bi bi-clock-history me-1 text-info"></i>Click History</h6>
                                        <p class="text-muted small mb-2">Purge old click records to save space.</p>
                                        <form method="post" class="d-flex gap-2 align-items-center">
                                            <?= csrfField() ?>
                                            <input type="hidden" name="action" value="purge_click_history">
                                            <select name="purge_days" class="form-select form-select-sm" style="width:auto">
                                                <option value="30">30 days</option>
                                                <option value="60">60 days</option>
                                                <option value="90" selected>90 days</option>
                                                <option value="180">180 days</option>
                                                <option value="365">1 year</option>
                                            </select>
                                            <button type="submit" class="btn btn-sm btn-outline-secondary"
                                                    data-confirm="Purge click history older than selected period?">
                                                <i class="bi bi-trash me-1"></i>Purge
                                            </button>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Info sidebar -->
                <div class="col-lg-4">
                    <!-- Anti-phishing status -->
                    <div class="sl-card card mb-4">
                        <div class="card-header"><i class="bi bi-shield-check me-2 text-success"></i>Anti-Phishing Status</div>
                        <div class="card-body">
                            <ul class="list-unstyled mb-0">
                                <li class="mb-2 d-flex justify-content-between">
                                    <span class="text-muted">OpenPhish</span>
                                    <span class="badge <?= ($settings['openphish_enabled'] ?? '1') === '1' ? 'bg-success' : 'bg-secondary' ?>">
                                        <?= ($settings['openphish_enabled'] ?? '1') === '1' ? 'Enabled' : 'Disabled' ?>
                                    </span>
                                </li>
                                <li class="mb-2 d-flex justify-content-between">
                                    <span class="text-muted">Phishing Domains</span>
                                    <strong><?= number_format($domainCount) ?></strong>
                                </li>
                                <li class="mb-2 d-flex justify-content-between">
                                    <span class="text-muted">Last Updated</span>
                                    <span class="small"><?= $lastUpdate && $lastUpdate !== '0' ? date('M j, g:i A', (int)$lastUpdate) : 'Never' ?></span>
                                </li>
                                <li class="d-flex justify-content-between">
                                    <span class="text-muted">Safe Browsing API</span>
                                    <span class="badge <?= (defined('SAFE_BROWSING_API_KEY') && SAFE_BROWSING_API_KEY) ? 'bg-success' : 'bg-secondary' ?>">
                                        <?= (defined('SAFE_BROWSING_API_KEY') && SAFE_BROWSING_API_KEY) ? 'Enabled' : 'Disabled' ?>
                                    </span>
                                </li>
                            </ul>
                            <hr>
                            <p class="text-muted small mb-0">
                                <i class="bi bi-info-circle me-1"></i>
                                The OpenPhish feed is refreshed every 6 hours automatically. Configure the Google Safe Browsing API key in <code>config.php</code>.
                            </p>
                        </div>
                    </div>

                    <!-- System info -->
                    <div class="sl-card card">
                        <div class="card-header"><i class="bi bi-info-circle me-2 text-info"></i>System Info</div>
                        <div class="card-body">
                            <ul class="list-unstyled mb-0">
                                <li class="mb-1 d-flex justify-content-between">
                                    <span class="text-muted">PHP Version</span>
                                    <strong><?= PHP_VERSION ?></strong>
                                </li>
                                <li class="mb-1 d-flex justify-content-between">
                                    <span class="text-muted">Site URL</span>
                                    <a href="<?= h(SITE_URL) ?>" target="_blank" class="small"><?= h(SITE_URL) ?></a>
                                </li>
                                <li class="d-flex justify-content-between">
                                    <span class="text-muted">Site Path</span>
                                    <code><?= h(SITE_PATH) ?></code>
                                </li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= $sitePath ?>/assets/js/main.js"></script>
</body>
</html>
