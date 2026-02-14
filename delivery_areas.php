<?php
declare(strict_types=1);

require_once __DIR__ . '/_auth.php';
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';

$pdo = get_pdo();
if (!$pdo) die("DB connection failed");

// --- 1. SMART MIGRATION: ADD PINCODE COLUMN ---
try {
    $cols = $pdo->query("SHOW COLUMNS FROM delivery_areas LIKE 'pincode'")->fetchAll();
    if (empty($cols)) {
        $pdo->exec("ALTER TABLE delivery_areas ADD COLUMN pincode VARCHAR(10) DEFAULT NULL AFTER name");
    }
} catch (Exception $e) { /* Ignore if already exists */ }

// --- 2. AUTO-CREATE TABLE (If missing) ---
$pdo->exec("
    CREATE TABLE IF NOT EXISTS delivery_areas (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(100) NOT NULL,
        pincode VARCHAR(10) DEFAULT NULL,
        delivery_charge DECIMAL(10,2) DEFAULT 0.00,
        free_above DECIMAL(10,2) DEFAULT NULL,
        lat DECIMAL(10,8) DEFAULT NULL,
        lng DECIMAL(11,8) DEFAULT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )
");

// --- 3. HELPER: SMART GEOCODING (The "Smart" Part) ---
function getCoordinates($address) {
    // We append 'Ahmedabad, Gujarat' to ensure accuracy
    $query = urlencode($address . ", Ahmedabad, Gujarat, India");
    $url = "https://nominatim.openstreetmap.org/search?format=json&q={$query}&limit=1";
    
    // Nominatim requires a User-Agent
    $opts = [
        "http" => [
            "header" => "User-Agent: FarsanwalaAdmin/1.0\r\n"
        ]
    ];
    $context = stream_context_create($opts);
    
    try {
        $json = file_get_contents($url, false, $context);
        $data = json_decode($json, true);
        if (!empty($data) && isset($data[0])) {
            return ['lat' => $data[0]['lat'], 'lng' => $data[0]['lon']];
        }
    } catch (Exception $e) {
        return null;
    }
    return null;
}

// --- 4. ACTIONS ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    // --- 🔥 SECURITY: BLOCK GUEST ACTIONS ---
    if (isset($_SESSION['role']) && $_SESSION['role'] === 'guest') {
        die("⚠️ ACCESS DENIED: Guests cannot modify delivery zones.");
    }
    // ----------------------------------------
    
    // ADD NEW AREA
    if (isset($_POST['action']) && $_POST['action'] === 'add') {
        $name = trim($_POST['name']);
        $pincode = trim($_POST['pincode']);
        
        // 🧠 Smart Step: Fetch Coordinates automatically
        $coords = getCoordinates("$name, $pincode");
        
        $lat = $coords ? $coords['lat'] : NULL;
        $lng = $coords ? $coords['lng'] : NULL;

        $stmt = $pdo->prepare("INSERT INTO delivery_areas (name, pincode, delivery_charge, free_above, lat, lng) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->execute([$name, $pincode, $_POST['delivery_charge'], $_POST['free_above'] ?: NULL, $lat, $lng]);
        
        header("Location: delivery_areas.php"); exit;
    }
    
    // DELETE AREA
    if (isset($_POST['action']) && $_POST['action'] === 'delete') {
        $pdo->prepare("DELETE FROM delivery_areas WHERE id=?")->execute([$_POST['id']]);
        header("Location: delivery_areas.php"); exit;
    }

    // RETRY LOCATION (Manual Fix)
    if (isset($_POST['action']) && $_POST['action'] === 'retry') {
        $name = trim($_POST['name']);
        $pincode = trim($_POST['pincode']);
        $coords = getCoordinates("$name, $pincode");
        if ($coords) {
            $pdo->prepare("UPDATE delivery_areas SET lat=?, lng=? WHERE id=?")->execute([$coords['lat'], $coords['lng'], $_POST['id']]);
        }
        header("Location: delivery_areas.php"); exit;
    }
}

// --- 5. FETCH DATA + CUSTOMER COUNTS ---
$sql = "
    SELECT da.*, 
           (SELECT COUNT(*) FROM customers c WHERE c.pincode = da.pincode AND c.pincode IS NOT NULL AND c.pincode != '') as customer_count 
    FROM delivery_areas da 
    ORDER BY da.name ASC
";
$areas = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);

