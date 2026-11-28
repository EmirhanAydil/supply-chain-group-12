<?php
require __DIR__ . '/db.php';
require_role('admin');

$queries = [
    'products' => ["SELECT p.product_id AS id, p.product_name AS product, p.sku, s.supplier_name AS supplier, p.unit_price AS unit_price,
                    CASE WHEN p.is_active THEN 'Active' ELSE 'Inactive' END AS status
                    FROM product p JOIN supplier s ON s.supplier_id = p.supplier_id ORDER BY p.product_id"],
    'suppliers' => ["SELECT supplier_id AS id, supplier_name AS name, contact_email AS email, phone_number AS phone, address AS address,
                     CASE WHEN status = 'Aktif' THEN 'Active' ELSE 'Inactive' END AS status FROM supplier ORDER BY supplier_id"],
    'warehouses' => ["SELECT w.warehouse_id AS id, w.warehouse_name AS warehouse, w.location AS location, w.capacity AS capacity,
                      COALESCE(SUM(i.quantity_on_hand),0) AS stock FROM warehouse w LEFT JOIN inventory i ON i.warehouse_id = w.warehouse_id
                      GROUP BY w.warehouse_id ORDER BY w.warehouse_id"],
    'inventory' => ["SELECT p.product_name AS product, p.sku, w.warehouse_name AS warehouse, i.quantity_on_hand AS quantity, i.last_updated_date AS last_updated
                     FROM inventory i JOIN product p ON p.product_id = i.product_id JOIN warehouse w ON w.warehouse_id = i.warehouse_id ORDER BY p.product_name"],
    'orders' => ["SELECT o.order_id AS id, c.full_name AS customer, to_char(o.order_date, 'DD.MM.YYYY HH24:MI') AS order_date, o.order_status AS status, o.total_amount AS total
                  FROM orders o JOIN customer c ON c.customer_id = o.customer_id ORDER BY o.order_id"],
    'requests' => ["SELECT r.request_id AS id, u.username AS requested_by, p.product_name AS product, w.warehouse_name AS warehouse, r.quantity AS quantity,
                    r.urgency AS urgency, r.status AS status, r.created_at AS created_at
                    FROM purchase_request r JOIN product p ON p.product_id = r.product_id JOIN warehouse w ON w.warehouse_id = r.warehouse_id
                    JOIN app_users u ON u.user_id = r.requested_by ORDER BY r.request_id"],
    'audit' => ["SELECT log_id AS id, created_at AS timestamp, username AS username, action AS action, details AS details FROM audit_log ORDER BY log_id DESC"],
];

$t = $_GET['t'] ?? '';
if (!isset($queries[$t])) {
    http_response_code(404);
    die('Invalid report.');
}

$stmt = $pdo->query($queries[$t][0]);
audit('CSV Export', $t);

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $t . '_' . date('Ymd_His') . '.csv"');
echo "\xEF\xBB\xBF";
$out = fopen('php://output', 'w');
$first = true;
while ($row = $stmt->fetch()) {
    if ($first) { fputcsv($out, array_keys($row), ';'); $first = false; }
    fputcsv($out, $row, ';');
}
if ($first) fputcsv($out, ['No records'], ';');
fclose($out);
