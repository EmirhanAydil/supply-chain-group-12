<?php
session_start();

try {
    $pdo = new PDO(
        'pgsql:host=db;port=5432;dbname=supply_chain',
        'admin',
        'adminpassword',
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_PERSISTENT => true,
        ]
    );
} catch (PDOException $e) {
    die('Database connection error: ' . htmlspecialchars($e->getMessage()));
}

/* ---------- Timezone ---------- */
date_default_timezone_set('Europe/Istanbul');
$pdo->exec("SET TIME ZONE 'Europe/Istanbul'");

/** Formats database timestamp as dd.mm.yyyy HH:ii (Europe/Istanbul). */
function fmt_dt($v): string {
    if ($v === null || $v === '') return '—';
    try {
        return (new DateTime((string)$v))->setTimezone(new DateTimeZone('Europe/Istanbul'))->format('d.m.Y H:i');
    } catch (Exception $e) {
        return (string)$v;
    }
}

function valid_date(?string $d): string {
    return ($d && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $d, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1])) ? $d : '';
}

/** Appends date_from / date_to GET filters to WHERE clauses. Returns [from, to]. */
function date_range_where(string $col, array &$where, array &$params): array {
    $from = valid_date($_GET['date_from'] ?? '');
    $to = valid_date($_GET['date_to'] ?? '');
    if ($from !== '') { $where[] = "$col >= CAST(:df AS date)"; $params[':df'] = $from; }
    if ($to !== '') { $where[] = "$col < CAST(:dt AS date) + 1"; $params[':dt'] = $to; }
    return [$from, $to];
}

function date_filter_inputs(string $from, string $to): string {
    return '<div><label class="form-label small mb-0">Start Date</label>'
        . '<input type="date" name="date_from" class="form-control form-control-sm" value="' . h($from) . '"></div>'
        . '<div><label class="form-label small mb-0">End Date</label>'
        . '<input type="date" name="date_to" class="form-control form-control-sm" value="' . h($to) . '"></div>';
}

/** Customer order status: [label, bootstrap color] */
function order_status_info(string $s): array {
    return [
        'Pending' => ['Pending', 'warning text-dark'],
        'Approved' => ['Processing', 'info text-dark'],
        'Processing' => ['Processing', 'info text-dark'],
        'Shipped' => ['Shipped', 'primary'],
        'Delivered' => ['Delivered', 'success'],
        'Cancelled' => ['Cancelled', 'danger'],
    ][$s] ?? [$s, 'light text-dark'];
}
function order_status_badge(string $s): string {
    [$l, $c] = order_status_info($s);
    return '<span class="badge bg-' . $c . '">' . h($l) . '</span>';
}

