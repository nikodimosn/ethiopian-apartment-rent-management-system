<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$u = require_login('admin');
page('More', 'more');
$links = [
    ['admin/bills.php', 'calendar', 'Monthly bills', 'Who paid each Ethiopian month, export to Excel'],
    ['admin/accounts.php', 'wallet', 'Payment accounts', 'CBE, telebirr and other accounts shown to tenants'],
    ['notifications.php', 'bell', 'Notifications', 'New uploads and lease reminders'],
    ['admin/settings.php', 'settings', 'Settings', 'Business info, reminders, staff accounts'],
    ['profile.php', 'user', 'My profile', 'Name and password'],
];
?>
<div class="card row">
  <span class="avatar" style="width:50px;height:50px;font-size:17px"><?= e(initials($u['name'])) ?></span>
  <div class="grow"><div class="bold"><?= e($u['name']) ?></div><div class="small muted"><?= e($u['phone']) ?> · Owner</div></div>
</div>
<div class="list">
  <?php foreach ($links as [$href, $ic, $t, $s]): ?>
    <a class="list-item" href="<?= url($href) ?>"><span class="avatar ic-box"><?= icon($ic) ?></span><div class="grow"><div class="t"><?= $t ?></div><div class="s"><?= $s ?></div></div><?= icon('chevron', 'ic chev') ?></a>
  <?php endforeach; ?>
</div>
<a class="btn btn-soft-red btn-block" href="<?= url('logout.php') ?>"><?= icon('logout') ?> Log out</a>
<?php layout_end(); ?>
