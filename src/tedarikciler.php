<?php
require __DIR__ . '/db.php';
require_role('admin');

if (is_post()) {
    check_csrf();
    $action = $_POST['action'] ?? '';
    if ($action === 'add') {
        $name = trim($_POST['supplier_name'] ?? '');
        $email = trim($_POST['contact_email'] ?? '');
        $phone = trim($_POST['phone_number'] ?? '');
        $addr = trim($_POST['address'] ?? '');
        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $phone === '' || $addr === '') {
            flash('error', 'Please fill in all fields validly.');
        } else {
            try {
                $pdo->prepare('INSERT INTO supplier (supplier_name, contact_email, phone_number, address) VALUES (?, ?, ?, ?)')
                    ->execute([$name, $email, $phone, $addr]);
                audit('Supplier Added', $name);
                flash('success', 'Supplier added successfully.');
            } catch (PDOException $e) {
                flash('error', $e->getCode() === '23505' ? 'This email address is already registered.' : 'Failed to save supplier.');
            }
        }
    } elseif ($action === 'toggle') {
        $id = (int)($_POST['id'] ?? 0);
        $pdo->prepare("UPDATE supplier SET status = CASE WHEN status = 'Aktif' THEN 'Askıda' ELSE 'Aktif' END WHERE supplier_id = ?")->execute([$id]);
        audit('Supplier Status', "Supplier #$id status toggled");
        flash('success', 'Supplier status updated successfully.');
    }
    redirect('tedarikciler.php');
}

$rows = $pdo->query(
    'SELECT s.*, COUNT(p.product_id) AS product_count FROM supplier s
     LEFT JOIN product p ON p.supplier_id = s.supplier_id GROUP BY s.supplier_id ORDER BY s.supplier_id'
)->fetchAll();

$pageTitle = 'Suppliers';
$active = 'tedarikciler.php';
require __DIR__ . '/inc/header.php';
?>
<div class="card"><div class="card-body">
    <div class="d-flex justify-content-between mb-3">
        <h6 class="mb-0">Suppliers</h6>
        <div class="d-flex gap-2">
            <a href="export.php?t=suppliers" class="btn btn-sm btn-outline-success"><i class="bi bi-download"></i> CSV</a>
            <button class="btn btn-sm btn-success" data-bs-toggle="modal" data-bs-target="#addModal"><i class="bi bi-plus-lg"></i> New Supplier</button>
        </div>
    </div>
    <div class="table-responsive"><table class="table table-hover align-middle">
        <thead class="table-light"><tr><th>ID</th><th>Supplier</th><th>Email</th><th>Phone Number</th><th>Address</th><th>Products</th><th>Status</th><th>Actions</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): $activeSup = $r['status'] === 'Aktif'; ?>
            <tr>
                <td><?= (int)$r['supplier_id'] ?></td>
                <td><?= h($r['supplier_name']) ?></td>
                <td><?= h($r['contact_email']) ?></td>
                <td><?= h($r['phone_number']) ?></td>
                <td class="small"><?= h($r['address']) ?></td>
                <td><?= (int)$r['product_count'] ?></td>
                <td><span class="badge bg-<?= $activeSup ? 'success' : 'secondary' ?>"><?= $activeSup ? 'Active' : 'Inactive' ?></span></td>
                <td>
                    <form method="post" class="d-inline">
                        <?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int)$r['supplier_id'] ?>">
                        <button class="btn btn-sm btn-outline-secondary"><?= $activeSup ? 'Deactivate' : 'Activate' ?></button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
</div></div>

<div class="modal fade" id="addModal" tabindex="-1"><div class="modal-dialog"><form method="post" class="modal-content">
    <?= csrf_field() ?><input type="hidden" name="action" value="add">
    <div class="modal-header"><h6 class="modal-title">New Supplier</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body">
        <div class="mb-2"><label class="form-label">Supplier Name</label><input name="supplier_name" class="form-control" maxlength="100" required></div>
        <div class="mb-2"><label class="form-label">Email</label><input type="email" name="contact_email" class="form-control" maxlength="100" required></div>
        <div class="mb-2"><label class="form-label">Phone Number</label><input name="phone_number" class="form-control" maxlength="25" required></div>
        <div class="mb-2"><label class="form-label">Address</label><textarea name="address" class="form-control" rows="2" required></textarea></div>
    </div>
    <div class="modal-footer"><button class="btn btn-primary">Save</button></div>
</form></div></div>
<?php require __DIR__ . '/inc/footer.php';
