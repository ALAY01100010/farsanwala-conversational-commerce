<?php
declare(strict_types=1);

require_once __DIR__ . '/_auth.php';
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';

$pdo = get_pdo();

// --- Helper: Safe Output ---
function e(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }
function formatPrice($p) { return '₹' . number_format((float)$p, 2); }

// --- 1. Fetch Order ---
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$order = null;
$items = [];

if ($id > 0) {
    $stmt = $pdo->prepare("SELECT * FROM orders WHERE id = ? LIMIT 1");
    $stmt->execute([$id]);
    $order = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($order) {
        // Smart Fallback for Customer Info
        if (empty($order['customer_name']) && !empty($order['chat_id'])) {
            $cStmt = $pdo->prepare("SELECT name, phone, address FROM customers WHERE chat_id = ? LIMIT 1");
            $cStmt->execute([$order['chat_id']]);
            $cust = $cStmt->fetch(PDO::FETCH_ASSOC);
            if ($cust) {
                if (empty($order['customer_name'])) $order['customer_name'] = $cust['name'];
                if (empty($order['customer_phone'])) $order['customer_phone'] = $cust['phone'];
                if (empty($order['address'])) $order['address'] = $cust['address'];
            }
        }

        // Parse Items
        if (!empty($order['items'])) {
            $decoded = json_decode($order['items'], true);
            if (is_array($decoded)) $items = $decoded;
        }
    }
}

if (!$order) die("Order not found.");

