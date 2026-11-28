<?php
require __DIR__ . '/db.php';
require_role('admin');

$reasonsIn = ['Procurement Receipt', 'Inventory Surplus', 'Return Receipt'];
$reasonsOut = ['Customer Shipment', 'Damage / Scrap', 'Inventory Shortage', 'Supplier Return'];
$noteRequired = ['Inventory Surplus', 'Damage / Scrap', 'Inventory Shortage'];

$warehouses = $pdo->query('SELECT warehouse_id, warehouse_name FROM warehouse ORDER BY warehouse_name')->fetchAll();
$whIds = array_map('intval', array_column($warehouses, 'warehouse_id'));

if (is_post()) {
    check_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'toggle') {
        $id = (int)($_POST['id'] ?? 0);
        $pdo->prepare('UPDATE product SET is_active = NOT is_active WHERE product_id = ?')->execute([$id]);
        audit('Product Status', "Product #$id active/inactive toggled");
        flash('success', 'Product status updated successfully.');
    } elseif ($action === 'stock_in' || $action === 'stock_out') {
        $in = $action === 'stock_in';
        $pid = (int)($_POST['product_id'] ?? 0);
        $wid = (int)($_POST['warehouse_id'] ?? 0);
        $qty = (int)($_POST['quantity'] ?? 0);
        $type = $_POST['move_type'] ?? '';
        $note = trim($_POST['note'] ?? '');

        $ps = $pdo->prepare('SELECT product_name FROM product WHERE product_id = ?');
        $ps->execute([$pid]);
        $pname = $ps->fetchColumn();

        if ($pname === false || !in_array($wid, $whIds, true)) {
            flash('error', 'Invalid product or warehouse.');
        } elseif ($qty <= 0) {
            flash('error', 'Quantity must be a positive integer.');
        } elseif (!in_array($type, $in ? $reasonsIn : $reasonsOut, true)) {
            flash('error', 'Invalid transaction type.');
        } elseif ($note === '' && in_array($type, $noteRequired, true)) {
            flash('error', "A note is required for '$type'.");
        } else {
            try {
                $pdo->beginTransaction();
                stock_adjust($pdo, $pid, $wid, $in ? $qty : -$qty);
                $pdo->commit();
                $wn = array_column($warehouses, 'warehouse_name', 'warehouse_id')[$wid];
                audit($in ? 'Stock In' : 'Stock Out',
                    "$type: $pname x$qty - $wn" . ($note !== '' ? " | Note: $note" : ''));
                flash('success', ($in ? 'Stock In' : 'Stock Out') . " completed: $pname x$qty");
            } catch (RuntimeException $e) {
                $pdo->rollBack();
                flash('error', $e->getMessage());
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                flash('error', 'Database error occurred.');
            }
        }
    }
    redirect('urunler.php' . ($_GET ? '?' . http_build_query($_GET) : ''));
}

$q = trim($_GET['q'] ?? '');
$sup = (int)($_GET['supplier'] ?? 0);
$st = $_GET['status'] ?? '';

$where = [];
$params = [];
if ($q !== '') {
    $where[] = '(p.product_name ILIKE :q1 OR p.sku ILIKE :q2)';
    $params[':q1'] = $params[':q2'] = "%$q%";
}
if ($sup > 0) { $where[] = 'p.supplier_id = :sup'; $params[':sup'] = $sup; }
if ($st === 'active') $where[] = 'p.is_active = TRUE';
if ($st === 'passive') $where[] = 'p.is_active = FALSE';
$w = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$cnt = $pdo->prepare("SELECT COUNT(*) FROM product p $w");
$cnt->execute($params);
[$page, $pages, $offset, $per] = paginate((int)$cnt->fetchColumn());

$stmt = $pdo->prepare(
    "SELECT p.*, s.supplier_name, COALESCE(inv.total_stock, 0) AS total_stock
     FROM product p
     JOIN supplier s ON s.supplier_id = p.supplier_id
     LEFT JOIN (SELECT product_id, SUM(quantity_on_hand) AS total_stock FROM inventory GROUP BY product_id) inv ON inv.product_id = p.product_id
     $w ORDER BY p.product_id LIMIT $per OFFSET $offset"
);
$stmt->execute($params);
$rows = $stmt->fetchAll();
$suppliers = $pdo->query('SELECT supplier_id, supplier_name FROM supplier ORDER BY supplier_name')->fetchAll();

$extraScripts = '<script>
document.addEventListener("show.bs.modal", function (e) {
  var b = e.relatedTarget; if (!b || !b.dataset.id) return;
  var m = e.target;
  m.querySelector("[name=product_id]").value = b.dataset.id;
  m.querySelector(".product-name").textContent = b.dataset.name;
});
</script>';

$pageTitle = 'Products';
$active = 'urunler.php';
require __DIR__ . '/inc/header.php';

