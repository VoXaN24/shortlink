<?php
define('SHORTLINK_APP', true);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/phishing.php';
startSession();
requireLogin();

$sitePath = defined('SITE_PATH') ? rtrim(SITE_PATH, '/') : '';
$siteName = defined('SITE_NAME') ? SITE_NAME : 'ShortLink';
$userId   = currentUserId();

// ─── Handle POST actions ──────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        csrfError();
    }

    $action = $_POST['action'] ?? 'create';

    if ($action === 'create') {
        $rawUrl  = sanitizeUrl($_POST['url'] ?? '');
        $title   = trim($_POST['title'] ?? '');
        $custom  = trim($_POST['custom_code'] ?? '');
        $expiry  = trim($_POST['expires_at'] ?? '');

        $maxLinks = (int)getSetting($pdo, 'max_links_per_user', '0');
        if ($maxLinks > 0) {
            $cntStmt = $pdo->prepare('SELECT COUNT(*) FROM links WHERE user_id = ?');
            $cntStmt->execute([$userId]);
            $userCount = (int)$cntStmt->fetchColumn();
            if ($userCount >= $maxLinks) {
                flash('danger', "You have reached the maximum limit of {$maxLinks} links.");
                redirect($sitePath . '/user/dashboard.php');
            }
        }

        if (!isValidUrl($rawUrl)) {
            flash('danger', 'Please enter a valid URL (must start with http:// or https://).');
        } elseif (isPhishingUrl($rawUrl, $pdo)) {
            flash('danger', '<i class="bi bi-shield-exclamation me-1"></i><strong>Blocked:</strong> This URL has been flagged as phishing or malware by our security systems.');
        } else {
            // Custom code validation
            if ($custom) {
                if (!preg_match('/^[a-zA-Z0-9_-]{3,20}$/', $custom)) {
                    flash('danger', 'Custom alias must be 3–20 characters (letters, numbers, hyphens, underscores).');
                    redirect($sitePath . '/user/dashboard.php');
                }
                $stmt = $pdo->prepare('SELECT id FROM links WHERE short_code = ?');
                $stmt->execute([$custom]);
                if ($stmt->fetch()) {
                    flash('danger', 'This custom alias is already taken. Please choose another.');
                    redirect($sitePath . '/user/dashboard.php');
                }
                $code = $custom;
            } else {
                $code = uniqueShortCode($pdo);
            }

            $expiresAt = null;
            if ($expiry) {
                $ts = strtotime($expiry);
                if ($ts && $ts > time()) {
                    $expiresAt = date('Y-m-d H:i:s', $ts);
                }
            }

            $stmt = $pdo->prepare(
                'INSERT INTO links (user_id, original_url, short_code, title, expires_at) VALUES (?, ?, ?, ?, ?)'
            );
            $stmt->execute([$userId, $rawUrl, $code, $title ?: null, $expiresAt]);
            flash('success', '<i class="bi bi-check-circle me-1"></i>Link shortened! <strong data-copy="' . h(getShortUrl($code)) . '" class="cursor-pointer">' . h(getShortUrl($code)) . '</strong> <small>(click to copy)</small>');
        }
        redirect($sitePath . '/user/dashboard.php');
    }

    if ($action === 'toggle') {
        $id = (int)($_POST['link_id'] ?? 0);
        $pdo->prepare('UPDATE links SET is_active = NOT is_active WHERE id = ? AND user_id = ?')
            ->execute([$id, $userId]);
        flash('success', 'Link status updated.');
        redirect($sitePath . '/user/dashboard.php');
    }

    if ($action === 'delete') {
        $id = (int)($_POST['link_id'] ?? 0);
        $pdo->prepare('DELETE FROM links WHERE id = ? AND user_id = ?')->execute([$id, $userId]);
        flash('success', 'Link deleted.');
        redirect($sitePath . '/user/dashboard.php');
    }
}

// ─── User stats ───────────────────────────────────────────────────────────────
$s = $pdo->prepare('SELECT COUNT(*) FROM links WHERE user_id = ?');
$s->execute([$userId]);
$myLinkCount = (int)$s->fetchColumn();

$s = $pdo->prepare('SELECT COALESCE(SUM(clicks),0) FROM links WHERE user_id = ?');
$s->execute([$userId]);
$myClickCount = (int)$s->fetchColumn();

$s = $pdo->prepare('SELECT COUNT(*) FROM links WHERE user_id = ? AND is_active = 1');
$s->execute([$userId]);
$myActiveLinks = (int)$s->fetchColumn();

// ─── Pagination & listing ─────────────────────────────────────────────────────
$search  = trim($_GET['q'] ?? '');
$page    = max(1, (int)($_GET['page'] ?? 1));
$perPage = 15;

