<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$u = require_login('admin');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a = post('action');
    if ($a === 'building') {
        if (post('name') === '') flash('error', 'Building name is required.');
        elseif ($bid = (int)post('id')) { q('UPDATE buildings SET name = ?, address = ? WHERE id = ?', [post('name'), post('address') ?: null, $bid]); flash('success', 'Building saved.'); }
        else { q('INSERT INTO buildings (name, address) VALUES (?, ?)', [post('name'), post('address') ?: null]); flash('success', 'Building added.'); }
    } elseif ($a === 'unit') {
        $rent = (float)str_replace(',', '', (string)post('monthly_rent'));
        $data = [(int)post('building_id'), post('name'), post('type') ?: 'Apartment', post('floor') ?: null, post('bedrooms') !== '' ? (int)post('bedrooms') : null, $rent, post('notes') ?: null];
        if (post('name') === '' || !val('SELECT COUNT(*) FROM buildings WHERE id = ?', [$data[0]])) flash('error', 'Choose a building and enter the unit name.');
        elseif ($uid = (int)post('id')) { q('UPDATE units SET building_id=?, name=?, type=?, floor=?, bedrooms=?, monthly_rent=?, notes=? WHERE id=?', [...$data, $uid]); flash('success', 'Unit saved.'); }
        else { q('INSERT INTO units (building_id, name, type, floor, bedrooms, monthly_rent, notes) VALUES (?,?,?,?,?,?,?)', $data); flash('success', 'Unit added.'); }
    } elseif ($a === 'delete_unit') {
        $uid = (int)post('id');
        if (val('SELECT COUNT(*) FROM leases WHERE unit_id = ?', [$uid])) flash('error', 'This unit has rental history and cannot be deleted.');
        else { q('DELETE FROM units WHERE id = ?', [$uid]); flash('success', 'Unit deleted.'); }
    } elseif ($a === 'delete_building') {
        $bid = (int)post('id');
        if (val('SELECT COUNT(*) FROM units WHERE building_id = ?', [$bid])) flash('error', 'Remove the units in this building first.');
        else { q('DELETE FROM buildings WHERE id = ?', [$bid]); flash('success', 'Building deleted.'); }
    }
    redirect('admin/properties.php');
}

