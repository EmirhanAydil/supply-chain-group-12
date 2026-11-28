<?php
if (is_admin()) {
    $section = 'Management';
    $menu = [
        ['index.php', 'bi-speedometer2', 'Dashboard'],
        ['urunler.php', 'bi-box-seam', 'Products'],
        ['stok_giris.php', 'bi-cart-plus', 'Procurement / Stock In'],
        ['tedarikciler.php', 'bi-truck', 'Suppliers'],
        ['depolar.php', 'bi-building', 'Warehouses'],
        ['stok.php', 'bi-boxes', 'Inventory Overview'],
        ['siparisler.php', 'bi-receipt-cutoff', 'Customer Orders'],
        ['talepler.php', 'bi-clipboard-check', 'Requests & Approvals'],
        ['kullanicilar.php', 'bi-people', 'Users & Roles'],
        ['denetim.php', 'bi-shield-check', 'Audit & Reports'],
        ['profil.php', 'bi-person-gear', 'Profile'],
    ];
} elseif (is_customer()) {
    $section = 'Customer Portal';
    $menu = [
        ['siparislerim.php', 'bi-receipt', 'My Orders'],
        ['katalog.php', 'bi-bag-plus', 'Catalog / New Order'],
        ['profil.php', 'bi-person-gear', 'Profile'],
    ];
} else {
    $section = 'Operations';
    $menu = [
        ['index.php', 'bi-speedometer2', 'Dashboard'],
        ['stok.php', 'bi-search', 'Inventory Overview'],
        ['talep_olustur.php', 'bi-plus-square', 'New Request'],
        ['taleplerim.php', 'bi-truck', 'Shipment & Tracking'],
        ['profil.php', 'bi-person-gear', 'Profile'],
    ];
}
?>
<aside class="sidebar bg-dark text-white">
    <a href="index.php" class="d-flex align-items-center px-3 py-3 text-white text-decoration-none border-bottom border-secondary">
        <i class="bi bi-diagram-3-fill fs-4 me-2 text-info"></i>
        <span class="fw-bold">Supply Chain ERP</span>
    </a>
    <div class="px-3 pt-3 pb-1 small text-uppercase text-secondary"><?= h($section) ?></div>
    <ul class="nav nav-pills flex-column px-2 pb-3">
        <?php foreach ($menu as [$href, $icon, $label]): ?>
            <li class="nav-item">
                <a class="nav-link text-white <?= $active === $href ? 'active' : '' ?>" href="<?= h($href) ?>">
                    <i class="bi <?= h($icon) ?> me-2"></i><?= h($label) ?>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>
</aside>
