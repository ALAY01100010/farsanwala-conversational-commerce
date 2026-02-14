<?php
declare(strict_types=1);

require_once __DIR__ . '/_auth.php';
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';

$pdo = get_pdo();
if (!$pdo) die('DB connection failed');

// --- 🔒 SECURITY: DEFINE GUEST STATUS ---
$isGuest = (isset($_SESSION['role']) && $_SESSION['role'] === 'guest');

// --- 1. SMART MIGRATION ---
try {
    $pdo->exec("ALTER TABLE menu_items ADD COLUMN description TEXT DEFAULT NULL");
    $pdo->exec("ALTER TABLE menu_items ADD COLUMN created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP");
    $pdo->exec("ALTER TABLE menu_items ADD COLUMN updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP");
} catch (Exception $e) { }

// --- 2. ACTIONS (BACKEND BLOCK) ---
// Even if they hack the URL, this stops them.

if (isset($_GET['delete'])) {
    if ($isGuest) die("⚠️ ACCESS DENIED: Guest Account.");
    $stmt = $pdo->prepare("DELETE FROM menu_items WHERE id = ?");
    $stmt->execute([(int)$_GET['delete']]);
    header('Location: menu.php'); exit;
}

if (isset($_GET['toggle'])) {
    if ($isGuest) die("⚠️ ACCESS DENIED: Guest Account.");
    $stmt = $pdo->prepare("UPDATE menu_items SET is_active = NOT is_active WHERE id = ?");
    $stmt->execute([(int)$_GET['toggle']]);
    header('Location: menu.php'); exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($isGuest) die("⚠️ ACCESS DENIED: Guest Account.");

    $id = (int)($_POST['id'] ?? 0);
    $params = [
        trim($_POST['item_number']),
        trim($_POST['name']),
        trim($_POST['description'] ?? ''),
        trim($_POST['size_label'] ?? ''),
        (float)$_POST['price'],
        (int)$_POST['sort_order'],
        isset($_POST['is_active']) ? 1 : 0
    ];

    if ($id > 0) {
        $sql = "UPDATE menu_items SET item_number=?, name=?, description=?, size_label=?, price=?, sort_order=?, is_active=?, updated_at=NOW() WHERE id=?";
        $params[] = $id;
    } else {
        $sql = "INSERT INTO menu_items (item_number, name, description, size_label, price, sort_order, is_active, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), NOW())";
    }
    
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        header('Location: menu.php'); exit;
    } catch (PDOException $e) {
        $error = "Error saving: " . $e->getMessage();
    }
}

// --- 3. FETCH DATA ---
$editItem = null;
// Only fetch edit data if not guest (Guests can't edit anyway)
if (isset($_GET['edit']) && !$isGuest) {
    $stmt = $pdo->prepare("SELECT * FROM menu_items WHERE id = ?");
    $stmt->execute([(int)$_GET['edit']]);
    $editItem = $stmt->fetch(PDO::FETCH_ASSOC);
}

$items = $pdo->query("SELECT * FROM menu_items ORDER BY sort_order ASC, item_number ASC")->fetchAll(PDO::FETCH_ASSOC);

