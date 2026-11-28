<?php
$pageTitle = $title;
$active = 'urunler.php';
require __DIR__ . '/inc/header.php';
?>
<div class="row"><div class="col-lg-7">
<div class="card"><div class="card-body">
    <h6 class="mb-3"><?= h($title) ?></h6>
    <form method="post">
        <?= csrf_field() ?>
        <div class="mb-3">
            <label class="form-label">Supplier</label>
            <select name="supplier_id" class="form-select" required>
                <?php foreach ($suppliers as $s): ?>
                    <option value="<?= (int)$s['supplier_id'] ?>" <?= (int)$p['supplier_id'] === (int)$s['supplier_id'] ? 'selected' : '' ?>><?= h($s['supplier_name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="mb-3"><label class="form-label">Product Name</label>
            <input type="text" name="product_name" class="form-control" maxlength="120" required value="<?= h($p['product_name']) ?>"></div>
        <div class="mb-3"><label class="form-label">SKU</label>
            <input type="text" name="sku" class="form-control" maxlength="50" required value="<?= h($p['sku']) ?>"></div>
        <div class="mb-3"><label class="form-label">Unit Price (₺)</label>
            <input type="number" step="0.01" min="0" name="unit_price" class="form-control" required value="<?= h($p['unit_price']) ?>"></div>
        <div class="form-check form-switch mb-3">
            <input class="form-check-input" type="checkbox" name="is_active" id="is_active" value="1" <?= !empty($p['is_active']) ? 'checked' : '' ?>>
            <label class="form-check-label" for="is_active">Active</label>
        </div>
        <button class="btn btn-primary">Save</button>
        <a href="urunler.php" class="btn btn-secondary">Cancel</a>
    </form>
</div></div>
</div></div>
<?php require __DIR__ . '/inc/footer.php';
