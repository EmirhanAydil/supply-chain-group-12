<?php
require __DIR__ . '/db.php';
require_login();
if (is_customer()) redirect('siparislerim.php');

$pageTitle = 'Dashboard';
$active = 'index.php';
$extraScripts = '';

if (is_admin()) {
    $k = $pdo->query(
        "SELECT
            (SELECT COALESCE(SUM(total_amount),0) FROM orders WHERE order_status <> 'Cancelled') AS volume,
            (SELECT COUNT(*) FROM inventory WHERE quantity_on_hand < 20) AS critical,
            (SELECT COUNT(*) FROM shipment WHERE delivery_status NOT IN ('Delivered','Returned')) AS shipments,
            (SELECT COUNT(*) FROM purchase_request WHERE status = 'Onay Bekliyor')
              + (SELECT COUNT(*) FROM orders WHERE order_status = 'Pending') AS pending"
    )->fetch();
    $kpiVolume = $k['volume'];
    $kpiCritical = $k['critical'];
    $kpiShipments = $k['shipments'];
    $kpiPending = $k['pending'];

    $chart = $pdo->query(
        "SELECT to_char(m, 'YYYY-MM') AS ym, COALESCE(SUM(o.total_amount),0) AS total, COUNT(o.order_id) AS cnt
         FROM generate_series(date_trunc('month', CURRENT_DATE) - INTERVAL '5 months', date_trunc('month', CURRENT_DATE), INTERVAL '1 month') AS m
         LEFT JOIN orders o ON date_trunc('month', o.order_date) = m AND o.order_status <> 'Cancelled'
         GROUP BY m ORDER BY m"
    )->fetchAll();

    $pending = $pdo->query(
        "SELECT r.request_id, r.quantity, r.urgency, r.created_at, p.product_name, u.username, w.warehouse_name
         FROM purchase_request r
         JOIN product p ON p.product_id = r.product_id
         JOIN app_users u ON u.user_id = r.requested_by
         JOIN warehouse w ON w.warehouse_id = r.warehouse_id
         WHERE r.status = 'Onay Bekliyor'
         ORDER BY (r.urgency = 'Acil') DESC, r.request_id LIMIT 8"
    )->fetchAll();

    $pendingOrders = $pdo->query(
        "SELECT o.order_id, o.order_date, o.order_status, o.total_amount, c.full_name, c.phone_number
         FROM orders o JOIN customer c ON c.customer_id = o.customer_id
         WHERE o.order_status = 'Pending' ORDER BY o.order_date LIMIT 10"
    )->fetchAll();

    $labels = array_column($chart, 'ym');
    $totals = array_map('floatval', array_column($chart, 'total'));
    $counts = array_map('intval', array_column($chart, 'cnt'));
    $extraScripts = '<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js" defer></script><script>
window.addEventListener("DOMContentLoaded", function () {
new Chart(document.getElementById("volumeChart"), {
  data: {
    labels: ' . json_encode($labels) . ',
    datasets: [
      { type: "bar", label: "Order Volume (₺)", data: ' . json_encode($totals) . ', backgroundColor: "rgba(13,110,253,.65)", yAxisID: "y" },
      { type: "line", label: "Order Count", data: ' . json_encode($counts) . ', borderColor: "#fd7e14", backgroundColor: "#fd7e14", tension: .3, yAxisID: "y1" }
    ]
  },
  options: { responsive: true, scales: { y: { beginAtZero: true }, y1: { beginAtZero: true, position: "right", grid: { drawOnChartArea: false }, ticks: { precision: 0 } } } }
});
});
</script>';
} else {
    $uid = (int)$_SESSION['user_id'];
    $k = $pdo->prepare(
        "SELECT
            COUNT(*) FILTER (WHERE status NOT IN ('Tamamlandı','İptal','Reddedildi')) AS active_cnt,
            COUNT(*) FILTER (WHERE status = 'Onay Bekliyor') AS pending_cnt,
            COUNT(*) FILTER (WHERE urgency = 'Acil' AND status NOT IN ('Tamamlandı','İptal','Reddedildi')) AS urgent_cnt,
            COUNT(*) FILTER (WHERE status = 'Sevk Edildi') AS receive_cnt
         FROM purchase_request WHERE requested_by = ?"
    );
    $k->execute([$uid]);
    $k = $k->fetch();
    $myActive = $k['active_cnt'];
    $myPending = $k['pending_cnt'];
    $myUrgent = $k['urgent_cnt'];
    $myReceive = $k['receive_cnt'];

    $s = $pdo->prepare(
        'SELECT r.*, p.product_name, w.warehouse_name FROM purchase_request r
         JOIN product p ON p.product_id = r.product_id JOIN warehouse w ON w.warehouse_id = r.warehouse_id
         WHERE r.requested_by = ? ORDER BY r.request_id DESC LIMIT 5'
    );
    $s->execute([$uid]);
    $recent = $s->fetchAll();
}

require __DIR__ . '/inc/header.php';

