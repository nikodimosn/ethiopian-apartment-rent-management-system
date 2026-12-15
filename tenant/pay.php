<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$u = require_login('tenant');

$lease = one("SELECT l.*, un.name AS unit FROM leases l JOIN units un ON un.id = l.unit_id WHERE l.tenant_id = ? AND l.status = 'active' ORDER BY l.id DESC LIMIT 1", [$u['id']]);
if (!$lease) { flash('error', 'You have no active rental.'); redirect('tenant/'); }

$open = all('SELECT b.*, ' . PENDING_SQL . " FROM bills b WHERE b.lease_id = ? AND b.status <> 'paid' ORDER BY b.eth_year, b.eth_month", [$lease['id']]);
$open = array_values(array_filter($open, fn($b) => !$b['has_pending']));
$advance = advance_months($lease, 6);
$accounts = all('SELECT * FROM payment_accounts WHERE is_active = 1 ORDER BY sort_order, id');

$err = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $billIds = array_map('intval', (array)post('bills', []));
    $adv = (array)post('advance', []);
    $amount = (float)str_replace(',', '', (string)post('amount'));
    $ref = normalize_ref((string)post('reference'));
    $paidOn = (string)post('paid_on');
    $accountId = (int)post('account_id');

    $validOpen = array_column($open, 'id');
    $billIds = array_values(array_intersect($billIds, $validOpen));
    $advValid = [];
    foreach ($advance as $a) if (in_array($a['y'] . '-' . $a['m'], $adv, true)) $advValid[] = $a;

    if (!$billIds && !$advValid) $err[] = 'Choose at least one month you are paying for.';
    if ($amount <= 0) $err[] = 'Enter the amount you transferred.';
    if (strlen($ref) < 4) $err[] = 'Enter the transaction reference number from your receipt.';
    elseif (val("SELECT COUNT(*) FROM payments WHERE reference_no = ? AND status <> 'rejected'", [$ref])) $err[] = 'This reference number was already used. Each transfer can only be uploaded once.';
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $paidOn) || $paidOn > date('Y-m-d')) $err[] = 'Choose a valid payment date.';
    if (!val('SELECT COUNT(*) FROM payment_accounts WHERE id = ? AND is_active = 1', [$accountId])) $err[] = 'Choose where you sent the money.';

    if (!$err) {
        try {
            $shot = save_upload('screenshot', 'pay');
        } catch (RuntimeException $e) { $err[] = $e->getMessage(); }
    }
    if (!$err) {
        db()->beginTransaction();
        foreach ($advValid as $a) { $id = ensure_bill($lease, $a['y'], $a['m']); if ($id) $billIds[] = $id; }
        q('INSERT INTO payments (tenant_id, lease_id, account_id, amount, reference_no, paid_on, screenshot, note) VALUES (?,?,?,?,?,?,?,?)',
            [$u['id'], $lease['id'], $accountId, $amount, $ref, $paidOn, $shot, post('note') ?: null]);
        $pid = (int)db()->lastInsertId();
        foreach (array_unique($billIds) as $bid) q('INSERT INTO payment_bills (payment_id, bill_id) VALUES (?,?)', [$pid, $bid]);
        db()->commit();
        notify_admins("New payment from {$lease['unit']}", "{$u['name']} uploaded " . money($amount) . " (ref $ref).", 'admin/payment_view.php?id=' . $pid);
        flash('success', 'Receipt uploaded! The owner will check it and you will be notified.');
        redirect('tenant/history.php');
    }
}
$selBills = $_POST ? array_map('intval', (array)post('bills', [])) : array_column($open, 'id');
$selAdv = (array)post('advance', []);

page('Pay rent', 'pay', ['back' => 'tenant/']);
?>
<div class="narrow">
<?php foreach ($err as $m): ?><div class="alert alert-error"><?= icon('alert') ?><span><?= e($m) ?></span></div><?php endforeach; ?>

<form method="post" enctype="multipart/form-data">
<?= csrf_field() ?>

<!-- STEP 1 -->
<div class="card">
  <div class="card-title"><h2><span class="step-num">1</span>Which months?</h2></div>
  <?php foreach ($open as $b): $st = bill_state($b); ?>
    <label class="check">
      <input type="checkbox" name="bills[]" value="<?= $b['id'] ?>" data-amount="<?= bill_balance($b) ?>" <?= in_array((int)$b['id'], $selBills, true) ? 'checked' : '' ?>>
      <div class="grow"><div class="bold"><?= e(bill_label($b)) ?></div><div class="tiny muted">Due <?= eth_date_label($b['due_date']) ?></div></div>
      <div class="right"><div class="bold"><?= money_short(bill_balance($b)) ?></div><?= badge($st) ?></div>
    </label>
  <?php endforeach; ?>
  <?php if ($advance): ?>
    <details <?= $open ? '' : 'open' ?> style="margin-top:6px">
      <summary class="small bold" style="cursor:pointer;color:var(--brand-2);padding:6px 0">+ Pay future months in advance</summary>
      <div style="margin-top:8px">
      <?php foreach ($advance as $a): $k = $a['y'] . '-' . $a['m']; ?>
        <label class="check">
          <input type="checkbox" name="advance[]" value="<?= $k ?>" data-amount="<?= $a['amount'] ?>" <?= in_array($k, $selAdv, true) ? 'checked' : '' ?>>
          <div class="grow"><div class="bold"><?= e($a['label']) ?></div><div class="tiny muted">Advance</div></div>
          <div class="bold"><?= money_short($a['amount']) ?></div>
        </label>
      <?php endforeach; ?>
      </div>
    </details>
  <?php endif; ?>
  <div class="row between" style="margin-top:12px;padding-top:12px;border-top:1px solid var(--line)">
    <span class="muted bold">Total to pay</span>
    <span style="font-size:22px;font-weight:800"><span data-total>0.00</span> <small class="muted" style="font-size:13px">ETB</small></span>
  </div>
