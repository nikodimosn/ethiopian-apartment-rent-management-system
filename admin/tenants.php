<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$u = require_login('admin');
$f = get('f', 'active');

$rows = all("SELECT us.*, l.id AS lease_id, un.name AS unit, bd.name AS building, l.monthly_rent,
               (SELECT COALESCE(SUM(b.amount - b.paid_amount),0) FROM bills b WHERE b.lease_id = l.id AND b.status <> 'paid' AND b.due_date < CURDATE()) AS overdue,
               (SELECT COUNT(*) FROM payments p WHERE p.tenant_id = us.id AND p.status = 'pending') AS pending
             FROM users us
             LEFT JOIN leases l ON l.tenant_id = us.id AND l.status = 'active'
             LEFT JOIN units un ON un.id = l.unit_id LEFT JOIN buildings bd ON bd.id = un.building_id
             WHERE us.role = 'tenant' ORDER BY us.is_active DESC, bd.name, un.name, us.name");
$counts = ['active' => 0, 'late' => 0, 'none' => 0, 'all' => count($rows)];
foreach ($rows as $r) {
    if ($r['lease_id']) $counts['active']++; else $counts['none']++;
    if ($r['overdue'] > 0) $counts['late']++;
}
$rows = array_filter($rows, fn($r) => match ($f) {
    'late' => $r['overdue'] > 0, 'none' => !$r['lease_id'], 'all' => true, default => (bool)$r['lease_id'],
});

page('Tenants', 'tenants', ['actions' => '<a class="btn" href="' . url('admin/tenant_form.php') . '">' . icon('plus') . ' Register tenant</a>']);
?>
<div class="chips">
  <?php foreach (['active' => 'Renting', 'late' => 'Late', 'none' => 'No house', 'all' => 'All'] as $k => $label): ?>
    <a class="chip <?= $f === $k ? 'active' : '' ?>" href="?f=<?= $k ?>"><?= $label ?> <b><?= $counts[$k] ?></b></a>
  <?php endforeach; ?>
</div>
<input class="input" placeholder="Search name, phone or unit…" data-filter="#tlist" style="margin-bottom:12px">
<div class="list" id="tlist">
  <?php foreach ($rows as $r): ?>
    <a class="list-item" href="<?= url('admin/tenant_view.php?id=' . $r['id']) ?>" data-search="<?= e($r['name'] . ' ' . $r['phone'] . ' ' . $r['unit'] . ' ' . $r['building']) ?>">
      <span class="avatar <?= $r['overdue'] > 0 ? 'red' : ($r['lease_id'] ? '' : 'gray') ?>"><?= e(initials($r['name'])) ?></span>
      <div class="grow">
        <div class="t"><?= e($r['name']) ?><?= $r['is_active'] ? '' : ' <span class="badge badge-gray">Disabled</span>' ?></div>
        <div class="s"><?= $r['unit'] ? e($r['unit'] . ' · ' . $r['building']) : 'No house assigned' ?> · <?= e($r['phone']) ?></div>
      </div>
      <div class="right">
        <?php if ($r['overdue'] > 0): ?><div class="amt" style="color:var(--red)"><?= money_short($r['overdue']) ?></div><?= badge('overdue') ?>
        <?php elseif ($r['pending']): ?><?= badge('pending') ?>
        <?php elseif ($r['lease_id']): ?><div class="amt"><?= money_short($r['monthly_rent']) ?></div><span class="badge badge-green">Up to date</span>
        <?php endif; ?>
      </div>
    </a>
  <?php endforeach; ?>
  <?php if (!$rows) echo empty_state('users', 'No tenants here', 'Register a tenant and assign a house to start tracking rent.', '<a class="btn" href="' . url('admin/tenant_form.php') . '">' . icon('plus') . ' Register tenant</a>'); ?>
</div>
<?php layout_end(); ?>
