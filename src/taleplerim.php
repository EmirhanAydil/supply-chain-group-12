<?php
require __DIR__ . '/db.php';
require_role('staff');

$uid = (int)$_SESSION['user_id'];

if (is_post() && ($_POST['action'] ?? '') === 'receive') {
    check_csrf();
    $id = (int)($_POST['id'] ?? 0);
    $n = $pdo->prepare("UPDATE purchase_request SET status='Tamamlandı', updated_at=CURRENT_TIMESTAMP WHERE request_id=? AND requested_by=? AND status='Sevk Edildi'");
    $n->execute([$id, $uid]);
    if ($n->rowCount()) { audit('Goods Receipt', "Request #$id marked as delivered"); flash('success', "Request #$id marked as Delivered."); }
    else flash('error', 'Goods receipt cannot be confirmed for this request.');
    redirect('taleplerim.php');
}

$cnt = $pdo->prepare('SELECT COUNT(*) FROM purchase_request WHERE requested_by = ?');
$cnt->execute([$uid]);
[$page, $pages, $offset, $per] = paginate((int)$cnt->fetchColumn());

$stmt = $pdo->prepare(
    "SELECT r.*, p.product_name, w.warehouse_name FROM purchase_request r
     JOIN product p ON p.product_id = r.product_id JOIN warehouse w ON w.warehouse_id = r.warehouse_id
     WHERE r.requested_by = ? ORDER BY r.request_id DESC LIMIT $per OFFSET $offset"
);
$stmt->execute([$uid]);
$rows = $stmt->fetchAll();

$pageTitle = 'Shipment & Tracking';
$active = 'taleplerim.php';
require __DIR__ . '/inc/header.php';
?>
<div class="card"><div class="card-body">
    <div class="d-flex justify-content-between mb-3">
        <h6 class="mb-0">My Requests</h6>
        <a href="talep_olustur.php" class="btn btn-sm btn-primary"><i class="bi bi-plus-lg"></i> New Request</a>
    </div>
    <div class="table-responsive"><table class="table table-hover align-middle">
        <thead class="table-light"><tr><th>#</th><th>Product</th><th>Warehouse</th><th>Quantity</th><th>Urgency</th><th>Date</th><th>Status</th><th>Actions</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): ?>
            <tr>
                <td><?= (int)$r['request_id'] ?></td>
                <td><?= h($r['product_name']) ?></td>
                <td><?= h($r['warehouse_name']) ?></td>
                <td><?= (int)$r['quantity'] ?></td>
                <td><?= urgency_badge($r['urgency']) ?></td>
                <td class="small"><?= h(fmt_dt($r['created_at'])) ?></td>
                <td><?= status_badge($r['status']) ?></td>
                <td>
                <?php if ($r['status'] === 'Sevk Edildi'): ?>
                    <form method="post" onsubmit="return confirm('Confirm goods receipt / delivery?')">
                        <?= csrf_field() ?><input type="hidden" name="action" value="receive"><input type="hidden" name="id" value="<?= (int)$r['request_id'] ?>">
                        <button class="btn btn-sm btn-success"><i class="bi bi-box-arrow-in-down"></i> Confirm Receipt</button>
                    </form>
                <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?><tr><td colspan="8" class="text-center text-muted">You have no requests yet.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
    <?php render_pagination($page, $pages); ?>
</div></div>
<?php require __DIR__ . '/inc/footer.php';
