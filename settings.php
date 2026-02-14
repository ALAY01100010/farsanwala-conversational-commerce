<?php
declare(strict_types=1);

require_once __DIR__ . '/_auth.php';
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';

$pdo = get_pdo();
if (!$pdo) die("DB connection failed");

$msg = '';
$err = '';

// --- 1. HANDLE SAVING ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    // --- 🔥 SECURITY: BLOCK GUEST ACTIONS ---
    if (isset($_SESSION['role']) && $_SESSION['role'] === 'guest') {
        die("⚠️ ACCESS DENIED: Guests cannot change system settings.");
    }
    // ----------------------------------------

    // A. Save System Settings
    $keys = [
        'WAWP_INSTANCE_ID', 'WAWP_ACCESS_TOKEN', 'WAWP_DEFAULT_CHAT',
        'RAZORPAY_KEY_ID', 'RAZORPAY_KEY_SECRET', 'RAZORPAY_WEBHOOK_SECRET'
    ];

    try {
        $stmt = $pdo->prepare("INSERT INTO app_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = ?");
        
        foreach ($keys as $k) {
            $val = trim($_POST[$k] ?? '');
            // Prevent saving masked values
            if ($val !== '••••••••••••••••') { 
                $stmt->execute([$k, $val, $val]);
            }
        }
        $msg = "✅ Settings saved successfully.";

        // B. Save Admin Credentials
        $user = trim($_POST['admin_user'] ?? '');
        $pass = trim($_POST['admin_pass'] ?? '');
        $doChange = isset($_POST['change_password_checkbox']);

        // 1. Update Username
        if (!empty($user)) {
            $stmt->execute(['ADMIN_USERNAME', $user, $user]);
        }

        // 2. Update Password
        if ($doChange && !empty($pass)) {
            $stmt->execute(['ADMIN_PASSWORD', $pass, $pass]);
            
            // Force Logout
            session_destroy();
            header("Location: login.php?msg=Password changed. Login again.");
            exit;
        }

    } catch (Throwable $e) {
        $err = "Error saving settings: " . $e->getMessage();
    }
}

// --- 2. FETCH VALUES ---
$settings = $pdo->query("SELECT setting_key, setting_value FROM app_settings")->fetchAll(PDO::FETCH_KEY_PAIR);

