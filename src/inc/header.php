<?php
$pageTitle = $pageTitle ?? 'Dashboard';
$active = $active ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= h($pageTitle) ?> | Supply Chain ERP</title>
    <link rel="preconnect" href="https://cdn.jsdelivr.net" crossorigin>
    <link rel="dns-prefetch" href="https://cdn.jsdelivr.net">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet" media="print" onload="this.media='all'">
    <noscript><link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet"></noscript>
    <style>
        body { background: #f4f6f9; }
        .sidebar { position: fixed; top: 0; left: 0; bottom: 0; width: 250px; overflow-y: auto; z-index: 1030; }
        .sidebar .nav-link { border-radius: .5rem; margin-bottom: 2px; }
        .sidebar .nav-link:hover { background: rgba(255,255,255,.08); }
        .main { margin-left: 250px; min-height: 100vh; }
        .kpi-icon { width: 52px; height: 52px; display: flex; align-items: center; justify-content: center; border-radius: 12px; font-size: 1.6rem; }
        .card { border: 0; box-shadow: 0 1px 3px rgba(0,0,0,.08); }
        @media (max-width: 768px) { .sidebar { position: static; width: 100%; } .main { margin-left: 0; } }
    </style>
</head>
<body>
<?php require __DIR__ . '/sidebar.php'; ?>
<div class="main">
    <nav class="navbar navbar-expand bg-white border-bottom px-4">
        <span class="navbar-brand mb-0 h6"><?= h($pageTitle) ?></span>
        <div class="ms-auto d-flex align-items-center gap-3">
            <span class="text-muted"><i class="bi bi-person-circle me-1"></i><?= h($_SESSION['username']) ?></span>
            <?= role_badge() ?>
            <a href="profil.php" class="btn btn-sm btn-outline-secondary"><i class="bi bi-person-gear"></i> Profile</a>
            <form action="logout.php" method="post" class="m-0">
                <?= csrf_field() ?>
                <button class="btn btn-sm btn-outline-danger"><i class="bi bi-box-arrow-right"></i> Logout</button>
            </form>
        </div>
    </nav>
    <main class="p-4">
        <?php
        foreach ($_SESSION['flash'] ?? [] as $f) {
            $cls = ['success' => 'success', 'error' => 'danger', 'warning' => 'warning', 'info' => 'info'][$f['t']] ?? 'info';
            echo '<div class="alert alert-' . $cls . ' alert-dismissible fade show" role="alert">'
                . h($f['m']) . '<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>';
        }
        unset($_SESSION['flash']);
        ?>
