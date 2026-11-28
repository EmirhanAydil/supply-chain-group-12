<?php
require __DIR__ . '/db.php';
require_role('admin');

$suppliers = $pdo->query('SELECT supplier_id, supplier_name FROM supplier ORDER BY supplier_name')->fetchAll();
$p = ['supplier_id' => 0, 'product_name' => '', 'sku' => '', 'unit_price' => '', 'is_active' => true];
$title = 'New Product';

if (is_post()) {
    check_csrf();
    $p = [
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
            $pdo->prepare('INSERT INTO product (supplier_id, product_name, sku, unit_price, is_active) VALUES (?, ?, ?, ?, ?)')
                ->execute([$p['supplier_id'], $p['product_name'], $p['sku'], $p['unit_price'], $p['is_active'] ? 't' : 'f']);
            audit('Product Added', $p['sku'] . ' - ' . $p['product_name']);
            flash('success', 'Product added successfully.');
            redirect('urunler.php');
        } catch (PDOException $e) {
            flash('error', $e->getCode() === '23505' ? 'This SKU is already registered.' : 'Failed to save product.');
        }
    }
}
require __DIR__ . '/_form.php';
