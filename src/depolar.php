<?php
require __DIR__ . '/db.php';
require_role('admin');

if (is_post() && ($_POST['action'] ?? '') === 'add') {
    check_csrf();
    $name = trim($_POST['warehouse_name'] ?? '');
    $loc = trim($_POST['location'] ?? '');
    $cap = (int)($_POST['capacity'] ?? 0);
    if ($name === '' || $loc === '' || $cap <= 0) {
        flash('error', 'Please fill in all fields correctly (capacity > 0).');
    } else {
        $pdo->prepare('INSERT INTO warehouse (warehouse_name, location, capacity) VALUES (?, ?, ?)')->execute([$name, $loc, $cap]);
        audit('Warehouse Added', $name);
        flash('success', 'Warehouse added successfully.');
    }
    redirect('depolar.php');
}

$rows = $pdo->query(
    'SELECT w.*, COALESCE(SUM(i.quantity_on_hand),0) AS used, COUNT(i.inventory_id) AS item_count
     FROM warehouse w LEFT JOIN inventory i ON i.warehouse_id = w.warehouse_id
     GROUP BY w.warehouse_id ORDER BY w.warehouse_id'
)->fetchAll();

$pageTitle = 'Warehouses';
$active = 'depolar.php';
require __DIR__ . '/inc/header.php';
?>
<div class="card"><div class="card-body">
    <div class="d-flex justify-content-between mb-3">
        <h6 class="mb-0">Warehouse Locations & Capacity</h6>
        <div class="d-flex gap-2">
            <a href="export.php?t=warehouses" class="btn btn-sm btn-outline-success"><i class="bi bi-download"></i> CSV</a>
            <button class="btn btn-sm btn-success" data-bs-toggle="modal" data-bs-target="#addModal"><i class="bi bi-plus-lg"></i> New Warehouse</button>
        </div>
    </div>
    <div class="table-responsive"><table class="table align-middle">
        <thead class="table-light"><tr><th>ID</th><th>Warehouse</th><th>Location</th><th>Items</th><th>Stock / Capacity</th><th style="width:25%">Utilization</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r):
            $pct = min(100, round($r['used'] / $r['capacity'] * 100, 1));
            $color = $pct >= 85 ? 'danger' : ($pct >= 60 ? 'warning' : 'success'); ?>
            <tr>
                <td><?= (int)$r['warehouse_id'] ?></td>
                <td><?= h($r['warehouse_name']) ?></td>
                <td><?= h($r['location']) ?></td>
                <td><?= (int)$r['item_count'] ?></td>
                <td><?= number_format((int)$r['used'], 0, ',', '.') ?> / <?= number_format((int)$r['capacity'], 0, ',', '.') ?></td>
                <td>
                    <div class="progress" style="height:20px"><div class="progress-bar bg-<?= $color ?>" style="width:<?= $pct ?>%"><?= $pct ?>%</div></div>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
</div></div>

<div class="modal fade" id="addModal" tabindex="-1"><div class="modal-dialog"><form method="post" class="modal-content">
    <?= csrf_field() ?><input type="hidden" name="action" value="add">
    <div class="modal-header"><h6 class="modal-title">New Warehouse</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body">
        <div class="mb-2"><label class="form-label">Warehouse Name</label><input name="warehouse_name" class="form-control" maxlength="100" required></div>
        <div class="mb-2"><label class="form-label">Location</label><input name="location" class="form-control" maxlength="150" required></div>
        <div class="mb-2"><label class="form-label">Capacity</label><input type="number" min="1" name="capacity" class="form-control" required></div>
    </div>
    <div class="modal-footer"><button class="btn btn-primary">Save</button></div>
</form></div></div>
<?php require __DIR__ . '/inc/footer.php';
