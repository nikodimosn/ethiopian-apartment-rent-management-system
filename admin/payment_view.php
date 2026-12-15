<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$u = require_login('admin');
$id = (int)get('id');
$p = one("SELECT p.*, us.name AS tenant, us.phone, un.name AS unit, b.name AS building, a.provider, a.account_number, l.monthly_rent, l.credit
          FROM payments p JOIN users us ON us.id = p.tenant_id JOIN leases l ON l.id = p.lease_id JOIN units un ON un.id = l.unit_id
          JOIN buildings b ON b.id = un.building_id LEFT JOIN payment_accounts a ON a.id = p.account_id WHERE p.id = ?", [$id]);
if (!$p) { flash('error', 'Payment not found.'); redirect('admin/payments.php'); }

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $p['status'] === 'pending') {
    if (post('action') === 'approve') {
        db()->beginTransaction();
        q("UPDATE payments SET status = 'approved', reviewed_by = ?, reviewed_at = NOW() WHERE id = ? AND status = 'pending'", [$u['id'], $id]);
        $left = apply_payment($id);
        db()->commit();
        notify((int)$p['tenant_id'], 'Payment approved ✓', money($p['amount']) . ' received. Thank you! Your receipt is ready.', 'receipt.php?id=' . $id, null, true);
        flash('success', 'Payment approved and receipt sent to the tenant.' . ($left > 0 ? ' Extra ' . money($left) . ' saved as credit for next months.' : ''));
    } elseif (post('action') === 'reject') {
        $reason = post('reason') ?: 'Payment could not be confirmed.';
        q("UPDATE payments SET status = 'rejected', reject_reason = ?, reviewed_by = ?, reviewed_at = NOW() WHERE id = ?", [$reason, $u['id'], $id]);
        notify((int)$p['tenant_id'], 'Payment rejected', "Ref {$p['reference_no']}: $reason Please upload again.", 'tenant/pay.php', null, true);
        flash('info', 'Payment rejected. The tenant was notified.');
    }
    $next = val("SELECT id FROM payments WHERE status = 'pending' ORDER BY id LIMIT 1");
    redirect($next ? 'admin/payment_view.php?id=' . $next : 'admin/payments.php');
}

$bills = all('SELECT b.*, pb.applied_amount FROM payment_bills pb JOIN bills b ON b.id = pb.bill_id WHERE pb.payment_id = ? ORDER BY b.eth_year, b.eth_month', [$id]);
$selectedTotal = array_sum(array_map('bill_balance', $bills));
$dups = all("SELECT id, status, created_at FROM payments WHERE reference_no = ? AND id <> ?", [$p['reference_no'], $id]);
$sameShot = $p['screenshot'] ? (int)val('SELECT COUNT(*) FROM payments WHERE screenshot = ? AND id <> ?', [$p['screenshot'], $id]) : 0;
$isPdf = $p['screenshot'] && str_ends_with($p['screenshot'], '.pdf');

page('Review payment', 'payments', ['back' => 'admin/payments.php']);
?>
<div class="cols">
<div>
  <?php if ($p['screenshot']): ?>
    <?php if ($isPdf): ?>
      <a class="card row" href="<?= url('file.php?f=' . urlencode($p['screenshot'])) ?>" target="_blank"><span class="avatar ic-box"><?= icon('receipt') ?></span><div class="grow bold">Open PDF receipt</div><?= icon('external') ?></a>
    <?php else: ?>
      <a class="shot" href="<?= url('file.php?f=' . urlencode($p['screenshot'])) ?>" target="_blank"><img src="<?= url('file.php?f=' . urlencode($p['screenshot'])) ?>" alt="Payment screenshot"></a>
      <p class="tiny muted" style="text-align:center;margin:6px 0 14px">Tap the image to open full size</p>
    <?php endif; ?>
  <?php else: ?>
    <div class="card"><?= empty_state('wallet', 'Cash / manual payment', 'Recorded by the owner — no screenshot.') ?></div>
  <?php endif; ?>
