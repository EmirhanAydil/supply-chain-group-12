<?php
require __DIR__ . '/db.php';
require_role('admin');

$cnt = (int)$pdo->query('SELECT COUNT(*) FROM audit_log')->fetchColumn();
[$page, $pages, $offset, $per] = paginate($cnt, 15);
$rows = $pdo->query("SELECT * FROM audit_log ORDER BY log_id DESC LIMIT $per OFFSET $offset")->fetchAll();

$exports = [
    'audit' => 'Audit Log', 'requests' => 'Requests', 'orders' => 'Customer Orders',
    'inventory' => 'Inventory', 'products' => 'Products', 'suppliers' => 'Suppliers', 'warehouses' => 'Warehouses',
];

$pageTitle = 'Audit & Reports';
$active = 'denetim.php';
require __DIR__ . '/inc/header.php';
?>
<div class="card mb-3"><div class="card-body">
    <h6 class="mb-3">Export as CSV</h6>
    <div class="d-flex flex-wrap gap-2">
        <?php foreach ($exports as $k => $label): ?>
            <a href="export.php?t=<?= h($k) ?>" class="btn btn-outline-success btn-sm"><i class="bi bi-download"></i> <?= h($label) ?></a>
        <?php endforeach; ?>
    </div>
</div></div>
<div class="card"><div class="card-body">
    <h6 class="mb-3">Audit Trail</h6>
    <div class="table-responsive"><table class="table table-sm table-striped align-middle">
        <thead class="table-light"><tr><th>#</th><th>Timestamp</th><th>Username</th><th>Action</th><th>Details</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): ?>
            <tr>
                <td><?= (int)$r['log_id'] ?></td>
                <td class="text-nowrap small"><?= h(fmt_dt($r['created_at'])) ?></td>
                <td><?= h($r['username']) ?></td>
                <td><span class="badge bg-secondary"><?= h($r['action']) ?></span></td>
                <td class="small"><?= h($r['details']) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php render_pagination($page, $pages); ?>
</div></div>
<?php require __DIR__ . '/inc/footer.php';