function kpi_card(string $title, $value, string $icon, string $color): void { ?>
    <div class="col-sm-6 col-xl-3">
        <div class="card h-100"><div class="card-body d-flex align-items-center">
            <div class="kpi-icon bg-<?= $color ?> bg-opacity-10 text-<?= $color ?> me-3"><i class="bi <?= $icon ?>"></i></div>
            <div><div class="text-muted small"><?= h($title) ?></div><div class="fs-4 fw-bold"><?= $value ?></div></div>
        </div></div>
    </div>
<?php }
?>
<?php if (is_admin()): ?>
    <div class="row g-3 mb-4">
        <?php
        kpi_card('Total Order Volume', h(money($kpiVolume)), 'bi-cash-stack', 'primary');
        kpi_card('Low Stock Alerts (< 20)', (int)$kpiCritical, 'bi-exclamation-triangle', 'danger');
        kpi_card('Active Shipments', (int)$kpiShipments, 'bi-truck', 'info');
        kpi_card('Pending Approvals', (int)$kpiPending, 'bi-hourglass-split', 'warning');
        ?>
    </div>
    <div class="row g-3">
        <div class="col-lg-7">
            <div class="card h-100"><div class="card-body">
                <h6 class="mb-3">Last 6 Months Order Volume</h6>
                <canvas id="volumeChart" height="130"></canvas>
            </div></div>
        </div>
        <div class="col-lg-5">
            <div class="card h-100"><div class="card-body">
                <div class="d-flex justify-content-between mb-2">
                    <h6 class="mb-0">Pending Material Requests</h6>
                    <a href="talepler.php?status=Onay+Bekliyor" class="small">View All</a>
                </div>
                <?php if (!$pending): ?>
                    <p class="text-muted mb-0">No pending requests.</p>
                <?php else: ?>
                <div class="table-responsive">
                <table class="table table-sm align-middle">
                    <thead><tr><th>Product</th><th>Qty</th><th>Requested By</th><th>Actions</th></tr></thead>
                    <tbody>
                    <?php foreach ($pending as $r): ?>
                        <tr>
                            <td><?= h($r['product_name']) ?> <?= urgency_badge($r['urgency']) ?></td>
                            <td><?= (int)$r['quantity'] ?></td>
                            <td><?= h($r['username']) ?></td>
                            <td class="text-nowrap">
                                <form action="talepler.php" method="post" class="d-inline">
                                    <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$r['request_id'] ?>">
                                    <button name="action" value="approve" class="btn btn-sm btn-success" title="Approve"><i class="bi bi-check-lg"></i></button>
                                    <button name="action" value="reject" class="btn btn-sm btn-danger" title="Reject"><i class="bi bi-x-lg"></i></button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                </div>
                <?php endif; ?>
            </div></div>
        </div>
    </div>
    <div class="card mt-3"><div class="card-body">
        <div class="d-flex justify-content-between mb-2">
            <h6 class="mb-0">Pending Customer Orders</h6>
            <a href="siparisler.php" class="small">All Orders</a>
        </div>
        <?php if (!$pendingOrders): ?>
            <p class="text-muted mb-0">No pending customer orders.</p>
        <?php else: ?>
        <div class="table-responsive"><table class="table table-sm align-middle mb-0">
            <thead class="table-light"><tr><th>Order #</th><th>Customer</th><th>Phone Number</th><th>Date</th><th>Total</th><th>Status</th><th>Actions</th></tr></thead>
            <tbody>
            <?php foreach ($pendingOrders as $o): ?>
                <tr>
                    <td>#<?= (int)$o['order_id'] ?></td>
                    <td><?= h($o['full_name']) ?></td>
                    <td><?= h($o['phone_number']) ?></td>
                    <td class="text-nowrap"><?= h(fmt_dt($o['order_date'])) ?></td>
                    <td><?= h(money($o['total_amount'])) ?></td>
                    <td><?= order_status_badge($o['order_status']) ?></td>
                    <td class="text-nowrap">
                        <form action="siparis_onayla.php" method="post" class="d-inline">
                            <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$o['order_id'] ?>"><input type="hidden" name="back" value="index">
                            <button name="action" value="approve" class="btn btn-sm btn-success">Approve</button>
                            <button name="action" value="prepare" class="btn btn-sm btn-info text-dark">Process</button>
                            <button name="action" value="cancel" class="btn btn-sm btn-danger" onclick="return confirm('Are you sure you want to cancel/reject this order?')">Reject</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <?php endif; ?>
    </div></div>
<?php else: ?>
    <div class="row g-3 mb-4">
        <?php
        kpi_card('My Active Requests', (int)$myActive, 'bi-folder2-open', 'primary');
        kpi_card('Pending Approval', (int)$myPending, 'bi-hourglass-split', 'warning');
        kpi_card('Urgent Tasks', (int)$myUrgent, 'bi-lightning-charge', 'danger');
        kpi_card('Awaiting Receipt', (int)$myReceive, 'bi-box-arrow-in-down', 'success');
        ?>
    </div>
    <div class="card"><div class="card-body">
        <div class="d-flex justify-content-between mb-2">
            <h6 class="mb-0">My Recent Requests</h6>
            <a href="talep_olustur.php" class="btn btn-sm btn-primary"><i class="bi bi-plus-lg"></i> New Request</a>
        </div>
        <?php if (!$recent): ?>
            <p class="text-muted mb-0">You have no requests yet.</p>
        <?php else: ?>
        <div class="table-responsive"><table class="table table-sm align-middle mb-0">
            <thead><tr><th>#</th><th>Product</th><th>Warehouse</th><th>Quantity</th><th>Urgency</th><th>Status</th></tr></thead>
            <tbody>
            <?php foreach ($recent as $r): ?>
                <tr>
                    <td><?= (int)$r['request_id'] ?></td><td><?= h($r['product_name']) ?></td><td><?= h($r['warehouse_name']) ?></td>
                    <td><?= (int)$r['quantity'] ?></td><td><?= urgency_badge($r['urgency']) ?></td><td><?= status_badge($r['status']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <?php endif; ?>
    </div></div>
<?php endif; ?>
<?php require __DIR__ . '/inc/footer.php';
