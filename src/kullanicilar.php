<?php
require __DIR__ . '/db.php';
require_role('admin');

if (is_post()) {
    check_csrf();
    $action = $_POST['action'] ?? '';
    $id = (int)($_POST['id'] ?? 0);
    if ($action === 'add') {
        $u = trim($_POST['username'] ?? '');
        $pw = $_POST['password'] ?? '';
        $role = $_POST['role'] ?? '';
        if ($u === '' || strlen($pw) < 6 || !in_array($role, ['admin', 'staff', 'customer'], true)) {
            flash('error', 'Username, password (min 6 characters), and a valid role are required.');
        } else {
            try {
                $pdo->prepare('INSERT INTO app_users (username, password_hash, role) VALUES (?, ?, ?)')
                    ->execute([$u, password_hash($pw, PASSWORD_DEFAULT), $role]);
                audit('User Added', "$u ($role)");
                flash('success', 'User added successfully.');
            } catch (PDOException $e) {
                flash('error', $e->getCode() === '23505' ? 'This username is already taken.' : 'Failed to save user.');
            }
        }
    } elseif ($action === 'role') {
        $role = $_POST['role'] ?? '';
        if ($id === (int)$_SESSION['user_id']) flash('error', 'You cannot change your own role.');
        elseif (!in_array($role, ['admin', 'staff', 'customer'], true)) flash('error', 'Invalid role.');
        else {
            $pdo->prepare('UPDATE app_users SET role = ? WHERE user_id = ?')->execute([$role, $id]);
            audit('Role Updated', "User #$id → $role");
            flash('success', 'Role updated successfully.');
        }
    } elseif ($action === 'reset') {
        $pw = $_POST['password'] ?? '';
        if (strlen($pw) < 6) flash('error', 'New password must be at least 6 characters.');
        else {
            $pdo->prepare('UPDATE app_users SET password_hash = ? WHERE user_id = ?')->execute([password_hash($pw, PASSWORD_DEFAULT), $id]);
            audit('Password Reset', "User #$id");
            flash('success', 'Password reset successfully.');
        }
    }
    redirect('kullanicilar.php');
}

$rows = $pdo->query('SELECT user_id, username, role FROM app_users ORDER BY user_id')->fetchAll();

$pageTitle = 'Users & Roles';
$active = 'kullanicilar.php';
require __DIR__ . '/inc/header.php';
?>
<div class="row g-3">
<div class="col-lg-8"><div class="card"><div class="card-body">
    <h6 class="mb-3">Users</h6>
    <div class="table-responsive"><table class="table align-middle">
        <thead class="table-light"><tr><th>ID</th><th>Username</th><th>Role</th><th>Reset Password</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): $self = (int)$r['user_id'] === (int)$_SESSION['user_id']; ?>
            <tr>
                <td><?= (int)$r['user_id'] ?></td>
                <td><?= h($r['username']) ?> <?= $self ? '<span class="badge bg-info text-dark">you</span>' : '' ?></td>
                <td>
                    <form method="post" class="d-flex gap-1">
                        <?= csrf_field() ?><input type="hidden" name="action" value="role"><input type="hidden" name="id" value="<?= (int)$r['user_id'] ?>">
                        <select name="role" class="form-select form-select-sm" <?= $self ? 'disabled' : '' ?>>
                            <option value="admin" <?= $r['role'] === 'admin' ? 'selected' : '' ?>>admin</option>
                            <option value="staff" <?= $r['role'] === 'staff' ? 'selected' : '' ?>>staff</option>
                            <option value="customer" <?= $r['role'] === 'customer' ? 'selected' : '' ?>>customer</option>
                        </select>
                        <?php if (!$self): ?><button class="btn btn-sm btn-outline-primary">Save</button><?php endif; ?>
                    </form>
                </td>
                <td>
                    <form method="post" class="d-flex gap-1" onsubmit="return confirm('Reset password for this user?')">
                        <?= csrf_field() ?><input type="hidden" name="action" value="reset"><input type="hidden" name="id" value="<?= (int)$r['user_id'] ?>">
                        <input type="password" name="password" class="form-control form-control-sm" placeholder="New password" minlength="6" required>
                        <button class="btn btn-sm btn-outline-warning">Update</button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
</div></div></div>
<div class="col-lg-4"><div class="card"><div class="card-body">
    <h6 class="mb-3">New User</h6>
    <form method="post">
        <?= csrf_field() ?><input type="hidden" name="action" value="add">
        <div class="mb-2"><label class="form-label">Username</label><input name="username" class="form-control" maxlength="50" required></div>
        <div class="mb-2"><label class="form-label">Password</label><input type="password" name="password" class="form-control" minlength="6" required></div>
        <div class="mb-3"><label class="form-label">Role</label>
            <select name="role" class="form-select"><option value="staff">staff</option><option value="admin">admin</option><option value="customer">customer</option></select></div>
        <button class="btn btn-success w-100">Save</button>
    </form>
</div></div></div>
</div>
<?php require __DIR__ . '/inc/footer.php';
