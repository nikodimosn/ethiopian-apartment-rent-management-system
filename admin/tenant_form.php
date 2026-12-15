<?php
/**
 * Register a new tenant + assign a house (lease), or edit an existing tenant's details.
 *   tenant_form.php            -> new tenant + lease
 *   tenant_form.php?id=5       -> edit tenant details
 *   tenant_form.php?assign=5   -> assign a house to an existing tenant
 */
require dirname(__DIR__) . '/includes/bootstrap.php';
$u = require_login('admin');

$editId = (int)get('id');
$assignId = (int)get('assign');
$tenant = $editId ? one("SELECT * FROM users WHERE id = ? AND role = 'tenant'", [$editId]) : ($assignId ? one("SELECT * FROM users WHERE id = ? AND role = 'tenant'", [$assignId]) : null);
if (($editId || $assignId) && !$tenant) { flash('error', 'Tenant not found.'); redirect('admin/tenants.php'); }
$mode = $editId ? 'edit' : ($assignId ? 'assign' : 'new');

$vacant = all("SELECT un.*, b.name AS building FROM units un JOIN buildings b ON b.id = un.building_id
               WHERE NOT EXISTS (SELECT 1 FROM leases l WHERE l.unit_id = un.id AND l.status = 'active') ORDER BY b.name, un.name");
$err = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = post('name'); $phone = normalize_phone((string)post('phone'));
    if ($mode !== 'assign') {
        if (strlen($name) < 2) $err[] = 'Enter the tenant\'s full name.';
        if (!preg_match('/^0[79]\d{8}$/', $phone)) $err[] = 'Enter a valid Ethiopian phone number (09… or 07…).';
        elseif (val('SELECT COUNT(*) FROM users WHERE phone = ? AND id <> ?', [$phone, $tenant['id'] ?? 0])) $err[] = 'This phone number is already registered.';
    }
    if ($mode !== 'edit') {
        $unitId = (int)post('unit_id');
        $unit = null;
        foreach ($vacant as $v) if ((int)$v['id'] === $unitId) $unit = $v;
        if (!$unit) $err[] = 'Choose a vacant house/unit.';
        $start = (string)post('start_date'); $end = (string)post('end_date') ?: null;
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $start)) $err[] = 'Choose the lease start date.';
        if ($end && $end <= $start) $err[] = 'End date must be after the start date.';
        $rent = (float)str_replace(',', '', (string)post('monthly_rent'));
        if ($rent <= 0) $err[] = 'Enter the monthly rent.';
        $dueDay = max(1, min(30, (int)post('due_day')));
        $deposit = (float)str_replace(',', '', (string)post('deposit'));
    }
    $idPhoto = $tenant['id_photo'] ?? null;
    if (!$err && $mode !== 'assign' && !empty($_FILES['id_photo']['name'])) {
        try { $idPhoto = save_upload('id_photo', 'id'); } catch (RuntimeException $e) { $err[] = $e->getMessage(); }
    }

    if (!$err) {
        db()->beginTransaction();
        $tempPass = null;
        if ($mode === 'new') {
            $tempPass = random_password();
            q('INSERT INTO users (name, phone, email, password_hash, role, national_id, emergency_name, emergency_phone, id_photo, must_change_password) VALUES (?,?,?,?,?,?,?,?,?,1)',
                [$name, $phone, post('email') ?: null, password_hash($tempPass, PASSWORD_DEFAULT), 'tenant', post('national_id') ?: null, post('emergency_name') ?: null, post('emergency_phone') ?: null, $idPhoto]);
            $tid = (int)db()->lastInsertId();
        } elseif ($mode === 'edit') {
            q('UPDATE users SET name=?, phone=?, email=?, national_id=?, emergency_name=?, emergency_phone=?, id_photo=? WHERE id=?',
                [$name, $phone, post('email') ?: null, post('national_id') ?: null, post('emergency_name') ?: null, post('emergency_phone') ?: null, $idPhoto, $editId]);
            $tid = $editId;
        } else {
            $tid = $assignId;
        }
        if ($mode !== 'edit') {
            q('INSERT INTO leases (unit_id, tenant_id, start_date, end_date, monthly_rent, deposit, due_day) VALUES (?,?,?,?,?,?,?)',
                [$unitId, $tid, $start, $end, $rent, $deposit, $dueDay]);
            $leaseId = (int)db()->lastInsertId();
            generate_bills($leaseId);
            notify($tid, "Welcome to {$unit['name']}", 'Your monthly rent is ' . money($rent) . ", due on day $dueDay of each Ethiopian month.", 'tenant/');
        }
        db()->commit();

        if ($tempPass) {
            $loginUrl = (isset($_SERVER['HTTP_HOST']) ? ((!empty($_SERVER['HTTPS']) ? 'https://' : 'http://') . $_SERVER['HTTP_HOST']) : '') . url('login.php');
            send_sms($phone, "Your rent account is ready. Login: $loginUrl Phone: $phone Password: $tempPass");
            $_SESSION['new_credentials'] = ['name' => $name, 'phone' => $phone, 'password' => $tempPass, 'url' => $loginUrl];
        } else {
            flash('success', $mode === 'edit' ? 'Tenant details saved.' : 'House assigned and bills created.');
        }
        redirect('admin/tenant_view.php?id=' . $tid);
    }
}

