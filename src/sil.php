<?php
require __DIR__ . '/db.php';
require_role('admin');

if (!is_post()) redirect('urunler.php');
check_csrf();

$id = (int)($_POST['id'] ?? 0);
try {
    $pdo->prepare('DELETE FROM product WHERE product_id = ?')->execute([$id]);
    audit('Product Deleted', "Product #$id");
    flash('success', 'Product deleted successfully.');
} catch (PDOException $e) {
    flash('error', $e->getCode() === '23503'
        ? 'This product cannot be deleted because it is used in orders/requests. You can set it to Inactive instead.'
        : 'Failed to delete product.');
}
redirect('urunler.php');
