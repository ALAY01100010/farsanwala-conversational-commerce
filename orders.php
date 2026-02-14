<?php
declare(strict_types=1);

require_once __DIR__ . '/_auth.php';
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';

$pdo = get_pdo();
if (!$pdo) die('DB ERROR: Could not connect.');

// --- HELPER FUNCTIONS ---
function h($v): string {
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}

function format_price($amount) {
    return '₹' . number_format((float)$amount, 2);
}

function render_status_badge($status) {
    $colors = [
        'pending' => 'bg-yellow-100 text-yellow-700 border-yellow-200',
        'accepted' => 'bg-blue-100 text-blue-700 border-blue-200',
        'preparing' => 'bg-purple-100 text-purple-700 border-purple-200',
        'out_for_delivery' => 'bg-orange-100 text-orange-700 border-orange-200',
        'delivered' => 'bg-green-100 text-green-700 border-green-200',
        'cancelled' => 'bg-red-100 text-red-700 border-red-200',
    ];
    $c = $colors[$status] ?? 'bg-gray-100 text-gray-600 border-gray-200';
    $label = ucwords(str_replace('_', ' ', $status));
    
    $icon = match($status) {
        'pending' => 'ri-loader-4-line',
        'accepted' => 'ri-check-double-line',
        'preparing' => 'ri-fire-line',
        'out_for_delivery' => 'ri-motorbike-line',
        'delivered' => 'ri-checkbox-circle-line',
        'cancelled' => 'ri-close-circle-line',
        default => 'ri-question-line'
    };

    return "<span class='inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-bold uppercase tracking-wide border $c'>
              <i class='$icon'></i> $label
            </span>";
}

function render_items_list($json) {
    if (empty($json)) return '<span class="text-gray-400 italic">No items</span>';
    $items = json_decode($json, true);
    if (!is_array($items)) return nl2br(h($json));

    $html = '<div class="space-y-1">';
    foreach ($items as $item) {
        if (is_array($item)) {
            $name = h($item['name'] ?? 'Item');
            $qty = h((string)($item['qty'] ?? $item['quantity'] ?? 1));
            $html .= "<div class='text-xs text-gray-700'><span class='font-bold text-gray-900'>{$qty}x</span> {$name}</div>";
        } else {
            $html .= "<div class='text-xs text-gray-700'>" . h($item) . "</div>";
        }
    }
    $html .= '</div>';
    return $html;
}

// --- 🔥 GUEST MODE CHECK (Backend Protection) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_SESSION['role']) && $_SESSION['role'] === 'guest') {
        die("⚠️ ACCESS DENIED: Guests cannot modify orders.");
    }
    // ... normal POST logic for status updates would go here ...
}

