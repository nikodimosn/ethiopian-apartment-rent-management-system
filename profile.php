<?php
require __DIR__ . '/includes/bootstrap.php';
$u = require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = post('action');
    if ($action === 'password') {
        $cur = (string)post('current'); $new = (string)post('new'); $conf = (string)post('confirm');
        if (!password_verify($cur, $u['password_hash'])) flash('error', 'Current password is not correct.');
        elseif (strlen($new) < 6) flash('error', 'New password must be at least 6 characters.');
        elseif ($new !== $conf) flash('error', 'The two new passwords do not match.');
        else {
            q('UPDATE users SET password_hash = ?, must_change_password = 0 WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $u['id']]);
            flash('success', 'Password updated.');
            redirect($u['must_change_password'] ? 'index.php' : 'profile.php');
        }
    } elseif ($action === 'info') {
        $email = post('email');
        q('UPDATE users SET name = ?, email = ? WHERE id = ?', [post('name') ?: $u['name'], $email ?: null, $u['id']]);
        flash('success', 'Profile saved.');
    }
    redirect('profile.php');
}

$lease = $u['role'] === 'tenant' ? one("SELECT l.*, un.name AS unit, un.type, b.name AS building, b.address FROM leases l JOIN units un ON un.id = l.unit_id JOIN buildings b ON b.id = un.building_id WHERE l.tenant_id = ? AND l.status = 'active' LIMIT 1", [$u['id']]) : null;
page('Profile', 'profile', ['back' => $u['role'] === 'admin' ? 'admin/more.php' : null]);
?>
<div class="narrow">
<div class="card row">
  <span class="avatar" style="width:54px;height:54px;font-size:18px"><?= e(initials($u['name'])) ?></span>
  <div class="grow">
    <h2 style="font-size:18px"><?= e($u['name']) ?></h2>
    <div class="muted small"><?= e($u['phone']) ?> · <?= $u['role'] === 'admin' ? 'Owner' : 'Tenant' ?></div>
  </div>
</div>

<?php if ($lease): ?>
<div class="section-title">My home</div>
<div class="card">
  <div class="kv"><span>Unit</span><span><?= e($lease['unit']) ?> · <?= e($lease['type']) ?></span></div>
  <div class="kv"><span>Building</span><span><?= e($lease['building']) ?></span></div>
  <?php if ($lease['address']): ?><div class="kv"><span>Address</span><span><?= e($lease['address']) ?></span></div><?php endif; ?>
  <div class="kv"><span>Monthly rent</span><span><?= money($lease['monthly_rent']) ?></span></div>
  <div class="kv"><span>Rent due</span><span>Day <?= (int)$lease['due_day'] ?> of each Ethiopian month</span></div>
  <div class="kv"><span>Lease start</span><span><?= eth_date_label($lease['start_date']) ?></span></div>
  <?php if ($lease['end_date']): ?><div class="kv"><span>Lease end</span><span><?= eth_date_label($lease['end_date']) ?></span></div><?php endif; ?>
  <?php if ((float)$lease['deposit'] > 0): ?><div class="kv"><span>Deposit</span><span><?= money($lease['deposit']) ?></span></div><?php endif; ?>
  <?php if ((float)$lease['credit'] > 0): ?><div class="kv"><span>Credit (advance)</span><span style="color:var(--green)"><?= money($lease['credit']) ?></span></div><?php endif; ?>
</div>
<?php endif; ?>

<div class="section-title">My details</div>
<form class="card" method="post">
  <?= csrf_field() ?><input type="hidden" name="action" value="info">
  <div class="field"><label>Full name</label><input class="input" name="name" value="<?= e($u['name']) ?>" required></div>
  <div class="field"><label>Email (optional)</label><input class="input" type="email" name="email" value="<?= e($u['email']) ?>"></div>
  <button class="btn btn-ghost btn-block" type="submit">Save details</button>
</form>

<div class="section-title" id="password">Change password</div>
<form class="card" method="post">
  <?= csrf_field() ?><input type="hidden" name="action" value="password">
  <?php if ($u['must_change_password']): ?><div class="alert alert-info"><?= icon('key') ?><span>You are using a temporary password. Please choose your own.</span></div><?php endif; ?>
  <div class="field"><label>Current password</label><input class="input" type="password" name="current" required></div>
  <div class="field"><label>New password</label><input class="input" type="password" name="new" minlength="6" required></div>
  <div class="field"><label>Confirm new password</label><input class="input" type="password" name="confirm" minlength="6" required></div>
  <button class="btn btn-block" type="submit"><?= icon('key') ?> Update password</button>
</form>

<a class="btn btn-soft-red btn-block mob-only" href="<?= url('logout.php') ?>" style="margin-bottom:10px"><?= icon('logout') ?> Log out</a>
</div>
<?php layout_end(); ?>
