<?php
declare(strict_types=1);

require_once __DIR__ . '/_auth.php';
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';

$pdo = get_pdo();
if (!$pdo) die('DB connection failed');

// --- DATE FILTER LOGIC ---
$filterDate = $_GET['date'] ?? date('Y-m-d');
if (!preg_match("/^\d{4}-\d{2}-\d{2}$/", $filterDate)) {
    $filterDate = date('Y-m-d');
}

$current_page = basename($_SERVER['PHP_SELF']); 

// --- DATA FETCHING ---
try {
    // 1. KPI: Orders
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE DATE(created_at) = :d");
    $stmt->execute([':d' => $filterDate]);
    $dateOrders = (int) $stmt->fetchColumn();

    // 2. KPI: Revenue
    $stmt = $pdo->prepare("SELECT COALESCE(SUM(total), 0) FROM orders WHERE payment_status = 'paid' AND DATE(created_at) = :d");
    $stmt->execute([':d' => $filterDate]);
    $dateRevenue = (float) $stmt->fetchColumn(); 

    // 3. KPI: Total Customers
    $totalCustomers = (int) $pdo->query("SELECT COUNT(*) FROM customers")->fetchColumn();

    // 4. KPI: Active Orders
    $ordersInProcess = (int) $pdo->query("SELECT COUNT(*) FROM orders WHERE order_status IN ('pending','accepted','preparing','out_for_delivery')")->fetchColumn();

    // 5. Recent Activity
    $recentOrders = $pdo->query("SELECT * FROM orders ORDER BY created_at DESC LIMIT 6")->fetchAll(PDO::FETCH_ASSOC);

    // 6. Chart Data
    $chartData = []; 
    $chartLabels = [];
    for ($i = 6; $i >= 0; $i--) {
        $d = date('Y-m-d', strtotime("$filterDate -$i days"));
        $stmt = $pdo->prepare("SELECT COALESCE(SUM(total), 0) FROM orders WHERE payment_status='paid' AND DATE(created_at) = ?");
        $stmt->execute([$d]);
        $chartData[] = (float)$stmt->fetchColumn();
        $chartLabels[] = date('D', strtotime($d));
    }

} catch (Exception $e) {
    $dateOrders = 0; $dateRevenue = 0; $totalCustomers = 0; 
    $ordersInProcess = 0; $recentOrders = []; $chartData = []; $chartLabels = [];
}

