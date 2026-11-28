<?php
require __DIR__ . '/db.php';
require_roles(['admin', 'staff']);

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

$q = trim($_GET['q'] ?? '');
$wh = (int)($_GET['warehouse'] ?? 0);
$crit = ($_GET['critical'] ?? '') === '1';

$where = [];
$params = [];
if ($q !== '') {
    $where[] = '(p.product_name ILIKE :q1 OR p.sku ILIKE :q2)';
    $params[':q1'] = $params[':q2'] = "%$q%";
}
if ($wh > 0) { $where[] = 'i.warehouse_id = :wh'; $params[':wh'] = $wh; }
if ($crit) $where[] = 'i.quantity_on_hand < 20';
$w = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$sql = "SELECT p.product_name, p.sku, w.warehouse_name, i.quantity_on_hand, i.last_updated_date
        FROM inventory i
        JOIN product p ON i.product_id = p.product_id
        JOIN warehouse w ON i.warehouse_id = w.warehouse_id
        $w
        ORDER BY p.product_name, w.warehouse_name";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$warehouses = $pdo->query('SELECT warehouse_id, warehouse_name FROM warehouse ORDER BY warehouse_name')->fetchAll();

$pageTitle = 'Inventory Overview';
$active = 'stok.php';
require __DIR__ . '/inc/header.php';
?>
<div class="card mb-3"><div class="card-body">
    <form method="get" class="row g-2 align-items-end">
        <div class="col-md-4"><label class="form-label small">Product / SKU</label>
            <input name="q" class="form-control" value="<?= h($q) ?>" placeholder="Search..."></div>
        <div class="col-md-3"><label class="form-label small">Warehouse</label>
            <select name="warehouse" class="form-select"><option value="0">All</option>
                <?php foreach ($warehouses as $x): ?>
                    <option value="<?= (int)$x['warehouse_id'] ?>" <?= $wh === (int)$x['warehouse_id'] ? 'selected' : '' ?>><?= h($x['warehouse_name']) ?></option>
                <?php endforeach; ?>
            </select></div>
        <div class="col-md-2"><div class="form-check mb-2">
            <input class="form-check-input" type="checkbox" name="critical" value="1" id="crit" <?= $crit ? 'checked' : '' ?>>
            <label class="form-check-label" for="crit">Critical / Low Stock (&lt; 20)</label></div></div>
        <div class="col-md-3 d-flex gap-2">
            <button class="btn btn-primary"><i class="bi bi-search"></i> Search</button>
            <a href="stok.php" class="btn btn-outline-secondary">Clear</a>
        </div>
    </form>
</div></div>
<div class="card"><div class="card-body">
    <div class="d-flex justify-content-between mb-3">
        <h6 class="mb-0">Warehouse Stock (Read-Only)</h6>
        <?php if (is_admin()): ?><a href="export.php?t=inventory" class="btn btn-sm btn-outline-success"><i class="bi bi-download"></i> CSV</a><?php endif; ?>
    </div>
    <div class="table-responsive"><table class="table table-hover align-middle">
        <thead class="table-light"><tr><th>Product</th><th>SKU</th><th>Warehouse</th><th>Quantity / Stock</th><th>Status</th><th>Last Updated</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): $low = (int)$r['quantity_on_hand'] < 20; ?>
            <tr class="<?= $low ? 'table-danger' : '' ?>">
                <td><?= h($r['product_name']) ?></td>
                <td><code><?= h($r['sku']) ?></code></td>
                <td><?= h($r['warehouse_name']) ?></td>
                <td class="fw-bold"><?= number_format((int)$r['quantity_on_hand'], 0, ',', '.') ?></td>
                <td><?= $low ? '<span class="badge bg-danger">Critical / Low Stock</span>' : '<span class="badge bg-success">In Stock / Optimal</span>' ?></td>
                <td class="small"><?= h(fmt_dt($r['last_updated_date'])) ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?><tr><td colspan="6" class="text-center text-muted">No records found.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
</div></div>
<?php require __DIR__ . '/inc/footer.php';
