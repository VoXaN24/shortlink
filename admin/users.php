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
    $id     = (int)($_POST['user_id'] ?? 0);

    if ($id > 0 && $id !== currentUserId()) { // Can't self-modify
        switch ($action) {
            case 'toggle_active':
                $pdo->prepare('UPDATE users SET is_active = NOT is_active WHERE id = ?')->execute([$id]);
                flash('success', 'User status updated.');
                break;
            case 'make_admin':
                $pdo->prepare("UPDATE users SET role = 'admin' WHERE id = ?")->execute([$id]);
                flash('success', 'User promoted to admin.');
                break;
            case 'make_user':
                $pdo->prepare("UPDATE users SET role = 'user' WHERE id = ?")->execute([$id]);
                flash('success', 'User role set to user.');
                break;
            case 'delete':
                $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$id]);
                flash('success', 'User deleted.');
                break;
            case 'reset_password':
                $newPass = bin2hex(random_bytes(8));
                $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
                    ->execute([hashPassword($newPass), $id]);
                flash('warning', 'Password reset to: <strong>' . h($newPass) . '</strong> — share this securely.');
                break;
        }
    } elseif ($id === currentUserId()) {
        flash('warning', 'You cannot modify your own account from here.');
    }
    redirect($sitePath . '/admin/users.php' . ($_SERVER['QUERY_STRING'] ? '?' . $_SERVER['QUERY_STRING'] : ''));
}

// Search & pagination
$search  = trim($_GET['q'] ?? '');
$page    = max(1, (int)($_GET['page'] ?? 1));
$perPage = 20;

$where  = $search ? 'WHERE username LIKE ? OR email LIKE ?' : '';
$params = $search ? ['%' . $search . '%', '%' . $search . '%'] : [];

$totalCount = $pdo->prepare("SELECT COUNT(*) FROM users $where");
$totalCount->execute($params);
$total = (int)$totalCount->fetchColumn();
$pager = paginate($total, $perPage, $page);

