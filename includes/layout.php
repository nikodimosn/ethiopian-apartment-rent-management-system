<?php
function nav_items(array $u): array {
    if ($u['role'] === 'admin') {
        $pending = (int)val("SELECT COUNT(*) FROM payments WHERE status = 'pending'");
        return [
            ['admin/index.php', 'home', 'Home', 'dashboard', 0, true],
            ['admin/payments.php', 'receipt', 'Payments', 'payments', $pending, true],
            ['admin/tenants.php', 'users', 'Tenants', 'tenants', 0, true],
            ['admin/properties.php', 'building', 'Units', 'properties', 0, true],
            ['admin/bills.php', 'calendar', 'Monthly bills', 'bills', 0, false],
            ['admin/accounts.php', 'wallet', 'Pay accounts', 'accounts', 0, false],
            ['notifications.php', 'bell', 'Notifications', 'notifications', unread_count((int)$u['id']), false],
            ['admin/settings.php', 'settings', 'Settings', 'settings', 0, false],
            ['admin/more.php', 'menu', 'More', 'more', 0, 'mobile'],
        ];
    }
    return [
        ['tenant/index.php', 'home', 'Home', 'dashboard', 0, true],
        ['tenant/pay.php', 'wallet', 'Pay rent', 'pay', 0, true],
        ['tenant/history.php', 'receipt', 'History', 'history', 0, true],
        ['notifications.php', 'bell', 'Alerts', 'notifications', unread_count((int)$u['id']), true],
        ['profile.php', 'user', 'Profile', 'profile', 0, true],
    ];
}

function layout_start(string $title, string $active = '', array $opt = []): void {
    global $CONFIG;
    $u = current_user();
    $items = $u ? nav_items($u) : [];
    $back = $opt['back'] ?? null;
    ?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#0f3d3e">
<title><?= e($title) ?> · <?= e($CONFIG['short_name']) ?></title>
<link rel="manifest" href="<?= url('manifest.json') ?>">
<link rel="icon" href="<?= url('assets/icon.svg') ?>" type="image/svg+xml">
<link rel="apple-touch-icon" href="<?= url('assets/icon.svg') ?>">
<link rel="stylesheet" href="<?= url('assets/style.css') ?>?v=1">
</head>
<body class="<?= $u ? 'has-nav' : 'no-nav' ?>">
<?php if ($u): ?>
<aside class="sidebar">
  <a class="brand" href="<?= url($u['role'] === 'admin' ? 'admin/' : 'tenant/') ?>">
    <span class="brand-mark"><?= icon('building') ?></span>
    <span><strong>Esru</strong><small>Rent Management</small></span>
  </a>
  <nav>
    <?php foreach ($items as [$href, $ic, $label, $key, $count, $show]): if ($show === 'mobile') continue; ?>
      <a href="<?= url($href) ?>" class="<?= $active === $key ? 'active' : '' ?>">
        <?= icon($ic) ?><span><?= e($label) ?></span><?php if ($count): ?><b class="count"><?= $count ?></b><?php endif; ?>
      </a>
    <?php endforeach; ?>
  </nav>
  <div class="sidebar-user">
    <span class="avatar"><?= e(initials($u['name'])) ?></span>
    <div><strong><?= e($u['name']) ?></strong><small><?= $u['role'] === 'admin' ? 'Owner' : 'Tenant' ?></small></div>
    <a href="<?= url('logout.php') ?>" class="icon-btn" title="Log out"><?= icon('logout') ?></a>
  </div>
</aside>
<header class="topbar">
  <?php if ($back): ?>
    <a class="icon-btn" href="<?= url($back) ?>" aria-label="Back"><?= icon('back') ?></a>
  <?php else: ?>
    <span class="brand-mark sm"><?= icon('building') ?></span>
  <?php endif; ?>
  <h1><?= e($title) ?></h1>
  <a class="icon-btn bell" href="<?= url('notifications.php') ?>" aria-label="Notifications"><?= icon('bell') ?><?php $n = unread_count((int)$u['id']); if ($n): ?><b class="dot"><?= $n > 9 ? '9+' : $n ?></b><?php endif; ?></a>
</header>
<?php endif; ?>
<main class="main">
  <?php if ($u): ?><div class="page-head desk-only"><h1><?= e($title) ?></h1><?php if (!empty($opt['actions'])) echo '<div class="head-actions">' . $opt['actions'] . '</div>'; ?></div><?php endif; ?>
  <?php if ($u && !empty($opt['actions'])): ?><div class="mobile-actions"><?= $opt['actions'] ?></div><?php endif; ?>
  <?php foreach (take_flash() as [$type, $msg]): ?>
    <div class="alert alert-<?= e($type) ?>"><?= icon($type === 'error' ? 'alert' : 'check') ?><span><?= $msg ?></span></div>
  <?php endforeach; ?>
<?php
}

function layout_end(): void {
    $u = current_user();
    $active = $GLOBALS['__active'] ?? '';
    ?>
</main>
<?php if ($u): ?>
<nav class="bottomnav">
  <?php foreach (nav_items($u) as [$href, $ic, $label, $key, $count, $show]): if ($show === false) continue; ?>
    <a href="<?= url($href) ?>" class="<?= ($GLOBALS['__nav'] ?? '') === $key ? 'active' : '' ?>">
      <?= icon($ic) ?><span><?= e($label) ?></span><?php if ($count): ?><b class="count"><?= $count ?></b><?php endif; ?>
    </a>
  <?php endforeach; ?>
</nav>
<?php endif; ?>
<div class="toast" id="toast"></div>
<script>window.ESRU_BASE = <?= json_encode($GLOBALS["CONFIG"]["base_url"]) ?>;</script>
<script src="<?= url('assets/app.js') ?>?v=1"></script>
</body>
</html>
<?php
}

/** Convenience: start page and remember active nav key for bottom nav. */
function page(string $title, string $nav, array $opt = []): void {
    $GLOBALS['__nav'] = $nav;
    layout_start($title, $nav, $opt);
}

function empty_state(string $icon, string $title, string $text = '', string $action = ''): string {
    return '<div class="empty">' . icon($icon) . '<h3>' . e($title) . '</h3>' . ($text ? '<p>' . e($text) . '</p>' : '') . $action . '</div>';
}