function stock_modal(string $id, string $action, string $title, string $btnClass, array $reasons, array $warehouses): void { ?>
<div class="modal fade" id="<?= h($id) ?>" tabindex="-1"><div class="modal-dialog"><form method="post" class="modal-content">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="<?= h($action) ?>">
    <input type="hidden" name="product_id" value="">
    <div class="modal-header"><h6 class="modal-title"><?= h($title) ?>: <span class="product-name fw-bold"></span></h6>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body">
        <div class="mb-2"><label class="form-label">Warehouse</label>
            <select name="warehouse_id" class="form-select" required>
                <option value="">Select...</option>
                <?php foreach ($warehouses as $x): ?><option value="<?= (int)$x['warehouse_id'] ?>"><?= h($x['warehouse_name']) ?></option><?php endforeach; ?>
            </select></div>
        <div class="mb-2"><label class="form-label">Quantity</label>
            <input type="number" name="quantity" min="1" step="1" class="form-control" required></div>
        <div class="mb-2"><label class="form-label">Transaction Type</label>
            <select name="move_type" class="form-select" required>
                <?php foreach ($reasons as $r): ?><option><?= h($r) ?></option><?php endforeach; ?>
            </select></div>
        <div class="mb-2"><label class="form-label">Note <small class="text-muted">(required for count / scrap adjustments)</small></label>
            <textarea name="note" class="form-control" rows="2" maxlength="300"></textarea></div>
    </div>
    <div class="modal-footer"><button class="btn <?= h($btnClass) ?>">Save</button></div>
</form></div></div>
<?php }
?>
<div class="card mb-3"><div class="card-body">
    <form method="get" class="row g-2 align-items-end">
        <div class="col-md-4"><label class="form-label small">Product / SKU</label>
            <input type="text" name="q" class="form-control" value="<?= h($q) ?>" placeholder="Search..."></div>
        <div class="col-md-3"><label class="form-label small">Supplier</label>
            <select name="supplier" class="form-select"><option value="0">All</option>
                <?php foreach ($suppliers as $s): ?>
                    <option value="<?= (int)$s['supplier_id'] ?>" <?= $sup === (int)$s['supplier_id'] ? 'selected' : '' ?>><?= h($s['supplier_name']) ?></option>
                <?php endforeach; ?>
            </select></div>
        <div class="col-md-2"><label class="form-label small">Status</label>
            <select name="status" class="form-select">
                <option value="">All</option>
                <option value="active" <?= $st === 'active' ? 'selected' : '' ?>>Active</option>
                <option value="passive" <?= $st === 'passive' ? 'selected' : '' ?>>Inactive</option>
            </select></div>
        <div class="col-md-3 d-flex gap-2">
            <button class="btn btn-primary"><i class="bi bi-search"></i> Search</button>
            <a href="urunler.php" class="btn btn-outline-secondary">Clear</a>
        </div>
    </form>
</div></div>

<div class="card"><div class="card-body">
    <div class="d-flex justify-content-between mb-3">
        <h6 class="mb-0">Products</h6>
        <div class="d-flex gap-2">
            <a href="export.php?t=products" class="btn btn-sm btn-outline-success"><i class="bi bi-download"></i> CSV</a>
            <a href="ekle.php" class="btn btn-sm btn-success"><i class="bi bi-plus-lg"></i> New Product</a>
        </div>
    </div>
    <div class="table-responsive">
    <table class="table table-hover align-middle">
        <thead class="table-light"><tr><th>ID</th><th>Product</th><th>SKU</th><th>Supplier</th><th>Unit Price</th><th>Total Stock</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): $stock = (int)$r['total_stock']; ?>
            <tr>
                <td><?= (int)$r['product_id'] ?></td>
                <td><?= h($r['product_name']) ?></td>
                <td><code><?= h($r['sku']) ?></code></td>
                <td><?= h($r['supplier_name']) ?></td>
                <td><?= h(money($r['unit_price'])) ?></td>
                <td><span class="fw-bold <?= $stock < 20 ? 'text-danger' : '' ?>"><?= number_format($stock, 0, ',', '.') ?></span></td>
                <td><?= $r['is_active'] ? '<span class="badge bg-success">Active</span>' : '<span class="badge bg-secondary">Inactive</span>' ?></td>
                <td class="text-end text-nowrap">
                    <button type="button" class="btn btn-sm btn-success" data-bs-toggle="modal" data-bs-target="#stockInModal"
                            data-id="<?= (int)$r['product_id'] ?>" data-name="<?= h($r['product_name']) ?>">+ Stock In</button>
                    <button type="button" class="btn btn-sm btn-danger" data-bs-toggle="modal" data-bs-target="#stockOutModal"
                            data-id="<?= (int)$r['product_id'] ?>" data-name="<?= h($r['product_name']) ?>">- Stock Out</button>
                    <form method="post" class="d-inline">
                        <?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int)$r['product_id'] ?>">
                        <button class="btn btn-sm btn-outline-secondary" title="Active / Inactive"><i class="bi bi-toggle-<?= $r['is_active'] ? 'on' : 'off' ?>"></i></button>
                    </form>
                    <a href="duzenle.php?id=<?= (int)$r['product_id'] ?>" class="btn btn-sm btn-warning" title="Edit"><i class="bi bi-pencil"></i></a>
                    <form action="sil.php" method="post" class="d-inline" onsubmit="return confirm('Are you sure you want to delete this product?')">
                        <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$r['product_id'] ?>">
                        <button class="btn btn-sm btn-outline-danger" title="Delete"><i class="bi bi-trash"></i></button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?><tr><td colspan="8" class="text-center text-muted">No records found.</td></tr><?php endif; ?>
        </tbody>
    </table>
    </div>
    <?php render_pagination($page, $pages); ?>
</div></div>
<?php
stock_modal('stockInModal', 'stock_in', '+ Stock In', 'btn-success', $reasonsIn, $warehouses);
stock_modal('stockOutModal', 'stock_out', '- Stock Out', 'btn-danger', $reasonsOut, $warehouses);
require __DIR__ . '/inc/footer.php';
