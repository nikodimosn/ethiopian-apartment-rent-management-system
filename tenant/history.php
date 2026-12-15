<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$u = require_login('tenant');
$tab = get('tab', 'payments') === 'bills' ? 'bills' : 'payments';

page('History', 'history');
?>
<div class="narrow">
<div class="chips">
  <a class="chip <?= $tab === 'payments' ? 'active' : '' ?>" href="?tab=payments">My payments</a>
  <a class="chip <?= $tab === 'bills' ? 'active' : '' ?>" href="?tab=bills">Monthly bills</a>
</div>

<?php if ($tab === 'payments'):
    $pays = all('SELECT p.*, a.provider FROM payments p LEFT JOIN payment_accounts a ON a.id = p.account_id WHERE p.tenant_id = ? ORDER BY p.id DESC', [$u['id']]);
    if (!$pays): ?>
      <div class="card"><?= empty_state('receipt', 'No payments yet', 'When you upload a receipt it will show here.', '<a class="btn" href="' . url('tenant/pay.php') . '">' . icon('wallet') . ' Pay rent</a>') ?></div>
    <?php else: ?>
    <div class="list">
    <?php foreach ($pays as $p):
        $months = all('SELECT b.eth_year, b.eth_month FROM payment_bills pb JOIN bills b ON b.id = pb.bill_id WHERE pb.payment_id = ? ORDER BY b.eth_year, b.eth_month', [$p['id']]);
        $label = implode(', ', array_map('bill_label', $months)) ?: 'Rent payment';
        $c = ['approved' => 'green', 'pending' => 'blue', 'rejected' => 'red'][$p['status']];
        $tag = $p['status'] === 'approved' ? 'a' : 'div'; ?>
      <<?= $tag ?> class="list-item" <?= $tag === 'a' ? 'href="' . url('receipt.php?id=' . $p['id']) . '"' : '' ?>>
        <span class="avatar ic-box <?= $c ?>"><?= icon($p['status'] === 'approved' ? 'check' : ($p['status'] === 'rejected' ? 'x' : 'clock')) ?></span>
        <div class="grow">
          <div class="t"><?= e($label) ?></div>
          <div class="s"><?= e($p['provider'] ?? '') ?> · <?= e($p['reference_no']) ?></div>
          <div class="tiny faint"><?= eth_date_label($p['paid_on']) ?></div>
          <?php if ($p['status'] === 'rejected' && $p['reject_reason']): ?><div class="tiny" style="color:var(--red);white-space:normal;margin-top:3px">Reason: <?= e($p['reject_reason']) ?></div><?php endif; ?>
        </div>
        <div class="right">
          <div class="amt"><?= money_short($p['amount']) ?></div>
          <?= badge($p['status']) ?>
          <?php if ($p['status'] === 'approved'): ?><div class="tiny" style="margin-top:3px;color:var(--brand-2);font-weight:650">Receipt ›</div><?php endif; ?>
        </div>
      </<?= $tag ?>>
    <?php endforeach; ?>
    </div>
    <?php endif; ?>

<?php else:
    $bills = all('SELECT b.*, ' . PENDING_SQL . " FROM bills b JOIN leases l ON l.id = b.lease_id WHERE l.tenant_id = ? ORDER BY b.eth_year DESC, b.eth_month DESC", [$u['id']]);
    $paid = array_sum(array_column($bills, 'paid_amount'));
    $owed = array_sum(array_map(fn($b) => $b['status'] === 'paid' ? 0 : bill_balance($b), $bills)); ?>
    <div class="stats" style="grid-template-columns:1fr 1fr">
      <div class="stat green"><div class="k"><?= icon('check') ?> Total paid</div><div class="v"><?= money_short($paid) ?> <small>ETB</small></div></div>
      <div class="stat <?= $owed > 0 ? 'red' : '' ?>"><div class="k"><?= icon('wallet') ?> Balance</div><div class="v"><?= money_short($owed) ?> <small>ETB</small></div></div>
    </div>
    <div class="list">
    <?php foreach ($bills as $b): $st = bill_state($b); ?>
      <div class="list-item">
        <div class="grow"><div class="t"><?= e(bill_label($b)) ?></div><div class="s">Due <?= eth_date_label($b['due_date']) ?><?= (float)$b['paid_amount'] > 0 && $st !== 'paid' ? ' · paid ' . money_short($b['paid_amount']) : '' ?></div></div>
        <div class="right"><div class="amt"><?= money_short($b['amount']) ?></div><?= badge($st) ?></div>
      </div>
    <?php endforeach; ?>
    <?php if (!$bills) echo empty_state('calendar', 'No bills yet'); ?>
    </div>
<?php endif; ?>
</div>
<?php layout_end(); ?>
