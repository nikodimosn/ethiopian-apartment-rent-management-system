<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$u = require_login('admin');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (post('action') === 'run') {
        daily_tasks(true);
        flash('success', 'Bills generated and reminders checked.');
    } elseif (post('action') === 'admin') {
        $phone = normalize_phone((string)post('phone'));
        if (!preg_match('/^0[79]\d{8}$/', $phone)) flash('error', 'Enter a valid phone number.');
        elseif (val('SELECT COUNT(*) FROM users WHERE phone = ?', [$phone])) flash('error', 'This phone is already registered.');
        else {
            $pass = random_password();
            q("INSERT INTO users (name, phone, password_hash, role, must_change_password) VALUES (?,?,?,'admin',1)", [post('name'), $phone, password_hash($pass, PASSWORD_DEFAULT)]);
            flash('success', 'Staff account created. Phone: <b>' . e($phone) . '</b> · Temporary password: <b>' . e($pass) . '</b>');
        }
    } else {
        set_setting('business_name', post('business_name') ?: 'Esru Apartment');
        set_setting('business_phone', normalize_phone((string)post('business_phone')));
        set_setting('reminder_days', (string)max(1, min(15, (int)post('reminder_days'))));
        flash('success', 'Settings saved.');
    }
    redirect('admin/settings.php');
}
$admins = all("SELECT * FROM users WHERE role = 'admin' ORDER BY id");
page('Settings', 'settings', ['back' => 'admin/more.php']);
?>
<div class="narrow">
<form class="card" method="post">
  <?= csrf_field() ?>
  <div class="card-title"><h2>Business</h2></div>
  <div class="field"><label>Business name</label><input class="input" name="business_name" value="<?= e(setting('business_name')) ?>"></div>
  <div class="field"><label>Owner contact phone</label><input class="input" name="business_phone" type="tel" value="<?= e(setting('business_phone')) ?>"><div class="hint">Tenants see a “Call the owner” button.</div></div>
  <div class="field"><label>Send reminder how many days before due?</label><input class="input" name="reminder_days" inputmode="numeric" value="<?= e(setting('reminder_days', '3')) ?>"></div>
  <button class="btn btn-block" type="submit">Save settings</button>
</form>

<div class="card">
  <div class="card-title"><h2>Automatic billing</h2></div>
  <p class="small muted mt0">Bills and reminders run automatically once a day when anyone opens the app. For exact timing, add a daily cron job on your hosting: <code>php <?= e(ROOT) ?>/cron/daily.php</code></p>
  <div class="kv"><span>Last run</span><span><?= e(setting('last_daily_run') ?: 'Never') ?></span></div>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="run"><button class="btn btn-ghost btn-block" type="submit"><?= icon('calendar') ?> Run now</button></form>
</div>

<div class="card">
  <div class="card-title"><h2>Owner &amp; staff accounts</h2></div>
  <?php foreach ($admins as $a): ?><div class="kv"><span><?= e($a['name']) ?></span><span><?= e($a['phone']) ?></span></div><?php endforeach; ?>
  <form method="post" style="margin-top:12px"><?= csrf_field() ?><input type="hidden" name="action" value="admin">
    <div class="form-row">
      <div class="field"><label>Name</label><input class="input" name="name" required></div>
      <div class="field"><label>Phone</label><input class="input" name="phone" type="tel" required></div>
    </div>
    <button class="btn btn-ghost btn-block" type="submit"><?= icon('plus') ?> Add staff / manager</button>
  </form>
</div>
</div>
<?php layout_end(); ?>
