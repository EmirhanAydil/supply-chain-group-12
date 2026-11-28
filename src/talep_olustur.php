<?php
require __DIR__ . '/db.php';
require_role('staff');

$products = $pdo->query('SELECT product_id, product_name, sku FROM product WHERE is_active = TRUE ORDER BY product_name')->fetchAll();
$warehouses = $pdo->query('SELECT warehouse_id, warehouse_name FROM warehouse ORDER BY warehouse_name')->fetchAll();
$v = ['product_id' => 0, 'warehouse_id' => 0, 'quantity' => '', 'urgency' => 'Normal', 'note' => ''];

if (is_post()) {
    check_csrf();
    $v = [
        'product_id' => (int)($_POST['product_id'] ?? 0),
        'warehouse_id' => (int)($_POST['warehouse_id'] ?? 0),
        'quantity' => (int)($_POST['quantity'] ?? 0),
        'urgency' => in_array($_POST['urgency'] ?? '', ['Normal', 'Acil'], true) ? $_POST['urgency'] : 'Normal',
        'note' => trim($_POST['note'] ?? ''),
    ];
    $okP = in_array($v['product_id'], array_map('intval', array_column($products, 'product_id')), true);
    $okW = in_array($v['warehouse_id'], array_map('intval', array_column($warehouses, 'warehouse_id')), true);
    if (!$okP || !$okW || $v['quantity'] <= 0) {
        flash('error', 'Please select a valid product, warehouse, and quantity.');
    } else {
        $pdo->prepare("INSERT INTO purchase_request (requested_by, product_id, warehouse_id, quantity, urgency, status, note) VALUES (?, ?, ?, ?, ?, 'Onay Bekliyor', ?)")
            ->execute([$_SESSION['user_id'], $v['product_id'], $v['warehouse_id'], $v['quantity'], $v['urgency'], $v['note'] ?: null]);
        audit('Request Created', 'Product #' . $v['product_id'] . ' x' . $v['quantity'] . ' (' . ($v['urgency'] === 'Acil' ? 'Urgent' : 'Normal') . ')');
        flash('success', 'Your material request has been submitted for approval.');
        redirect('taleplerim.php');
    }
}

$pageTitle = 'New Material Request';
$active = 'talep_olustur.php';
require __DIR__ . '/inc/header.php';
?>
<div class="row"><div class="col-lg-7"><div class="card"><div class="card-body">
    <h6 class="mb-3">Material Request Form</h6>
    <form method="post">
        <?= csrf_field() ?>
        <div class="mb-3"><label class="form-label">Product</label>
            <select name="product_id" class="form-select" required>
                <option value="">Select...</option>
                <?php foreach ($products as $p): ?>
                    <option value="<?= (int)$p['product_id'] ?>" <?= $v['product_id'] === (int)$p['product_id'] ? 'selected' : '' ?>><?= h($p['product_name']) ?> (<?= h($p['sku']) ?>)</option>
                <?php endforeach; ?>
            </select></div>
        <div class="row">
            <div class="col-md-6 mb-3"><label class="form-label">Quantity</label>
                <input type="number" min="1" name="quantity" class="form-control" required value="<?= h($v['quantity']) ?>"></div>
            <div class="col-md-6 mb-3"><label class="form-label">Urgency</label>
                <select name="urgency" class="form-select">
                    <option value="Normal" <?= $v['urgency'] === 'Normal' ? 'selected' : '' ?>>Normal</option>
                    <option value="Acil" <?= $v['urgency'] === 'Acil' ? 'selected' : '' ?>>Urgent</option>
                </select></div>
        </div>
        <div class="mb-3"><label class="form-label">Fulfillment Warehouse</label>
            <select name="warehouse_id" class="form-select" required>
                <option value="">Select...</option>
                <?php foreach ($warehouses as $w): ?>
                    <option value="<?= (int)$w['warehouse_id'] ?>" <?= $v['warehouse_id'] === (int)$w['warehouse_id'] ? 'selected' : '' ?>><?= h($w['warehouse_name']) ?></option>
                <?php endforeach; ?>
            </select></div>
        <div class="mb-3"><label class="form-label">Note (optional)</label>
            <textarea name="note" class="form-control" rows="2"><?= h($v['note']) ?></textarea></div>
        <button class="btn btn-primary"><i class="bi bi-send"></i> Submit for Approval</button>
    </form>
</div></div></div></div>
<?php require __DIR__ . '/inc/footer.php';
