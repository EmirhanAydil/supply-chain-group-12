<?php
require __DIR__ . '/db.php';

if (is_logged_in()) redirect('index.php');

$v = ['full_name' => '', 'email' => '', 'phone' => '', 'address' => ''];
$errors = [];

if (is_post()) {
    check_csrf();
    $v = [
        'full_name' => trim($_POST['full_name'] ?? ''),
        'email'     => trim($_POST['email'] ?? ''),
        'phone'     => trim($_POST['phone'] ?? ''),
        'address'   => trim($_POST['address'] ?? ''),
    ];
    $pw = $_POST['password'] ?? '';

    if ($v['full_name'] === '' || mb_strlen($v['full_name']) > 100) $errors[] = 'Full Name is required.';
    if ($v['phone'] === '' || mb_strlen($v['phone']) > 25) $errors[] = 'Phone Number is required.';
    if (!filter_var($v['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($v['email']) > 100) $errors[] = 'Please enter a valid email address.';
    if (strlen($pw) < 6) $errors[] = 'Password must be at least 6 characters.';
    if ($v['address'] === '') $errors[] = 'Shipping Address is required.';

    if (!$errors) {
        try {
            $pdo->beginTransaction();
            
            $s = $pdo->prepare("INSERT INTO app_users (username, password_hash, role) VALUES (?, ?, 'customer') RETURNING user_id");
            $s->execute([$v['full_name'], password_hash($pw, PASSWORD_BCRYPT)]);
            $uid = (int)$s->fetchColumn();

            $pdo->prepare('INSERT INTO customer (user_id, full_name, email, phone_number, shipping_address) VALUES (?, ?, ?, ?, ?)')
                ->execute([$uid, $v['full_name'], $v['email'], $v['phone'], $v['address']]);
            
            $pdo->commit();
            flash('success', 'Registration successful! You can now log in with your Full Name and password.');
            redirect('login.php');
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if ($e->getCode() === '23505') {
                $errors[] = stripos($e->getMessage(), 'email') !== false
                    ? 'This email address is already registered.'
                    : 'This Full Name / Username is already registered.';
            } else {
                $errors[] = 'Registration error: ' . $e->getMessage();
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Register | Supply Chain ERP</title>
    <link rel="preconnect" href="https://cdn.jsdelivr.net" crossorigin>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-dark d-flex align-items-center" style="min-height:100vh">
<div class="container py-4">
    <div class="row justify-content-center">
        <div class="col-md-5">
            <div class="card shadow">
                <div class="card-body p-4">
                    <h5 class="mb-3">Customer Registration</h5>
                    <?php if ($errors): ?>
                        <div class="alert alert-danger py-2 small">
                            <ul class="mb-0 ps-3">
                                <?php foreach ($errors as $e): ?><li><?= h($e) ?></li><?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>
                    <form method="post">
                        <?= csrf_field() ?>
                        <div class="mb-2">
                            <label class="form-label">Full Name</label>
                            <input name="full_name" class="form-control" maxlength="100" placeholder="e.g. John Doe" required value="<?= h($v['full_name']) ?>">
                        </div>
                        <div class="mb-2">
                            <label class="form-label">Email Address</label>
                            <input type="email" name="email" class="form-control" maxlength="100" placeholder="example@domain.com" required value="<?= h($v['email']) ?>">
                        </div>
                        <div class="mb-2">
                            <label class="form-label">Phone Number</label>
                            <input name="phone" class="form-control" maxlength="25" placeholder="+90-5XX-XXX-XXXX" required value="<?= h($v['phone']) ?>">
                        </div>
                        <div class="mb-2">
                            <label class="form-label">Password</label>
                            <input type="password" name="password" class="form-control" minlength="6" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Shipping Address</label>
                            <textarea name="address" class="form-control" rows="2" placeholder="Delivery address..." required><?= h($v['address']) ?></textarea>
                        </div>
                        <button class="btn btn-primary w-100">Register</button>
                    </form>
                    <p class="text-center mt-3 mb-0 small">Already have an account? <a href="login.php">Login</a></p>
                </div>
            </div>
        </div>
    </div>
</div>
</body>
</html>