function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Delivery Areas | Farsanwala Admin</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    
    <link href="https://fonts.googleapis.com/css2?family=Pacifico&family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/remixicon/4.6.0/remixicon.min.css" rel="stylesheet">
    
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"/>
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
    
    <script src="https://cdn.tailwindcss.com/3.4.16"></script>
    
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
        /* Modern Scrollbar */
        ::-webkit-scrollbar { width: 8px; }
        ::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 10px; }
        ::-webkit-scrollbar-track { background: transparent; }

        .bg-grid-pattern {
            background-size: 40px 40px;
            background-image: linear-gradient(to right, rgba(249, 115, 22, 0.05) 1px, transparent 1px),
                              linear-gradient(to bottom, rgba(249, 115, 22, 0.05) 1px, transparent 1px);
        }
        .blob { position: absolute; filter: blur(90px); z-index: 0; opacity: 0.5; }
        
        .glass-panel {
            background: rgba(255, 255, 255, 0.7);
            backdrop-filter: blur(12px);
            border: 1px solid rgba(255, 255, 255, 0.6);
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.05);
        }

        /* Sidebar Link Styles */
        .nav-link { transition: all 0.2s ease-out; }
        .nav-link:hover { background: rgba(255, 255, 255, 0.6); color: #f97316; transform: translateX(4px); }
        .nav-link.active {
            background: linear-gradient(135deg, #fff7ed 0%, #fff 100%);
            color: #ea580c;
            border: 1px solid #fed7aa;
            font-weight: 600;
            box-shadow: 0 4px 15px rgba(249, 115, 22, 0.15);
        }

        #map { width: 100%; height: 100%; border-radius: 1rem; z-index: 1; }
        /* Fix for custom icon background */
        .custom-div-icon { background: transparent; border: none; }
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
            <a href="orders.php" class="nav-link flex items-center gap-4 px-4 py-3.5 rounded-xl text-gray-600">
                <i class="ri-file-list-3-line text-xl"></i> <span class="text-sm font-medium">Orders</span>
            </a>
            <a href="menu.php" class="nav-link flex items-center gap-4 px-4 py-3.5 rounded-xl text-gray-600">
                <i class="ri-restaurant-line text-xl"></i> <span class="text-sm font-medium">Menu Management</span>
            </a>
            <a href="customers.php" class="nav-link flex items-center gap-4 px-4 py-3.5 rounded-xl text-gray-600">
                <i class="ri-user-smile-line text-xl"></i> <span class="text-sm font-medium">Customers</span>
            </a>
            <a href="delivery_areas.php" class="nav-link active flex items-center gap-4 px-4 py-3.5 rounded-xl">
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

    <main class="flex-1 md:ml-72 flex flex-col min-h-screen relative z-10 pb-10">
        
        <header class="bg-white/40 backdrop-blur-lg border-b border-white/40 px-8 py-5 flex justify-between items-center z-20 sticky top-0">
            <div>
                <h1 class="text-2xl font-bold text-gray-900 tracking-tight">Delivery Zones</h1>
                <p class="text-sm text-gray-500 mt-0.5">Manage service radius & pricing</p>
            </div>
        </header>

        <div class="flex-1 p-6 md:p-8">
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 items-start">
                
                <div class="lg:col-span-4 flex flex-col gap-6">
                    
                    <div class="glass-panel p-5 rounded-2xl flex-shrink-0">
                        <h2 class="font-bold text-gray-900 mb-3 flex items-center gap-2 text-sm uppercase tracking-wide">
                            <i class="ri-add-line bg-primary text-white rounded-full p-0.5"></i> New Zone
                        </h2>
                        <form method="POST">
                            <input type="hidden" name="action" value="add">
                            
                            <div class="grid grid-cols-12 gap-3 mb-3">
                                <div class="col-span-8">
                                    <label class="text-[10px] text-gray-500 uppercase font-bold pl-1">Area Name</label>
                                    <input name="name" required placeholder="e.g. Vastral" class="w-full bg-white/70 border border-gray-200 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-primary/50 focus:border-primary outline-none transition-all">
                                </div>
                                <div class="col-span-4">
                                    <label class="text-[10px] text-gray-500 uppercase font-bold pl-1">Pincode</label>
                                    <input name="pincode" required placeholder="382418" class="w-full bg-white/70 border border-gray-200 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-primary/50 focus:border-primary outline-none transition-all font-mono">
                                </div>
                                <div class="col-span-6">
                                    <label class="text-[10px] text-gray-500 uppercase font-bold pl-1">Charge (₹)</label>
                                    <input name="delivery_charge" type="number" step="1" required placeholder="40" class="w-full bg-white/70 border border-gray-200 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-primary/50 focus:border-primary outline-none transition-all">
                                </div>
                                <div class="col-span-6">
                                    <label class="text-[10px] text-gray-500 uppercase font-bold pl-1">Free Above</label>
                                    <input name="free_above" type="number" step="1" placeholder="500" class="w-full bg-white/70 border border-gray-200 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-primary/50 focus:border-primary outline-none transition-all">
                                </div>
                            </div>
                            
                            <?php if (isset($_SESSION['role']) && $_SESSION['role'] === 'guest'): ?>
                                <div class="w-full bg-gray-100 text-gray-400 py-2.5 rounded-lg text-sm font-bold text-center border border-gray-200 cursor-not-allowed">
                                    <i class="ri-lock-line"></i> Guest Mode (Read Only)
                                </div>
                            <?php else: ?>
                                <button type="submit" class="w-full bg-gray-900 hover:bg-primary text-white py-2.5 rounded-lg text-sm font-bold shadow-md transition-all flex items-center justify-center gap-2">
                                    <i class="ri-map-pin-add-line"></i> Auto-Locate & Add
                                </button>
                            <?php endif; ?>
                        </form>
                    </div>

                    <div class="glass-panel rounded-2xl flex flex-col h-[400px] overflow-hidden">
                        <div class="p-4 border-b border-gray-100 bg-white/50 backdrop-blur-md flex justify-between items-center rounded-t-2xl">
                            <h2 class="font-bold text-gray-900 text-sm">Active Zones</h2>
                            <span class="bg-orange-100 text-primary text-xs font-bold px-2 py-0.5 rounded-full border border-orange-200"><?= count($areas) ?></span>
                        </div>
                        
                        <div class="p-3 space-y-3 overflow-y-auto custom-scroll flex-1">
                            <?php if(empty($areas)): ?>
                                <div class="py-8 flex flex-col items-center justify-center text-gray-400 space-y-2">
                                    <i class="ri-map-2-line text-3xl opacity-30"></i>
                                    <p class="text-xs">No areas found.</p>
                                </div>
                            <?php else: ?>
                                <?php foreach($areas as $a): ?>
                                <div class="group flex items-center justify-between p-3 rounded-xl bg-white border border-gray-100 shadow-sm hover:border-primary/30 hover:shadow-md transition-all">
                                    <div class="flex items-center gap-3">
                                        <div class="w-9 h-9 rounded-full flex items-center justify-center border shadow-inner flex-shrink-0 
                                            <?= $a['customer_count'] > 0 ? 'bg-green-50 text-green-600 border-green-100' : 'bg-orange-50 text-orange-600 border-orange-100' ?>">
                                            <i class="ri-map-pin-2-fill text-sm"></i>
                                        </div>
                                        <div>
                                            <div class="flex items-center gap-2">
                                                <p class="font-bold text-gray-800 text-sm leading-tight">
                                                    <?= h($a['name']) ?>
                                                </p>
                                                <?php if($a['lat']): ?>
                                                    <i class="ri-check-double-line text-[10px] text-green-500" title="Location Found"></i>
                                                <?php else: ?>
                                                    <?php if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'guest'): ?>
                                                        <form method="POST" class="inline">
                                                            <input type="hidden" name="action" value="retry">
                                                            <input type="hidden" name="id" value="<?= $a['id'] ?>">
                                                            <input type="hidden" name="name" value="<?= h($a['name']) ?>">
                                                            <input type="hidden" name="pincode" value="<?= h($a['pincode'] ?? '') ?>">
                                                            <button type="submit" class="text-red-500 hover:text-red-700 animate-pulse text-xs" title="Location Missing! Retry?">⚠️</button>
                                                        </form>
                                                    <?php endif; ?>
                                                <?php endif; ?>
                                            </div>
                                            
                                            <div class="flex items-center gap-2 mt-0.5">
                                                <p class="text-[10px] text-gray-400 font-mono"><?= h($a['pincode'] ?? '---') ?></p>
                                                <?php if($a['customer_count'] > 0): ?>
                                                    <span class="text-[9px] bg-green-50 text-green-700 px-1.5 py-0 rounded-full font-bold border border-green-100 flex items-center gap-0.5">
                                                        <i class="ri-user-smile-line"></i> <?= $a['customer_count'] ?>
                                                    </span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="text-right">
                                        <div class="text-xs font-bold text-gray-700">₹<?= h((string)$a['delivery_charge']) ?></div>
                                        
                                        <?php if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'guest'): ?>
                                            <form method="POST" onsubmit="return confirm('Delete <?= h($a['name']) ?>?');" class="mt-1">
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="id" value="<?= $a['id'] ?>">
                                                <button class="text-red-300 hover:text-red-500 transition-colors text-lg lh-0" title="Delete">
                                                    <i class="ri-delete-bin-line"></i>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <div class="lg:col-span-8 sticky top-24">
                    <div class="glass-panel p-2 rounded-2xl shadow-xl shadow-gray-200/50 h-[600px] relative">
                        <div id="map" class="shadow-inner border border-gray-100 bg-gray-50"></div>
                        <div class="absolute bottom-4 left-4 bg-white/90 backdrop-blur px-3 py-1.5 rounded-lg text-xs font-bold text-gray-600 shadow-sm z-[400]">
                            📍 Ahmedabd Base Map
                        </div>
                    </div>
                </div>

            </div>
        </div>
    </main>