</div>
<div>
  <div class="card">
    <div class="row between" style="margin-bottom:6px">
      <div class="row"><span class="avatar"><?= e(initials($p['tenant'])) ?></span><div><div class="bold"><?= e($p['tenant']) ?></div><div class="small muted"><?= e($p['unit']) ?> · <?= e($p['building']) ?></div></div></div>
      <?= badge($p['status']) ?>
    </div>
    <div style="font-size:30px;font-weight:800;margin:8px 0 4px"><?= money($p['amount']) ?></div>
    <?php if (abs($selectedTotal - (float)$p['amount']) > 0.01 && $p['status'] === 'pending'): ?>
      <div class="alert alert-warn" style="margin-top:8px"><?= icon('alert') ?><span>Amount is different from the selected months (<?= money($selectedTotal) ?>). <?= (float)$p['amount'] > $selectedTotal ? 'Extra goes to next unpaid months / credit.' : 'The last month will be marked partly paid.' ?></span></div>
    <?php endif; ?>
    <div class="kv"><span>For months</span><span><?= e(implode(', ', array_map('bill_label', $bills))) ?></span></div>
    <div class="kv"><span>Paid to</span><span><?= e($p['provider'] ?? 'Cash') ?><?= $p['account_number'] ? '<br><small class="muted">' . e($p['account_number']) . '</small>' : '' ?></span></div>
    <div class="kv"><span>Reference</span><span class="row" style="gap:6px;justify-content:flex-end"><code style="font-weight:700"><?= e($p['reference_no']) ?></code><button class="icon-btn" style="width:30px;height:30px" data-copy="<?= e($p['reference_no']) ?>"><?= icon('copy') ?></button></span></div>
    <div class="kv"><span>Date paid</span><span><?= eth_date_label($p['paid_on']) ?><br><small class="muted"><?= greg_label($p['paid_on']) ?></small></span></div>
    <div class="kv"><span>Uploaded</span><span><?= greg_label($p['created_at']) ?> · <?= date('H:i', strtotime($p['created_at'])) ?></span></div>
    <?php if ($p['note']): ?><div class="kv"><span>Note</span><span><?= e($p['note']) ?></span></div><?php endif; ?>
    <?php if ($p['status'] === 'rejected'): ?><div class="kv"><span>Reject reason</span><span style="color:var(--red)"><?= e($p['reject_reason']) ?></span></div><?php endif; ?>
  </div>

  <?php if ($dups || $sameShot): ?>
    <div class="alert alert-error"><?= icon('alert') ?><span>
      <?php if ($dups): ?>This reference number was also used in <?= count($dups) ?> other upload(s) (<?= e(implode(', ', array_map(fn($d) => '#' . $d['id'] . ' ' . $d['status'], $dups))) ?>). <?php endif; ?>
      <?php if ($sameShot): ?>The same screenshot file was uploaded before.<?php endif; ?>
    </span></div>
  <?php endif; ?>

  <?php if ($p['status'] === 'pending'): ?>
    <div class="alert alert-info"><?= icon('shield') ?><span>Before approving, check that the money arrived in your bank or telebirr statement with this reference number.</span></div>
    <form method="post" data-confirm="Approve <?= e(money($p['amount'])) ?> from <?= e($p['tenant']) ?>?">
      <?= csrf_field() ?><input type="hidden" name="action" value="approve">
      <button class="btn btn-green btn-block" type="submit"><?= icon('check') ?> Approve payment</button>
    </form>
    <button class="btn btn-soft-red btn-block" style="margin-top:10px" data-open="rejectModal"><?= icon('x') ?> Reject</button>
  <?php elseif ($p['status'] === 'approved'): ?>
    <a class="btn btn-block" href="<?= url('receipt.php?id=' . $id) ?>"><?= icon('receipt') ?> View receipt</a>
  <?php endif; ?>
  <a class="btn btn-ghost btn-block" style="margin-top:10px" href="<?= url('admin/tenant_view.php?id=' . $p['tenant_id']) ?>"><?= icon('user') ?> Tenant profile</a>
  <a class="btn btn-ghost btn-block" style="margin-top:10px" href="tel:<?= e($p['phone']) ?>"><?= icon('phone') ?> Call <?= e($p['phone']) ?></a>
</div>
</div>

<div class="modal" id="rejectModal">
  <form class="modal-box" method="post">
    <?= csrf_field() ?><input type="hidden" name="action" value="reject">
    <h3>Reject this payment?</h3>
    <div class="field"><label>Reason (the tenant will see this)</label>
      <select class="input" onchange="this.form.reason.value=this.value">
        <option value="">Choose a reason…</option>
        <option>Money not received in the account.</option>
        <option>Screenshot is not clear.</option>
        <option>Wrong amount.</option>
        <option>Reference number does not match.</option>
        <option>Paid to the wrong account.</option>
      </select>
    </div>
    <div class="field"><textarea class="input" name="reason" placeholder="Or write your own reason" required></textarea></div>
    <button class="btn btn-red btn-block" type="submit">Reject payment</button>
    <button class="btn btn-ghost btn-block" type="button" data-close style="margin-top:8px">Cancel</button>
  </form>
</div>
<?php layout_end(); ?>
