<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$u = require_login('admin');
$f = get('f', 'pending');
if (!in_array($f, ['pending', 'approved', 'rejected', 'all'], true)) $f = 'pending';
$counts = [];
foreach (all('SELECT status, COUNT(*) c FROM payments GROUP BY status') as $r) $counts[$r['status']] = (int)$r['c'];

$where = $f === 'all' ? '1=1' : 'p.status = ?';
$params = $f === 'all' ? [] : [$f];
$rows = all("SELECT p.*, us.name AS tenant, un.name AS unit, a.provider FROM payments p JOIN users us ON us.id = p.tenant_id
             JOIN leases l ON l.id = p.lease_id JOIN units un ON un.id = l.unit_id LEFT JOIN payment_accounts a ON a.id = p.account_id
             WHERE $where ORDER BY " . ($f === 'pending' ? 'p.id ASC' : 'p.id DESC') . ' LIMIT 200', $params);

page('Payments', 'payments');
?>
<div class="chips">
  <?php foreach (['pending' => 'To review', 'approved' => 'Approved', 'rejected' => 'Rejected', 'all' => 'All'] as $k => $label): ?>
    <a class="chip <?= $f === $k ? 'active' : '' ?>" href="?f=<?= $k ?>"><?= $label ?><?php if ($k !== 'all' && !empty($counts[$k])): ?><b><?= $counts[$k] ?></b><?php endif; ?></a>
  <?php endforeach; ?>
</div>
<input class="input" placeholder="Search name, unit or reference…" data-filter="#paylist" style="margin-bottom:12px">
<div class="list" id="paylist">
  <?php foreach ($rows as $p): ?>
    <a class="list-item" href="<?= url('admin/payment_view.php?id=' . $p['id']) ?>" data-search="<?= e($p['tenant'] . ' ' . $p['unit'] . ' ' . $p['reference_no']) ?>">
      <span class="avatar <?= ['approved' => 'green', 'rejected' => 'red', 'pending' => 'blue'][$p['status']] ?>"><?= e(initials($p['tenant'])) ?></span>
      <div class="grow">
        <div class="t"><?= e($p['tenant']) ?> <span class="muted" style="font-weight:500">· <?= e($p['unit']) ?></span></div>
        <div class="s"><?= e($p['provider'] ?? 'Cash') ?> · <?= e($p['reference_no']) ?></div>
        <div class="tiny faint"><?= time_ago($p['created_at']) ?></div>
      </div>
      <div class="right"><div class="amt"><?= money_short($p['amount']) ?></div><?= badge($p['status']) ?></div>
    </a>
  <?php endforeach; ?>
  <?php if (!$rows) echo empty_state('receipt', $f === 'pending' ? 'Nothing to review' : 'No payments here', $f === 'pending' ? 'New uploads from tenants will appear here.' : ''); ?>
</div>
<?php layout_end(); ?>