$where  = $search ? 'AND (original_url LIKE ? OR short_code LIKE ? OR title LIKE ?)' : '';
$params = array_merge([$userId], $search ? array_fill(0, 3, '%' . $search . '%') : []);

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM links WHERE user_id = ? $where");
$countStmt->execute($params);
$total = (int)$countStmt->fetchColumn();
$pager = paginate($total, $perPage, $page);

$stmt = $pdo->prepare(
    "SELECT id, short_code, original_url, title, clicks, is_active, expires_at, created_at
     FROM links
     WHERE user_id = ? $where
     ORDER BY created_at DESC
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
    <title>Dashboard — <?= h($siteName) ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="<?= $sitePath ?>/assets/css/style.css">
</head>
<body>

<!-- User Navbar -->
<nav class="navbar navbar-expand-lg user-navbar">
    <div class="container">
        <a class="navbar-brand d-flex align-items-center gap-2" href="<?= $sitePath ?>/">
            <i class="bi bi-link-45deg fs-4"></i><?= h($siteName) ?>
        </a>
        <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse" data-bs-target="#userNav">
            <i class="bi bi-list text-white fs-4"></i>
        </button>
        <div class="collapse navbar-collapse" id="userNav">
            <ul class="navbar-nav ms-auto align-items-center gap-2">
                <li class="nav-item">
                    <span class="nav-link">
                        <i class="bi bi-person-circle me-1"></i><?= h(currentUsername()) ?>
                    </span>
                </li>
                <?php if (isAdmin()): ?>
                <li class="nav-item">
                    <a class="btn btn-sm btn-outline-light" href="<?= $sitePath ?>/admin/dashboard.php">
                        <i class="bi bi-shield-lock me-1"></i>Admin
                    </a>
                </li>
                <?php endif; ?>
                <li class="nav-item">
                    <a class="btn btn-sm btn-outline-light" href="<?= $sitePath ?>/user/logout.php">
                        <i class="bi bi-box-arrow-right me-1"></i>Logout
                    </a>
                </li>
            </ul>
        </div>
    </div>
</nav>

<div class="user-main">
<div class="container">
    <?= renderFlashes() ?>

    <!-- Stats -->
    <div class="row g-3 mb-4">
        <div class="col-sm-4">
            <div class="stat-card">
                <div class="d-flex justify-content-between align-items-start">
                    <div><div class="stat-val"><?= number_format($myLinkCount) ?></div><div class="stat-lbl">My Links</div></div>
                    <div class="stat-icon bg-primary bg-opacity-10 text-primary"><i class="bi bi-link-45deg"></i></div>
                </div>
            </div>
        </div>
        <div class="col-sm-4">
            <div class="stat-card">
                <div class="d-flex justify-content-between align-items-start">
                    <div><div class="stat-val"><?= number_format($myClickCount) ?></div><div class="stat-lbl">Total Clicks</div></div>
                    <div class="stat-icon bg-warning bg-opacity-10 text-warning"><i class="bi bi-cursor-fill"></i></div>
                </div>
            </div>
        </div>
        <div class="col-sm-4">
            <div class="stat-card">
                <div class="d-flex justify-content-between align-items-start">
                    <div><div class="stat-val"><?= number_format($myActiveLinks) ?></div><div class="stat-lbl">Active Links</div></div>
                    <div class="stat-icon bg-success bg-opacity-10 text-success"><i class="bi bi-check-circle"></i></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Create link form -->
    <div class="sl-card card mb-4">
        <div class="card-header"><i class="bi bi-plus-circle me-2 text-primary"></i>Shorten a New Link</div>
        <div class="card-body">
            <form method="post" id="shortenForm">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="create">
                <div class="row g-3">
                    <div class="col-lg-6">
                        <label class="form-label fw-semibold">Destination URL <span class="text-danger">*</span></label>
                        <input type="url" name="url" id="urlInput" class="form-control"
                               placeholder="https://example.com/your-long-url…" required>
                    </div>
                    <div class="col-lg-6">
                        <label class="form-label fw-semibold">Title <span class="text-muted fw-normal">(optional)</span></label>
                        <input type="text" name="title" class="form-control" placeholder="My awesome link" maxlength="255">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Custom Alias <span class="text-muted fw-normal">(optional)</span></label>
                        <div class="input-group">
                            <span class="input-group-text text-muted" style="font-size:.85rem"><?= h(rtrim(SITE_URL, '/') . rtrim(SITE_PATH, '/')) ?>/</span>
                            <input type="text" name="custom_code" class="form-control"
                                   placeholder="my-alias" pattern="[a-zA-Z0-9_-]{3,20}" maxlength="20">
                        </div>
                        <div class="form-text">Leave blank for a random code.</div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Expiry Date <span class="text-muted fw-normal">(optional)</span></label>
                        <input type="datetime-local" name="expires_at" class="form-control"
                               min="<?= date('Y-m-d\TH:i', strtotime('+1 hour')) ?>">
                        <div class="form-text">Leave blank to never expire.</div>
                    </div>
                </div>
                <div class="mt-3 d-flex gap-2 align-items-center">
                    <button type="submit" class="btn btn-sl-gradient px-4">
                        <i class="bi bi-scissors me-2"></i>Shorten Link
                    </button>
                    <span class="text-muted small d-flex align-items-center gap-1">
                        <i class="bi bi-shield-check text-success"></i>URLs are scanned for phishing
                    </span>
                </div>
            </form>
        </div>
    </div>

    <!-- My links table -->
    <div class="sl-card card">
        <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
            <span><i class="bi bi-list-ul me-2 text-primary"></i>My Links</span>
            <form method="get" class="d-flex gap-2" style="max-width:280px">
                <input type="text" name="q" class="form-control form-control-sm" placeholder="Search…" value="<?= h($search) ?>">
                <button type="submit" class="btn btn-sm btn-outline-secondary"><i class="bi bi-search"></i></button>
                <?php if ($search): ?>
                <a href="<?= $sitePath ?>/user/dashboard.php" class="btn btn-sm btn-outline-secondary">✕</a>
                <?php endif; ?>
            </form>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead><tr>
                        <th class="ps-3">Short URL</th>
                        <th>Destination</th>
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
                                <div class="d-flex align-items-center gap-2">
                                    <span class="short-url-badge" data-copy="<?= h(getShortUrl($l['short_code'])) ?>">
                                        <i class="bi bi-clipboard me-1"></i><?= h($l['short_code']) ?>
                                    </span>
                                    <a href="<?= h(getShortUrl($l['short_code'])) ?>" target="_blank" class="text-muted small">
                                        <i class="bi bi-box-arrow-up-right"></i>
                                    </a>
                                </div>
                            </td>
                            <td style="max-width:260px">
                                <?php if ($l['title']): ?>
                                <div class="fw-semibold text-truncate" style="max-width:240px"><?= h($l['title']) ?></div>
                                <?php endif; ?>
                                <a href="<?= h($l['original_url']) ?>" target="_blank" class="text-muted small text-truncate d-block" style="max-width:240px" title="<?= h($l['original_url']) ?>">
                                    <?= h($l['original_url']) ?>
                                </a>
                            </td>
                            <td>
                                <span class="fw-bold"><?= number_format($l['clicks']) ?></span>
                            </td>
                            <td class="text-muted small">
                                <?= $l['expires_at']
                                    ? (strtotime($l['expires_at']) < time()
                                        ? '<span class="text-danger">Expired</span>'
                                        : h(date('M j, Y', strtotime($l['expires_at']))))
                                    : '<span class="text-success">Never</span>' ?>
                            </td>
                            <td>
                                <span class="badge <?= $l['is_active'] ? 'badge-active' : 'badge-inactive' ?>">
                                    <?= $l['is_active'] ? 'Active' : 'Inactive' ?>
                                </span>
                            </td>
                            <td class="text-muted small"><?= timeAgo($l['created_at']) ?></td>
                            <td>
                                <div class="d-flex gap-1">
                                    <form method="post">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="link_id" value="<?= $l['id'] ?>">
                                        <input type="hidden" name="action" value="toggle">
                                        <button type="submit" class="btn btn-xs btn-outline-secondary"
                                                title="<?= $l['is_active'] ? 'Deactivate' : 'Activate' ?>">
                                            <i class="bi bi-<?= $l['is_active'] ? 'pause-circle' : 'play-circle' ?>"></i>
                                        </button>
                                    </form>
                                    <form method="post">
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
                        <tr><td colspan="7" class="text-center py-5 text-muted">
                            <i class="bi bi-link-45deg fs-1 d-block mb-2 opacity-25"></i>
                            <?= $search ? 'No links match your search.' : 'You haven\'t created any links yet. Use the form above to get started!' ?>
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
                <a class="page-link" href="?page=<?= $pager['current'] - 1 ?>&q=<?= urlencode($search) ?>"><i class="bi bi-chevron-left"></i></a>
            </li>
            <?php for ($p = max(1, $pager['current'] - 2); $p <= min($pager['total_pages'], $pager['current'] + 2); $p++): ?>
            <li class="page-item <?= $p === $pager['current'] ? 'active' : '' ?>">
                <a class="page-link" href="?page=<?= $p ?>&q=<?= urlencode($search) ?>"><?= $p ?></a>
            </li>
            <?php endfor; ?>
            <li class="page-item <?= !$pager['has_next'] ? 'disabled' : '' ?>">
                <a class="page-link" href="?page=<?= $pager['current'] + 1 ?>&q=<?= urlencode($search) ?>"><i class="bi bi-chevron-right"></i></a>
            </li>
        </ul>
    </nav>
    <?php endif; ?>

</div><!-- /container -->
</div><!-- /user-main -->

<style>.btn-xs{padding:.2rem .45rem;font-size:.75rem}</style>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= $sitePath ?>/assets/js/main.js"></script>
</body>
</html>