$stmt = $pdo->prepare(
    "SELECT u.id, u.username, u.email, u.role, u.is_active, u.created_at, u.last_login,
            COUNT(l.id) AS link_count
     FROM users u
     LEFT JOIN links l ON l.user_id = u.id
     $where
     GROUP BY u.id
     ORDER BY u.created_at DESC
     LIMIT {$perPage} OFFSET {$pager['offset']}"
);
$stmt->execute($params);
$users = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Users — Admin | <?= h($siteName) ?></title>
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
                <h1><i class="bi bi-people me-2 text-primary"></i>Users</h1>
            </div>
            <span class="badge bg-secondary"><?= number_format($total) ?> total</span>
        </div>
        <div class="admin-main">
            <?= renderFlashes() ?>

            <!-- Search -->
            <form method="get" class="mb-4">
                <div class="input-group" style="max-width:420px">
                    <span class="input-group-text"><i class="bi bi-search"></i></span>
                    <input type="text" name="q" class="form-control" placeholder="Search by username or email…" value="<?= h($search) ?>">
                    <button type="submit" class="btn btn-primary">Search</button>
                    <?php if ($search): ?>
                    <a href="<?= $sitePath ?>/admin/users.php" class="btn btn-outline-secondary">Clear</a>
                    <?php endif; ?>
                </div>
            </form>

            <div class="sl-card card">
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead><tr>
                                <th class="ps-3">User</th>
                                <th>Role</th>
                                <th>Links</th>
                                <th>Status</th>
                                <th>Joined</th>
                                <th>Last Login</th>
                                <th>Actions</th>
                            </tr></thead>
                            <tbody>
                                <?php foreach ($users as $u): ?>
                                <tr>
                                    <td class="ps-3">
                                        <div class="fw-semibold"><?= h($u['username']) ?></div>
                                        <small class="text-muted"><?= h($u['email']) ?></small>
                                    </td>
                                    <td>
                                        <span class="badge <?= $u['role'] === 'admin' ? 'badge-admin' : 'badge-user' ?>">
                                            <?= $u['role'] ?>
                                        </span>
                                    </td>
                                    <td>
                                        <a href="<?= $sitePath ?>/admin/links.php?q=<?= urlencode($u['username']) ?>">
                                            <?= number_format($u['link_count']) ?>
                                        </a>
                                    </td>
                                    <td>
                                        <span class="badge <?= $u['is_active'] ? 'badge-active' : 'badge-inactive' ?>">
                                            <?= $u['is_active'] ? 'Active' : 'Suspended' ?>
                                        </span>
                                    </td>
                                    <td class="text-muted small"><?= timeAgo($u['created_at']) ?></td>
                                    <td class="text-muted small">
                                        <?= $u['last_login'] ? timeAgo($u['last_login']) : 'Never' ?>
                                    </td>
                                    <td>
                                        <?php if ($u['id'] !== currentUserId()): ?>
                                        <div class="dropdown">
                                            <button class="btn btn-xs btn-outline-secondary dropdown-toggle" data-bs-toggle="dropdown">
                                                Actions
                                            </button>
                                            <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                                                <li>
                                                    <form method="post">
                                                        <?= csrfField() ?>
                                                        <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                                        <input type="hidden" name="action" value="toggle_active">
                                                        <button class="dropdown-item" type="submit">
                                                            <i class="bi bi-<?= $u['is_active'] ? 'ban' : 'check-circle' ?> me-2"></i>
                                                            <?= $u['is_active'] ? 'Suspend' : 'Activate' ?>
                                                        </button>
                                                    </form>
                                                </li>
                                                <?php if ($u['role'] !== 'admin'): ?>
                                                <li>
                                                    <form method="post">
                                                        <?= csrfField() ?>
                                                        <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                                        <input type="hidden" name="action" value="make_admin">
                                                        <button class="dropdown-item text-primary" type="submit">
                                                            <i class="bi bi-shield-plus me-2"></i>Make Admin
                                                        </button>
                                                    </form>
                                                </li>
                                                <?php else: ?>
                                                <li>
                                                    <form method="post">
                                                        <?= csrfField() ?>
                                                        <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                                        <input type="hidden" name="action" value="make_user">
                                                        <button class="dropdown-item" type="submit">
                                                            <i class="bi bi-person me-2"></i>Demote to User
                                                        </button>
                                                    </form>
                                                </li>
                                                <?php endif; ?>
                                                <li>
                                                    <form method="post">
                                                        <?= csrfField() ?>
                                                        <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                                        <input type="hidden" name="action" value="reset_password">
                                                        <button class="dropdown-item text-warning" type="submit"
                                                                data-confirm="Reset this user's password?">
                                                            <i class="bi bi-key me-2"></i>Reset Password
                                                        </button>
                                                    </form>
                                                </li>
                                                <li><hr class="dropdown-divider"></li>
                                                <li>
                                                    <form method="post">
                                                        <?= csrfField() ?>
                                                        <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                                        <input type="hidden" name="action" value="delete">
                                                        <button class="dropdown-item text-danger" type="submit"
                                                                data-confirm="Delete this user and all their links?">
                                                            <i class="bi bi-trash me-2"></i>Delete
                                                        </button>
                                                    </form>
                                                </li>
                                            </ul>
                                        </div>
                                        <?php else: ?>
                                        <span class="text-muted small">You</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                                <?php if (!$users): ?>
                                <tr><td colspan="7" class="text-center text-muted py-5">
                                    <i class="bi bi-people fs-1 d-block mb-2 opacity-25"></i>No users found.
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

        </div>
    </div>
</div>
<style>.btn-xs{padding:.2rem .45rem;font-size:.75rem}</style>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= $sitePath ?>/assets/js/main.js"></script>
</body>
</html>
