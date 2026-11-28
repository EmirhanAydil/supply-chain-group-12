<?php
require 'db.php';

if (is_logged_in()) {
    redirect('index.php');
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $login_input = trim($_POST['login_input'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($login_input === '' || $password === '') {
        $error = 'Please fill in all fields.';
    } else {
        $sql = "SELECT u.user_id, u.username, u.password_hash, u.role, c.full_name 
                FROM app_users u 
                LEFT JOIN customer c ON u.user_id = c.user_id 
                WHERE LOWER(u.username) = LOWER(:input) OR LOWER(c.full_name) = LOWER(:input)";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':input' => $login_input]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['user_id'] = $user['user_id'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['role'] = $user['role'];
            $_SESSION['full_name'] = $user['full_name'] ?? $user['username'];
            
            audit('Login', 'Logged in successfully.');
            flash('success', 'Logged in successfully.');
            redirect('index.php');
        } else {
            $error = 'Invalid username or password.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Login | Supply Chain ERP</title>
    <link rel="preconnect" href="https://cdn.jsdelivr.net" crossorigin>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-dark d-flex align-items-center" style="min-height:100vh">
<div class="container py-4">
    <div class="row justify-content-center">
        <div class="col-md-4">
            <div class="text-center mb-3 text-white">
                <h4>Supply Chain ERP</h4>
            </div>
            <div class="card shadow-sm border-0">
                <div class="card-body p-4">
                    <h5 class="mb-3">Login</h5>
                    <?php foreach ($_SESSION['flash'] ?? [] as $f): ?>
                        <div class="alert alert-<?= $f['t'] === 'success' ? 'success' : 'danger' ?> py-2 small"><?= h($f['m']) ?></div>
                    <?php endforeach; unset($_SESSION['flash']); ?>
                    <?php if ($error): ?>
                        <div class="alert alert-danger py-2 small"><?= h($error) ?></div>
                    <?php endif; ?>
                    <form method="post">
                        <?= csrf_field() ?>
                        <div class="mb-3">
                            <label class="form-label">Username or Full Name</label>
                            <input type="text" name="login_input" class="form-control" placeholder="e.g. admin or John Doe" required autofocus>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Password</label>
                            <input type="password" name="password" class="form-control" required>
                        </div>
                        <button class="btn btn-primary w-100 py-2">Login</button>
                    </form>
                    <p class="text-center mt-3 mb-0 small">
                        Don't have an account? <a href="register.php">Register</a>
                    </p>
                </div>
            </div>
        </div>
    </div>
</div>
</body>
</html>