$v = fn($k, $d = '') => e($_POST[$k] ?? ($tenant[$k] ?? $d));
$title = ['new' => 'Register tenant', 'edit' => 'Edit tenant', 'assign' => 'Assign a house'][$mode];
page($title, 'tenants', ['back' => $tenant ? 'admin/tenant_view.php?id=' . $tenant['id'] : 'admin/tenants.php']);
?>
<div class="narrow">
<?php foreach ($err as $m): ?><div class="alert alert-error"><?= icon('alert') ?><span><?= e($m) ?></span></div><?php endforeach; ?>
<?php if ($mode !== 'edit' && !$vacant): ?>
  <div class="alert alert-warn"><?= icon('alert') ?><span>There are no vacant units. <a href="<?= url('admin/properties.php') ?>"><b>Add a unit first</b></a>.</span></div>
<?php endif; ?>

<form method="post" enctype="multipart/form-data">
<?= csrf_field() ?>
<?php if ($mode !== 'assign'): ?>
<div class="card">
  <div class="card-title"><h2><span class="step-num">1</span>Tenant details</h2></div>
  <div class="field"><label>Full name *</label><input class="input" name="name" value="<?= $v('name') ?>" required></div>
  <div class="field"><label>Phone number * <span class="muted">(used to log in)</span></label>
    <div class="input-group"><span class="addon">+251</span><input class="input" name="phone" type="tel" inputmode="tel" value="<?= $v('phone') ?>" placeholder="09XX XXX XXX" required></div></div>
  <div class="form-row">
    <div class="field"><label>Kebele / National ID no.</label><input class="input" name="national_id" value="<?= $v('national_id') ?>"></div>
    <div class="field"><label>Email</label><input class="input" type="email" name="email" value="<?= $v('email') ?>"></div>
  </div>
  <div class="form-row">
    <div class="field"><label>Emergency contact</label><input class="input" name="emergency_name" value="<?= $v('emergency_name') ?>" placeholder="Name"></div>
    <div class="field"><label>Emergency phone</label><input class="input" name="emergency_phone" type="tel" value="<?= $v('emergency_phone') ?>"></div>
  </div>
  <div class="field">
    <label>ID photo (optional)</label>
    <label class="drop"><input type="file" name="id_photo" accept="image/*,application/pdf" data-preview><?= icon('image') ?><strong>Add ID photo</strong><span class="tiny fname"><?= !empty($tenant['id_photo']) ? 'Already uploaded — choose to replace' : 'JPG, PNG or PDF' ?></span></label>
  </div>
</div>
<?php else: ?>
  <div class="card row"><span class="avatar"><?= e(initials($tenant['name'])) ?></span><div><div class="bold"><?= e($tenant['name']) ?></div><div class="small muted"><?= e($tenant['phone']) ?></div></div></div>
<?php endif; ?>

<?php if ($mode !== 'edit'): ?>
<div class="card">
  <div class="card-title"><h2><span class="step-num"><?= $mode === 'assign' ? 1 : 2 ?></span>House &amp; rent</h2></div>
  <div class="field"><label>House / unit *</label>
    <select class="input" name="unit_id" id="unitSel" required>
      <option value="">Choose a vacant unit…</option>
      <?php foreach ($vacant as $un): ?>
        <option value="<?= $un['id'] ?>" data-rent="<?= $un['monthly_rent'] ?>" <?= (int)post('unit_id', get('unit')) === (int)$un['id'] ? 'selected' : '' ?>><?= e($un['building'] . ' — ' . $un['name']) ?> (<?= money_short($un['monthly_rent']) ?> ETB)</option>
      <?php endforeach; ?>
    </select></div>
  <div class="form-row">
    <div class="field"><label>Monthly rent (ETB) *</label><input class="input" name="monthly_rent" id="rentIn" inputmode="decimal" value="<?= e(post('monthly_rent')) ?>" required></div>
    <div class="field"><label>Due day of month *</label>
      <select class="input" name="due_day"><?php for ($d = 1; $d <= 30; $d++): ?><option value="<?= $d ?>" <?= (int)post('due_day', 5) === $d ? 'selected' : '' ?>><?= $d ?></option><?php endfor; ?></select>
      <div class="hint">Day of the Ethiopian month</div></div>
  </div>
  <div class="form-row">
    <div class="field"><label>Lease start *</label><input class="input" type="date" name="start_date" value="<?= e(post('start_date', date('Y-m-d'))) ?>" required></div>
    <div class="field"><label>Lease end</label><input class="input" type="date" name="end_date" value="<?= e(post('end_date')) ?>"><div class="hint">Leave empty if open</div></div>
  </div>
  <div class="field"><label>Deposit (ETB)</label><input class="input" name="deposit" inputmode="decimal" value="<?= e(post('deposit', '0')) ?>"></div>
  <div class="alert alert-info mb0"><?= icon('calendar') ?><span>Bills are created automatically every Ethiopian month starting from the lease start. The tenant gets reminders before the due day.</span></div>
</div>
<?php endif; ?>

<button class="btn btn-block" type="submit"><?= icon('check') ?> <?= ['new' => 'Register &amp; assign house', 'edit' => 'Save changes', 'assign' => 'Assign house'][$mode] ?></button>
</form>
</div>
<script>
  const s = document.getElementById('unitSel'), r = document.getElementById('rentIn');
  if (s && r) { const fill = () => { const o = s.selectedOptions[0]; if (o && o.dataset.rent && !r.dataset.touched) r.value = parseFloat(o.dataset.rent).toFixed(0); };
    s.addEventListener('change', fill); r.addEventListener('input', () => r.dataset.touched = 1); if (!r.value) fill(); }
</script>
<?php layout_end(); ?>
