<?php
require __DIR__ . '/db.php';
require_role('admin');

$transitions = [
    'approve' => ['Approved',   ['Pending']],
    'prepare' => ['Processing', ['Pending', 'Approved']],
    'ship'    => ['Shipped',    ['Processing', 'Approved']],
    'deliver' => ['Delivered',  ['Shipped']],
    'cancel'  => ['Cancelled',  ['Pending', 'Approved', 'Processing']],
];

if (is_post()) {
    check_csrf();
    $id = (int)($_POST['id'] ?? 0);
    $action = $_POST['action'] ?? '';
    $wid = (int)($_POST['warehouse_id'] ?? 0);

    try {
        process_order_status_change($pdo, $id, $action, $wid);
        if ($action === 'cancel') {
            flash('success', "Order #$id cancelled (deducted stock refunded if applicable).");
        } elseif (in_array($action, ['approve', 'prepare'], true)) {
            flash('success', 'Order approved and stock deducted.');
        } else {
            flash('success', "Order #$id status updated to '" . order_status_info($transitions[$action][0])[0] . "'.");
        }
    } catch (RuntimeException $e) {
        flash('error', $e->getMessage());
    } catch (Throwable $e) {
        flash('error', 'Database error occurred while processing order: ' . $e->getMessage());
    }

    if (($_POST['back'] ?? '') === 'index') redirect('index.php');
    redirect('siparisler.php' . ($_GET ? '?' . http_build_query($_GET) : ''));
}

$pdo->exec('ALTER TABLE orders ADD COLUMN IF NOT EXISTS warehouse_id INT NOT NULL DEFAULT 1 REFERENCES warehouse(warehouse_id) ON DELETE RESTRICT');

$warehouses = $pdo->query('SELECT warehouse_id, warehouse_name FROM warehouse ORDER BY warehouse_id')->fetchAll();
$whMap = array_column($warehouses, 'warehouse_name', 'warehouse_id');

$statuses = ['Pending', 'Processing', 'Shipped', 'Delivered', 'Cancelled'];
$f = $_GET['status'] ?? '';
$wh = [];
$params = [];
if ($f === 'Processing') {
    $wh[] = "o.order_status IN ('Approved', 'Processing')";
} elseif (in_array($f, $statuses, true)) {
    $wh[] = 'o.order_status = :st';
    $params[':st'] = $f;
}
[$dFrom, $dTo] = date_range_where('o.order_date', $wh, $params);
$where = $wh ? 'WHERE ' . implode(' AND ', $wh) : '';

$base = 'FROM orders o JOIN customer c ON c.customer_id = o.customer_id';
$cnt = $pdo->prepare("SELECT COUNT(*) $base $where");
$cnt->execute($params);
[$page, $pages, $offset, $per] = paginate((int)$cnt->fetchColumn(), 15);

$stmt = $pdo->prepare(
    "SELECT o.order_id, o.order_date, o.order_status, o.total_amount, COALESCE(o.warehouse_id, 1) AS warehouse_id,
            c.full_name, c.phone_number,
            string_agg(p.product_name || ' x' || oi.quantity, ', ' ORDER BY oi.order_item_id) AS items
     $base
     LEFT JOIN order_item oi ON oi.order_id = o.order_id
     LEFT JOIN product p ON p.product_id = oi.product_id
     $where
     GROUP BY o.order_id, c.customer_id
     ORDER BY (o.order_status = 'Pending') DESC, o.order_date DESC, o.order_id DESC LIMIT $per OFFSET $offset"
);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$pageTitle = 'Customer Orders';
$active = 'siparisler.php';
require __DIR__ . '/inc/header.php';

