<?php
require __DIR__ . '/db.php';
require_role('customer');

$cid = current_customer_id();

$statusMap = [
    'Pending' => ['Pending', 'warning text-dark'],
    'Approved' => ['Processing', 'info text-dark'],
    'Processing' => ['Processing', 'info text-dark'],
    'Shipped' => ['Shipped', 'primary'],
    'Delivered' => ['Delivered', 'success'],
    'Cancelled' => ['Cancelled', 'danger'],
];
$deliveryMap = [
    'Preparing' => 'Preparing',
    'In Transit' => 'In Transit',
    'Out for Delivery' => 'Out for Delivery',
    'Delivered' => 'Delivered',
    'Returned' => 'Returned',
];

$stmt = $pdo->prepare(
    "SELECT o.order_id, o.order_date, o.order_status, o.total_amount,
            s.tracking_number, s.carrier, s.delivery_status,
            string_agg(p.product_name || ' x' || oi.quantity, ', ' ORDER BY oi.order_item_id) AS items
     FROM orders o
     LEFT JOIN order_item oi ON oi.order_id = o.order_id
     LEFT JOIN product p ON p.product_id = oi.product_id
     LEFT JOIN shipment s ON s.order_id = o.order_id
     WHERE o.customer_id = ?
     GROUP BY o.order_id, s.shipment_id
     ORDER BY o.order_id DESC LIMIT 100"
);
$stmt->execute([$cid]);
$rows = $stmt->fetchAll();

$extraScripts = '<script>setTimeout(function () { location.reload(); }, 30000);</script>';
$pageTitle = 'My Orders';
$active = 'siparislerim.php';
require __DIR__ . '/inc/header.php';
?>
<div class="card"><div class="card-body">
    <div class="d-flex justify-content-between mb-3">
        <h6 class="mb-0">My Orders</h6>
        <a href="katalog.php" class="btn btn-sm btn-primary"><i class="bi bi-bag-plus"></i> Catalog / New Order</a>
    </div>
    <div class="table-responsive"><table class="table table-hover align-middle">
        <thead class="table-light"><tr><th>Order #</th><th>Date</th><th>Products</th><th>Total</th><th>Status</th><th>Shipment</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): [$lbl, $cls] = $statusMap[$r['order_status']] ?? [$r['order_status'], 'light text-dark']; ?>
            <tr>
                <td>#<?= (int)$r['order_id'] ?></td>
                <td class="text-nowrap"><?= h(fmt_dt($r['order_date'])) ?></td>
                <td class="small"><?= h($r['items'] ?? '—') ?></td>
                <td><?= h(money($r['total_amount'])) ?></td>
                <td><span class="badge bg-<?= $cls ?>"><?= h($lbl) ?></span></td>
                <td class="small">
                    <?php if ($r['tracking_number']): ?>
                        <code><?= h($r['tracking_number']) ?></code><br><?= h($r['carrier']) ?> · <?= h($deliveryMap[$r['delivery_status']] ?? $r['delivery_status']) ?>
                    <?php else: ?>—<?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?><tr><td colspan="6" class="text-center text-muted">You have no orders yet.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
</div></div>
<?php require __DIR__ . '/inc/footer.php';