/* ---------- General helpers ---------- */
function h($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

function redirect(string $url): never { header('Location: ' . $url); exit; }

function money($v): string { return number_format((float)$v, 2, ',', '.') . ' ₺'; }

/* ---------- Auth / Role ---------- */
function is_logged_in(): bool { return !empty($_SESSION['user_id']); }
function is_admin(): bool { return ($_SESSION['role'] ?? '') === 'admin'; }

function require_login(): void {
    if (!is_logged_in()) redirect('login.php');
}

function require_role(string $role): void {
    require_login();
    if (($_SESSION['role'] ?? '') !== $role) {
        http_response_code(403);
        die('<h3>403 - Access Denied.</h3><a href="index.php">Back to Dashboard</a>');
    }
}

function is_customer(): bool { return ($_SESSION['role'] ?? '') === 'customer'; }

function require_roles(array $roles): void {
    require_login();
    if (!in_array($_SESSION['role'] ?? '', $roles, true)) {
        http_response_code(403);
        die('<h3>403 - Access Denied.</h3><a href="index.php">Back to Dashboard</a>');
    }
}

function role_badge(): string {
    $r = $_SESSION['role'] ?? '';
    $map = ['admin' => ['danger', 'Admin'], 'staff' => ['success', 'Staff'], 'customer' => ['info text-dark', 'Customer']];
    [$c, $l] = $map[$r] ?? ['secondary', $r];
    return '<span class="badge bg-' . $c . '">' . h($l) . '</span>';
}

function current_customer_id(): int {
    global $pdo;
    $s = $pdo->prepare('SELECT customer_id FROM customer WHERE user_id = ?');
    $s->execute([$_SESSION['user_id'] ?? 0]);
    return (int)$s->fetchColumn();
}

/**
 * Adjusts product stock in warehouse (+in / -out). Caller must open transaction.
 * Throws RuntimeException on failure.
 */
function stock_adjust(PDO $pdo, int $productId, int $warehouseId, int $delta): void {
    $s = $pdo->prepare('SELECT capacity FROM warehouse WHERE warehouse_id = ? FOR UPDATE');
    $s->execute([$warehouseId]);
    $cap = $s->fetchColumn();
    if ($cap === false) throw new RuntimeException('Warehouse not found.');

    if ($delta > 0) {
        $u = $pdo->prepare('SELECT COALESCE(SUM(quantity_on_hand),0) FROM inventory WHERE warehouse_id = ?');
        $u->execute([$warehouseId]);
        if ((int)$u->fetchColumn() + $delta > (int)$cap) {
            throw new RuntimeException('Warehouse capacity exceeded.');
        }
        $pdo->prepare(
            'INSERT INTO inventory (warehouse_id, product_id, quantity_on_hand, last_updated_date)
             VALUES (?, ?, ?, CURRENT_TIMESTAMP)
             ON CONFLICT (warehouse_id, product_id) DO UPDATE
             SET quantity_on_hand = inventory.quantity_on_hand + EXCLUDED.quantity_on_hand,
                 last_updated_date = CURRENT_TIMESTAMP'
        )->execute([$warehouseId, $productId, $delta]);
    } else {
        $q = -$delta;
        $n = $pdo->prepare(
            'UPDATE inventory SET quantity_on_hand = quantity_on_hand - :ordered_quantity, last_updated_date = CURRENT_TIMESTAMP
             WHERE warehouse_id = :warehouse_id AND product_id = :product_id AND quantity_on_hand >= :min_qty'
        );
        $n->execute([':ordered_quantity' => $q, ':min_qty' => $q, ':warehouse_id' => $warehouseId, ':product_id' => $productId]);
        if (!$n->rowCount()) throw new RuntimeException('Insufficient Stock! The selected warehouse does not have enough stock.');
    }
}

/**
 * Updates customer order status and deducts/refunds inventory within a SQL transaction.
 */
function process_order_status_change(PDO $pdo, int $orderId, string $action, int $warehouseId = 0): void {
    $transitions = [
        'approve' => ['Approved',   ['Pending']],
        'prepare' => ['Processing', ['Pending', 'Approved']],
        'ship'    => ['Shipped',    ['Processing', 'Approved']],
        'deliver' => ['Delivered',  ['Shipped']],
        'cancel'  => ['Cancelled',  ['Pending', 'Approved', 'Processing']],
    ];
    if (!isset($transitions[$action])) {
        throw new RuntimeException('Invalid action.');
    }
    [$targetStatus, $allowedFrom] = $transitions[$action];

    static $schemaChecked = false;
    if (!$schemaChecked) {
        try {
            $pdo->exec('ALTER TABLE orders ADD COLUMN IF NOT EXISTS warehouse_id INT NOT NULL DEFAULT 1 REFERENCES warehouse(warehouse_id) ON DELETE RESTRICT');
            $pdo->exec('ALTER TABLE order_item ADD COLUMN IF NOT EXISTS warehouse_id INT REFERENCES warehouse(warehouse_id) ON DELETE SET NULL');
            $pdo->exec('ALTER TABLE orders DROP CONSTRAINT IF EXISTS orders_order_status_check');
            $pdo->exec("ALTER TABLE orders ADD CONSTRAINT orders_order_status_check CHECK (order_status IN ('Pending', 'Approved', 'Processing', 'Shipped', 'Delivered', 'Cancelled'))");
        } catch (Throwable $ignore) {}
        $schemaChecked = true;
    }

    $pdo->beginTransaction();
    try {
        $ordStmt = $pdo->prepare('SELECT order_id, order_status, COALESCE(warehouse_id, 1) AS warehouse_id FROM orders WHERE order_id = :oid FOR UPDATE');
        $ordStmt->execute([':oid' => $orderId]);
        $order = $ordStmt->fetch();
        if (!$order) {
            throw new RuntimeException("Order #$orderId not found.");
        }

        $currentStatus = $order['order_status'];
        if (!in_array($currentStatus, $allowedFrom, true)) {
            throw new RuntimeException('Order status cannot be changed from its current state (already processed).');
        }

        $orderWid = $warehouseId > 0 ? $warehouseId : (int)$order['warehouse_id'];

        $itemStmt = $pdo->prepare(
            'SELECT oi.order_item_id, oi.product_id, oi.quantity, oi.warehouse_id AS item_wid, p.product_name
             FROM order_item oi
             JOIN product p ON p.product_id = oi.product_id
             WHERE oi.order_id = :order_id
             ORDER BY oi.order_item_id'
        );
        $itemStmt->execute([':order_id' => $orderId]);
        $items = $itemStmt->fetchAll();

        $deductedStates = ['Approved', 'Processing', 'Shipped', 'Delivered'];
        $needsDeduction = ($currentStatus === 'Pending' && in_array($targetStatus, $deductedStates, true));
        $needsRefund    = (in_array($currentStatus, ['Approved', 'Processing', 'Shipped'], true) && $targetStatus === 'Cancelled');

        $lastUsedWid = $orderWid;

        if ($needsDeduction) {
            $checkOrderWh = $pdo->prepare(
                'SELECT warehouse_id, quantity_on_hand FROM inventory
                 WHERE product_id = :product_id AND warehouse_id = :warehouse_id FOR UPDATE'
            );
            $findBestInv = $pdo->prepare(
                'SELECT warehouse_id, quantity_on_hand FROM inventory
                 WHERE product_id = :product_id AND quantity_on_hand > 0
                 ORDER BY quantity_on_hand DESC LIMIT 1 FOR UPDATE'
            );
            $updInv = $pdo->prepare(
                'UPDATE inventory
                 SET quantity_on_hand = quantity_on_hand - :ordered_quantity,
                     last_updated_date = CURRENT_TIMESTAMP
                 WHERE product_id = :product_id AND warehouse_id = :warehouse_id'
            );
            $updItemWh = $pdo->prepare('UPDATE order_item SET warehouse_id = :wid WHERE order_item_id = :oiid');

            foreach ($items as $it) {
                $pid  = (int)$it['product_id'];
                $qty  = (int)$it['quantity'];
                $oiid = (int)$it['order_item_id'];

                if ($qty <= 0) {
                    throw new RuntimeException('Invalid order quantity for ' . $it['product_name'] . '.');
                }

                $invRow = null;
                if ($orderWid > 0) {
                    $checkOrderWh->execute([':product_id' => $pid, ':warehouse_id' => $orderWid]);
                    $candidate = $checkOrderWh->fetch();
                    if ($candidate && (int)$candidate['quantity_on_hand'] >= $qty) {
                        $invRow = $candidate;
                    }
                }

                if (!$invRow) {
                    $findBestInv->execute([':product_id' => $pid]);
                    $invRow = $findBestInv->fetch();
                }

                $avail = $invRow ? (int)$invRow['quantity_on_hand'] : 0;
                if (!$invRow || $avail < $qty) {
                    throw new RuntimeException('Insufficient Stock! (' . $it['product_name'] . ') Available: ' . $avail . ', Requested: ' . $qty . '.');
                }

                $targetWid = (int)$invRow['warehouse_id'];
                $updInv->execute([
                    ':ordered_quantity' => $qty,
                    ':product_id'       => $pid,
                    ':warehouse_id'     => $targetWid,
                ]);
                if (!$updInv->rowCount()) {
                    throw new RuntimeException('Failed to deduct stock for ' . $it['product_name'] . '.');
                }
                $updItemWh->execute([':wid' => $targetWid, ':oiid' => $oiid]);
                $lastUsedWid = $targetWid;
            }
        } elseif ($needsRefund) {
            $findExistingInv = $pdo->prepare(
                'SELECT warehouse_id FROM inventory WHERE product_id = :product_id ORDER BY quantity_on_hand DESC LIMIT 1 FOR UPDATE'
            );
            $refundInv = $pdo->prepare(
                'UPDATE inventory
                 SET quantity_on_hand = quantity_on_hand + :ordered_quantity,
                     last_updated_date = CURRENT_TIMESTAMP
                 WHERE product_id = :product_id AND warehouse_id = :warehouse_id'
            );
            $insertRefundInv = $pdo->prepare(
                'INSERT INTO inventory (warehouse_id, product_id, quantity_on_hand, last_updated_date)
                 VALUES (:warehouse_id, :product_id, :ordered_quantity, CURRENT_TIMESTAMP)
                 ON CONFLICT (warehouse_id, product_id) DO UPDATE
                 SET quantity_on_hand = inventory.quantity_on_hand + EXCLUDED.quantity_on_hand,
                     last_updated_date = CURRENT_TIMESTAMP'
            );

            foreach ($items as $it) {
                $pid = (int)$it['product_id'];
                $qty = (int)$it['quantity'];
                $targetWid = !empty($it['item_wid']) ? (int)$it['item_wid'] : $orderWid;

                if ($targetWid <= 0) {
                    $findExistingInv->execute([':product_id' => $pid]);
                    $foundWid = $findExistingInv->fetchColumn();
                    $targetWid = $foundWid ? (int)$foundWid : 1;
                }

                $refundInv->execute([':ordered_quantity' => $qty, ':product_id' => $pid, ':warehouse_id' => $targetWid]);
                if (!$refundInv->rowCount()) {
                    $insertRefundInv->execute([':warehouse_id' => $targetWid, ':product_id' => $pid, ':ordered_quantity' => $qty]);
                }
            }
        }

        $updOrd = $pdo->prepare('UPDATE orders SET order_status = :st, warehouse_id = :wid WHERE order_id = :oid');
        $updOrd->execute([':st' => $targetStatus, ':wid' => $lastUsedWid, ':oid' => $orderId]);

        if ($needsDeduction) {
            $logMsg = "Order Approved & Stock Deducted - Order #$orderId";
        } elseif ($needsRefund) {
            $logMsg = "Order Cancelled & Stock Refunded - Order #$orderId";
        } else {
            $logMsg = "Order #$orderId → " . order_status_info($targetStatus)[0];
        }

        $pdo->prepare('INSERT INTO audit_log (user_id, username, action, details) VALUES (?, ?, ?, ?)')
            ->execute([$_SESSION['user_id'] ?? null, $_SESSION['username'] ?? null, 'Order Approval', $logMsg]);

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/* ---------- CSRF ---------- */
function csrf_token(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function csrf_field(): string {
    return '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
}
function check_csrf(): void {
    if (!hash_equals($_SESSION['csrf'] ?? '', (string)($_POST['csrf'] ?? ''))) {
        http_response_code(400);
        die('Invalid or expired CSRF token. Please refresh the page and try again.');
    }
}
function is_post(): bool { return $_SERVER['REQUEST_METHOD'] === 'POST'; }

/* ---------- Flash messages ---------- */
function flash(string $type, string $msg): void { $_SESSION['flash'][] = ['t' => $type, 'm' => $msg]; }

/* ---------- Audit log ---------- */
function audit(string $action, string $details = ''): void {
    global $pdo;
    try {
        $pdo->prepare('INSERT INTO audit_log (user_id, username, action, details) VALUES (?, ?, ?, ?)')
            ->execute([$_SESSION['user_id'] ?? null, $_SESSION['username'] ?? null, $action, $details]);
    } catch (PDOException $e) { /* do not break flow on log error */ }
}

/* ---------- Badges ---------- */
function status_label(string $s): string {
    $map = [
        'Onay Bekliyor' => 'Pending',
        'Hazırlanıyor' => 'Processing',
        'Sevk Edildi' => 'Shipped',
        'Tamamlandı' => 'Delivered',
        'İptal' => 'Cancelled',
        'Reddedildi' => 'Cancelled',
    ];
    return $map[$s] ?? $s;
}
function status_badge(string $s): string {
    $map = [
        'Onay Bekliyor' => 'warning text-dark', 'Hazırlanıyor' => 'info text-dark',
        'Sevk Edildi' => 'primary', 'Tamamlandı' => 'success',
        'İptal' => 'secondary', 'Reddedildi' => 'danger',
        'Pending' => 'warning text-dark', 'Processing' => 'info text-dark',
        'Shipped' => 'primary', 'Delivered' => 'success', 'Cancelled' => 'danger',
    ];
    return '<span class="badge bg-' . ($map[$s] ?? 'light text-dark') . '">' . h(status_label($s)) . '</span>';
}
function urgency_badge(string $u): string {
    return ($u === 'Acil' || $u === 'Urgent')
        ? '<span class="badge bg-danger">Urgent</span>'
        : '<span class="badge bg-light text-dark border">Normal</span>';
}

/* ---------- Pagination ---------- */
function paginate(int $total, int $per = 10): array {
    $pages = max(1, (int)ceil($total / $per));
    $page = min(max(1, (int)($_GET['page'] ?? 1)), $pages);
    return [$page, $pages, ($page - 1) * $per, $per];
}
function render_pagination(int $page, int $pages): void {
    if ($pages <= 1) return;
    echo '<nav><ul class="pagination pagination-sm justify-content-center mb-0">';
    for ($i = 1; $i <= $pages; $i++) {
        $q = $_GET; $q['page'] = $i;
        echo '<li class="page-item' . ($i === $page ? ' active' : '') . '"><a class="page-link" href="?'
            . h(http_build_query($q)) . '">' . $i . '</a></li>';
    }
    echo '</ul></nav>';
}