</div>

<script>
    var map = L.map('map', { zoomControl: false }).setView([23.0225, 72.5714], 12);
    L.control.zoom({ position: 'bottomright' }).addTo(map);

    L.tileLayer('https://{s}.basemaps.cartocdn.com/rastertiles/voyager/{z}/{x}/{y}{r}.png', {
        attribution: '&copy; OpenStreetMap & Carto',
        subdomains: 'abcd',
        maxZoom: 20
    }).addTo(map);

    var areas = <?= json_encode($areas) ?>;
    
    // Create a feature group to adjust zoom later
    var markers = L.featureGroup();

    areas.forEach(function(area) {
        if(area.lat && area.lng) {
            
            // Logic: Green Marker if customers exist, Orange if empty
            var hasCustomers = area.customer_count > 0;
            var colorClass = hasCustomers ? 'bg-green-600' : 'bg-orange-600';
            var ringClass = hasCustomers ? 'bg-green-400' : 'bg-orange-400';
            
            var iconHtml = `<div class="relative flex items-center justify-center w-8 h-8 hover:scale-110 transition-transform">
                              <span class="absolute inline-flex h-full w-full rounded-full ${ringClass} opacity-40 animate-ping"></span>
                              <div class="relative w-4 h-4 ${colorClass} border-2 border-white rounded-full shadow-xl"></div>
                            </div>`;

            var customIcon = L.divIcon({
                className: 'custom-div-icon',
                html: iconHtml,
                iconSize: [32, 32],
                iconAnchor: [16, 16]
            });

            var m = L.marker([area.lat, area.lng], {icon: customIcon})
              .bindPopup(`
                <div class="text-center p-2 font-sans min-w-[120px]">
                    <h3 class="font-bold text-gray-800 text-sm mb-1">${area.name}</h3>
                    <p class="text-xs text-gray-500 mb-2 font-mono">${area.pincode || ''}</p>
                    <div class="flex justify-center gap-1 mb-2">
                        <span class="text-[10px] bg-orange-50 text-orange-700 px-2 py-0.5 rounded border border-orange-100 font-bold">₹${area.delivery_charge}</span>
                    </div>
                    ${hasCustomers ? 
                        `<div class="bg-green-50 text-green-700 text-xs px-2 py-1 rounded border border-green-100 font-bold flex items-center justify-center gap-1">
                            <i class="ri-user-smile-fill"></i> ${area.customer_count} Customers
                         </div>` : 
                        `<div class="text-[10px] text-gray-400 italic">No customers yet</div>`
                    }
                </div>
              `);
            m.addTo(markers);
        }
    });

    markers.addTo(map);

    // Auto-zoom to fit all markers if any exist
    if (markers.getLayers().length > 0) {
        map.fitBounds(markers.getBounds(), { padding: [50, 50] });
    }
</script>

</body>
</html>