$btn = [
    'approve' => ['Approve', 'btn-success'],
    'prepare' => ['Process', 'btn-info text-dark'],
    'ship'    => ['Ship', 'btn-primary'],
    'deliver' => ['Delivered', 'btn-dark'],
    'cancel'  => ['Reject', 'btn-danger'],
];
?>
<div class="card"><div class="card-body">
    <div class="d-flex justify-content-between mb-3 flex-wrap gap-2">
        <form method="get" class="d-flex gap-2 align-items-end flex-wrap">
            <div><label class="form-label small mb-0">Status</label>
            <select name="status" class="form-select form-select-sm">
                <option value="">All Statuses</option>
                <?php foreach ($statuses as $s): ?><option value="<?= h($s) ?>" <?= $f === $s ? 'selected' : '' ?>><?= h(order_status_info($s)[0]) ?></option><?php endforeach; ?>
            </select></div>
            <?= date_filter_inputs($dFrom, $dTo) ?>
            <button class="btn btn-sm btn-primary">Search</button>
            <a href="siparisler.php" class="btn btn-sm btn-outline-secondary">Clear</a>
        </form>
        <a href="export.php?t=orders" class="btn btn-sm btn-outline-success align-self-end"><i class="bi bi-download"></i> CSV</a>
    </div>
    <div class="table-responsive"><table class="table table-hover align-middle">
        <thead class="table-light"><tr><th>Order #</th><th>Customer</th><th>Phone Number</th><th>Items / Warehouse</th><th>Date</th><th>Total</th><th>Status</th><th>Actions</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): ?>
            <tr>
                <td>#<?= (int)$r['order_id'] ?></td>
                <td><?= h($r['full_name']) ?></td>
                <td><?= h($r['phone_number']) ?></td>
                <td class="small">
                    <div><?= h($r['items'] ?? '—') ?></div>
                    <span class="badge bg-light text-dark border"><i class="bi bi-building"></i> <?= h($whMap[$r['warehouse_id']] ?? ('Warehouse #' . (int)$r['warehouse_id'])) ?></span>
                </td>
                <td class="text-nowrap"><?= h(fmt_dt($r['order_date'])) ?></td>
                <td><?= h(money($r['total_amount'])) ?></td>
                <td><?= order_status_badge($r['order_status']) ?></td>
                <td class="text-nowrap">
                    <?php
                    $availActs = [];
                    foreach ($transitions as $act => [$to, $from]) {
                        if (in_array($r['order_status'], $from, true)) $availActs[] = $act;
                    }
                    if ($availActs): ?>
                        <form action="siparis_onayla.php" method="post" class="d-inline-flex align-items-center gap-1">
                            <?= csrf_field() ?>
                            <input type="hidden" name="id" value="<?= (int)$r['order_id'] ?>">
                            <input type="hidden" name="qs" value="<?= h($_SERVER['QUERY_STRING'] ?? '') ?>">
                            <?php if ($r['order_status'] === 'Pending'): ?>
                                <select name="warehouse_id" class="form-select form-select-sm" style="width:auto" title="Fulfillment Warehouse">
                                    <?php foreach ($warehouses as $w): ?>
                                        <option value="<?= (int)$w['warehouse_id'] ?>" <?= (int)$r['warehouse_id'] === (int)$w['warehouse_id'] ? 'selected' : '' ?>><?= h($w['warehouse_name']) ?></option>
                                    <?php endforeach; ?>
                                    <option value="0">Auto (Best Stock)</option>
                                </select>
                            <?php endif; ?>
                            <?php foreach ($availActs as $act): ?>
                                <button name="action" value="<?= h($act) ?>" class="btn btn-sm <?= h($btn[$act][1]) ?>"
                                    <?= $act === 'cancel' ? 'onclick="return confirm(\'Are you sure you want to cancel/reject this order?\')"' : '' ?>><?= h($btn[$act][0]) ?></button>
                            <?php endforeach; ?>
                        </form>
                    <?php else: ?><span class="text-muted">—</span><?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?><tr><td colspan="8" class="text-center text-muted">No orders found.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
    <?php render_pagination($page, $pages); ?>
</div></div>
<?php require __DIR__ . '/inc/footer.php';
