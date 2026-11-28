<?php
require __DIR__ . '/db.php';
require_role('admin');

$suppliers = $pdo->query("SELECT supplier_id, supplier_name FROM supplier WHERE status = 'Aktif' ORDER BY supplier_name")->fetchAll();
$warehouses = $pdo->query('SELECT warehouse_id, warehouse_name FROM warehouse ORDER BY warehouse_name')->fetchAll();
$products = $pdo->query('SELECT product_id, supplier_id, product_name, sku, unit_price FROM product WHERE is_active = TRUE ORDER BY product_name')->fetchAll();

if (is_post()) {
    check_csrf();
    $sid = (int)($_POST['supplier_id'] ?? 0);
    $wid = (int)($_POST['warehouse_id'] ?? 0);
    $pid = (int)($_POST['product_id'] ?? 0);
    $qty = (int)($_POST['quantity'] ?? 0);
    $cost = $_POST['unit_cost'] ?? '';

    $sup = array_column($suppliers, null, 'supplier_id')[$sid] ?? null;
    $prod = array_column($products, null, 'product_id')[$pid] ?? null;
    $whOk = in_array($wid, array_map('intval', array_column($warehouses, 'warehouse_id')), true);

    if (!$sup || !$prod || !$whOk) {
        flash('error', 'Please select a valid supplier, warehouse, and product.');
    } elseif ((int)$prod['supplier_id'] !== $sid) {
        flash('error', 'The selected product does not belong to this supplier.');
    } elseif ($qty <= 0 || !is_numeric($cost) || (float)$cost < 0) {
        flash('error', 'Quantity must be positive and Unit Cost cannot be negative.');
    } else {
        try {
            $pdo->beginTransaction();
            stock_adjust($pdo, $pid, $wid, $qty);
            $pdo->prepare('INSERT INTO stock_purchase (supplier_id, warehouse_id, product_id, quantity, unit_cost, created_by) VALUES (?, ?, ?, ?, ?, ?)')
                ->execute([$sid, $wid, $pid, $qty, $cost, $_SESSION['user_id']]);
            $pdo->prepare('UPDATE product SET unit_price = ? WHERE product_id = ?')->execute([$cost, $pid]);
            $pdo->commit();
            audit('Stock In', 'Procurement Receipt: ' . $prod['product_name'] . ' x' . $qty . ' - ' . $sup['supplier_name']);
            flash('success', 'Procurement received and stock updated successfully.');
            redirect('stok_giris.php');
        } catch (RuntimeException $e) {
            $pdo->rollBack();
            flash('error', $e->getMessage());
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            flash('error', 'A database error occurred while saving.');
        }
    }
}

$recent = $pdo->query(
    'SELECT sp.*, s.supplier_name, w.warehouse_name, p.product_name, u.username
     FROM stock_purchase sp
     JOIN supplier s ON s.supplier_id = sp.supplier_id
     JOIN warehouse w ON w.warehouse_id = sp.warehouse_id
     JOIN product p ON p.product_id = sp.product_id
     LEFT JOIN app_users u ON u.user_id = sp.created_by
     ORDER BY sp.purchase_id DESC LIMIT 10'
)->fetchAll();

$extraScripts = '<script>
document.addEventListener("DOMContentLoaded", function () {
  var sup = document.getElementById("supplier"), prod = document.getElementById("product");
  function filter() {
    var s = sup.value, cur = prod.options[prod.selectedIndex];
    Array.prototype.forEach.call(prod.options, function (o) {
      if (!o.value) return;
      o.hidden = o.disabled = (s !== "" && o.dataset.supplier !== s);
    });
    if (cur && cur.disabled) prod.value = "";
  }
  sup.addEventListener("change", filter); filter();
  prod.addEventListener("change", function () {
    var o = prod.options[prod.selectedIndex];
    if (o && o.dataset.price) document.getElementById("unit_cost").value = o.dataset.price;
  });
});
</script>';

$pageTitle = 'Procurement / Stock In';
$active = 'stok_giris.php';
require __DIR__ . '/inc/header.php';
?>
<div class="row g-3">
<div class="col-lg-5"><div class="card"><div class="card-body">
    <h6 class="mb-3">New Procurement / Stock In</h6>
    <form method="post">
        <?= csrf_field() ?>
        <div class="mb-3"><label class="form-label">Supplier (Active)</label>
            <select name="supplier_id" id="supplier" class="form-select" required>
                <option value="">Select...</option>
                <?php foreach ($suppliers as $s): ?><option value="<?= (int)$s['supplier_id'] ?>"><?= h($s['supplier_name']) ?></option><?php endforeach; ?>
            </select></div>
        <div class="mb-3"><label class="form-label">Warehouse</label>
            <select name="warehouse_id" class="form-select" required>
                <option value="">Select...</option>
                <?php foreach ($warehouses as $w): ?><option value="<?= (int)$w['warehouse_id'] ?>"><?= h($w['warehouse_name']) ?></option><?php endforeach; ?>
            </select></div>
        <div class="mb-3"><label class="form-label">Product</label>
            <select name="product_id" id="product" class="form-select" required>
                <option value="">Select...</option>
                <?php foreach ($products as $p): ?>
                    <option value="<?= (int)$p['product_id'] ?>" data-supplier="<?= (int)$p['supplier_id'] ?>" data-price="<?= h($p['unit_price']) ?>"><?= h($p['product_name']) ?> (<?= h($p['sku']) ?>)</option>
                <?php endforeach; ?>
            </select></div>
        <div class="row">
            <div class="col-6 mb-3"><label class="form-label">Quantity</label>
                <input type="number" min="1" step="1" name="quantity" class="form-control" placeholder="100" required></div>
            <div class="col-6 mb-3"><label class="form-label">Unit Cost (₺)</label>
                <input type="number" min="0" step="0.01" name="unit_cost" id="unit_cost" class="form-control" placeholder="25.50" required></div>
        </div>
        <button class="btn btn-success"><i class="bi bi-box-arrow-in-down"></i> Save / Stock In</button>
    </form>
</div></div></div>
<div class="col-lg-7"><div class="card"><div class="card-body">
    <h6 class="mb-3">Recent Procurements</h6>
    <div class="table-responsive"><table class="table table-sm align-middle">
        <thead class="table-light"><tr><th>Date</th><th>Product</th><th>Supplier</th><th>Warehouse</th><th>Quantity</th><th>Unit Cost</th><th>Total</th></tr></thead>
        <tbody>
        <?php foreach ($recent as $r): ?>
            <tr>
                <td class="small text-nowrap"><?= h(fmt_dt($r['created_at'])) ?></td>
                <td><?= h($r['product_name']) ?></td>
                <td><?= h($r['supplier_name']) ?></td>
                <td><?= h($r['warehouse_name']) ?></td>
                <td><?= (int)$r['quantity'] ?></td>
                <td><?= h(money($r['unit_cost'])) ?></td>
                <td><?= h(money($r['quantity'] * $r['unit_cost'])) ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$recent): ?><tr><td colspan="7" class="text-center text-muted">No records found.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
</div></div></div>
</div>
<?php require __DIR__ . '/inc/footer.php';