// Helpers
function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function format_time($d) { return empty($d) ? '' : date('h:i A', strtotime($d)); }
function order_badge($s) {
    $c = match($s) { 
        'pending'=>'bg-yellow-100 text-yellow-700 border-yellow-200', 
        'accepted'=>'bg-blue-100 text-blue-700 border-blue-200', 
        'preparing'=>'bg-purple-100 text-purple-700 border-purple-200', 
        'completed'=>'bg-green-100 text-green-700 border-green-200', 
        'cancelled'=>'bg-red-100 text-red-700 border-red-200', 
        default=>'bg-gray-100 text-gray-700' 
    };
    return "<span class='$c border px-2 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wide'>" . str_replace('_',' ',$s) . "</span>";
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Dashboard | Farsanwala Admin</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    
    <link href="https://fonts.googleapis.com/css2?family=Pacifico&family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/remixicon/4.6.0/remixicon.min.css" rel="stylesheet">
    
    <script src="https://cdn.tailwindcss.com/3.4.16"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/echarts/5.5.0/echarts.min.js"></script>
    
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
        
        .glass-card {
            background: rgba(255, 255, 255, 0.85);
            backdrop-filter: blur(12px);
            border: 1px solid rgba(255, 255, 255, 0.6);
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05);
        }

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
            <a href="dashboard.php" class="nav-link active flex items-center gap-4 px-4 py-3.5 rounded-xl">
                <i class="ri-dashboard-line text-xl"></i> <span class="text-sm font-medium">Dashboard</span>
            </a>
            <a href="orders.php" class="nav-link flex items-center gap-4 px-4 py-3.5 rounded-xl text-gray-600">
                <i class="ri-file-list-3-line text-xl"></i> <span class="text-sm font-medium">Orders</span>
                <?php if($ordersInProcess > 0): ?>
                <span class="ml-auto bg-primary text-white text-[10px] px-1.5 py-0.5 rounded-full font-bold shadow-sm"><?= $ordersInProcess ?></span>
                <?php endif; ?>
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
        
        <header class="bg-white/40 backdrop-blur-lg border-b border-white/40 px-8 py-5 flex justify-between items-center z-20 sticky top-0">
            <div>
                <h1 class="text-2xl font-bold text-gray-900 tracking-tight">Dashboard</h1>
                <p class="text-sm text-gray-500 mt-0.5">Overview for <span class="font-semibold text-primary"><?= date('d M, Y', strtotime($filterDate)) ?></span></p>
            </div>
            
            <div class="flex items-center gap-3">
                <form method="GET" class="glass-card rounded-xl px-3 py-1.5 flex items-center gap-2 hover:border-primary/50 transition-colors cursor-pointer">
                    <i class="ri-calendar-event-line text-primary"></i>
                    <input type="date" name="date" value="<?= h($filterDate) ?>" 
                           class="bg-transparent border-none text-sm text-gray-700 font-medium focus:ring-0 cursor-pointer p-0"
                           onchange="this.form.submit()">
                </form>
                
                <a href="export_order.php?date=<?= $filterDate ?>" class="bg-gray-900 hover:bg-primary text-white px-4 py-2 rounded-xl text-sm font-bold shadow-lg shadow-gray-200 transition-all flex items-center gap-2">
                    <i class="ri-download-cloud-2-line"></i> Report
                </a>
            </div>
        </header>

        <div class="flex-1 p-6 md:p-8 pb-10">
            <div class="max-w-7xl mx-auto space-y-8">
                
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
                    
                    <div class="glass-card p-6 rounded-2xl relative overflow-hidden group hover:-translate-y-1 transition-transform duration-300">
                        <div class="relative z-10">
                            <div class="flex justify-between items-start mb-4">
                                <div class="p-3 bg-blue-50 rounded-xl text-blue-600">
                                    <i class="ri-shopping-bag-3-fill text-xl"></i>
                                </div>
                                <span class="text-xs font-bold text-blue-600 bg-blue-50 px-2 py-1 rounded-lg">+New</span>
                            </div>
                            <p class="text-3xl font-bold text-gray-900 mb-1"><?= number_format($dateOrders) ?></p>
                            <p class="text-xs text-gray-500 font-medium uppercase tracking-wider">Orders Today</p>
                        </div>
                        <div class="absolute -right-6 -bottom-6 w-24 h-24 bg-blue-500/10 rounded-full blur-xl group-hover:bg-blue-500/20 transition-all"></div>
                    </div>

                    <div class="glass-card p-6 rounded-2xl relative overflow-hidden group hover:-translate-y-1 transition-transform duration-300">
                        <div class="relative z-10">
                            <div class="flex justify-between items-start mb-4">
                                <div class="p-3 bg-green-50 rounded-xl text-green-600">
                                    <i class="ri-money-rupee-circle-fill text-xl"></i>
                                </div>
                                <span class="text-xs font-bold text-green-600 bg-green-50 px-2 py-1 rounded-lg">Net</span>
                            </div>
                            <p class="text-3xl font-bold text-gray-900 mb-1">₹<?= number_format($dateRevenue) ?></p>
                            <p class="text-xs text-gray-500 font-medium uppercase tracking-wider">Revenue Today</p>
                        </div>
                        <div class="absolute -right-6 -bottom-6 w-24 h-24 bg-green-500/10 rounded-full blur-xl group-hover:bg-green-500/20 transition-all"></div>
                    </div>

                    <div class="glass-card p-6 rounded-2xl relative overflow-hidden group hover:-translate-y-1 transition-transform duration-300">
                        <div class="relative z-10">
                            <div class="flex justify-between items-start mb-4">
                                <div class="p-3 bg-orange-50 rounded-xl text-orange-600">
                                    <i class="ri-fire-fill text-xl"></i>
                                </div>
                                <span class="text-xs font-bold text-orange-600 bg-orange-50 px-2 py-1 rounded-lg animate-pulse">Live</span>
                            </div>
                            <p class="text-3xl font-bold text-gray-900 mb-1"><?= number_format($ordersInProcess) ?></p>
                            <p class="text-xs text-gray-500 font-medium uppercase tracking-wider">In Process</p>
                        </div>
                        <div class="absolute -right-6 -bottom-6 w-24 h-24 bg-orange-500/10 rounded-full blur-xl group-hover:bg-orange-500/20 transition-all"></div>
                    </div>

                    <div class="glass-card p-6 rounded-2xl relative overflow-hidden group hover:-translate-y-1 transition-transform duration-300">
                        <div class="relative z-10">
                            <div class="flex justify-between items-start mb-4">
                                <div class="p-3 bg-purple-50 rounded-xl text-purple-600">
                                    <i class="ri-group-fill text-xl"></i>
                                </div>
                                <span class="text-xs font-bold text-purple-600 bg-purple-50 px-2 py-1 rounded-lg">Total</span>
                            </div>
                            <p class="text-3xl font-bold text-gray-900 mb-1"><?= number_format($totalCustomers) ?></p>
                            <p class="text-xs text-gray-500 font-medium uppercase tracking-wider">Customers</p>
                        </div>
                        <div class="absolute -right-6 -bottom-6 w-24 h-24 bg-purple-500/10 rounded-full blur-xl group-hover:bg-purple-500/20 transition-all"></div>
                    </div>
                </div>

                <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
                    
                    <div class="lg:col-span-2 glass-card p-6 rounded-2xl">
                        <div class="flex justify-between items-center mb-6">
                            <h3 class="font-bold text-gray-900 flex items-center gap-2">
                                <i class="ri-bar-chart-fill text-primary"></i> Revenue Trend
                            </h3>
                            <span class="text-xs font-bold text-gray-500 bg-white/50 border border-white px-3 py-1 rounded-lg">Last 7 Days</span>
                        </div>
                        <div id="revenue-chart" class="w-full h-80"></div>
                    </div>

                    <div class="glass-card p-0 rounded-2xl flex flex-col overflow-hidden">
                        <div class="p-6 border-b border-gray-100/50 flex justify-between items-center bg-white/40">
                            <h3 class="font-bold text-gray-900 flex items-center gap-2">
                                <i class="ri-time-line text-blue-500"></i> Recent Orders
                            </h3>
                            <a href="orders.php" class="text-xs font-bold text-primary hover:text-orange-700 uppercase tracking-wide">View All</a>
                        </div>
                        
                        <div class="flex-1 overflow-auto p-4 space-y-3">
                            <?php if(empty($recentOrders)): ?>
                                <div class="text-center py-10 text-gray-400 text-sm italic">No recent activity</div>
                            <?php else: ?>
                                <?php foreach($recentOrders as $o): ?>
                                <a href="order_view.php?id=<?= $o['id'] ?>" class="block p-4 rounded-xl bg-white/60 border border-white hover:border-primary/30 hover:bg-white/90 hover:shadow-md transition-all group">
                                    <div class="flex justify-between items-center mb-2">
                                        <span class="font-mono font-bold text-gray-900 text-sm bg-gray-100 px-2 py-0.5 rounded-md">#<?= substr($o['order_code'] ?? '????', -4) ?></span>
                                        <span class="text-[10px] font-bold text-gray-400 uppercase"><?= format_time($o['created_at']) ?></span>
                                    </div>
                                    <div class="flex justify-between items-center">
                                        <span class="text-sm font-bold text-gray-700 group-hover:text-primary transition-colors">₹<?= (float)$o['total'] ?></span>
                                        <?= order_badge($o['order_status'] ?? 'pending') ?>
                                    </div>
                                </a>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>

                </div> </div>
        </div>
    </main>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const chartDom = document.getElementById('revenue-chart');
    if (chartDom) {
        const myChart = echarts.init(chartDom);
        myChart.setOption({
            color: ['#f97316'],
            tooltip: { 
                trigger: 'axis',
                backgroundColor: 'rgba(255, 255, 255, 0.9)',
                borderColor: '#fff',
                borderWidth: 1,
                textStyle: { color: '#333', fontWeight: 'bold' },
                extraCssText: 'box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1); backdrop-filter: blur(4px);'
            },
            grid: { left: '2%', right: '2%', bottom: '0%', top: '10%', containLabel: true },
            xAxis: { 
                type: 'category', 
                boundaryGap: false, 
                data: <?= json_encode($chartLabels) ?>,
                axisLine: { show: false },
                axisTick: { show: false },
                axisLabel: { color: '#6b7280', fontSize: 11, margin: 14 }
            },
            yAxis: { 
                type: 'value',
                splitLine: { lineStyle: { type: 'dashed', color: '#e5e7eb' } },
                axisLabel: { color: '#6b7280', fontSize: 11 }
            },
            series: [{
                name: 'Revenue',
                type: 'line',
                smooth: true,
                symbol: 'circle',
                symbolSize: 8,
                itemStyle: { borderWidth: 3, borderColor: '#fff', color: '#f97316' },
                lineStyle: { width: 4, shadowColor: 'rgba(249, 115, 22, 0.3)', shadowBlur: 15 },
                areaStyle: {
                    color: new echarts.graphic.LinearGradient(0, 0, 0, 1, [
                        { offset: 0, color: 'rgba(249, 115, 22, 0.4)' },
                        { offset: 1, color: 'rgba(249, 115, 22, 0.0)' }
                    ])
                },
                data: <?= json_encode($chartData) ?>
            }]
        });
        window.addEventListener('resize', function() { myChart.resize(); });
    }
});
</script>

</body>
</html>