<?php
declare(strict_types=1);

require_once __DIR__ . '/_auth.php';
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';

$pdo = get_pdo();
if (!$pdo) die("DB connection failed");

// --- 1. HANDLE DATE RANGES ---
$range = $_GET['range'] ?? '7days';
$now = new DateTime();
$startDate = clone $now;
$endDate = clone $now;
$groupBy = 'day';

switch ($range) {
    case 'today':
        $groupBy = 'hour';
        break;
    case 'month':
        $startDate->modify('first day of this month');
        $groupBy = 'day';
        break;
    case 'year':
        $startDate->modify('first day of January this year');
        $groupBy = 'month';
        break;
    case '3years':
        $startDate->modify('-2 years')->modify('first day of January');
        $groupBy = 'year';
        break;
    case '5years':
        $startDate->modify('-4 years')->modify('first day of January');
        $groupBy = 'year';
        break;
    case '7days':
    default:
        $startDate->modify('-6 days');
        $groupBy = 'day';
        break;
}

$strStart = $startDate->format('Y-m-d 00:00:00');
$strEnd   = $endDate->format('Y-m-d 23:59:59');

// --- 2. FETCH DATA ---
$sql = "SELECT items, total, created_at, order_status, payment_status 
        FROM orders 
        WHERE created_at BETWEEN :start AND :end 
        ORDER BY created_at ASC";

$stmt = $pdo->prepare($sql);
$stmt->execute([':start' => $strStart, ':end' => $strEnd]);
$orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

$menuPrices = $pdo->query("SELECT name, price FROM menu_items")->fetchAll(PDO::FETCH_KEY_PAIR);

// --- 3. CHART ARRAYS ---
$chartData = [];
$chartLabels = [];

if ($groupBy === 'hour') {
    for ($i = 0; $i < 24; $i++) {
        $chartData[$i] = 0;
        $chartLabels[$i] = sprintf("%02d:00", $i);
    }
} elseif ($groupBy === 'day') {
    $period = new DatePeriod(new DateTime($startDate->format('Y-m-d')), new DateInterval('P1D'), new DateTime($endDate->format('Y-m-d') . ' +1 day'));
    foreach ($period as $dt) {
        $k = $dt->format('Y-m-d');
        $chartData[$k] = 0;
        $chartLabels[] = $dt->format('d M');
    }
} elseif ($groupBy === 'month') {
    for ($i = 1; $i <= 12; $i++) {
        $chartData[$i] = 0;
        $chartLabels[$i] = date('M', mktime(0, 0, 0, $i, 1));
    }
} elseif ($groupBy === 'year') {
    $startYear = (int)$startDate->format('Y');
    $endYear   = (int)$endDate->format('Y');
    for ($i = $startYear; $i <= $endYear; $i++) {
        $chartData[$i] = 0;
        $chartLabels[$i] = (string)$i;
    }
}

// --- 4. PROCESS ---
$itemStats = [];
$statusStats = [];
$totalRevenue = 0;

foreach ($orders as $o) {
    $ts = strtotime($o['created_at']);
    $amount = (float)$o['total'];
    
    if ($o['payment_status'] === 'paid') {
        $totalRevenue += $amount;
        if ($groupBy === 'hour') $chartData[(int)date('H', $ts)] += $amount;
        elseif ($groupBy === 'day') { $d = date('Y-m-d', $ts); if (isset($chartData[$d])) $chartData[$d] += $amount; }
        elseif ($groupBy === 'month') $chartData[(int)date('n', $ts)] += $amount;
        elseif ($groupBy === 'year') { $y = (int)date('Y', $ts); if (isset($chartData[$y])) $chartData[$y] += $amount; }
    }

    $st = ucfirst($o['order_status']);
    if (!isset($statusStats[$st])) $statusStats[$st] = 0;
    $statusStats[$st]++;

    $cartItems = json_decode($o['items'] ?? '[]', true);
    if (is_array($cartItems)) {
        foreach ($cartItems as $item) {
            $name = ''; $qty = 0;
            if (is_array($item)) {
                $name = $item['name'] ?? 'Unknown';
                $qty = $item['qty'] ?? 1;
            } elseif (preg_match('/^(\d+)\s*x\s*(.+)$/i', $item, $m)) {
                $qty = (int)$m[1];
                $name = trim($m[2]);
            }
            
            if ($name) {
                if (!isset($itemStats[$name])) $itemStats[$name] = ['qty' => 0, 'revenue' => 0];
                $itemStats[$name]['qty'] += $qty;
                $price = $menuPrices[$name] ?? 0;
                $itemStats[$name]['revenue'] += ($qty * $price);
            }
        }
    }
}

$finalLabels = array_values($chartLabels);
$finalData   = array_values($chartData);

