<?php
require __DIR__ . '/includes/bootstrap.php';
$u = require_login();
$id = (int)get('id');
$p = one("SELECT p.*, us.name AS tenant, us.phone, un.name AS unit, b.name AS building, a.provider, a.method, rv.name AS reviewer
          FROM payments p JOIN users us ON us.id = p.tenant_id JOIN leases l ON l.id = p.lease_id
          JOIN units un ON un.id = l.unit_id JOIN buildings b ON b.id = un.building_id
          LEFT JOIN payment_accounts a ON a.id = p.account_id LEFT JOIN users rv ON rv.id = p.reviewed_by
          WHERE p.id = ? AND p.status = 'approved'", [$id]);
if (!$p || ($u['role'] !== 'admin' && (int)$p['tenant_id'] !== (int)$u['id'])) { flash('error', 'Receipt not found.'); redirect('index.php'); }
$bills = all('SELECT b.*, pb.applied_amount FROM payment_bills pb JOIN bills b ON b.id = pb.bill_id WHERE pb.payment_id = ? AND pb.applied_amount > 0 ORDER BY b.eth_year, b.eth_month', [$id]);

page('Receipt', $u['role'] === 'admin' ? 'payments' : 'history', ['back' => $u['role'] === 'admin' ? 'admin/payment_view.php?id=' . $id : 'tenant/history.php']);
?>
<div class="receipt">
  <div class="receipt-top">
    <div class="tick"><?= icon('check') ?></div>
    <div style="opacity:.8;font-size:13px"><?= e(setting('business_name', 'Esru Apartment')) ?> · Rent receipt</div>
    <div class="receipt-amount"><?= money($p['amount']) ?></div>
    <div style="opacity:.8;font-size:13px">Receipt no. <?= receipt_no((int)$p['id']) ?></div>
  </div>
  <div class="receipt-body">
    <div class="kv"><span>Tenant</span><span><?= e($p['tenant']) ?></span></div>
    <div class="kv"><span>Phone</span><span><?= e($p['phone']) ?></span></div>
    <div class="kv"><span>Unit</span><span><?= e($p['unit']) ?> · <?= e($p['building']) ?></span></div>
    <div class="kv"><span>Paid for</span><span><?= e(implode(', ', array_map('bill_label', $bills)) ?: 'Credit / advance') ?></span></div>
    <div class="kv"><span>Payment method</span><span><?= e($p['provider'] ?: '—') ?></span></div>
    <div class="kv"><span>Transaction ref.</span><span style="font-family:ui-monospace,monospace"><?= e($p['reference_no']) ?></span></div>
    <div class="kv"><span>Date paid</span><span><?= eth_date_label($p['paid_on']) ?><br><small class="muted"><?= greg_label($p['paid_on']) ?></small></span></div>
    <div class="kv"><span>Approved</span><span><?= $p['reviewed_at'] ? eth_date_label($p['reviewed_at']) : '' ?><?= $p['reviewer'] ? '<br><small class="muted">by ' . e($p['reviewer']) . '</small>' : '' ?></span></div>
    <?php if (count($bills) > 1): ?>
      <div class="divider"></div>
      <?php foreach ($bills as $b): ?><div class="kv"><span><?= bill_label($b) ?></span><span><?= money($b['applied_amount']) ?></span></div><?php endforeach; ?>
    <?php endif; ?>
    <div class="row no-print" style="margin-top:18px">
      <button class="btn btn-block" onclick="window.print()"><?= icon('printer') ?> Print / Save PDF</button>
    </div>
  </div>
</div>
<?php layout_end(); ?>
