<?php
require __DIR__ . '/includes/bootstrap.php';
$u = require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('action') === 'readall') {
    q('UPDATE notifications SET is_read = 1 WHERE user_id = ?', [$u['id']]);
    redirect('notifications.php');
}
if ($id = (int)get('open')) {
    $n = one('SELECT * FROM notifications WHERE id = ? AND user_id = ?', [$id, $u['id']]);
    if ($n) {
        q('UPDATE notifications SET is_read = 1 WHERE id = ?', [$id]);
        redirect($n['link'] ?: 'notifications.php');
    }
}
$items = all('SELECT * FROM notifications WHERE user_id = ? ORDER BY id DESC LIMIT 100', [$u['id']]);
$hasUnread = (bool)array_filter($items, fn($n) => !$n['is_read']);
$readAll = $hasUnread ? '<form method="post" style="display:contents">' . csrf_field() . '<input type="hidden" name="action" value="readall"><button class="btn btn-ghost btn-sm" type="submit">' . icon('check') . ' Mark all read</button></form>' : '';
page('Notifications', 'notifications', ['actions' => $readAll, 'back' => $u['role'] === 'admin' ? 'admin/' : null]);
?>
<div class="narrow">
<?php if (!$items): ?>
  <div class="card"><?= empty_state('bell', 'No notifications yet', 'Reminders and payment updates will show up here.') ?></div>
<?php else: ?>
<div class="list">
  <?php foreach ($items as $n):
      $t = strtolower($n['title']);
      [$ic, $c] = str_contains($t, 'overdue') || str_contains($t, 'rejected') ? ['alert', 'red']
                : (str_contains($t, 'approved') ? ['check', 'green']
                : (str_contains($t, 'due') ? ['clock', 'amber'] : (str_contains($t, 'payment') ? ['receipt', 'blue'] : ['bell', 'gray']))); ?>
    <a class="list-item" href="<?= url('notifications.php?open=' . $n['id']) ?>" style="<?= $n['is_read'] ? '' : 'background:#f7fbfa' ?>">
      <span class="avatar ic-box <?= $c ?>"><?= icon($ic) ?></span>
      <div class="grow">
        <div class="t" style="white-space:normal"><?= e($n['title']) ?><?php if (!$n['is_read']): ?> <span class="badge badge-blue">New</span><?php endif; ?></div>
        <?php if ($n['body']): ?><div class="s" style="white-space:normal"><?= e($n['body']) ?></div><?php endif; ?>
        <div class="tiny faint" style="margin-top:3px"><?= time_ago($n['created_at']) ?></div>
      </div>
    </a>
  <?php endforeach; ?>
</div>
<?php endif; ?>
</div>
<?php layout_end(); ?>
