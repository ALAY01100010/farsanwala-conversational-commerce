<?php
declare(strict_types=1);

require_once __DIR__ . '/_auth.php';
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';

$pdo = get_pdo();
if (!$pdo) die("DB connection failed");

// --- HELPER: Safe Output ---
function h($v): string {
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}

// --- HELPER: Smart Name Cleaner ---
function cleanDisplayData($rawName, $rawAddress) {
    $cleanName = $rawName;
    $cleanAddress = $rawAddress;

    if (stripos($rawName, 'Name:') !== false) {
        $cleanName = str_ireplace('Name:', '', $cleanName);
        if (stripos($cleanName, 'Address:') !== false) {
            $parts = preg_split('/Address:/i', $cleanName);
            $cleanName = trim($parts[0]);
            if (empty($cleanAddress) && !empty($parts[1])) {
                $cleanAddress = trim($parts[1]);
            }
        }
    }
    return ['name' => trim($cleanName), 'address' => trim($cleanAddress)];
}

// --- ACTIONS ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    // --- 🔥 SECURITY: BLOCK GUEST ACTIONS ---
    if (isset($_SESSION['role']) && $_SESSION['role'] === 'guest') {
        die("⚠️ ACCESS DENIED: Guests cannot modify customer data.");
    }
    // ----------------------------------------

    // Delete Customer
    if (isset($_POST['action']) && $_POST['action'] === 'delete') {
        $stmt = $pdo->prepare("DELETE FROM customers WHERE id = ?");
        $stmt->execute([$_POST['id']]);
        header("Location: customers.php"); exit;
    }

    // Update Customer (Notes/Block) - Placeholder for future expansion
    if (isset($_POST['action']) && $_POST['action'] === 'update') {
        // Logic for blocking/updating notes would go here
    }
}

/* --------------------------------------------------
   Fetch & Sort Logic
-------------------------------------------------- */
$sort = $_GET['sort'] ?? 'newest';
$orderBy = "created_at DESC"; // Default

switch ($sort) {
    case 'orders': $orderBy = "total_orders DESC"; break;
    case 'spent':  $orderBy = "total_spent DESC"; break;
    case 'name':   $orderBy = "name ASC"; break;
    default:       $orderBy = "created_at DESC"; break;
}