</div>

<!-- STEP 2 -->
<div class="card">
  <div class="card-title"><h2><span class="step-num">2</span>Send the money</h2></div>
  <p class="small muted mt0">Copy the account number, open your bank or wallet app, and transfer the total.</p>
  <?php foreach ($accounts as $a): $abbr = ['bank' => 'BANK', 'telebirr' => 'tele', 'cbebirr' => 'CBE', 'mpesa' => 'M-P', 'other' => '•••'][$a['method']]; ?>
    <div class="acct">
      <div class="acct-head">
        <span class="acct-logo <?= e($a['method']) ?>"><?= e($abbr) ?></span>
        <div class="grow"><div class="bold"><?= e($a['provider']) ?></div><div class="tiny muted"><?= e($a['account_name']) ?></div></div>
      </div>
      <div class="acct-num">
        <code><?= e($a['account_number']) ?></code>
        <button type="button" class="btn btn-sm" data-copy="<?= e($a['account_number']) ?>"><?= icon('copy') ?> Copy</button>
      </div>
      <div class="acct-actions">
        <button type="button" class="btn btn-ghost btn-sm" data-copy="0" data-copy-total><?= icon('copy') ?> Copy amount</button>
        <?php if ($a['app_link']): ?><a class="btn btn-ghost btn-sm" href="<?= e($a['app_link']) ?>"><?= icon('external') ?> Open app</a><?php endif; ?>
        <?php if ($a['ussd']): ?><a class="btn btn-ghost btn-sm" href="tel:<?= e(str_replace('#', '%23', $a['ussd'])) ?>"><?= icon('phone') ?> Dial <?= e($a['ussd']) ?></a><?php endif; ?>
      </div>
    </div>
  <?php endforeach; ?>
  <?php if (!$accounts): ?><div class="alert alert-warn"><?= icon('alert') ?><span>The owner has not added payment accounts yet.</span></div><?php endif; ?>
</div>

<!-- STEP 3 -->
<div class="card">
  <div class="card-title"><h2><span class="step-num">3</span>Upload your receipt</h2></div>
  <div class="field">
    <label class="drop">
      <input type="file" name="screenshot" accept="image/*,application/pdf" data-preview required>
      <?= icon('upload') ?>
      <strong>Tap to add screenshot</strong>
      <span class="tiny fname">Photo or screenshot of the transfer (JPG, PNG, PDF)</span>
    </label>
  </div>
  <div class="field">
    <label>Paid to</label>
    <select class="input" name="account_id" required>
      <option value="">Choose account…</option>
      <?php foreach ($accounts as $a): ?><option value="<?= $a['id'] ?>" <?= (int)post('account_id') === (int)$a['id'] ? 'selected' : '' ?>><?= e($a['provider']) ?> · <?= e($a['account_number']) ?></option><?php endforeach; ?>
    </select>
  </div>
  <div class="field">
    <label>Transaction reference number</label>
    <input class="input" name="reference" value="<?= e(post('reference')) ?>" placeholder="e.g. FT26348XXXXX" autocapitalize="characters" required style="font-family:ui-monospace,monospace">
    <div class="hint">Find it on your SMS or bank receipt (CBE: starts with “FT”, telebirr: Transaction ID).</div>
  </div>
  <div class="form-row">
    <div class="field">
      <label>Amount sent (ETB)</label>
      <input class="input" name="amount" type="text" inputmode="decimal" value="<?= e(post('amount')) ?>" required>
    </div>
    <div class="field">
      <label>Date paid</label>
      <input class="input" name="paid_on" type="date" value="<?= e(post('paid_on', date('Y-m-d'))) ?>" max="<?= date('Y-m-d') ?>" required>
    </div>
  </div>
  <div class="field">
    <label>Note (optional)</label>
    <input class="input" name="note" value="<?= e(post('note')) ?>" placeholder="Anything the owner should know">
  </div>
  <button class="btn btn-accent btn-block" type="submit"><?= icon('upload') ?> Submit payment</button>
</div>
</form>
</div>
<?php layout_end(); ?>