uasort($itemStats, function($a, $b) { return $b['qty'] <=> $a['qty']; });
$topItems = array_slice($itemStats, 0, 10);

$pieData = [];
$colorPalette = ['#f97316', '#fbbf24', '#3b82f6', '#10b981', '#ef4444', '#8b5cf6'];
$i = 0;
foreach ($statusStats as $k => $v) {
    $pieData[] = ['name' => $k, 'value' => $v, 'itemStyle' => ['color' => $colorPalette[$i++ % count($colorPalette)]]];
}

function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Analytics | Farsanwala Admin</title>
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
        .bg-grid-pattern {
            background-size: 40px 40px;
            background-image: linear-gradient(to right, rgba(249, 115, 22, 0.05) 1px, transparent 1px),
                              linear-gradient(to bottom, rgba(249, 115, 22, 0.05) 1px, transparent 1px);
        }
        .blob { position: absolute; filter: blur(90px); z-index: 0; opacity: 0.5; }
        
        .glass-panel {
            background: rgba(255, 255, 255, 0.75);
            backdrop-filter: blur(12px);
            border: 1px solid rgba(255, 255, 255, 0.6);
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.05);
        }
        
        /* Modern Scrollbar */
        ::-webkit-scrollbar { width: 6px; }
        ::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 10px; }
        ::-webkit-scrollbar-track { background: transparent; }

        /* --- RESTORED SIDEBAR ANIMATIONS --- */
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
    <div class="blob bg-orange-300 w-96 h-96 rounded-full top-0 left-64 animate-float"></div>
    <div class="blob bg-yellow-300 w-[500px] h-[500px] rounded-full bottom-0 right-0 animate-float-delayed"></div>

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
            <a href="analytics.php" class="nav-link active flex items-center gap-4 px-4 py-3.5 rounded-xl">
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

    <main class="flex-1 md:ml-72 flex flex-col h-screen overflow-hidden relative z-10">
        
        <header class="bg-white/40 backdrop-blur-lg border-b border-white/40 px-8 py-5 flex justify-between items-center z-20 sticky top-0">
            <div>
                <h1 class="text-2xl font-bold text-gray-900 tracking-tight">Business Analytics</h1>
                <p class="text-sm text-gray-500 mt-0.5">
                    Insights for <span class="font-semibold text-primary"><?= ucfirst($range) ?></span>
                </p>
            </div>
            
            <form method="GET" class="relative group">
                <i class="ri-calendar-event-line absolute left-3 top-2.5 text-primary pointer-events-none"></i>
                <select name="range" onchange="this.form.submit()" 
                        class="pl-10 pr-8 py-2 bg-white/80 border border-gray-200 rounded-xl text-sm font-medium text-gray-700 shadow-sm focus:ring-2 focus:ring-primary/20 focus:border-primary cursor-pointer hover:border-primary/50 transition-all appearance-none">
                    <option value="today" <?= $range == 'today' ? 'selected' : '' ?>>Today</option>
                    <option value="7days" <?= $range == '7days' ? 'selected' : '' ?>>Last 7 Days</option>
                    <option value="month" <?= $range == 'month' ? 'selected' : '' ?>>This Month</option>
                    <option value="year" <?= $range == 'year' ? 'selected' : '' ?>>This Year</option>
                    <option value="3years" <?= $range == '3years' ? 'selected' : '' ?>>Last 3 Years</option>
                </select>
                <i class="ri-arrow-down-s-line absolute right-3 top-3 text-gray-400 pointer-events-none"></i>
            </form>
        </header>

        <div class="flex-1 overflow-auto p-6 md:p-8 custom-scroll">
            <div class="max-w-7xl mx-auto space-y-8 pb-10">
                
                <div class="glass-panel p-8 rounded-3xl relative overflow-hidden group">
                    <div class="relative z-10 flex items-center justify-between">
                        <div>
                            <p class="text-sm font-bold text-gray-500 uppercase tracking-wider mb-2">Total Revenue (<?= ucfirst($range) ?>)</p>
                            <h2 class="text-5xl font-extrabold text-gray-900 tracking-tight">₹<?= number_format($totalRevenue) ?></h2>
                        </div>
                        <div class="w-16 h-16 rounded-2xl bg-gradient-to-br from-orange-400 to-yellow-400 flex items-center justify-center text-white shadow-lg shadow-orange-200">
                            <i class="ri-money-rupee-circle-line text-3xl"></i>
                        </div>
                    </div>
                    <div class="absolute -right-10 -bottom-10 w-40 h-40 bg-orange-100 rounded-full blur-2xl opacity-50 group-hover:scale-110 transition-transform duration-500"></div>
                </div>

                <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
                    
                    <div class="lg:col-span-2 glass-panel p-6 rounded-3xl">
                        <div class="flex items-center justify-between mb-6">
                            <h3 class="font-bold text-gray-900 flex items-center gap-2">
                                <i class="ri-line-chart-line text-primary"></i> Sales Trend
                            </h3>
                            <span class="text-xs font-bold bg-white/50 border border-white px-3 py-1 rounded-lg text-gray-500">
                                <?= ucfirst($groupBy) ?> View
                            </span>
                        </div>
                        <div id="sales-chart" class="w-full h-80"></div>
                    </div>

                    <div class="glass-panel p-6 rounded-3xl">
                        <h3 class="font-bold text-gray-900 mb-6 flex items-center gap-2">
                            <i class="ri-pie-chart-2-line text-blue-500"></i> Order Status
                        </h3>
                        <div id="status-chart" class="w-full h-80"></div>
                    </div>
                </div>

                <div class="glass-panel rounded-3xl overflow-hidden">
                    <div class="p-6 border-b border-gray-100/50 bg-white/30 backdrop-blur-sm">
                        <h3 class="font-bold text-gray-900 flex items-center gap-2">
                            <i class="ri-trophy-line text-yellow-500"></i> Top Selling Items
                        </h3>
                    </div>
                    
                    <div class="p-6 grid grid-cols-1 md:grid-cols-2 gap-4">
                        <?php if (empty($topItems)): ?>
                            <div class="col-span-2 py-12 text-center text-gray-400 italic">No sales data for this period.</div>
                        <?php else: ?>
                            <?php $rank = 1; foreach ($topItems as $name => $data): ?>
                            <div class="flex items-center justify-between p-4 rounded-2xl bg-white/60 border border-white hover:border-primary/30 hover:shadow-md transition-all group">
                                <div class="flex items-center gap-4">
                                    <div class="w-10 h-10 flex items-center justify-center rounded-full font-bold text-lg shadow-sm border border-white
                                        <?= $rank === 1 ? 'bg-yellow-100 text-yellow-600' : ($rank === 2 ? 'bg-gray-100 text-gray-600' : ($rank === 3 ? 'bg-orange-100 text-orange-700' : 'bg-white text-gray-400')) ?>">
                                        <?= $rank <= 3 ? '<i class="ri-medal-fill"></i>' : $rank ?>
                                    </div>
                                    <div>
                                        <div class="font-bold text-gray-900 text-sm"><?= h($name) ?></div>
                                        <div class="text-xs text-gray-500 mt-0.5"><?= $data['qty'] ?> units sold</div>
                                    </div>
                                </div>
                                <div class="text-right">
                                    <div class="font-bold text-gray-800 text-sm">₹<?= number_format((float)$data['revenue']) ?></div>
                                    <div class="text-[10px] text-gray-400 uppercase tracking-wide">Revenue</div>
                                </div>
                            </div>
                            <?php $rank++; endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>

            </div>
        </div>
    </main>