function val($k, $isSecret = false) {
    global $settings;
    $v = $settings[$k] ?? '';
    if ($isSecret && !empty($v)) return '••••••••••••••••'; 
    return htmlspecialchars($v);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Settings | Farsanwala Admin</title>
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
            <a href="delivery_areas.php" class="nav-link flex items-center gap-4 px-4 py-3.5 rounded-xl text-gray-600">
                <i class="ri-map-pin-line text-xl"></i> <span class="text-sm font-medium">Delivery Areas</span>
            </a>
            <a href="analytics.php" class="nav-link flex items-center gap-4 px-4 py-3.5 rounded-xl text-gray-600">
                <i class="ri-bar-chart-box-line text-xl"></i> <span class="text-sm font-medium">Analytics</span>
            </a>
            <a href="settings.php" class="nav-link active flex items-center gap-4 px-4 py-3.5 rounded-xl">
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
        
        <header class="bg-white/40 backdrop-blur-lg border-b border-white/40 px-8 py-5 flex justify-between items-center z-20 sticky top-0">
            <div>
                <h1 class="text-2xl font-bold text-gray-900 tracking-tight">System Settings</h1>
                <p class="text-sm text-gray-500 mt-0.5">Configure API keys and credentials</p>
            </div>
        </header>

        <div class="flex-1 p-6 md:p-8 pb-10">
            <div class="max-w-5xl mx-auto space-y-6">

                <?php if($msg): ?>
                    <div class="bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-xl flex items-center gap-2 shadow-sm animate-pulse">
                        <i class="ri-checkbox-circle-fill text-xl"></i> <?= $msg ?>
                    </div>
                <?php endif; ?>
                
                <?php if($err): ?>
                    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl flex items-center gap-2 shadow-sm">
                        <i class="ri-error-warning-fill text-xl"></i> <?= $err ?>
                    </div>
                <?php endif; ?>

                <form method="POST" class="grid grid-cols-1 lg:grid-cols-2 gap-8" autocomplete="off">
                    <input type="text" style="display:none">
                    <input type="password" style="display:none">

                    <div class="bg-white/80 backdrop-blur-md p-6 rounded-2xl shadow-sm border border-white/50">
                        <div class="flex items-center gap-3 mb-6 pb-4 border-b border-gray-100">
                            <div class="w-10 h-10 rounded-full bg-green-100 flex items-center justify-center text-green-600 shadow-sm">
                                <i class="ri-whatsapp-line text-xl"></i>
                            </div>
                            <div>
                                <h2 class="text-lg font-bold text-gray-900">WhatsApp Bot</h2>
                                <p class="text-xs text-gray-500">WAWP API Configuration</p>
                            </div>
                        </div>
                        <div class="space-y-5">
                            <div>
                                <label class="block text-xs font-bold text-gray-500 uppercase mb-1">Instance ID</label>
                                <div class="relative">
                                    <input type="password" id="wawp_inst" name="WAWP_INSTANCE_ID" value="<?= val('WAWP_INSTANCE_ID', true) ?>" class="w-full bg-gray-50 border border-gray-200 rounded-xl px-4 py-2.5 pr-12 focus:ring-2 focus:ring-green-500/20 focus:border-green-500 outline-none transition-all">
                                    <button type="button" onclick="toggle('wawp_inst')" class="absolute right-3 top-2.5 text-gray-400 hover:text-gray-600">
                                        <i class="ri-eye-line"></i>
                                    </button>
                                </div>
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-gray-500 uppercase mb-1">Access Token</label>
                                <div class="relative">
                                    <input type="password" id="wawp_tok" name="WAWP_ACCESS_TOKEN" value="<?= val('WAWP_ACCESS_TOKEN', true) ?>" class="w-full bg-gray-50 border border-gray-200 rounded-xl px-4 py-2.5 pr-12 focus:ring-2 focus:ring-green-500/20 focus:border-green-500 outline-none transition-all">
                                    <button type="button" onclick="toggle('wawp_tok')" class="absolute right-3 top-2.5 text-gray-400 hover:text-gray-600">
                                        <i class="ri-eye-line"></i>
                                    </button>
                                </div>
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-gray-500 uppercase mb-1">Default Admin Chat ID</label>
                                <input name="WAWP_DEFAULT_CHAT" value="<?= val('WAWP_DEFAULT_CHAT') ?>" class="w-full bg-gray-50 border border-gray-200 rounded-xl px-4 py-2.5 focus:ring-2 focus:ring-green-500/20 focus:border-green-500 outline-none transition-all">
                            </div>
                        </div>
                    </div>

                    <div class="bg-white/80 backdrop-blur-md p-6 rounded-2xl shadow-sm border border-white/50">
                        <div class="flex items-center gap-3 mb-6 pb-4 border-b border-gray-100">
                            <div class="w-10 h-10 rounded-full bg-blue-100 flex items-center justify-center text-blue-600 shadow-sm">
                                <i class="ri-bank-card-line text-xl"></i>
                            </div>
                            <div>
                                <h2 class="text-lg font-bold text-gray-900">Razorpay Payment</h2>
                                <p class="text-xs text-gray-500">Gateway Credentials</p>
                            </div>
                        </div>
                        <div class="space-y-5">
                            <div>
                                <label class="block text-xs font-bold text-gray-500 uppercase mb-1">Key ID</label>
                                <input name="RAZORPAY_KEY_ID" value="<?= val('RAZORPAY_KEY_ID') ?>" class="w-full bg-gray-50 border border-gray-200 rounded-xl px-4 py-2.5 focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 outline-none transition-all">
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-gray-500 uppercase mb-1">Key Secret</label>
                                <div class="relative">
                                    <input type="password" id="rzp_sec" name="RAZORPAY_KEY_SECRET" value="<?= val('RAZORPAY_KEY_SECRET', true) ?>" class="w-full bg-gray-50 border border-gray-200 rounded-xl px-4 py-2.5 pr-12 focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 outline-none transition-all">
                                    <button type="button" onclick="toggle('rzp_sec')" class="absolute right-3 top-2.5 text-gray-400 hover:text-gray-600">
                                        <i class="ri-eye-line"></i>
                                    </button>
                                </div>
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-gray-500 uppercase mb-1">Webhook Secret</label>
                                <div class="relative">
                                    <input type="password" id="rzp_web" name="RAZORPAY_WEBHOOK_SECRET" value="<?= val('RAZORPAY_WEBHOOK_SECRET', true) ?>" class="w-full bg-gray-50 border border-gray-200 rounded-xl px-4 py-2.5 pr-12 focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 outline-none transition-all">
                                    <button type="button" onclick="toggle('rzp_web')" class="absolute right-3 top-2.5 text-gray-400 hover:text-gray-600">
                                        <i class="ri-eye-line"></i>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="bg-white/80 backdrop-blur-md p-6 rounded-2xl shadow-sm border border-white/50 lg:col-span-2">
                        <div class="flex items-center gap-3 mb-6 pb-4 border-b border-gray-100">
                            <div class="w-10 h-10 rounded-full bg-orange-100 flex items-center justify-center text-orange-600 shadow-sm">
                                <i class="ri-shield-user-line text-xl"></i>
                            </div>
                            <div>
                                <h2 class="text-lg font-bold text-gray-900">Admin Access</h2>
                                <p class="text-xs text-gray-500">Login Credentials</p>
                            </div>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div>
                                <label class="block text-xs font-bold text-gray-500 uppercase mb-1">Username</label>
                                <input name="admin_user" value="<?= val('ADMIN_USERNAME') ?>" class="w-full bg-gray-50 border border-gray-200 rounded-xl px-4 py-2.5 focus:ring-2 focus:ring-primary/20 focus:border-primary outline-none transition-all" autocomplete="new-password">
                            </div>
                            <div>
                                <div class="flex justify-between items-center mb-1">
                                    <label class="block text-xs font-bold text-gray-500 uppercase">New Password</label>
                                    <label class="text-xs flex items-center gap-1 cursor-pointer select-none text-primary hover:text-orange-700 font-medium">
                                        <input type="checkbox" name="change_password_checkbox" onclick="document.getElementById('adm_pass').disabled = !this.checked; if(this.checked) document.getElementById('adm_pass').focus();" class="accent-primary">
                                        Change?
                                    </label>
                                </div>
                                <input type="password" id="adm_pass" name="admin_pass" disabled placeholder="Check box to edit" class="w-full bg-gray-50 border border-gray-200 rounded-xl px-4 py-2.5 disabled:bg-gray-100 disabled:text-gray-400 focus:bg-white focus:ring-2 focus:ring-primary/20 focus:border-primary outline-none transition-all" autocomplete="new-password">
                            </div>
                        </div>
                    </div>

                    <div class="lg:col-span-2 flex justify-end pb-10">
                        <?php if (isset($_SESSION['role']) && $_SESSION['role'] === 'guest'): ?>
                            
                            <div class="px-8 py-3.5 bg-gray-100 text-gray-500 rounded-xl font-bold border border-gray-200 cursor-not-allowed flex items-center gap-2">
                                <i class="ri-lock-line"></i> Settings Locked (Guest Mode)
                            </div>

                        <?php else: ?>
                            
                            <button type="submit" class="bg-gray-900 hover:bg-primary text-white px-8 py-3.5 rounded-xl font-bold shadow-lg shadow-gray-300 transition-all transform hover:-translate-y-0.5 flex items-center gap-2">
                                <i class="ri-save-3-line text-xl"></i> Save Configuration
                            </button>

                        <?php endif; ?>
                    </div>
                </form>

            </div>
        </div>
    </main>
</div>

<script>
function toggle(id) {
    var x = document.getElementById(id);
    x.type = (x.type === "password") ? "text" : "password";
}
</script>

</body>
</html>