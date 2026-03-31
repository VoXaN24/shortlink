<?php
// Admin sidebar partial
$sitePath = defined('SITE_PATH') ? rtrim(SITE_PATH, '/') : '';
$siteName = defined('SITE_NAME') ? SITE_NAME : 'ShortLink';
$current  = basename($_SERVER['PHP_SELF']);

function adminNavItem(string $href, string $icon, string $label, string $current): string {
    $active = basename($href) === $current ? 'active' : '';
    return "<a href=\"{$href}\" class=\"admin-nav-item {$active}\"><i class=\"bi {$icon}\"></i>{$label}</a>";
}
?>
<nav class="admin-sidebar" id="adminSidebar">
    <div class="brand">
        <i class="bi bi-link-45deg"></i>
        <?= htmlspecialchars($siteName, ENT_QUOTES) ?>
    </div>

    <div class="admin-nav">
        <div class="admin-nav-label">Main</div>
        <?= adminNavItem($sitePath . '/admin/dashboard.php', 'bi-speedometer2',  'Dashboard', $current) ?>
        <?= adminNavItem($sitePath . '/admin/links.php',     'bi-link-45deg',    'All Links', $current) ?>
        <?= adminNavItem($sitePath . '/admin/users.php',     'bi-people-fill',   'Users', $current) ?>

        <div class="admin-nav-label">System</div>
        <?= adminNavItem($sitePath . '/admin/settings.php',  'bi-gear-fill',     'Settings', $current) ?>
        <?= adminNavItem($sitePath . '/',                    'bi-house',         'View Site', $current) ?>
    </div>

    <div class="user-box">
        <i class="bi bi-person-circle me-1"></i>
        <strong><?= htmlspecialchars(currentUsername(), ENT_QUOTES) ?></strong>
        <div class="mt-1">
            <a href="<?= $sitePath ?>/user/logout.php" class="text-danger" style="font-size:.8rem;text-decoration:none">
                <i class="bi bi-box-arrow-right me-1"></i>Logout
            </a>
        </div>
    </div>
</nav>
