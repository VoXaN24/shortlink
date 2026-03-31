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

// Handle actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        csrfError();
    }
    $action = $_POST['action'] ?? '';
    $id     = (int)($_POST['link_id'] ?? 0);

    if ($id > 0) {
        switch ($action) {
            case 'toggle':
                $pdo->prepare('UPDATE links SET is_active = NOT is_active WHERE id = ?')->execute([$id]);
                flash('success', 'Link status updated.');
                break;
            case 'delete':
                $pdo->prepare('DELETE FROM links WHERE id = ?')->execute([$id]);
                flash('success', 'Link deleted.');
                break;
        }
    }
    redirect($sitePath . '/admin/links.php' . ($_SERVER['QUERY_STRING'] ? '?' . $_SERVER['QUERY_STRING'] : ''));
}

// Search & pagination
$search  = trim($_GET['q'] ?? '');
$page    = max(1, (int)($_GET['page'] ?? 1));
$perPage = 20;

$where  = $search ? 'WHERE l.original_url LIKE ? OR l.short_code LIKE ? OR l.title LIKE ? OR u.username LIKE ?' : '';
$params = $search ? array_fill(0, 4, '%' . $search . '%') : [];

$totalCount = $pdo->prepare("SELECT COUNT(*) FROM links l JOIN users u ON l.user_id = u.id $where");
$totalCount->execute($params);
$total = (int)$totalCount->fetchColumn();
$pager = paginate($total, $perPage, $page);

$stmt = $pdo->prepare(
    "SELECT l.id, l.short_code, l.original_url, l.title, l.clicks, l.is_active, l.expires_at, l.created_at,
            u.username
     FROM links l JOIN users u ON l.user_id = u.id
     $where
     ORDER BY l.created_at DESC
     LIMIT {$perPage} OFFSET {$pager['offset']}"
);
$stmt->execute($params);
$links = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>All Links — Admin | <?= h($siteName) ?></title>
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
                <h1><i class="bi bi-link-45deg me-2 text-primary"></i>All Links</h1>
            </div>
            <span class="badge bg-secondary"><?= number_format($total) ?> total</span>
        </div>
        <div class="admin-main">
            <?= renderFlashes() ?>

            <!-- Search -->
            <form method="get" class="mb-4">
                <div class="input-group" style="max-width:420px">
                    <span class="input-group-text"><i class="bi bi-search"></i></span>
                    <input type="text" name="q" class="form-control" placeholder="Search links, codes, users…" value="<?= h($search) ?>">
                    <button type="submit" class="btn btn-primary">Search</button>
                    <?php if ($search): ?>
                    <a href="<?= $sitePath ?>/admin/links.php" class="btn btn-outline-secondary">Clear</a>
                    <?php endif; ?>
                </div>
            </form>

            <div class="sl-card card">
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead><tr>
                                <th class="ps-3">Short Code</th>
                                <th>Title / URL</th>
                                <th>User</th>
                                <th>Clicks</th>
                                <th>Expires</th>
                                <th>Status</th>
                                <th>Created</th>
                                <th>Actions</th>
                            </tr></thead>
                            <tbody>
                                <?php foreach ($links as $l): ?>
                                <tr>
                                    <td class="ps-3">
                                        <span class="short-url-badge" data-copy="<?= h(getShortUrl($l['short_code'])) ?>">
                                            <i class="bi bi-clipboard me-1"></i><?= h($l['short_code']) ?>
                                        </span>
                                    </td>
                                    <td style="max-width:240px">
                                        <?php if ($l['title']): ?>
                                        <div class="fw-semibold text-truncate"><?= h($l['title']) ?></div>
                                        <?php endif; ?>
                                        <a href="<?= h($l['original_url']) ?>" target="_blank" class="text-truncate d-block text-muted small" style="max-width:240px" title="<?= h($l['original_url']) ?>">
                                            <?= h($l['original_url']) ?>
                                        </a>
                                    </td>
                                    <td><?= h($l['username']) ?></td>
                                    <td><strong><?= number_format($l['clicks']) ?></strong></td>
                                    <td class="text-muted small">
                                        <?= $l['expires_at'] ? h(date('Y-m-d', strtotime($l['expires_at']))) : '<span class="text-success">Never</span>' ?>
                                    </td>
                                    <td>
                                        <span class="badge <?= $l['is_active'] ? 'badge-active' : 'badge-inactive' ?>">
                                            <?= $l['is_active'] ? 'Active' : 'Inactive' ?>
                                        </span>
                                    </td>
                                    <td class="text-muted small"><?= timeAgo($l['created_at']) ?></td>
                                    <td>
                                        <div class="d-flex gap-1">
                                            <form method="post" class="d-inline">
                                                <?= csrfField() ?>
                                                <input type="hidden" name="link_id" value="<?= $l['id'] ?>">
                                                <input type="hidden" name="action" value="toggle">
                                                <button type="submit" class="btn btn-xs btn-outline-secondary" title="<?= $l['is_active'] ? 'Deactivate' : 'Activate' ?>">
                                                    <i class="bi bi-<?= $l['is_active'] ? 'pause' : 'play' ?>"></i>
                                                </button>
                                            </form>
                                            <form method="post" class="d-inline">
                                                <?= csrfField() ?>
                                                <input type="hidden" name="link_id" value="<?= $l['id'] ?>">
                                                <input type="hidden" name="action" value="delete">
                                                <button type="submit" class="btn btn-xs btn-outline-danger"
                                                        data-confirm="Delete this link permanently?">
                                                    <i class="bi bi-trash"></i>
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                                <?php if (!$links): ?>
                                <tr><td colspan="8" class="text-center text-muted py-5">
                                    <i class="bi bi-link-45deg fs-1 d-block mb-2 opacity-25"></i>
                                    <?= $search ? 'No links match your search.' : 'No links yet.' ?>
                                </td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Pagination -->
            <?php if ($pager['total_pages'] > 1): ?>
            <nav class="mt-3">
                <ul class="pagination justify-content-center">
                    <li class="page-item <?= !$pager['has_prev'] ? 'disabled' : '' ?>">
                        <a class="page-link" href="?page=<?= $pager['current'] - 1 ?>&q=<?= urlencode($search) ?>">
                            <i class="bi bi-chevron-left"></i>
                        </a>
                    </li>
                    <?php for ($p = max(1, $pager['current'] - 2); $p <= min($pager['total_pages'], $pager['current'] + 2); $p++): ?>
                    <li class="page-item <?= $p === $pager['current'] ? 'active' : '' ?>">
                        <a class="page-link" href="?page=<?= $p ?>&q=<?= urlencode($search) ?>"><?= $p ?></a>
                    </li>
                    <?php endfor; ?>
                    <li class="page-item <?= !$pager['has_next'] ? 'disabled' : '' ?>">
                        <a class="page-link" href="?page=<?= $pager['current'] + 1 ?>&q=<?= urlencode($search) ?>">
                            <i class="bi bi-chevron-right"></i>
                        </a>
                    </li>
                </ul>
            </nav>
            <?php endif; ?>

        </div>
    </div>
</div>
<style>.btn-xs{padding:.2rem .45rem;font-size:.75rem}</style>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= $sitePath ?>/assets/js/main.js"></script>
</body>
</html>
