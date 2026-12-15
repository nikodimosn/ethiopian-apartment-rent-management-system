<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$u = require_login('admin');
$id = (int)get('id');
$t = one("SELECT * FROM users WHERE id = ? AND role = 'tenant'", [$id]);
if (!$t) { flash('error', 'Tenant not found.'); redirect('admin/tenants.php'); }
$lease = one("SELECT l.*, un.name AS unit, un.type, b.name AS building FROM leases l JOIN units un ON un.id = l.unit_id JOIN buildings b ON b.id = un.building_id
              WHERE l.tenant_id = ? AND l.status = 'active' ORDER BY l.id DESC LIMIT 1", [$id]);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a = post('action');
    if ($a === 'reset') {
        $pass = random_password();
        q('UPDATE users SET password_hash = ?, must_change_password = 1 WHERE id = ?', [password_hash($pass, PASSWORD_DEFAULT), $id]);
        send_sms($t['phone'], "Your new password is: $pass");
        $_SESSION['new_credentials'] = ['name' => $t['name'], 'phone' => $t['phone'], 'password' => $pass, 'url' => (isset($_SERVER['HTTP_HOST']) ? ((!empty($_SERVER['HTTPS']) ? 'https://' : 'http://') . $_SERVER['HTTP_HOST']) : '') . url('login.php')];
    } elseif ($a === 'toggle') {
        q('UPDATE users SET is_active = 1 - is_active WHERE id = ?', [$id]);
        flash('success', $t['is_active'] ? 'Account disabled — the tenant can no longer log in.' : 'Account enabled.');
    } elseif ($a === 'end' && $lease) {
        $end = (string)post('end_date') ?: date('Y-m-d');
        q("UPDATE leases SET status = 'ended', end_date = ? WHERE id = ?", [$end, $lease['id']]);
        // remove future bills that were not paid
        q("DELETE b FROM bills b WHERE b.lease_id = ? AND b.status = 'unpaid' AND b.due_date > ? AND NOT EXISTS (SELECT 1 FROM payment_bills pb WHERE pb.bill_id = b.id)", [$lease['id'], $end]);
        flash('success', 'Lease ended. ' . e($lease['unit']) . ' is now vacant.');
    } elseif ($a === 'cash' && $lease) {
        $amount = (float)str_replace(',', '', (string)post('amount'));
        $ref = normalize_ref((string)post('reference')) ?: 'CASH-' . date('YmdHis');
        if ($amount <= 0) flash('error', 'Enter an amount.');
        elseif (val("SELECT COUNT(*) FROM payments WHERE reference_no = ? AND status <> 'rejected'", [$ref])) flash('error', 'That reference number is already used.');
        else {
            db()->beginTransaction();
            q("INSERT INTO payments (tenant_id, lease_id, account_id, amount, reference_no, paid_on, screenshot, note, status, reviewed_by, reviewed_at)
               VALUES (?,?,NULL,?,?,?,NULL,?,'approved',?,NOW())", [$id, $lease['id'], $amount, $ref, post('paid_on') ?: date('Y-m-d'), post('note') ?: 'Recorded by owner', $u['id']]);
            $pid = (int)db()->lastInsertId();
            foreach (array_map('intval', (array)post('bills', [])) as $bid)
                if (val('SELECT COUNT(*) FROM bills WHERE id = ? AND lease_id = ?', [$bid, $lease['id']])) q('INSERT INTO payment_bills (payment_id, bill_id) VALUES (?,?)', [$pid, $bid]);
            $left = apply_payment($pid);
            db()->commit();
            notify($id, 'Payment recorded ✓', money($amount) . ' received in cash. Your receipt is ready.', 'receipt.php?id=' . $pid, null, true);
            flash('success', 'Payment recorded.' . ($left > 0 ? ' ' . money($left) . ' saved as credit.' : ''));
        }
    }
    redirect('admin/tenant_view.php?id=' . $id);
}

$creds = $_SESSION['new_credentials'] ?? null; unset($_SESSION['new_credentials']);
$bills = $lease ? all('SELECT b.*, ' . PENDING_SQL . ' FROM bills b WHERE b.lease_id = ? ORDER BY b.eth_year DESC, b.eth_month DESC', [$lease['id']]) : [];
$openBills = array_filter($bills, fn($b) => $b['status'] !== 'paid');
$owed = array_sum(array_map(fn($b) => $b['due_date'] < date('Y-m-d') ? bill_balance($b) : 0, $openBills));
$paidTotal = (float)val("SELECT COALESCE(SUM(amount),0) FROM payments WHERE tenant_id = ? AND status = 'approved'", [$id]);
$pays = all('SELECT p.*, a.provider FROM payments p LEFT JOIN payment_accounts a ON a.id = p.account_id WHERE p.tenant_id = ? ORDER BY p.id DESC LIMIT 20', [$id]);
$past = all("SELECT l.*, un.name AS unit FROM leases l JOIN units un ON un.id = l.unit_id WHERE l.tenant_id = ? AND l.status = 'ended' ORDER BY l.id DESC", [$id]);

page($t['name'], 'tenants', ['back' => 'admin/tenants.php', 'actions' => '<a class="btn btn-ghost" href="' . url('admin/tenant_form.php?id=' . $id) . '">' . icon('edit') . ' Edit</a>']);
?>
<?php if ($creds):
    $msg = "Selam {$creds['name']}, your Esru rent account is ready.\nLogin: {$creds['url']}\nPhone: {$creds['phone']}\nPassword: {$creds['password']}"; ?>
  <div class="card" style="border:2px solid var(--accent);background:var(--accent-soft)">
    <div class="card-title"><h2><?= icon('key') ?> Login details for <?= e($creds['name']) ?></h2></div>
    <p class="small mt0">Share these with the tenant now — the password is shown only once. They will be asked to change it on first login.</p>
    <div class="kv"><span>Phone</span><span><?= e($creds['phone']) ?></span></div>
    <div class="kv"><span>Password</span><span style="font-family:ui-monospace,monospace;font-size:18px"><?= e($creds['password']) ?></span></div>
    <div class="acct-actions">
      <button class="btn btn-sm" data-copy="<?= e($msg) ?>"><?= icon('copy') ?> Copy message</button>
      <a class="btn btn-sm btn-ghost" href="sms:<?= e($creds['phone']) ?>?body=<?= rawurlencode($msg) ?>"><?= icon('phone') ?> Send SMS</a>
      <a class="btn btn-sm btn-ghost" href="https://t.me/share/url?url=<?= rawurlencode($creds['url']) ?>&text=<?= rawurlencode($msg) ?>" target="_blank">Telegram</a>
    </div>
  </div>
<?php endif; ?>

<div class="cols">
<div>
  <div class="card">
    <div class="row" style="margin-bottom:12px">
      <span class="avatar" style="width:52px;height:52px;font-size:18px"><?= e(initials($t['name'])) ?></span>
      <div class="grow"><h2 style="font-size:18px"><?= e($t['name']) ?></h2><div class="small muted"><?= e($t['phone']) ?><?= $t['is_active'] ? '' : ' · <b style="color:var(--red)">Disabled</b>' ?></div></div>
    </div>
    <div class="acct-actions" style="margin-top:0">
      <a class="btn btn-sm btn-ghost" href="tel:<?= e($t['phone']) ?>"><?= icon('phone') ?> Call</a>
      <a class="btn btn-sm btn-ghost" href="sms:<?= e($t['phone']) ?>">SMS</a>
    </div>
  </div>

  <?php if ($lease): ?>
  <div class="stats" style="grid-template-columns:1fr 1fr">
    <div class="stat <?= $owed > 0 ? 'red' : 'green' ?>"><div class="k"><?= icon($owed > 0 ? 'alert' : 'check') ?> Overdue</div><div class="v"><?= money_short($owed) ?> <small>ETB</small></div></div>
    <div class="stat"><div class="k"><?= icon('trend') ?> Total paid</div><div class="v"><?= money_short($paidTotal) ?> <small>ETB</small></div></div>
  </div>
  <div class="card">
    <div class="card-title"><h2>Rental</h2><?= badge('active') ?></div>
    <div class="kv"><span>House</span><span><?= e($lease['unit']) ?> · <?= e($lease['building']) ?></span></div>
    <div class="kv"><span>Monthly rent</span><span><?= money($lease['monthly_rent']) ?></span></div>
    <div class="kv"><span>Due day</span><span><?= (int)$lease['due_day'] ?> of each month</span></div>
    <div class="kv"><span>Start</span><span><?= eth_date_label($lease['start_date']) ?></span></div>
    <div class="kv"><span>End</span><span><?= $lease['end_date'] ? eth_date_label($lease['end_date']) : 'Open' ?></span></div>
    <div class="kv"><span>Deposit</span><span><?= money($lease['deposit']) ?></span></div>
    <?php if ((float)$lease['credit'] > 0): ?><div class="kv"><span>Credit</span><span style="color:var(--green)"><?= money($lease['credit']) ?></span></div><?php endif; ?>
    <div class="acct-actions">
      <button class="btn btn-sm btn-green" data-open="cashModal"><?= icon('wallet') ?> Record cash</button>
      <button class="btn btn-sm btn-soft-red" data-open="endModal"><?= icon('door') ?> End lease</button>
    </div>
  </div>
  <?php else: ?>
  <div class="card"><?= empty_state('door', 'No house assigned', 'Assign a vacant unit to start monthly billing.', '<a class="btn" href="' . url('admin/tenant_form.php?assign=' . $id) . '">' . icon('plus') . ' Assign house</a>') ?></div>
  <?php endif; ?>

  <div class="card">
    <div class="card-title"><h2>Personal details</h2></div>
    <div class="kv"><span>ID number</span><span><?= e($t['national_id'] ?: '—') ?></span></div>
    <div class="kv"><span>Email</span><span><?= e($t['email'] ?: '—') ?></span></div>
    <div class="kv"><span>Emergency</span><span><?= e(trim(($t['emergency_name'] ?? '') . ' ' . ($t['emergency_phone'] ?? '')) ?: '—') ?></span></div>
    <?php if ($t['id_photo']): ?><div class="kv"><span>ID photo</span><span><a href="<?= url('file.php?f=' . urlencode($t['id_photo'])) ?>" target="_blank">View</a></span></div><?php endif; ?>
    <div class="kv"><span>Registered</span><span><?= greg_label($t['created_at']) ?></span></div>
    <div class="acct-actions">
      <form method="post" style="flex:1" data-confirm="Create a new password for <?= e($t['name']) ?>?"><?= csrf_field() ?><input type="hidden" name="action" value="reset"><button class="btn btn-sm btn-ghost btn-block" type="submit"><?= icon('key') ?> Reset password</button></form>
      <form method="post" style="flex:1" data-confirm="<?= $t['is_active'] ? 'Disable' : 'Enable' ?> this account?"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><button class="btn btn-sm btn-ghost btn-block" type="submit"><?= $t['is_active'] ? 'Disable login' : 'Enable login' ?></button></form>
    </div>
  </div>
</div>

<div>
  <?php if ($lease): ?>
  <div class="section-title">Monthly bills</div>
  <div class="list">
    <?php foreach (array_slice($bills, 0, 12) as $b): $st = bill_state($b); ?>
      <div class="list-item">
        <div class="grow"><div class="t"><?= e(bill_label($b)) ?></div><div class="s">Due <?= eth_date_label($b['due_date']) ?><?= (float)$b['paid_amount'] > 0 && $st !== 'paid' ? ' · paid ' . money_short($b['paid_amount']) : '' ?></div></div>
        <div class="right"><div class="amt"><?= money_short($b['amount']) ?></div><?= badge($st) ?></div>
      </div>
    <?php endforeach; ?>
    <?php if (!$bills) echo empty_state('calendar', 'No bills yet'); ?>
  </div>
  <?php endif; ?>

  <div class="section-title">Payments</div>
  <div class="list">
    <?php foreach ($pays as $p): ?>
      <a class="list-item" href="<?= url('admin/payment_view.php?id=' . $p['id']) ?>">
        <div class="grow"><div class="t"><?= e($p['provider'] ?? 'Cash') ?> · <?= e($p['reference_no']) ?></div><div class="s"><?= eth_date_label($p['paid_on']) ?></div></div>
        <div class="right"><div class="amt"><?= money_short($p['amount']) ?></div><?= badge($p['status']) ?></div>
      </a>
    <?php endforeach; ?>
    <?php if (!$pays) echo empty_state('receipt', 'No payments yet'); ?>
  </div>

  <?php if ($past): ?>
  <div class="section-title">Previous rentals</div>
  <div class="list"><?php foreach ($past as $l): ?>
    <div class="list-item"><div class="grow"><div class="t"><?= e($l['unit']) ?></div><div class="s"><?= eth_date_label($l['start_date']) ?> → <?= eth_date_label($l['end_date']) ?></div></div><?= badge('ended') ?></div>
  <?php endforeach; ?></div>
  <?php endif; ?>
</div>
</div>

<?php if ($lease): ?>
<div class="modal" id="cashModal">
  <form class="modal-box" method="post">
    <?= csrf_field() ?><input type="hidden" name="action" value="cash">
    <h3>Record a cash payment</h3>
    <?php foreach ($openBills as $b): ?>
      <label class="check"><input type="checkbox" name="bills[]" value="<?= $b['id'] ?>" data-amount="<?= bill_balance($b) ?>"><div class="grow bold"><?= e(bill_label($b)) ?></div><span><?= money_short(bill_balance($b)) ?></span></label>
    <?php endforeach; ?>
    <div class="form-row" style="margin-top:10px">
      <div class="field"><label>Amount (ETB)</label><input class="input" name="amount" inputmode="decimal" required><div class="hint">Total selected: <span data-total>0.00</span></div></div>
      <div class="field"><label>Date</label><input class="input" type="date" name="paid_on" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>"></div>
    </div>
    <div class="field"><label>Reference (optional)</label><input class="input" name="reference" placeholder="Auto: CASH-…"></div>
    <div class="field"><label>Note</label><input class="input" name="note" placeholder="e.g. Paid in cash at office"></div>
    <button class="btn btn-green btn-block" type="submit"><?= icon('check') ?> Save payment</button>
    <button class="btn btn-ghost btn-block" type="button" data-close style="margin-top:8px">Cancel</button>
  </form>
</div>
<div class="modal" id="endModal">
  <form class="modal-box" method="post">
    <?= csrf_field() ?><input type="hidden" name="action" value="end">
    <h3>End lease for <?= e($lease['unit']) ?>?</h3>
    <p class="small muted mt0">The unit becomes vacant. Unpaid bills before the end date stay on record; future unpaid bills are removed.</p>
    <div class="field"><label>Move-out date</label><input class="input" type="date" name="end_date" value="<?= date('Y-m-d') ?>"></div>
    <button class="btn btn-red btn-block" type="submit">End lease</button>
    <button class="btn btn-ghost btn-block" type="button" data-close style="margin-top:8px">Cancel</button>
  </form>
</div>
<?php endif; ?>
<?php layout_end(); ?>
