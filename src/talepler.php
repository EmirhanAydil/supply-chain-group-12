<?php
require __DIR__ . '/db.php';
require_role('admin');

if (is_post()) {
    check_csrf();
    $id = (int)($_POST['id'] ?? 0);
    $action = $_POST['action'] ?? '';

    try {
        $pdo->beginTransaction();
        $reqStmt = $pdo->prepare(
            'SELECT r.request_id, r.product_id, r.warehouse_id, r.quantity, r.status, p.product_name
             FROM purchase_request r
             JOIN product p ON p.product_id = r.product_id
             WHERE r.request_id = :id FOR UPDATE'
        );
        $reqStmt->execute([':id' => $id]);
        $req = $reqStmt->fetch();

        if (!$req) {
            throw new RuntimeException('Request not found.');
        }

        if ($action === 'approve') {
            if ($req['status'] !== 'Onay Bekliyor') {
                throw new RuntimeException('Request has already been processed.');
            }
            $pid = (int)$req['product_id'];
            $qty = (int)$req['quantity'];
            $wid = (int)$req['warehouse_id'];

            $chk = $pdo->prepare('SELECT warehouse_id, quantity_on_hand FROM inventory WHERE product_id = :pid AND warehouse_id = :wid FOR UPDATE');
            $chk->execute([':pid' => $pid, ':wid' => $wid]);
            $inv = $chk->fetch();

            if (!$inv || (int)$inv['quantity_on_hand'] < $qty) {
                $best = $pdo->prepare(
                    'SELECT warehouse_id, quantity_on_hand FROM inventory
                     WHERE product_id = :pid AND quantity_on_hand > 0
                     ORDER BY quantity_on_hand DESC LIMIT 1 FOR UPDATE'
                );
                $best->execute([':pid' => $pid]);
                $inv = $best->fetch();
            }

            $avail = $inv ? (int)$inv['quantity_on_hand'] : 0;
            if (!$inv || $avail < $qty) {
                throw new RuntimeException('Insufficient Stock! (' . $req['product_name'] . ') Available: ' . $avail . ', Requested: ' . $qty . '.');
            }

            $targetWid = (int)$inv['warehouse_id'];
            $pdo->prepare(
                'UPDATE inventory
                 SET quantity_on_hand = quantity_on_hand - :qty,
                     last_updated_date = CURRENT_TIMESTAMP
                 WHERE product_id = :pid AND warehouse_id = :wid'
            )->execute([':qty' => $qty, ':pid' => $pid, ':wid' => $targetWid]);

            $pdo->prepare("UPDATE purchase_request SET status = 'Hazırlanıyor', warehouse_id = :wid, updated_at = CURRENT_TIMESTAMP WHERE request_id = :id")
                ->execute([':wid' => $targetWid, ':id' => $id]);

            $pdo->commit();
            audit('Request Approved', "Request #$id - " . $req['product_name'] . " x$qty deducted from stock (Warehouse #$targetWid)");
            flash('success', 'Order approved and stock deducted.');
        } elseif ($action === 'reject') {
            if ($req['status'] !== 'Onay Bekliyor') {
                throw new RuntimeException('Request has already been processed.');
            }
            $pdo->prepare("UPDATE purchase_request SET status='Reddedildi', updated_at=CURRENT_TIMESTAMP WHERE request_id=?")->execute([$id]);
            $pdo->commit();
            audit('Request Rejected', "Request #$id");
            flash('success', "Request #$id rejected.");
        } elseif ($action === 'set_status') {
            $new = $_POST['status'] ?? '';
            if (!in_array($new, ['Hazırlanıyor', 'Sevk Edildi', 'İptal', 'Tamamlandı'], true)) {
                throw new RuntimeException('Invalid status.');
            }
            if (in_array($req['status'], ['Onay Bekliyor', 'Reddedildi'], true)) {
                throw new RuntimeException('Cannot change status for this request.');
            }
            if ($new === 'İptal' && $req['status'] !== 'İptal') {
                $pdo->prepare(
                    'UPDATE inventory
                     SET quantity_on_hand = quantity_on_hand + :qty,
                         last_updated_date = CURRENT_TIMESTAMP
                     WHERE product_id = :pid AND warehouse_id = :wid'
                )->execute([':qty' => (int)$req['quantity'], ':pid' => (int)$req['product_id'], ':wid' => (int)$req['warehouse_id']]);
            }
            $pdo->prepare('UPDATE purchase_request SET status=?, updated_at=CURRENT_TIMESTAMP WHERE request_id=?')->execute([$new, $id]);
            $pdo->commit();
            audit('Request Status', "Request #$id → " . status_label($new));
            flash('success', "Request #$id status updated to '" . status_label($new) . "'.");
        } else {
            $pdo->rollBack();
        }
    } catch (RuntimeException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        flash('error', $e->getMessage());
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        flash('error', 'Database error occurred while processing request.');
    }
    redirect('talepler.php' . (!empty($_GET['status']) ? '?status=' . urlencode($_GET['status']) : ''));
}

