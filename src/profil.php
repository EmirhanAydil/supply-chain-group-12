<?php
require __DIR__ . '/db.php';
require_login();

$uid = (int)$_SESSION['user_id'];
$customer = null;
if (is_customer()) {
    $c = $pdo->prepare('SELECT customer_id, full_name, email, phone_number, shipping_address FROM customer WHERE user_id = ?');
    $c->execute([$uid]);
    $customer = $c->fetch() ?: null;
}

if (is_post()) {
    check_csrf();
    $cur = $_POST['current'] ?? '';
    $new = $_POST['new'] ?? '';
    $conf = $_POST['confirm'] ?? '';
    $wantsPw = ($cur !== '' || $new !== '' || $conf !== '');
    $errors = [];
    $in = null;

    if (is_customer()) {
        if (!$customer) {
            $errors[] = 'Your account is not linked to a customer record.';
        } else {
            $in = [
                'full_name' => trim($_POST['full_name'] ?? ''),
                'email' => trim($_POST['email'] ?? ''),
                'phone_number' => trim($_POST['phone_number'] ?? ''),
                'shipping_address' => trim($_POST['shipping_address'] ?? ''),
            ];
            if ($in['full_name'] === '' || mb_strlen($in['full_name']) > 100) $errors[] = 'Full Name is required (max 100 characters).';
            if (!filter_var($in['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($in['email']) > 100) $errors[] = 'Please enter a valid email address.';
            if ($in['phone_number'] === '' || mb_strlen($in['phone_number']) > 25) $errors[] = 'Phone Number is required (max 25 characters).';
            if ($in['shipping_address'] === '') $errors[] = 'Shipping Address is required.';
        }
    }

    $newHash = null;
    if ($wantsPw) {
        $s = $pdo->prepare('SELECT password_hash FROM app_users WHERE user_id = ?');
        $s->execute([$uid]);
        $hash = $s->fetchColumn();
        if (!$hash || !password_verify($cur, $hash)) $errors[] = 'Current password is incorrect.';
        elseif (strlen($new) < 6) $errors[] = 'New password must be at least 6 characters.';
        elseif ($new !== $conf) $errors[] = 'New password and confirmation do not match.';
        else $newHash = password_hash($new, PASSWORD_DEFAULT);
    }

    if ($errors) {
        foreach ($errors as $e) flash('error', $e);
        if ($in) $customer = array_merge($customer ?? [], $in);
    } else {
        try {
            $pdo->beginTransaction();
            if ($in) {
                $pdo->prepare('UPDATE customer SET full_name = ?, email = ?, phone_number = ?, shipping_address = ? WHERE user_id = ?')
                    ->execute([$in['full_name'], $in['email'], $in['phone_number'], $in['shipping_address'], $uid]);
            }
            if ($newHash) {
                $pdo->prepare('UPDATE app_users SET password_hash = ? WHERE user_id = ?')->execute([$newHash, $uid]);
            }
            $pdo->commit();
            audit('Profile Updated', $newHash ? 'Profile and password updated' : 'Profile updated');
            flash('success', 'Profile updated successfully.');
            redirect('profil.php');
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            flash('error', $e->getCode() === '23505' ? 'This email address is already registered to another account.' : 'An error occurred while updating profile.');
            if ($in) $customer = array_merge($customer ?? [], $in);
        }
    }
}

$pageTitle = 'Profile';
$active = 'profil.php';
require __DIR__ . '/inc/header.php';
?>
<form method="post" class="row g-3">
    <?= csrf_field() ?>
    <div class="<?= $customer ? 'col-lg-6' : 'col-lg-4' ?>"><div class="card h-100"><div class="card-body">
        <h6 class="mb-3">Account Details</h6>
        <p class="mb-1"><span class="text-muted">Username:</span> <strong><?= h($_SESSION['username']) ?></strong></p>
        <p class="mb-3"><span class="text-muted">Role:</span> <?= role_badge() ?></p>
        <?php if ($customer): ?>
            <div class="mb-2"><label class="form-label">Full Name</label>
                <input name="full_name" class="form-control" maxlength="100" required value="<?= h($customer['full_name']) ?>"></div>
            <div class="mb-2"><label class="form-label">Email Address</label>
                <input type="email" name="email" class="form-control" maxlength="100" required value="<?= h($customer['email']) ?>"></div>
            <div class="mb-2"><label class="form-label">Phone Number</label>
                <input name="phone_number" class="form-control" maxlength="25" required value="<?= h($customer['phone_number']) ?>"></div>
            <div class="mb-2"><label class="form-label">Shipping Address</label>
                <textarea name="shipping_address" class="form-control" rows="3" required><?= h($customer['shipping_address']) ?></textarea></div>
        <?php elseif (is_customer()): ?>
            <div class="alert alert-warning mb-0">Your account is not linked to a customer record.</div>
        <?php endif; ?>
    </div></div></div>
    <div class="<?= $customer ? 'col-lg-6' : 'col-lg-5' ?>"><div class="card h-100"><div class="card-body">
        <h6 class="mb-1">Change Password</h6>
        <p class="small text-muted"><?= $customer ? 'Leave password fields blank if you only want to update your profile details.' : '' ?></p>
        <div class="mb-2"><label class="form-label">Current Password</label><input type="password" name="current" class="form-control" autocomplete="current-password" <?= $customer ? '' : 'required' ?>></div>
        <div class="mb-2"><label class="form-label">New Password</label><input type="password" name="new" class="form-control" minlength="6" autocomplete="new-password" <?= $customer ? '' : 'required' ?>></div>
        <div class="mb-3"><label class="form-label">Confirm New Password</label><input type="password" name="confirm" class="form-control" minlength="6" autocomplete="new-password" <?= $customer ? '' : 'required' ?>></div>
        <button class="btn btn-primary"><?= $customer ? 'Save' : 'Update' ?></button>
    </div></div></div>
</form>
<?php require __DIR__ . '/inc/footer.php';