// --- FETCH DATA ---
try {
    // 1. Get Params
    $search = $_GET['s'] ?? '';
    $filterDate = $_GET['date'] ?? '';
    $sort = $_GET['sort'] ?? 'newest';

    // 2. Build Query
    $sql = "
        SELECT o.*, c.name AS customer_name, c.phone AS customer_phone
        FROM orders o
        LEFT JOIN customers c ON o.chat_id = c.chat_id
        WHERE 1=1
    ";
    $params = [];

    // 3. Apply Filters
    if ($search) {
        $sql .= " AND (o.order_code LIKE ? OR c.name LIKE ? OR c.phone LIKE ?)";
        $params[] = "%$search%";
        $params[] = "%$search%";
        $params[] = "%$search%";
    }

    if ($filterDate) {
        $sql .= " AND DATE(o.created_at) = ?";
        $params[] = $filterDate;
    }

    // 4. Apply Sort (FIXED MATCH EXPRESSION)
    $orderBy = match($sort) {
        'oldest'     => 'o.created_at ASC',
        'high_price' => 'o.total DESC',
        'low_price'  => 'o.total ASC',
        default      => 'o.id DESC' // Fix: No quotes around default keyword
    };
    
    $sql .= " ORDER BY $orderBy LIMIT 100";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (Throwable $e) {
    die('DB ERROR: ' . h($e->getMessage()));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Orders | Farsanwala Admin</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    
    <link href="https://fonts.googleapis.com/css2?family=Pacifico&family=Inter:wght@300;400;500;600;700&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/remixicon/4.6.0/remixicon.min.css" rel="stylesheet">
    
    <script src="https://cdn.tailwindcss.com/3.4.16"></script>
    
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
                        float: { '0%, 100%': { transform: 'translateY(0)' }, '50%': { transform: 'translateY(-20px)' } }
                    }
                }
            }
        }
    </script>
    <style>
        /* Custom Scrollbar */
        ::-webkit-scrollbar { width: 8px; }
        ::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 10px; }
        ::-webkit-scrollbar-track { background: transparent; }

        .bg-grid-pattern {
            background-size: 40px 40px;
            background-image: linear-gradient(to right, rgba(249, 115, 22, 0.05) 1px, transparent 1px),
                              linear-gradient(to bottom, rgba(249, 115, 22, 0.05) 1px, transparent 1px);
        }
        .blob { position: absolute; filter: blur(90px); z-index: 0; opacity: 0.5; }
        
        /* Sidebar Link Styles */
        .nav-link { transition: all 0.2s ease-out; }
        .nav-link:hover { background: rgba(255, 255, 255, 0.6); color: #f97316; transform: translateX(4px); }
        .nav-link.active {
            background: linear-gradient(135deg, #fff7ed 0%, #fff 100%);
            color: #ea580c;
            border: 1px solid #fed7aa;
            font-weight: 600;
            box-shadow: 0 4px 15px rgba(249, 115, 22, 0.15); /* Orange Glow */
        }
    </style>
</head>
<body class="bg-gray-50 text-gray-800 font-sans">

<div class="flex min-h-screen relative">

    <div class="absolute inset-0 bg-grid-pattern pointer-events-none fixed z-0"></div>
    <div class="blob bg-orange-300 w-96 h-96 rounded-full top-0 left-64 animate-float fixed"></div>
    <div class="blob bg-yellow-300 w-[500px] h-[500px] rounded-full bottom-0 right-0 animate-float-delayed fixed"></div>

    <aside class="w-72 bg-white/80 backdrop-blur-xl border-r border-white/50 hidden md:flex flex-col fixed h-full z-30 shadow-2xl shadow-orange-500/5">
        <div class="h-20 flex items-center px-8 border-b border-gray-100/50">
            <span class="text-3xl text-primary font-serif drop-shadow-sm">Farsanwala</span>
        </div>

        <nav class="flex-1 overflow-y-auto py-6 px-4 space-y-2">
            <a href="dashboard.php" class="nav-link flex items-center gap-4 px-4 py-3.5 rounded-xl text-gray-600">
                <i class="ri-dashboard-line text-xl"></i> <span class="text-sm font-medium">Dashboard</span>
            </a>
            <a href="orders.php" class="nav-link active flex items-center gap-4 px-4 py-3.5 rounded-xl">
                <i class="ri-file-list-3-line text-xl"></i> <span class="text-sm font-medium">Orders</span>
            </a>
            <a href="menu.php" class="nav-link flex items-center gap-4 px-4 py-3.5 rounded-xl text-gray-600">
                <i class="ri-restaurant-line text-xl"></i> <span class="text-sm font-medium">Menu Management</span>
            </a>
            <a href="customers.php" class="nav-link flex items-center gap-4 px-4 py-3.5 rounded-xl text-gray-600">
                <i class="ri-user-smile-line text-xl"></i> <span class="text-sm font-medium">Customers</span>
            </a>
            <a href="delivery_areas.php" class="nav-link flex items-center gap-4 px-4 py-3.5 rounded-xl text-gray-600">
                <i class="ri-map-pin-line text-xl"></i> <span class="text-sm font-medium">Delivery Areas</span>
            </a>
            <a href="analytics.php" class="nav-link flex items-center gap-4 px-4 py-3.5 rounded-xl text-gray-600">
                <i class="ri-bar-chart-box-line text-xl"></i> <span class="text-sm font-medium">Analytics</span>
            </a>
            <a href="settings.php" class="nav-link flex items-center gap-4 px-4 py-3.5 rounded-xl text-gray-600">
                <i class="ri-settings-4-line text-xl"></i> <span class="text-sm font-medium">Settings</span>
            </a>
        </nav>

        <div class="p-6 border-t border-gray-100/50">
            <a href="logout.php" class="nav-link flex items-center gap-4 px-4 py-3.5 rounded-xl text-red-500 hover:bg-red-50 hover:text-red-600">
                <i class="ri-logout-box-line text-xl"></i> <span class="text-sm font-medium">Logout</span>
            </a>
        </div>
    </aside>

    <main class="flex-1 md:ml-72 flex flex-col min-h-screen relative z-10">
        
        <header class="bg-white/40 backdrop-blur-lg border-b border-white/40 px-8 py-5 flex flex-col xl:flex-row justify-between items-center z-20 sticky top-0 gap-4">
            <div>
                <h1 class="text-2xl font-bold text-gray-900 tracking-tight">Orders</h1>
                <p class="text-sm text-gray-500 mt-0.5">Track live and past orders</p>
            </div>
            
            <div class="flex flex-wrap items-center gap-3 w-full xl:w-auto">
                <form id="filterForm" method="GET" class="contents">
                    <div class="relative group flex-1 xl:w-64">
                        <i class="ri-search-line absolute left-3 top-2.5 text-gray-400 group-focus-within:text-primary transition-colors"></i>
                        <input type="text" name="s" value="<?= h($search) ?>" placeholder="Search Order ID, Name..." 
                               class="w-full bg-white/80 border border-gray-200 rounded-xl pl-10 pr-4 py-2 text-sm focus:ring-2 focus:ring-primary/20 focus:border-primary outline-none transition-all shadow-sm hover:border-primary/30">
                    </div>

                    <div class="relative group">
                        <i class="ri-calendar-line absolute left-3 top-2.5 text-gray-400 group-focus-within:text-primary pointer-events-none"></i>
                        <input type="date" name="date" value="<?= h($filterDate) ?>" onchange="this.form.submit()"
                               class="bg-white/80 border border-gray-200 rounded-xl pl-10 pr-3 py-2 text-sm focus:ring-2 focus:ring-primary/20 focus:border-primary outline-none transition-all shadow-sm hover:border-primary/30 cursor-pointer text-gray-600">
                    </div>

                    <div class="relative group">
                        <i class="ri-sort-desc absolute left-3 top-2.5 text-gray-400 group-focus-within:text-primary pointer-events-none"></i>
                        <select name="sort" onchange="this.form.submit()" 
                                class="bg-white/80 border border-gray-200 rounded-xl pl-10 pr-8 py-2 text-sm focus:ring-2 focus:ring-primary/20 focus:border-primary outline-none transition-all shadow-sm hover:border-primary/30 cursor-pointer appearance-none text-gray-600">
                            <option value="newest" <?= $sort == 'newest' ? 'selected' : '' ?>>Newest First</option>
                            <option value="oldest" <?= $sort == 'oldest' ? 'selected' : '' ?>>Oldest First</option>
                            <option value="high_price" <?= $sort == 'high_price' ? 'selected' : '' ?>>Highest Total</option>
                            <option value="low_price" <?= $sort == 'low_price' ? 'selected' : '' ?>>Lowest Total</option>
                        </select>
                        <i class="ri-arrow-down-s-line absolute right-3 top-3 text-gray-400 pointer-events-none"></i>
                    </div>

                    <?php if($search || $filterDate || $sort !== 'newest'): ?>
                        <a href="orders.php" class="w-9 h-9 flex items-center justify-center bg-red-50 text-red-500 rounded-xl hover:bg-red-100 transition-colors" title="Clear Filters">
                            <i class="ri-filter-off-line"></i>
                        </a>
                    <?php endif; ?>
                </form>

                <a href="export_order.php?<?= http_build_query($_GET) ?>" class="bg-gray-900 hover:bg-primary text-white px-4 py-2 rounded-xl text-sm font-bold shadow-lg shadow-gray-200 transition-all flex items-center gap-2 whitespace-nowrap transform hover:-translate-y-0.5 ml-auto xl:ml-0">
                    <i class="ri-download-cloud-2-line"></i> Export
                </a>
            </div>
        </header>

        <div class="flex-1 p-6 md:p-8 pb-10">
            
            <div class="bg-white/80 backdrop-blur-md rounded-2xl shadow-xl border border-white/50 overflow-hidden flex flex-col">
                <div class="overflow-x-auto">
                    <table class="w-full text-sm text-left">
                        <thead class="bg-gray-50/80 text-gray-500 font-medium border-b border-gray-200 backdrop-blur-md">
                            <tr>
                                <th class="px-6 py-4">Order ID</th>
                                <th class="px-6 py-4">Customer</th>
                                <th class="px-6 py-4 w-1/4">Items</th>
                                <th class="px-6 py-4">Status</th>
                                <th class="px-6 py-4 text-right">Total</th>
                                <th class="px-6 py-4 text-right">Date</th>
                                <th class="px-6 py-4 text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            <?php if (empty($orders)): ?>
                                <tr>
                                    <td colspan="7" class="px-6 py-12 text-center text-gray-400 italic">
                                        <div class="flex flex-col items-center">
                                            <i class="ri-file-list-3-line text-4xl mb-2 opacity-30"></i>
                                            <span>No orders found matching your filters.</span>
                                            <a href="orders.php" class="mt-3 text-primary font-bold hover:underline text-xs">Clear Filters</a>
                                        </div>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($orders as $o): ?>
                                <tr class="group hover:bg-orange-50/40 transition-colors">
                                    <td class="px-6 py-4">
                                        <span class="font-mono font-bold text-gray-700 bg-gray-100 px-2 py-1 rounded-md text-xs border border-gray-200 group-hover:border-orange-200 transition-colors">
                                            #<?= h($o['order_code'] ?: $o['id']) ?>
                                        </span>
                                    </td>

                                    <td class="px-6 py-4">
                                        <div class="flex flex-col">
                                            <span class="font-bold text-gray-900"><?= h($o['customer_name'] ?: 'Guest') ?></span>
                                            <span class="text-xs text-gray-500 font-mono"><?= h($o['customer_phone'] ?: $o['chat_id']) ?></span>
                                        </div>
                                    </td>

                                    <td class="px-6 py-4 align-top">
                                        <?= render_items_list($o['items']) ?>
                                    </td>

                                    <td class="px-6 py-4">
                                        <?= render_status_badge($o['order_status'] ?? 'pending') ?>
                                    </td>

                                    <td class="px-6 py-4 text-right">
                                        <span class="font-mono font-bold text-gray-800 text-base">
                                            <?= format_price($o['total'] ?? 0) ?>
                                        </span>
                                    </td>

                                    <td class="px-6 py-4 text-right text-xs text-gray-500 whitespace-nowrap">
                                        <?= date('d M, h:i A', strtotime($o['created_at'])) ?>
                                    </td>

                                    <td class="px-6 py-4 text-right">
                                        <div class="flex justify-end gap-2 opacity-60 group-hover:opacity-100 transition-opacity">
                                            <a href="order_view.php?id=<?= $o['id'] ?>" 
                                               class="p-2 bg-blue-50 text-blue-600 rounded-lg hover:bg-blue-600 hover:text-white transition-all shadow-sm" title="View Invoice">
                                                <i class="ri-eye-line"></i>
                                            </a>
                                            
                                            <?php if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'guest'): ?>
                                                <a href="order_edit.php?id=<?= $o['id'] ?>" 
                                                   class="p-2 bg-gray-100 text-gray-600 rounded-lg hover:bg-gray-800 hover:text-white transition-all shadow-sm" title="Edit Order">
                                                    <i class="ri-pencil-line"></i>
                                                </a>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                
                <div class="px-6 py-3 border-t border-gray-200 bg-gray-50/50 text-xs text-gray-500 flex justify-between items-center backdrop-blur-sm">
                    <span>
                        <?php if($filterDate): ?>
                            Showing orders from <strong><?= date('d M Y', strtotime($filterDate)) ?></strong>
                        <?php else: ?>
                            Showing recent 100 orders
                        <?php endif; ?>
                    </span>
                    <span class="flex items-center gap-1 text-green-600"><i class="ri-refresh-line"></i> Live Data</span>
                </div>
            </div>

        </div>
    </main>
</div>

</body>
</html>