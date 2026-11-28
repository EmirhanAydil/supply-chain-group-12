<?php
require __DIR__ . '/db.php';
require_role('admin');

if (!is_post()) {
    redirect('siparisler.php');
}
check_csrf();

$id = (int)($_POST['id'] ?? 0);
$action = $_POST['action'] ?? 'approve';
$wid = (int)($_POST['warehouse_id'] ?? 0);

try {
    process_order_status_change($pdo, $id, $action, $wid);
    if ($action === 'cancel') {
        flash('success', "Order #$id cancelled.");
    } elseif (in_array($action, ['approve', 'prepare'], true)) {
        flash('success', 'Order approved and stock deducted.');
    } else {
        flash('success', "Order #$id status updated.");
    }
} catch (RuntimeException $e) {
    flash('error', $e->getMessage());
} catch (Throwable $e) {
    flash('error', 'Database error occurred while processing order: ' . $e->getMessage());
}

if (($_POST['back'] ?? '') === 'index') {
    redirect('index.php');
}
redirect('siparisler.php' . (!empty($_POST['qs']) ? '?' . ltrim((string)$_POST['qs'], '?') : ''));
