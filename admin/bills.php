<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$u = require_login('admin');

[$cy, $cm] = to_eth(date('Y-m-d'));
if ($cm === 13) $cm = 12;
$y = (int)get('y', (string)$cy); $m = (int)get('m', (string)$cm);
if ($m < 1 || $m > 12) $m = $cm;
[$py, $pm] = $m === 1 ? [$y - 1, 12] : [$y, $m - 1];
[$ny, $nm] = eth_next_month($y, $m);

$rows = all('SELECT b.*, ' . PENDING_SQL . ", us.id AS tenant_id, us.name AS tenant, us.phone, un.name AS unit, bd.name AS building
             FROM bills b JOIN leases l ON l.id = b.lease_id JOIN users us ON us.id = l.tenant_id JOIN units un ON un.id = l.unit_id JOIN buildings bd ON bd.id = un.building_id
             WHERE b.eth_year = ? AND b.eth_month = ? ORDER BY bd.name, un.name", [$y, $m]);
$expected = array_sum(array_column($rows, 'amount'));
$collected = array_sum(array_column($rows, 'paid_amount'));
$pct = $expected > 0 ? round($collected / $expected * 100) : 0;

if (get('export') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="rent-' . eth_month_name($m) . "-$y.csv\"");
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Building', 'Unit', 'Tenant', 'Phone', 'Month', 'Due date', 'Amount', 'Paid', 'Balance', 'Status']);
    foreach ($rows as $r) fputcsv($out, [$r['building'], $r['unit'], $r['tenant'], $r['phone'], bill_label($r), $r['due_date'], $r['amount'], $r['paid_amount'], bill_balance($r), bill_state($r)]);
    exit;
}

page('Monthly bills', 'bills', ['back' => 'admin/more.php', 'actions' => '<a class="btn btn-ghost" href="?y=' . $y . '&m=' . $m . '&export=csv">' . icon('receipt') . ' Export Excel (CSV)</a>']);
?>
<div class="card row between" style="padding:10px">
  <a class="icon-btn" href="?y=<?= $py ?>&m=<?= $pm ?>"><?= icon('back') ?></a>
  <div style="text-align:center"><div class="bold" style="font-size:17px"><?= eth_month_name($m) ?> <?= $y ?></div><div class="tiny muted"><?= eth_month_name($m, true) ?> · <?= date('M j', strtotime(from_eth($y, $m, 1))) ?> – <?= date('M j, Y', strtotime(from_eth($y, $m, 30))) ?></div></div>
  <a class="icon-btn" href="?y=<?= $ny ?>&m=<?= $nm ?>"><?= icon('chevron') ?></a>
</div>

<div class="stats">
  <div class="stat"><div class="k"><?= icon('calendar') ?> Expected</div><div class="v"><?= money_short($expected) ?></div></div>
  <div class="stat green"><div class="k"><?= icon('check') ?> Collected</div><div class="v"><?= money_short($collected) ?></div><div class="progress"><span style="width:<?= min(100, $pct) ?>%"></span></div></div>
  <div class="stat red"><div class="k"><?= icon('alert') ?> Remaining</div><div class="v"><?= money_short($expected - $collected) ?></div></div>
  <div class="stat blue"><div class="k"><?= icon('users') ?> Paid units</div><div class="v"><?= count(array_filter($rows, fn($r) => $r['status'] === 'paid')) ?><small> / <?= count($rows) ?></small></div></div>
</div>

<div class="list">
  <?php foreach ($rows as $r): $st = bill_state($r); ?>
    <a class="list-item" href="<?= url('admin/tenant_view.php?id=' . $r['tenant_id']) ?>">
      <span class="avatar <?= ['paid' => 'green', 'overdue' => 'red', 'pending' => 'blue', 'partial' => 'amber', 'due' => 'amber'][$st] ?? 'gray' ?>"><?= e(initials($r['tenant'])) ?></span>
      <div class="grow"><div class="t"><?= e($r['unit']) ?> · <?= e($r['tenant']) ?></div><div class="s"><?= e($r['building']) ?> · due <?= eth_date_label($r['due_date']) ?></div></div>
      <div class="right"><div class="amt"><?= money_short($r['amount']) ?></div><?= badge($st) ?></div>
    </a>
  <?php endforeach; ?>
  <?php if (!$rows) echo empty_state('calendar', 'No bills for this month', 'Bills are created automatically for active leases.'); ?>
</div>
<?php layout_end(); ?>