$buildings = all('SELECT * FROM buildings ORDER BY name');
$units = all("SELECT un.*, l.id AS lease_id, us.id AS tenant_id, us.name AS tenant,
                (SELECT COUNT(*) FROM bills b WHERE b.lease_id = l.id AND b.status <> 'paid' AND b.due_date < CURDATE()) AS late
              FROM units un LEFT JOIN leases l ON l.unit_id = un.id AND l.status = 'active' LEFT JOIN users us ON us.id = l.tenant_id
              ORDER BY un.name");
$byB = [];
foreach ($units as $un) $byB[$un['building_id']][] = $un;

page('Buildings & units', 'properties', ['actions' => '<button class="btn btn-ghost" data-open="bModal">' . icon('building') . ' Building</button><button class="btn" data-open="uModal"' . ($buildings ? '' : ' disabled') . '>' . icon('plus') . ' Unit</button>']);
?>
<?php if (!$buildings): ?>
  <div class="card"><?= empty_state('building', 'Add your first building', 'Then add the houses / units inside it.', '<button class="btn" data-open="bModal">' . icon('plus') . ' Add building</button>') ?></div>
<?php endif; ?>

<?php foreach ($buildings as $b): $list = $byB[$b['id']] ?? []; $occ = count(array_filter($list, fn($x) => $x['lease_id'])); ?>
  <div class="card-title" style="margin:18px 4px 10px">
    <div><h2><?= e($b['name']) ?></h2><div class="small muted"><?= e($b['address'] ?: '') ?><?= $b['address'] ? ' · ' : '' ?><?= $occ ?>/<?= count($list) ?> occupied</div></div>
    <button class="btn btn-sm btn-ghost" data-open="b<?= $b['id'] ?>"><?= icon('edit') ?></button>
  </div>
  <div class="list">
    <?php foreach ($list as $un): ?>
      <div class="list-item">
        <span class="avatar ic-box <?= $un['lease_id'] ? ($un['late'] ? 'red' : 'green') : 'gray' ?>"><?= icon('door') ?></span>
        <div class="grow">
          <div class="t"><?= e($un['name']) ?> <span class="muted" style="font-weight:500">· <?= e($un['type']) ?><?= $un['bedrooms'] !== null ? ' · ' . (int)$un['bedrooms'] . ' bed' : '' ?></span></div>
          <div class="s"><?php if ($un['lease_id']): ?><a href="<?= url('admin/tenant_view.php?id=' . $un['tenant_id']) ?>"><?= e($un['tenant']) ?></a><?php else: ?>Vacant — <a href="<?= url('admin/tenant_form.php?unit=' . $un['id']) ?>">add tenant</a><?php endif; ?></div>
        </div>
        <div class="right"><div class="amt"><?= money_short($un['monthly_rent']) ?></div><?= badge($un['lease_id'] ? ($un['late'] ? 'overdue' : 'occupied') : 'vacant') ?></div>
        <button class="icon-btn" data-open="u<?= $un['id'] ?>" aria-label="Edit"><?= icon('edit') ?></button>
      </div>
    <?php endforeach; ?>
    <?php if (!$list) echo empty_state('door', 'No units yet', '', '<button class="btn btn-sm" data-open="uModal">' . icon('plus') . ' Add unit</button>'); ?>
  </div>
<?php endforeach; ?>

<?php
function building_form(?array $b): void { ?>
  <div class="modal" id="<?= $b ? 'b' . $b['id'] : 'bModal' ?>">
    <div class="modal-box">
    <form method="post">
      <?= csrf_field() ?><input type="hidden" name="action" value="building"><input type="hidden" name="id" value="<?= $b['id'] ?? '' ?>">
      <h3><?= $b ? 'Edit building' : 'Add building' ?></h3>
      <div class="field"><label>Building name</label><input class="input" name="name" value="<?= e($b['name'] ?? '') ?>" placeholder="e.g. Esru Building A" required></div>
      <div class="field"><label>Address / location</label><input class="input" name="address" value="<?= e($b['address'] ?? '') ?>" placeholder="e.g. Bole, Addis Ababa"></div>
      <button class="btn btn-block" type="submit">Save</button>
      <button class="btn btn-ghost btn-block" type="button" data-close style="margin-top:8px">Cancel</button>
    </form>
    <?php if ($b): ?><form method="post" data-confirm="Delete this building?" style="margin-top:8px"><?= csrf_field() ?><input type="hidden" name="action" value="delete_building"><input type="hidden" name="id" value="<?= $b['id'] ?>"><button class="btn btn-soft-red btn-block" type="submit"><?= icon('trash') ?> Delete building</button></form><?php endif; ?>
    </div>
  </div>
<?php }
function unit_form(?array $un, array $buildings): void { ?>
  <div class="modal" id="<?= $un ? 'u' . $un['id'] : 'uModal' ?>">
    <div class="modal-box">
    <form method="post">
      <?= csrf_field() ?><input type="hidden" name="action" value="unit"><input type="hidden" name="id" value="<?= $un['id'] ?? '' ?>">
      <h3><?= $un ? 'Edit unit' : 'Add house / unit' ?></h3>
      <div class="field"><label>Building</label><select class="input" name="building_id" required>
        <?php foreach ($buildings as $b): ?><option value="<?= $b['id'] ?>" <?= ($un['building_id'] ?? 0) == $b['id'] ? 'selected' : '' ?>><?= e($b['name']) ?></option><?php endforeach; ?>
      </select></div>
      <div class="form-row">
        <div class="field"><label>Unit name / no.</label><input class="input" name="name" value="<?= e($un['name'] ?? '') ?>" placeholder="House 1" required></div>
        <div class="field"><label>Type</label><select class="input" name="type">
          <?php foreach (['Apartment', 'House', 'Studio', 'Room', 'Shop', 'Office', 'Warehouse'] as $ty): ?><option <?= ($un['type'] ?? '') === $ty ? 'selected' : '' ?>><?= $ty ?></option><?php endforeach; ?>
        </select></div>
      </div>
      <div class="form-row">
        <div class="field"><label>Floor</label><input class="input" name="floor" value="<?= e($un['floor'] ?? '') ?>" placeholder="G, 1, 2…"></div>
        <div class="field"><label>Bedrooms</label><input class="input" name="bedrooms" inputmode="numeric" value="<?= e($un['bedrooms'] ?? '') ?>"></div>
      </div>
      <div class="field"><label>Monthly rent (ETB)</label><input class="input" name="monthly_rent" inputmode="decimal" value="<?= e(isset($un['monthly_rent']) ? (float)$un['monthly_rent'] : '') ?>" required></div>
      <div class="field"><label>Notes</label><input class="input" name="notes" value="<?= e($un['notes'] ?? '') ?>"></div>
      <button class="btn btn-block" type="submit">Save unit</button>
      <button class="btn btn-ghost btn-block" type="button" data-close style="margin-top:8px">Cancel</button>
    </form>
    <?php if ($un && !$un['lease_id']): ?><form method="post" data-confirm="Delete this unit?" style="margin-top:8px"><?= csrf_field() ?><input type="hidden" name="action" value="delete_unit"><input type="hidden" name="id" value="<?= $un['id'] ?>"><button class="btn btn-soft-red btn-block" type="submit"><?= icon('trash') ?> Delete unit</button></form><?php endif; ?>
    </div>
  </div>
<?php }
building_form(null);
foreach ($buildings as $b) building_form($b);
if ($buildings) { unit_form(null, $buildings); foreach ($units as $un) unit_form($un, $buildings); }
?>
<?php if ($buildings): ?><button class="btn btn-block mob-only" data-open="uModal" style="margin-top:6px"><?= icon('plus') ?> Add unit</button><?php endif; ?>
<button class="btn btn-ghost btn-block mob-only" data-open="bModal" style="margin-top:10px"><?= icon('building') ?> Add building</button>
<?php layout_end(); ?>