</div>

<script>
document.addEventListener('DOMContentLoaded', function(){
    // 1. Sales Chart
    const salesChart = echarts.init(document.getElementById('sales-chart'));
    salesChart.setOption({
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
            data: <?= json_encode($finalLabels) ?>, 
            axisLine: { show: false }, 
            axisTick: { show: false },
            axisLabel: { color: '#6b7280', fontSize: 11, margin: 14 }
        },
        yAxis: { 
            type: 'value', 
            axisLine: { show: false }, 
            axisTick: { show: false }, 
            splitLine: { lineStyle: { type: 'dashed', color: '#e5e7eb' } },
            axisLabel: { color: '#6b7280', fontSize: 11 }
        },
        series: [{
            data: <?= json_encode($finalData) ?>,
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
            }
        }]
    });

    // 2. Status Pie Chart
    const statusChart = echarts.init(document.getElementById('status-chart'));
    statusChart.setOption({
        tooltip: { 
            trigger: 'item',
            backgroundColor: 'rgba(255, 255, 255, 0.9)',
            textStyle: { color: '#333' }
        },
        legend: { bottom: '0%', icon: 'circle', itemWidth: 8, itemHeight: 8 },
        series: [{
            type: 'pie',
            radius: ['45%', '70%'],
            center: ['50%', '45%'],
            avoidLabelOverlap: false,
            itemStyle: { borderRadius: 8, borderColor: '#fff', borderWidth: 2 },
            label: { show: false },
            emphasis: { label: { show: true, fontSize: '16', fontWeight: 'bold' } },
            data: <?= json_encode($pieData) ?>
        }]
    });

    window.addEventListener('resize', () => { salesChart.resize(); statusChart.resize(); });
});
</script>

</body>
</html>