function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Menu Management | Farsanwala Admin</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="https://fonts.googleapis.com/css2?family=Pacifico&family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/remixicon/4.6.0/remixicon.min.css" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com/3.4.16"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: { primary: '#f97316', secondary: '#fbbf24' },
                    fontFamily: { sans: ['Inter', 'sans-serif'], serif: ['Pacifico', 'cursive'] },
                    animation: { 'float': 'float 8s ease-in-out infinite', 'float-delayed': 'float 8s ease-in-out 4s infinite' },
                    keyframes: { float: { '0%, 100%': { transform: 'translateY(0)' }, '50%': { transform: 'translateY(-20px)' } } }
                }
            }
        }
    </script>
    <style>
        ::-webkit-scrollbar { width: 8px; }
        ::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 10px; }
        ::-webkit-scrollbar-track { background: transparent; }
        .bg-grid-pattern { background-size: 40px 40px; background-image: linear-gradient(to right, rgba(249, 115, 22, 0.05) 1px, transparent 1px), linear-gradient(to bottom, rgba(249, 115, 22, 0.05) 1px, transparent 1px); }
        .blob { position: absolute; filter: blur(90px); z-index: 0; opacity: 0.5; }
        .glass-panel { background: rgba(255, 255, 255, 0.7); backdrop-filter: blur(12px); border: 1px solid rgba(255, 255, 255, 0.6); box-shadow: 0 4px 20px rgba(0, 0, 0, 0.05); }
        .nav-link { transition: all 0.2s ease-out; }
        .nav-link:hover { background: rgba(255, 255, 255, 0.6); color: #f97316; transform: translateX(4px); }
        .nav-link.active { background: linear-gradient(135deg, #fff7ed 0%, #fff 100%); color: #ea580c; border: 1px solid #fed7aa; font-weight: 600; box-shadow: 0 4px 15px rgba(249, 115, 22, 0.15); }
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
            <a href="dashboard.php" class="nav-link flex items-center gap-4 px-4 py-3.5 rounded-xl text-gray-600"><i class="ri-dashboard-line text-xl"></i> <span class="text-sm font-medium">Dashboard</span></a>
            <a href="orders.php" class="nav-link flex items-center gap-4 px-4 py-3.5 rounded-xl text-gray-600"><i class="ri-file-list-3-line text-xl"></i> <span class="text-sm font-medium">Orders</span></a>
            <a href="menu.php" class="nav-link active flex items-center gap-4 px-4 py-3.5 rounded-xl"><i class="ri-restaurant-line text-xl"></i> <span class="text-sm font-medium">Menu Management</span></a>
            <a href="customers.php" class="nav-link flex items-center gap-4 px-4 py-3.5 rounded-xl text-gray-600"><i class="ri-user-smile-line text-xl"></i> <span class="text-sm font-medium">Customers</span></a>
            <a href="delivery_areas.php" class="nav-link flex items-center gap-4 px-4 py-3.5 rounded-xl text-gray-600"><i class="ri-map-pin-line text-xl"></i> <span class="text-sm font-medium">Delivery Areas</span></a>
            <a href="analytics.php" class="nav-link flex items-center gap-4 px-4 py-3.5 rounded-xl text-gray-600"><i class="ri-bar-chart-box-line text-xl"></i> <span class="text-sm font-medium">Analytics</span></a>
            <a href="settings.php" class="nav-link flex items-center gap-4 px-4 py-3.5 rounded-xl text-gray-600"><i class="ri-settings-4-line text-xl"></i> <span class="text-sm font-medium">Settings</span></a>
        </nav>
        <div class="p-6 border-t border-gray-100/50">
            <a href="logout.php" class="nav-link flex items-center gap-4 px-4 py-3.5 rounded-xl text-red-500 hover:bg-red-50 hover:text-red-600"><i class="ri-logout-box-line text-xl"></i> <span class="text-sm font-medium">Logout</span></a>
        </div>
    </aside>

    <main class="flex-1 md:ml-72 flex flex-col min-h-screen relative z-10">
        
        <header class="bg-white/40 backdrop-blur-lg border-b border-white/40 px-8 py-5 flex justify-between items-center z-20 sticky top-0">
            <div>
                <h1 class="text-2xl font-bold text-gray-900 tracking-tight">Menu Items</h1>
                <p class="text-sm text-gray-500 mt-0.5">Manage what appears on your WhatsApp Menu</p>
            </div>
            
            <?php if(!$isGuest): ?>
                <a href="menu.php" class="bg-white hover:bg-orange-50 text-gray-700 px-4 py-2 rounded-xl text-sm font-bold shadow-sm border border-gray-200 transition-all flex items-center gap-2">
                    <i class="ri-add-line text-primary"></i> Clear Form
                </a>
            <?php else: ?>
                <div class="px-4 py-2 bg-orange-100 text-orange-700 rounded-xl text-sm font-bold border border-orange-200 flex items-center gap-2">
                    <i class="ri-shield-user-line"></i> Guest View
                </div>
            <?php endif; ?>
        </header>

        <div class="flex-1 p-6 md:p-8 pb-10">
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 items-start">
                
                <div class="lg:col-span-8 glass-panel rounded-2xl flex flex-col overflow-hidden">
                    <div class="p-4 border-b border-gray-100 bg-white/50 backdrop-blur-md flex justify-between items-center">
                        <h2 class="font-bold text-gray-900 text-sm">All Items</h2>
                        <span class="bg-orange-100 text-primary text-xs font-bold px-2 py-0.5 rounded-full border border-orange-200"><?= count($items) ?> Items</span>
                    </div>
                    
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm text-left">
                            <thead class="bg-gray-50/50 text-gray-500 font-medium border-b border-gray-100">
                                <tr>
                                    <th class="px-5 py-3 w-16 text-center">#</th>
                                    <th class="px-5 py-3">Details</th>
                                    <th class="px-5 py-3">Price</th>
                                    <th class="px-5 py-3 text-center">Status</th>
                                    <th class="px-5 py-3 text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                <?php if (empty($items)): ?>
                                    <tr><td colspan="5" class="px-5 py-8 text-center text-gray-400">No items found.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($items as $row): ?>
                                    <tr class="group hover:bg-orange-50/40 transition-colors">
                                        <td class="px-5 py-4 text-center font-mono text-gray-500 font-bold"><?= (int)$row['item_number'] ?></td>
                                        <td class="px-5 py-4">
                                            <div class="font-bold text-gray-900"><?= h($row['name']) ?></div>
                                            <div class="text-xs text-gray-500 italic"><?= h($row['description']) ?></div>
                                            <div class="text-[10px] text-gray-400 font-mono mt-0.5"><?= h($row['size_label']) ?></div>
                                        </td>
                                        <td class="px-5 py-4 font-mono font-medium text-gray-700">₹<?= h((string)$row['price']) ?></td>
                                        
                                        <td class="px-5 py-4 text-center">
                                            <?php if ($isGuest): ?>
                                                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-bold border <?= $row['is_active'] ? 'bg-green-50 text-green-700 border-green-100' : 'bg-gray-100 text-gray-500 border-gray-200' ?>">
                                                    <span class="w-1.5 h-1.5 rounded-full <?= $row['is_active'] ? 'bg-green-500' : 'bg-gray-400' ?>"></span>
                                                    <?= $row['is_active'] ? 'Active' : 'Hidden' ?>
                                                </span>
                                            <?php else: ?>
                                                <a href="?toggle=<?= $row['id'] ?>" class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-bold transition-all <?= $row['is_active'] ? 'bg-green-100 text-green-700 hover:bg-green-200' : 'bg-gray-100 text-gray-500 hover:bg-gray-200' ?>">
                                                    <span class="w-1.5 h-1.5 rounded-full <?= $row['is_active'] ? 'bg-green-500' : 'bg-gray-400' ?>"></span>
                                                    <?= $row['is_active'] ? 'Active' : 'Hidden' ?>
                                                </a>
                                            <?php endif; ?>
                                        </td>

                                        <td class="px-5 py-4 text-right">
                                            <?php if (!$isGuest): ?>
                                                <div class="flex justify-end gap-2 opacity-60 group-hover:opacity-100 transition-opacity">
                                                    <a href="?edit=<?= $row['id'] ?>" class="w-8 h-8 flex items-center justify-center rounded-lg bg-blue-50 text-blue-600 hover:bg-blue-100 transition-colors">
                                                        <i class="ri-pencil-line"></i>
                                                    </a>
                                                    <a href="?delete=<?= $row['id'] ?>" onclick="return confirm('Delete item?')" class="w-8 h-8 flex items-center justify-center rounded-lg bg-red-50 text-red-600 hover:bg-red-100 transition-colors">
                                                        <i class="ri-delete-bin-line"></i>
                                                    </a>
                                                </div>
                                            <?php else: ?>
                                                <span class="text-xs text-gray-400 italic">Locked</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="lg:col-span-4 flex flex-col gap-6">
                    <div class="glass-panel p-6 rounded-2xl sticky top-24">
                        <div class="flex items-center gap-3 mb-6">
                            <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-orange-400 to-yellow-400 flex items-center justify-center text-white shadow-lg shadow-orange-200">
                                <i class="<?= $editItem ? 'ri-edit-2-line' : 'ri-add-line' ?> text-xl"></i>
                            </div>
                            <div>
                                <h2 class="font-bold text-gray-900"><?= $editItem ? 'Edit Item' : 'New Item' ?></h2>
                                <p class="text-xs text-gray-500">Fill details below</p>
                            </div>
                        </div>

                        <?php if(isset($error)): ?><div class="bg-red-50 text-red-600 p-3 rounded-lg text-sm mb-4"><?= $error ?></div><?php endif; ?>

                        <form method="POST" class="space-y-4">
                            <input type="hidden" name="id" value="<?= $editItem['id'] ?? 0 ?>">
                            
                            <div class="grid grid-cols-2 gap-4">
                                <div>
                                    <label class="text-xs font-bold text-gray-500 uppercase">Item No.</label>
                                    <input type="number" name="item_number" required value="<?= $editItem['item_number'] ?? '' ?>" class="w-full mt-1 p-2 bg-white/60 border border-gray-200 rounded-xl focus:ring-2 focus:ring-primary/20 outline-none font-mono" placeholder="#">
                                </div>
                                <div>
                                    <label class="text-xs font-bold text-gray-500 uppercase">Sort Order</label>
                                    <input type="number" name="sort_order" value="<?= $editItem['sort_order'] ?? 0 ?>" class="w-full mt-1 p-2 bg-white/60 border border-gray-200 rounded-xl focus:ring-2 focus:ring-primary/20 outline-none" placeholder="0">
                                </div>
                            </div>

                            <div>
                                <label class="text-xs font-bold text-gray-500 uppercase">Item Name</label>
                                <input type="text" name="name" required value="<?= h($editItem['name'] ?? '') ?>" class="w-full mt-1 p-2 bg-white/60 border border-gray-200 rounded-xl focus:ring-2 focus:ring-primary/20 outline-none" placeholder="e.g. Thums Up">
                            </div>

                            <div class="grid grid-cols-2 gap-4">
                                <div>
                                    <label class="text-xs font-bold text-gray-500 uppercase">Price (₹)</label>
                                    <div class="relative">
                                        <span class="absolute left-3 top-2.5 text-gray-400">₹</span>
                                        <input type="number" step="0.01" name="price" required value="<?= $editItem['price'] ?? '' ?>" class="w-full bg-white/60 border border-gray-200 rounded-xl pl-7 pr-4 py-2.5 focus:ring-2 focus:ring-primary/20 focus:border-primary outline-none transition-all" placeholder="0.00">
                                    </div>
                                </div>
                                <div>
                                    <label class="text-xs font-bold text-gray-500 uppercase">Size</label>
                                    <input type="text" name="size_label" value="<?= h($editItem['size_label'] ?? '') ?>" class="w-full bg-white/60 border border-gray-200 rounded-xl px-4 py-2.5 focus:ring-2 focus:ring-primary/20 focus:border-primary outline-none transition-all" placeholder="250g">
                                </div>
                            </div>

                            <div class="relative">
                                <label class="text-xs font-bold text-gray-500 uppercase flex justify-between items-center mb-1">
                                    Description 
                                    <?php if(!$isGuest): ?>
                                    <button type="button" onclick="generateLine()" class="text-primary hover:underline text-[10px] flex items-center gap-1 cursor-pointer bg-orange-50 px-2 py-0.5 rounded-full border border-orange-100 transition-colors hover:bg-orange-100">
                                        <i class="ri-magic-line"></i> Auto-Generate
                                    </button>
                                    <?php endif; ?>
                                </label>
                                <textarea id="descInput" name="description" rows="2" class="w-full p-2 bg-white/60 border border-gray-200 rounded-xl focus:ring-2 focus:ring-primary/20 outline-none text-sm placeholder-gray-400 transition-all" placeholder="Write something tasty..."><?= h($editItem['description'] ?? '') ?></textarea>
                            </div>

                            <div class="flex items-center gap-3 pt-2">
                                <label class="relative inline-flex items-center cursor-pointer">
                                    <input type="checkbox" name="is_active" value="1" class="sr-only peer" <?= ($editItem['is_active'] ?? 1) ? 'checked' : '' ?>>
                                    <div class="w-11 h-6 bg-gray-200 peer-focus:outline-none peer-focus:ring-2 peer-focus:ring-primary/30 rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-primary"></div>
                                    <span class="ml-3 text-sm font-medium text-gray-700">Active</span>
                                </label>
                            </div>

                            <?php if (!$isGuest): ?>
                                <button type="submit" class="w-full bg-gray-900 hover:bg-primary text-white py-3 rounded-xl font-bold shadow-lg shadow-gray-200 transition-all flex items-center justify-center gap-2 mt-4 transform hover:-translate-y-0.5">
                                    <i class="ri-save-line text-lg"></i> Save Item
                                </button>
                            <?php else: ?>
                                <div class="w-full bg-gray-100 text-gray-400 py-3 rounded-xl font-bold text-center border border-gray-200 cursor-not-allowed mt-4">
                                    <i class="ri-lock-line"></i> Read Only
                                </div>
                            <?php endif; ?>
                        </form>
                    </div>
                </div>

            </div>
        </div>
    </main>
</div>

<script>
    const magicLines = [
        "Chilled fizz to boost your dopamine levels! 🥤",
        "Crunchy explosions of flavor in every bite. 💥",
        "Pure ghee magic that melts in your mouth. 🫠",
        "Spicy, tangy, and absolutely addictive. 🌶️",
        "The perfect partner for your evening chai. ☕",
        "Crispy gold fried to perfection daily. ✨",
        "Warning: Highly addictive deliciousness! ⚠️",
        "Sweetness overload for your happy moments. 🍬",
        "Traditional taste, modern crunch. 🥣",
        "Fuel for your soul, not just your stomach. ❤️",
        "Freshly fried, served with love. 🧡"
    ];

    function generateLine() {
        const input = document.getElementById('descInput');
        const randomLine = magicLines[Math.floor(Math.random() * magicLines.length)];
        
        // Typing animation effect
        input.value = "";
        let i = 0;
        const typeWriter = () => {
            if (i < randomLine.length) {
                input.value += randomLine.charAt(i);
                i++;
                setTimeout(typeWriter, 30);
            }
        };
        typeWriter();
    }
</script>

</body>
</html>