$statuses = [
    'Onay Bekliyor' => 'Pending',
    'Hazırlanıyor' => 'Processing',
    'Sevk Edildi' => 'Shipped',
    'Tamamlandı' => 'Delivered',
    'İptal' => 'Cancelled',
];
$f = $_GET['status'] ?? '';
$wh = [];
$params = [];
if (isset($statuses[$f])) { $wh[] = 'r.status = :st'; $params[':st'] = $f; }
[$dFrom, $dTo] = date_range_where('r.created_at', $wh, $params);
$where = $wh ? 'WHERE ' . implode(' AND ', $wh) : '';

$base = 'FROM purchase_request r JOIN product p ON p.product_id = r.product_id
         JOIN warehouse w ON w.warehouse_id = r.warehouse_id JOIN app_users u ON u.user_id = r.requested_by';
$cnt = $pdo->prepare("SELECT COUNT(*) $base $where");
$cnt->execute($params);
[$page, $pages, $offset, $per] = paginate((int)$cnt->fetchColumn());

$stmt = $pdo->prepare("SELECT r.*, p.product_name, w.warehouse_name, u.username $base $where
                       ORDER BY (r.status = 'Onay Bekliyor') DESC, r.request_id DESC LIMIT $per OFFSET $offset");
$stmt->execute($params);
$rows = $stmt->fetchAll();

$pageTitle = 'Requests & Approvals';
$active = 'talepler.php';
require __DIR__ . '/inc/header.php';
?>
<div class="card"><div class="card-body">
    <div class="d-flex justify-content-between mb-3 flex-wrap gap-2">
        <form method="get" class="d-flex gap-2 align-items-end flex-wrap">
            <div><label class="form-label small mb-0">Status</label>
            <select name="status" class="form-select form-select-sm">
                <option value="">All Statuses</option>
                <?php foreach ($statuses as $dbVal => $lbl): ?><option value="<?= h($dbVal) ?>" <?= $f === $dbVal ? 'selected' : '' ?>><?= h($lbl) ?></option><?php endforeach; ?>
            </select></div>
            <?= date_filter_inputs($dFrom, $dTo) ?>
            <button class="btn btn-sm btn-primary">Search</button>
            <a href="talepler.php" class="btn btn-sm btn-outline-secondary">Clear</a>
        </form>
        <a href="export.php?t=requests" class="btn btn-sm btn-outline-success"><i class="bi bi-download"></i> CSV</a>
    </div>
    <div class="table-responsive"><table class="table table-hover align-middle">
        <thead class="table-light"><tr><th>#</th><th>Requested By</th><th>Product</th><th>Warehouse</th><th>Quantity</th><th>Urgency</th><th>Date</th><th>Status</th><th>Actions</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): ?>
            <tr>
                <td><?= (int)$r['request_id'] ?></td>
                <td><?= h($r['username']) ?></td>
                <td><?= h($r['product_name']) ?><?php if ($r['note']): ?><div class="small text-muted"><?= h($r['note']) ?></div><?php endif; ?></td>
                <td><?= h($r['warehouse_name']) ?></td>
                <td><?= (int)$r['quantity'] ?></td>
                <td><?= urgency_badge($r['urgency']) ?></td>
                <td class="small"><?= h(fmt_dt($r['created_at'])) ?></td>
                <td><?= status_badge($r['status']) ?></td>
                <td class="text-nowrap">
                <?php if ($r['status'] === 'Onay Bekliyor'): ?>
                    <form method="post" class="d-inline">
                        <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$r['request_id'] ?>">
                        <button name="action" value="approve" class="btn btn-sm btn-success"><i class="bi bi-check-lg"></i> Approve</button>
                        <button name="action" value="reject" class="btn btn-sm btn-danger" onclick="return confirm('Are you sure you want to reject this request?')"><i class="bi bi-x-lg"></i> Reject</button>
                    </form>
                <?php elseif ($r['status'] !== 'Reddedildi'): ?>
                    <form method="post" class="d-flex gap-1">
                        <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$r['request_id'] ?>"><input type="hidden" name="action" value="set_status">
                        <select name="status" class="form-select form-select-sm">
                            <?php foreach (['Hazırlanıyor' => 'Processing', 'Sevk Edildi' => 'Shipped', 'İptal' => 'Cancelled', 'Tamamlandı' => 'Delivered'] as $dbVal => $lbl): ?>
                                <option value="<?= h($dbVal) ?>" <?= $r['status'] === $dbVal ? 'selected' : '' ?>><?= h($lbl) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button class="btn btn-sm btn-primary">Update</button>
                    </form>
                <?php else: ?><span class="text-muted">—</span><?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?><tr><td colspan="9" class="text-center text-muted">No requests found.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
    <?php render_pagination($page, $pages); ?>
</div></div>
<?php require __DIR__ . '/inc/footer.php';
