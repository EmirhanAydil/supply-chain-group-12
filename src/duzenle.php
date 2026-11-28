<?php
require __DIR__ . '/db.php';
require_role('admin');

$id = (int)($_GET['id'] ?? 0);
$stmt = $pdo->prepare('SELECT * FROM product WHERE product_id = ?');
$stmt->execute([$id]);
$p = $stmt->fetch();
if (!$p) {
    flash('error', 'Product not found.');
    redirect('urunler.php');
}

$suppliers = $pdo->query('SELECT supplier_id, supplier_name FROM supplier ORDER BY supplier_name')->fetchAll();
$title = 'Edit Product #' . $id;

if (is_post()) {
    check_csrf();
    $p = [
        'product_id' => $id,
        'supplier_id' => (int)($_POST['supplier_id'] ?? 0),
        'product_name' => trim($_POST['product_name'] ?? ''),
        'sku' => trim($_POST['sku'] ?? ''),
        'unit_price' => $_POST['unit_price'] ?? '',
        'is_active' => isset($_POST['is_active']),
    ];
    if ($p['product_name'] === '' || $p['sku'] === '' || !is_numeric($p['unit_price']) || $p['unit_price'] < 0) {
        flash('error', 'Please fill in all fields correctly.');
    } else {
        try {
            $pdo->prepare('UPDATE product SET supplier_id=?, product_name=?, sku=?, unit_price=?, is_active=? WHERE product_id=?')
                ->execute([$p['supplier_id'], $p['product_name'], $p['sku'], $p['unit_price'], $p['is_active'] ? 't' : 'f', $id]);
            audit('Product Updated', "#$id " . $p['sku']);
            flash('success', 'Product updated successfully.');
            redirect('urunler.php');
        } catch (PDOException $e) {
            flash('error', $e->getCode() === '23505' ? 'This SKU is already registered.' : 'Failed to update product.');
        }
    }
}
require __DIR__ . '/_form.php';