// --- FIX: Robust Status Check (Handles 'status' or 'order_status') ---
$currentStatus = $order['status'] ?? $order['order_status'] ?? 'pending';

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Order #<?= $id ?> | Farsanwala Receipt</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <script src="https://cdn.tailwindcss.com/3.4.16"></script>
    <link href="https://fonts.googleapis.com/css2?family=Pacifico&family=Inter:wght@300;400;600;700&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/remixicon/4.6.0/remixicon.min.css" rel="stylesheet">
    
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: { primary: '#f97316', secondary: '#fbbf24' },
                    fontFamily: { sans: ['Inter', 'sans-serif'], serif: ['Pacifico', 'cursive'], mono: ['JetBrains Mono', 'monospace'] },
                    animation: {
                        'float': 'float 8s ease-in-out infinite',
                        'float-delayed': 'float 8s ease-in-out 4s infinite',
                    },
                    keyframes: {
                        float: {
                            '0%, 100%': { transform: 'translateY(0)' },
                            '50%': { transform: 'translateY(-20px)' },
                        }
                    }
                }
            }
        }
    </script>
    <style>
        .bg-grid-pattern {
            background-size: 40px 40px;
            background-image: linear-gradient(to right, rgba(249, 115, 22, 0.05) 1px, transparent 1px),
                              linear-gradient(to bottom, rgba(249, 115, 22, 0.05) 1px, transparent 1px);
        }
        .blob { position: absolute; filter: blur(90px); z-index: 0; opacity: 0.5; }
        .glass-card {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.5);
        }
        @media print {
            .no-print { display: none !important; }
            body { background: white !important; }
            .glass-card { box-shadow: none !important; border: 1px solid #ddd !important; }
        }
    </style>
</head>
<body class="bg-gray-50 min-h-screen relative overflow-x-hidden text-gray-800 font-sans flex items-center justify-center p-4 md:p-8">

    <div class="absolute inset-0 bg-grid-pattern pointer-events-none fixed"></div>
    <div class="blob bg-orange-300 w-96 h-96 rounded-full top-0 left-0 -translate-x-1/2 -translate-y-1/2 animate-float fixed"></div>
    <div class="blob bg-yellow-300 w-[500px] h-[500px] rounded-full bottom-0 right-0 translate-x-1/3 translate-y-1/3 animate-float-delayed fixed"></div>

    <main class="relative z-10 w-full max-w-3xl glass-card rounded-3xl shadow-2xl shadow-orange-500/10 overflow-hidden transform transition-all duration-500 mb-8">
        
        <div class="bg-gradient-to-r from-orange-500 to-yellow-500 p-8 text-white flex justify-between items-start relative overflow-hidden">
            <div class="absolute inset-0 bg-[url('https://www.transparenttextures.com/patterns/cubes.png')] opacity-10"></div>
            
            <div class="relative z-10">
                <h1 class="font-serif text-4xl mb-1">Farsanwala</h1>
                <p class="text-orange-100 text-sm font-medium tracking-wider uppercase opacity-90">By Alay</p>
            </div>

            <div class="relative z-10 text-right">
                <div class="text-3xl font-mono font-bold opacity-90"><?= formatPrice($order['total'] ?? 0) ?></div>
                <div class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-white/20 backdrop-blur-md text-xs font-bold uppercase mt-2 border border-white/10">
                    <span class="w-1.5 h-1.5 rounded-full bg-white animate-pulse"></span>
                    <?= e(str_replace('_', ' ', $currentStatus)) ?>
                </div>
            </div>
        </div>

        <div class="p-8 grid grid-cols-1 md:grid-cols-2 gap-10 border-b border-gray-100">
            
            <div>
                <h3 class="text-xs font-bold text-gray-400 uppercase tracking-widest mb-4 flex items-center gap-2">
                    <i class="ri-user-smile-line text-lg text-orange-500"></i> Customer
                </h3>
                <div class="pl-2 border-l-2 border-orange-100 space-y-1">
                    <p class="text-xl font-bold text-gray-900"><?= e($order['customer_name'] ?: 'Guest') ?></p>
                    <p class="text-sm text-gray-500 font-mono"><?= e($order['customer_phone'] ?: 'No Phone') ?></p>
                    <p class="text-sm text-gray-600 leading-relaxed mt-2">
                        <?= nl2br(e($order['address'] ?: 'No Address Provided')) ?>
                    </p>
                </div>
            </div>

            <div>
                <h3 class="text-xs font-bold text-gray-400 uppercase tracking-widest mb-4 flex items-center gap-2">
                    <i class="ri-map-pin-time-line text-lg text-orange-500"></i> Details
                </h3>
                <div class="space-y-3 text-sm">
                    <div class="flex justify-between">
                        <span class="text-gray-500">Order ID:</span>
                        <span class="font-mono font-bold text-gray-900">#<?= e((string)$id) ?></span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-500">Date:</span>
                        <span class="font-medium text-gray-900"><?= date('d M Y, h:i A', strtotime($order['created_at'])) ?></span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-500">Area:</span>
                        <span class="font-medium text-gray-900"><?= e($order['area'] ?? 'General') ?></span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-500">Payment:</span>
                        <span class="font-medium capitalize <?= ($order['payment_status'] ?? 'pending') === 'paid' ? 'text-green-600' : 'text-orange-600' ?>">
                            <?= e($order['payment_status'] ?? 'Pending') ?>
                        </span>
                    </div>
                </div>
            </div>
        </div>

        <div class="p-8 bg-gray-50/50">
            <h3 class="text-xs font-bold text-gray-400 uppercase tracking-widest mb-4">Order Summary</h3>
            
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 text-gray-500 font-medium border-b border-gray-100">
                        <tr>
                            <th class="px-6 py-4 text-left w-1/2">Item</th>
                            <th class="px-6 py-4 text-center">Qty</th>
                            <th class="px-6 py-4 text-right">Price</th>
                            <th class="px-6 py-4 text-right">Total</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <?php 
                        $calcSubtotal = 0;
                        if (empty($items)): ?>
                            <tr><td colspan="4" class="px-6 py-8 text-center text-gray-400 italic">No items found.</td></tr>
                        <?php else:
                            foreach ($items as $item): 
                                // Normalize item data
                                $iName = is_array($item) ? ($item['name'] ?? $item['title'] ?? 'Item') : $item;
                                $iQty = is_array($item) ? ($item['qty'] ?? $item['quantity'] ?? 1) : 1;
                                $iPrice = is_array($item) ? ($item['price'] ?? 0) : 0;
                                
                                // Regex fallback for old text format "2 x Item"
                                if (is_string($item) && preg_match('/^(\d+)\s*x\s*(.*)$/i', $item, $m)) {
                                    $iQty = $m[1]; $iName = $m[2];
                                }
                                
                                $rowTotal = $iQty * $iPrice;
                                $calcSubtotal += $rowTotal;
                        ?>
                        <tr class="group hover:bg-orange-50/30 transition-colors">
                            <td class="px-6 py-4 font-medium text-gray-900"><?= e($iName) ?></td>
                            <td class="px-6 py-4 text-center text-gray-500"><?= e((string)$iQty) ?></td>
                            <td class="px-6 py-4 text-right text-gray-500 font-mono"><?= $iPrice > 0 ? formatPrice($iPrice) : '-' ?></td>
                            <td class="px-6 py-4 text-right font-bold text-gray-800 font-mono"><?= $rowTotal > 0 ? formatPrice($rowTotal) : '-' ?></td>
                        </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="p-8 bg-gray-50 border-t border-gray-200">
            <div class="flex flex-col items-end space-y-2">
                
                <div class="flex justify-between w-full md:w-1/2 text-sm">
                    <span class="text-gray-500">Subtotal</span>
                    <span class="font-medium text-gray-900"><?= formatPrice($calcSubtotal > 0 ? $calcSubtotal : $order['total']) ?></span>
                </div>

                <?php if (($order['delivery_charge'] ?? 0) > 0): ?>
                <div class="flex justify-between w-full md:w-1/2 text-sm">
                    <span class="text-gray-500">Delivery Charge</span>
                    <span class="font-medium text-gray-900">+ <?= formatPrice($order['delivery_charge']) ?></span>
                </div>
                <?php endif; ?>

                <div class="w-full md:w-1/2 border-t border-gray-200 my-2"></div>

                <div class="flex justify-between w-full md:w-1/2 text-xl">
                    <span class="font-bold text-gray-800">Grand Total</span>
                    <span class="font-bold text-primary font-mono"><?= formatPrice($order['total'] ?? 0) ?></span>
                </div>
            </div>
        </div>

        <div class="p-6 bg-white border-t border-gray-100 flex justify-between items-center no-print">
            <a href="orders.php" class="text-gray-500 hover:text-gray-800 font-medium flex items-center gap-2 transition-colors">
                <i class="ri-arrow-left-line"></i> Back to Orders
            </a>
            
            <div class="flex gap-3">
                <button onclick="window.print()" class="px-5 py-2.5 bg-gray-100 text-gray-700 font-bold rounded-xl hover:bg-gray-200 transition-colors flex items-center gap-2">
                    <i class="ri-printer-line"></i> Print
                </button>
                <a href="order_edit.php?id=<?= $id ?>" class="px-5 py-2.5 bg-gray-900 text-white font-bold rounded-xl hover:bg-primary transition-all shadow-lg shadow-gray-200 flex items-center gap-2">
                    <i class="ri-edit-line"></i> Edit Order
                </a>
            </div>
        </div>
        
    </main>
    
    <div class="fixed bottom-2 w-full text-center text-[10px] text-gray-400 pointer-events-none no-print">
        &copy; 2026 Farsanwala By Alay (9AppleWeb)
    </div>

</body>
</html>