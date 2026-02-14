<?php
declare(strict_types=1);

require_once __DIR__ . '/_auth.php';
require_once __DIR__ . '/db.php';

$pdo = get_pdo();
if (!$pdo) {
    die('DB connection failed');
}

// Get all orders (you can filter by date later)
$stmt = $pdo->query("
    SELECT id, order_code, chat_id, items, total, order_status, payment_status, created_at
    FROM orders
    ORDER BY created_at DESC
");
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Tell browser this is a CSV download
$filename = 'orders_' . date('Ymd_His') . '.csv';
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');

$out = fopen('php://output', 'w');

// Header row
fputcsv($out, array_keys($rows[0] ?? [
    'id','order_code','chat_id','items','total','order_status','payment_status','created_at'
]));

// Data rows
foreach ($rows as $r) {
    fputcsv($out, $r);
}

fclose($out);
exit;