try {
    $stmt = $pdo->prepare("
        SELECT id, chat_id, phone, name, address,
               total_orders, total_spent, last_order_at, created_at
        FROM customers
        ORDER BY $orderBy
        LIMIT 100
    ");
    $stmt->execute();
    $customers = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {
    die("DB ERROR: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Customers | Farsanwala Admin</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <script src="https://cdn.tailwindcss.com/3.4.16"></script>
    <link href="https://fonts.googleapis.com/css2?family=Pacifico&family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/remixicon/4.6.0/remixicon.min.css" rel="stylesheet">
    
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: { primary: '#f97316', secondary: '#fbbf24' },
                    fontFamily: { sans: ['Inter', 'sans-serif'], serif: ['Pacifico', 'cursive'] },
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
        .bg-grid-pattern {
            background-size: 40px 40px;
            background-image: linear-gradient(to right, rgba(249, 115, 22, 0.05) 1px, transparent 1px),
                              linear-gradient(to bottom, rgba(249, 115, 22, 0.05) 1px, transparent 1px);
        }
        .blob { position: absolute; filter: blur(80px); z-index: 0; opacity: 0.6; }
        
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
<body class="bg-gray-50 text-gray-800 font-sans overflow-hidden">

<div class="flex min-h-screen relative">

    <div class="absolute inset-0 bg-grid-pattern pointer-events-none z-0"></div>
    <div class="blob bg-orange-200 w-96 h-96 rounded-full top-0 left-64 animate-float"></div>
    <div class="blob bg-yellow-200 w-[500px] h-[500px] rounded-full bottom-0 right-0 animate-float-delayed"></div>

    <aside class="w-72 bg-white/80 backdrop-blur-xl border-r border-white/50 hidden md:flex flex-col fixed h-full z-30 shadow-2xl shadow-orange-500/5">
        <div class="h-20 flex items-center px-8 border-b border-gray-100/50">
            <span class="text-3xl text-primary font-serif drop-shadow-sm">Farsanwala</span>
        </div>

        <nav class="flex-1 overflow-y-auto py-6 px-4 space-y-2">
            <a href="dashboard.php" class="nav-link flex items-center gap-4 px-4 py-3.5 rounded-xl text-gray-600">
                <i class="ri-dashboard-line text-xl"></i> <span class="text-sm font-medium">Dashboard</span>
            </a>
            <a href="orders.php" class="nav-link flex items-center gap-4 px-4 py-3.5 rounded-xl text-gray-600">
                <i class="ri-file-list-3-line text-xl"></i> <span class="text-sm font-medium">Orders</span>
            </a>
            <a href="menu.php" class="nav-link flex items-center gap-4 px-4 py-3.5 rounded-xl text-gray-600">
                <i class="ri-restaurant-line text-xl"></i> <span class="text-sm font-medium">Menu Management</span>
            </a>
            <a href="customers.php" class="nav-link active flex items-center gap-4 px-4 py-3.5 rounded-xl">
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

    <main class="flex-1 md:ml-72 p-6 md:p-8 relative z-10 flex flex-col h-screen overflow-hidden">
        
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 mb-6">
            <div>
                <h1 class="text-3xl font-bold text-gray-900 tracking-tight">Customers</h1>
                <p class="text-sm text-gray-500 mt-1">Manage your loyal WhatsApp audience.</p>
            </div>
            
            <div class="relative group">
                <button class="flex items-center gap-2 bg-white border border-gray-200 px-4 py-2 rounded-xl shadow-sm hover:shadow-md transition-all text-sm font-medium text-gray-700">
                    <i class="ri-sort-desc"></i> 
                    Sort By: <span class="text-primary capitalize"><?= $sort ?></span>
                    <i class="ri-arrow-down-s-line text-gray-400"></i>
                </button>
                <div class="absolute right-0 mt-2 w-48 bg-white border border-gray-100 rounded-xl shadow-xl opacity-0 invisible group-hover:opacity-100 group-hover:visible transition-all transform origin-top-right z-50">
                    <a href="?sort=newest" class="block px-4 py-2 text-sm text-gray-700 hover:bg-orange-50 hover:text-primary first:rounded-t-xl">Newest Joined</a>
                    <a href="?sort=orders" class="block px-4 py-2 text-sm text-gray-700 hover:bg-orange-50 hover:text-primary">Most Orders</a>
                    <a href="?sort=spent" class="block px-4 py-2 text-sm text-gray-700 hover:bg-orange-50 hover:text-primary">Highest Spenders</a>
                    <a href="?sort=name" class="block px-4 py-2 text-sm text-gray-700 hover:bg-orange-50 hover:text-primary last:rounded-b-xl">Name (A-Z)</a>
                </div>
            </div>
        </div>

        <div class="bg-white/80 backdrop-blur-sm rounded-2xl shadow-xl border border-white/50 flex-1 overflow-hidden flex flex-col">
            <div class="overflow-auto flex-1">
                <table class="w-full text-sm text-left">
                    <thead class="bg-gray-50/80 text-gray-500 font-medium border-b border-gray-200 sticky top-0 backdrop-blur-md z-10">
                        <tr>
                            <th class="px-6 py-4">Profile</th>
                            <th class="px-6 py-4">Contact</th>
                            <th class="px-6 py-4 w-1/3">Address</th>
                            <th class="px-6 py-4 text-center">Orders</th>
                            <th class="px-6 py-4 text-right">Total Spent</th>
                            <th class="px-6 py-4 text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <?php if (empty($customers)): ?>
                            <tr>
                                <td colspan="6" class="px-6 py-12 text-center text-gray-400 italic flex flex-col items-center">
                                    <i class="ri-user-unfollow-line text-4xl mb-2 opacity-50"></i>
                                    No customers found.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($customers as $c): 
                                // Clean Data for Display
                                $data = cleanDisplayData($c['name'] ?? '', $c['address'] ?? '');
                                $cleanName = $data['name'] ?: 'Guest';
                                $cleanAddress = $data['address'] ?: '-';
                                
                                $initial = strtoupper(substr($cleanName, 0, 1));
                                $phone = $c['phone'] ?: $c['chat_id'];
                            ?>
                            <tr class="group hover:bg-orange-50/40 transition-colors">
                                <td class="px-6 py-4">
                                    <div class="flex items-center gap-4">
                                        <div class="w-10 h-10 rounded-full bg-gradient-to-br from-orange-100 to-yellow-100 text-orange-600 flex items-center justify-center font-bold shadow-sm border border-white">
                                            <?= $initial ?>
                                        </div>
                                        <div>
                                            <div class="font-bold text-gray-900"><?= h($cleanName) ?></div>
                                            <div class="text-xs text-gray-400">Joined <?= date('M Y', strtotime($c['created_at'])) ?></div>
                                        </div>
                                    </div>
                                </td>

                                <td class="px-6 py-4">
                                    <div class="flex flex-col">
                                        <span class="font-mono text-gray-600 font-medium"><?= h($phone) ?></span>
                                        <span class="text-[10px] text-gray-400 uppercase tracking-wider mt-0.5">Chat ID</span>
                                    </div>
                                </td>

                                <td class="px-6 py-4 text-gray-600 leading-snug">
                                    <?= nl2br(h($cleanAddress)) ?>
                                </td>

                                <td class="px-6 py-4 text-center">
                                    <span class="inline-flex items-center justify-center min-w-[2rem] h-6 px-2 rounded-full text-xs font-bold bg-blue-50 text-blue-600 border border-blue-100">
                                        <?= (int)($c['total_orders'] ?? 0) ?>
                                    </span>
                                </td>

                                <td class="px-6 py-4 text-right">
                                    <span class="font-mono font-bold text-gray-800 tracking-tight">
                                        ₹<?= number_format((float)($c['total_spent'] ?? 0), 0) ?>
                                    </span>
                                </td>

                                <td class="px-6 py-4 text-right">
                                    <div class="flex justify-end gap-2 opacity-60 group-hover:opacity-100 transition-opacity">
                                        <a href="https://wa.me/<?= h(preg_replace('/\D/', '', $c['chat_id'])) ?>" target="_blank" 
                                           class="w-8 h-8 flex items-center justify-center rounded-lg bg-green-100 text-green-600 hover:bg-green-600 hover:text-white transition-all shadow-sm" title="WhatsApp">
                                            <i class="ri-whatsapp-line"></i>
                                        </a>
                                        <a href="orders.php?search=<?= urlencode($c['chat_id']) ?>" 
                                           class="w-8 h-8 flex items-center justify-center rounded-lg bg-gray-100 text-gray-600 hover:bg-gray-800 hover:text-white transition-all shadow-sm" title="History">
                                            <i class="ri-history-line"></i>
                                        </a>
                                        
                                        <?php if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'guest'): ?>
                                            <form method="POST" onsubmit="return confirm('Permanently delete this customer?');" class="inline">
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="id" value="<?= $c['id'] ?>">
                                                <button class="w-8 h-8 flex items-center justify-center rounded-lg bg-red-50 text-red-500 hover:bg-red-500 hover:text-white transition-all shadow-sm" title="Delete">
                                                    <i class="ri-delete-bin-line"></i>
                                                </button>
                                            </form>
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
                <span>Showing up to 100 customers</span>
                <span class="flex items-center gap-1"><i class="ri-shield-check-line"></i> Data Secured</span>
            </div>
        </div>

    </main>
</div>

</body>
</html>