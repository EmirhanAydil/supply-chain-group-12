<?php
require __DIR__ . '/db.php';
require_role('customer');

$pdo->exec('ALTER TABLE orders ADD COLUMN IF NOT EXISTS warehouse_id INT NOT NULL DEFAULT 1 REFERENCES warehouse(warehouse_id) ON DELETE RESTRICT');

$cid = current_customer_id();
if (!$cid) {
    flash('error', 'Your account is not linked to a customer record. Please contact an administrator.');
}

$warehouses = $pdo->query('SELECT warehouse_id, warehouse_name, location FROM warehouse ORDER BY warehouse_name ASC')->fetchAll();
$whIds = array_map('intval', array_column($warehouses, 'warehouse_id'));
$reqWh = isset($_POST['warehouse_id']) ? (int)$_POST['warehouse_id'] : (isset($_GET['warehouse_id']) ? (int)$_GET['warehouse_id'] : 0);
$selectedWh = in_array($reqWh, $whIds, true) ? $reqWh : ($whIds[0] ?? 1);

$prodStmt = $pdo->prepare(
    'SELECT p.product_id, p.product_name, p.sku, p.unit_price,
            COALESCE(i.quantity_on_hand, 0) AS stock
     FROM product p
     LEFT JOIN inventory i ON p.product_id = i.product_id AND i.warehouse_id = :selected_warehouse_id
     WHERE p.is_active = TRUE
     ORDER BY p.product_id ASC'
);
$prodStmt->execute([':selected_warehouse_id' => $selectedWh]);
$products = $prodStmt->fetchAll();
$byId = array_column($products, null, 'product_id');

if (is_post() && $cid) {
    check_csrf();
    $items = [];
    $total = 0;
    $err = '';
    if (!in_array($selectedWh, $whIds, true)) {
        $err = 'Please select a valid fulfillment warehouse.';
    }
    foreach ((array)($_POST['qty'] ?? []) as $pid => $q) {
        $pid = (int)$pid;
        $q = (int)$q;
        if ($q <= 0) continue;
        if (!isset($byId[$pid])) { $err = 'Invalid product selection.'; break; }
        if ($q > (int)$byId[$pid]['stock']) { $err = 'Insufficient Stock! (' . $byId[$pid]['product_name'] . ') Available: ' . (int)$byId[$pid]['stock'] . ', Requested: ' . $q . '.'; break; }
        $items[$pid] = $q;
        $total += $q * (float)$byId[$pid]['unit_price'];
    }
    if (!$err && !$items) $err = 'Please enter a quantity for at least one product.';

    if ($err) {
        flash('error', $err);
    } else {
        try {
            $pdo->beginTransaction();
            $s = $pdo->prepare("INSERT INTO orders (customer_id, warehouse_id, order_status, total_amount) VALUES (?, ?, 'Pending', ?) RETURNING order_id");
            $s->execute([$cid, $selectedWh, round($total, 2)]);
            $oid = (int)$s->fetchColumn();
            $ins = $pdo->prepare('INSERT INTO order_item (order_id, product_id, quantity, unit_price) VALUES (?, ?, ?, ?)');
            foreach ($items as $pid => $q) $ins->execute([$oid, $pid, $q, $byId[$pid]['unit_price']]);
            $pdo->commit();
            audit('Customer Order', "Order #$oid - " . money($total));
            flash('success', 'Order placed successfully.');
            redirect('siparislerim.php');
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            flash('error', 'Failed to place order.');
        }
    }
}

$pageTitle = 'Catalog / New Order';
$active = 'katalog.php';
require __DIR__ . '/inc/header.php';
?>
<form method="post" class="card"><div class="card-body">
    <?= csrf_field() ?>
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <h6 class="mb-0">Product Catalog</h6>
        <div class="d-flex align-items-center gap-2">
            <label class="form-label small mb-0 text-nowrap">Fulfillment Warehouse:</label>
            <select name="warehouse_id" class="form-select form-select-sm" style="width:auto" onchange="window.location.href='katalog.php?warehouse_id='+this.value">
                <?php foreach ($warehouses as $w): ?>
                    <option value="<?= (int)$w['warehouse_id'] ?>" <?= $selectedWh === (int)$w['warehouse_id'] ? 'selected' : '' ?>><?= h($w['warehouse_name'] . ' (' . $w['location'] . ')') ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>
    <div class="table-responsive"><table class="table align-middle">
        <thead class="table-light"><tr><th>Product</th><th>SKU</th><th>Unit Price</th><th>Warehouse Stock</th><th style="width:140px">Quantity</th></tr></thead>
        <tbody>
        <?php foreach ($products as $p): $out = (int)$p['stock'] <= 0; ?>
            <tr class="<?= $out ? 'text-muted' : '' ?>">
                <td><?= h($p['product_name']) ?></td>
                <td><code><?= h($p['sku']) ?></code></td>
                <td><?= h(money($p['unit_price'])) ?></td>
                <td><?= $out ? '<span class="badge bg-secondary">Out of Stock</span>' : number_format((int)$p['stock'], 0, ',', '.') ?></td>
                <td><input type="number" min="0" max="<?= (int)$p['stock'] ?>" name="qty[<?= (int)$p['product_id'] ?>]" value="0" class="form-control form-control-sm" <?= $out ? 'disabled' : '' ?>></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$products): ?><tr><td colspan="5" class="text-center text-muted">No products available in catalog.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
    <button class="btn btn-primary" <?= $cid ? '' : 'disabled' ?>><i class="bi bi-cart-check"></i> Place Order</button>
</div></form>
<?php require __DIR__ . '/inc/footer.php';
