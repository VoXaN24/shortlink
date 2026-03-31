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

// Stats
$totalLinks  = (int)$pdo->query('SELECT COUNT(*) FROM links')->fetchColumn();
$totalClicks = (int)$pdo->query('SELECT COALESCE(SUM(clicks),0) FROM links')->fetchColumn();
$totalUsers  = (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
$activeLinks = (int)$pdo->query('SELECT COUNT(*) FROM links WHERE is_active = 1')->fetchColumn();

// Recent links
$recentLinks = $pdo->query(
    'SELECT l.id, l.short_code, l.original_url, l.title, l.clicks, l.is_active, l.created_at,
            u.username
     FROM links l
     JOIN users u ON l.user_id = u.id
     ORDER BY l.created_at DESC
     LIMIT 10'
)->fetchAll();

// Recent users
$recentUsers = $pdo->query(
    'SELECT id, username, email, role, is_active, created_at FROM users ORDER BY created_at DESC LIMIT 5'
)->fetchAll();

// Clicks over last 7 days (for chart)
$clicksByDay = $pdo->query(
    'SELECT DATE(created_at) AS day, COUNT(*) AS cnt
     FROM link_clicks
     WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
     GROUP BY day ORDER BY day ASC'
)->fetchAll();

$chartLabels = json_encode(array_column($clicksByDay, 'day'));
$chartData   = json_encode(array_column($clicksByDay, 'cnt'));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Dashboard — Admin | <?= h($siteName) ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="<?= $sitePath ?>/assets/css/style.css">
</head>
<body>
<div class="admin-wrapper">

    <?php include __DIR__ . '/partials/sidebar.php'; ?>

    <div class="admin-content">
        <!-- Top bar -->
        <div class="admin-topbar">
            <div class="d-flex align-items-center gap-3">
                <button class="btn btn-sm btn-outline-secondary d-lg-none" id="sidebarToggle">
                    <i class="bi bi-list"></i>
                </button>
                <h1><i class="bi bi-speedometer2 me-2 text-primary"></i>Dashboard</h1>
            </div>
            <div class="d-flex align-items-center gap-2">
                <span class="text-muted small">Welcome, <strong><?= h(currentUsername()) ?></strong></span>
                <a href="<?= $sitePath ?>/user/logout.php" class="btn btn-sm btn-outline-danger">
                    <i class="bi bi-box-arrow-right me-1"></i>Logout
                </a>
            </div>
        </div>

        <div class="admin-main">
            <?= renderFlashes() ?>

            <!-- Stat cards -->
            <div class="row g-4 mb-4">
                <?php
                $stats = [
                    ['Total Links',    $totalLinks,  'bi-link-45deg',   'bg-primary bg-opacity-10 text-primary'],
                    ['Active Links',   $activeLinks, 'bi-check-circle', 'bg-success bg-opacity-10 text-success'],
                    ['Total Clicks',   $totalClicks, 'bi-cursor-fill',  'bg-warning bg-opacity-10 text-warning'],
                    ['Registered Users',$totalUsers, 'bi-people-fill',  'bg-info bg-opacity-10 text-info'],
                ];
                foreach ($stats as [$label, $value, $icon, $iconClass]):
                ?>
                <div class="col-sm-6 col-xl-3">
                    <div class="stat-card">
                        <div class="d-flex justify-content-between align-items-start">
                            <div>
                                <div class="stat-val"><?= number_format($value) ?></div>
                                <div class="stat-lbl"><?= $label ?></div>
                            </div>
                            <div class="stat-icon <?= $iconClass ?>">
                                <i class="bi <?= $icon ?>"></i>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>

            <!-- Chart + Recent Users -->
            <div class="row g-4 mb-4">
                <div class="col-lg-8">
                    <div class="sl-card card">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <span><i class="bi bi-bar-chart me-2 text-primary"></i>Clicks — Last 7 Days</span>
                        </div>
                        <div class="card-body">
                            <canvas id="clickChart" height="100"></canvas>
                        </div>
                    </div>
                </div>
                <div class="col-lg-4">
                    <div class="sl-card card h-100">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <span><i class="bi bi-people me-2 text-primary"></i>Recent Users</span>
                            <a href="<?= $sitePath ?>/admin/users.php" class="btn btn-sm btn-outline-primary">View All</a>
                        </div>
                        <div class="card-body p-0">
                            <ul class="list-group list-group-flush">
                                <?php foreach ($recentUsers as $u): ?>
                                <li class="list-group-item d-flex justify-content-between align-items-center px-3">
                                    <div>
                                        <div class="fw-semibold"><?= h($u['username']) ?></div>
                                        <small class="text-muted"><?= h($u['email']) ?></small>
                                    </div>
                                    <span class="badge <?= $u['role'] === 'admin' ? 'badge-admin' : 'badge-user' ?>">
                                        <?= $u['role'] ?>
                                    </span>
                                </li>
                                <?php endforeach; ?>
                                <?php if (!$recentUsers): ?>
                                <li class="list-group-item text-muted text-center py-3">No users yet</li>
                                <?php endif; ?>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Recent Links table -->
            <div class="sl-card card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span><i class="bi bi-link-45deg me-2 text-primary"></i>Recent Links</span>
                    <a href="<?= $sitePath ?>/admin/links.php" class="btn btn-sm btn-outline-primary">View All</a>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead><tr>
                                <th class="ps-3">Short URL</th>
                                <th>Destination</th>
                                <th>User</th>
                                <th>Clicks</th>
                                <th>Status</th>
                                <th>Created</th>
                            </tr></thead>
                            <tbody>
                                <?php foreach ($recentLinks as $l): ?>
                                <tr>
                                    <td class="ps-3">
                                        <span class="short-url-badge" data-copy="<?= h(getShortUrl($l['short_code'])) ?>">
                                            <i class="bi bi-clipboard me-1"></i><?= h($l['short_code']) ?>
                                        </span>
                                    </td>
                                    <td style="max-width:220px">
                                        <a href="<?= h($l['original_url']) ?>" target="_blank" class="text-truncate d-block" style="max-width:220px" title="<?= h($l['original_url']) ?>">
                                            <?= h($l['title'] ?: $l['original_url']) ?>
                                        </a>
                                    </td>
                                    <td><?= h($l['username']) ?></td>
                                    <td><strong><?= number_format($l['clicks']) ?></strong></td>
                                    <td>
                                        <span class="badge <?= $l['is_active'] ? 'badge-active' : 'badge-inactive' ?>">
                                            <?= $l['is_active'] ? 'Active' : 'Inactive' ?>
                                        </span>
                                    </td>
                                    <td class="text-muted small"><?= timeAgo($l['created_at']) ?></td>
                                </tr>
                                <?php endforeach; ?>
                                <?php if (!$recentLinks): ?>
                                <tr><td colspan="6" class="text-center text-muted py-4">No links yet</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div><!-- /admin-main -->
    </div><!-- /admin-content -->
</div><!-- /admin-wrapper -->

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script src="<?= $sitePath ?>/assets/js/main.js"></script>
<script>
const ctx = document.getElementById('clickChart');
if (ctx) {
  new Chart(ctx, {
    type: 'bar',
    data: {
      labels: <?= $chartLabels ?>,
      datasets: [{
        label: 'Clicks',
        data: <?= $chartData ?>,
        backgroundColor: 'rgba(79,70,229,.7)',
        borderColor: '#4f46e5',
        borderWidth: 2,
        borderRadius: 6,
      }]
    },
    options: {
      responsive: true,
      plugins: { legend: { display: false } },
      scales: { y: { beginAtZero: true, ticks: { precision: 0 } } }
    }
  });
}
</script>
</body>
</html>
