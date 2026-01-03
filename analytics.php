<?php
require_once("config.php");
session_start();

// Ensure admin is logged in
if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit();
}

$current = basename($_SERVER['PHP_SELF']);

// Ensure required tables exist
$conn->query("
    CREATE TABLE IF NOT EXISTS products (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(255) NOT NULL,
        price DECIMAL(10,2) NOT NULL,
        category VARCHAR(100) DEFAULT NULL,
        description TEXT DEFAULT NULL,
        image VARCHAR(255) DEFAULT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");

$conn->query("
    CREATE TABLE IF NOT EXISTS orders (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        user_id INT UNSIGNED DEFAULT NULL,
        customer_name VARCHAR(150) NOT NULL,
        customer_email VARCHAR(190) NOT NULL,
        customer_phone VARCHAR(60),
        county VARCHAR(100),
        division VARCHAR(100),
        shipping_addr VARCHAR(255) NOT NULL,
        payment_method VARCHAR(50) DEFAULT 'mpesa',
        mpesa_code VARCHAR(60) DEFAULT NULL,
        total_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
        status VARCHAR(20) DEFAULT 'pending',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_status (status),
        INDEX idx_created_at (created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");

$conn->query("
    CREATE TABLE IF NOT EXISTS order_items (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        order_id INT UNSIGNED NOT NULL,
        product_id INT UNSIGNED DEFAULT 0,
        title VARCHAR(255) NOT NULL,
        quantity INT NOT NULL,
        unit_price DECIMAL(10,2) NOT NULL,
        INDEX idx_order_id (order_id),
        INDEX idx_product_id (product_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");

// Get time period filter (default: last 30 days)
$period = $_GET['period'] ?? '30';
$periodDays = (int)$period;
if (!in_array($periodDays, [7, 30, 90, 365])) {
    $periodDays = 30;
}

// Sales Overview
$totalRevenue = 0.0;
$totalOrders = 0;
$avgOrderValue = 0.0;
$completedOrders = 0;

$revenueQuery = $conn->query("
    SELECT 
        SUM(total_amount) as total_revenue,
        COUNT(*) as total_orders,
        AVG(total_amount) as avg_order
    FROM orders 
    WHERE created_at >= DATE_SUB(NOW(), INTERVAL $periodDays DAY)
    AND status IN ('paid', 'shipped')
");
if ($revenueQuery && $row = $revenueQuery->fetch_assoc()) {
    $totalRevenue = (float)($row['total_revenue'] ?? 0);
    $completedOrders = (int)($row['total_orders'] ?? 0);
    $avgOrderValue = (float)($row['avg_order'] ?? 0);
}

$totalOrdersQuery = $conn->query("
    SELECT COUNT(*) as total 
    FROM orders 
    WHERE created_at >= DATE_SUB(NOW(), INTERVAL $periodDays DAY)
");
if ($totalOrdersQuery) {
    $totalOrders = (int)$totalOrdersQuery->fetch_assoc()['total'];
}

// Daily Sales Data (for chart)
$dailySales = [];
$dailyLabels = [];
$dailyQuery = $conn->query("
    SELECT 
        DATE(created_at) as day,
        SUM(total_amount) as total,
        COUNT(*) as order_count
    FROM orders 
    WHERE created_at >= DATE_SUB(NOW(), INTERVAL $periodDays DAY)
    AND status IN ('paid', 'shipped')
    GROUP BY DATE(created_at)
    ORDER BY day ASC
");
if ($dailyQuery) {
    while ($row = $dailyQuery->fetch_assoc()) {
        $dailyLabels[] = date('M j', strtotime($row['day']));
        $dailySales[] = [
            'revenue' => (float)($row['total'] ?? 0),
            'orders' => (int)($row['order_count'] ?? 0)
        ];
    }
}

// Monthly Sales Data
$monthlySales = [];
$monthlyLabels = [];
$monthlyQuery = $conn->query("
    SELECT 
        DATE_FORMAT(created_at, '%Y-%m') as month,
        SUM(total_amount) as total,
        COUNT(*) as order_count
    FROM orders 
    WHERE created_at >= DATE_SUB(NOW(), INTERVAL 12 MONTH)
    AND status IN ('paid', 'shipped')
    GROUP BY DATE_FORMAT(created_at, '%Y-%m')
    ORDER BY month ASC
");
if ($monthlyQuery) {
    while ($row = $monthlyQuery->fetch_assoc()) {
        $monthlyLabels[] = date('M Y', strtotime($row['month'] . '-01'));
        $monthlySales[] = [
            'revenue' => (float)($row['total'] ?? 0),
            'orders' => (int)($row['order_count'] ?? 0)
        ];
    }
}

// Order Status Distribution
$statusData = [];
$statusLabels = [];
$statusQuery = $conn->query("
    SELECT status, COUNT(*) as count
    FROM orders 
    WHERE created_at >= DATE_SUB(NOW(), INTERVAL $periodDays DAY)
    GROUP BY status
");
if ($statusQuery) {
    while ($row = $statusQuery->fetch_assoc()) {
        $statusLabels[] = ucfirst($row['status']);
        $statusData[] = (int)$row['count'];
    }
}

// Top Products (by order items)
$topProducts = [];
$topProductsQuery = $conn->query("
    SELECT 
        oi.title,
        SUM(oi.quantity) as total_quantity,
        SUM(oi.quantity * oi.unit_price) as total_revenue,
        COUNT(DISTINCT oi.order_id) as order_count
    FROM order_items oi
    INNER JOIN orders o ON oi.order_id = o.id
    WHERE o.created_at >= DATE_SUB(NOW(), INTERVAL $periodDays DAY)
    AND o.status IN ('paid', 'shipped')
    GROUP BY oi.title
    ORDER BY total_quantity DESC
    LIMIT 10
");
if ($topProductsQuery) {
    while ($row = $topProductsQuery->fetch_assoc()) {
        $topProducts[] = $row;
    }
}

// Top Counties (by orders)
$topCounties = [];
$countiesQuery = $conn->query("
    SELECT 
        county,
        COUNT(*) as order_count,
        SUM(total_amount) as total_revenue
    FROM orders 
    WHERE created_at >= DATE_SUB(NOW(), INTERVAL $periodDays DAY)
    AND status IN ('paid', 'shipped')
    AND county IS NOT NULL AND county != ''
    GROUP BY county
    ORDER BY order_count DESC
    LIMIT 10
");
if ($countiesQuery) {
    while ($row = $countiesQuery->fetch_assoc()) {
        $topCounties[] = $row;
    }
}

// Conversion Rate (orders vs pending)
$conversionRate = 0;
if ($totalOrders > 0) {
    $conversionRate = round(($completedOrders / $totalOrders) * 100, 2);
}

// Previous Period Comparison
$prevPeriodStart = $periodDays * 2;
$prevRevenue = 0.0;
$prevOrders = 0;

$prevRevenueQuery = $conn->query("
    SELECT 
        SUM(total_amount) as total_revenue,
        COUNT(*) as total_orders
    FROM orders 
    WHERE created_at >= DATE_SUB(NOW(), INTERVAL $prevPeriodStart DAY)
    AND created_at < DATE_SUB(NOW(), INTERVAL $periodDays DAY)
    AND status IN ('paid', 'shipped')
");
if ($prevRevenueQuery && $row = $prevRevenueQuery->fetch_assoc()) {
    $prevRevenue = (float)($row['total_revenue'] ?? 0);
    $prevOrders = (int)($row['total_orders'] ?? 0);
}

$revenueChange = 0;
$ordersChange = 0;
if ($prevRevenue > 0) {
    $revenueChange = round((($totalRevenue - $prevRevenue) / $prevRevenue) * 100, 2);
}
if ($prevOrders > 0) {
    $ordersChange = round((($completedOrders - $prevOrders) / $prevOrders) * 100, 2);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Analytics - Smart Chrism Shop</title>
    <link rel="stylesheet" href="style.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body class="admin-body">
    <div class="sidebar">
        <h2>Smart Chrism</h2>
        <div style="padding: 10px; color: #666; font-size: 12px; border-bottom: 1px solid #eee;">
            <strong>Analytics</strong>
        </div>
        <ul>
            <li><a href="dashboard.php">📊 Dashboard</a></li>
            <li><a href="add_product.php">➕ Add Product</a></li>
            <li><a href="products.php">📦 Manage Products</a></li>
            <li><a href="orders.php">🛒 Orders</a></li>
            <li><a href="contact_messages.php">📧 Messages</a></li>
            <li><a href="analytics.php" class="active">📈 Analytics</a></li>
            <li><a href="setup_mpesa.php">⚙️ M-Pesa Setup</a></li>
            <li><a href="logout.php">🚪 Logout</a></li>
        </ul>
    </div>

    <div class="content">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px;">
            <h1>Analytics & Reports</h1>
            <div style="display: flex; gap: 10px; align-items: center;">
                <label for="period" style="font-size: 14px; color: var(--muted);">Period:</label>
                <select id="period" onchange="window.location.href='?period=' + this.value" style="padding: 8px 12px; border: 1px solid var(--border); border-radius: 6px; font-size: 14px;">
                    <option value="7" <?= $periodDays == 7 ? 'selected' : '' ?>>Last 7 Days</option>
                    <option value="30" <?= $periodDays == 30 ? 'selected' : '' ?>>Last 30 Days</option>
                    <option value="90" <?= $periodDays == 90 ? 'selected' : '' ?>>Last 90 Days</option>
                    <option value="365" <?= $periodDays == 365 ? 'selected' : '' ?>>Last Year</option>
                </select>
            </div>
        </div>

        <!-- Key Metrics Cards -->
        <div class="cards" style="margin-bottom: 24px;">
            <div class="card">
                <h3>Total Revenue</h3>
                <p style="font-size: 28px; color: var(--success);">KSh <?= number_format($totalRevenue, 2) ?></p>
                <?php if ($revenueChange != 0): ?>
                    <small style="color: <?= $revenueChange > 0 ? 'var(--success)' : 'var(--danger)' ?>;">
                        <?= $revenueChange > 0 ? '↑' : '↓' ?> <?= abs($revenueChange) ?>% vs previous period
                    </small>
                <?php endif; ?>
            </div>
            <div class="card">
                <h3>Total Orders</h3>
                <p style="font-size: 28px;"><?= number_format($totalOrders) ?></p>
                <small style="color: var(--muted);"><?= number_format($completedOrders) ?> completed</small>
            </div>
            <div class="card">
                <h3>Average Order Value</h3>
                <p style="font-size: 28px; color: var(--accent);">KSh <?= number_format($avgOrderValue, 2) ?></p>
            </div>
            <div class="card">
                <h3>Conversion Rate</h3>
                <p style="font-size: 28px; color: var(--info);"><?= $conversionRate ?>%</p>
                <small style="color: var(--muted);"><?= $completedOrders ?>/<?= $totalOrders ?> orders</small>
            </div>
        </div>

        <!-- Daily Sales Chart -->
        <div class="chart-container">
            <h2>Daily Sales Trend (Last <?= $periodDays ?> Days)</h2>
            <canvas id="dailySalesChart" style="max-height: 300px;"></canvas>
        </div>

        <!-- Monthly Sales Chart -->
        <div class="chart-container">
            <h2>Monthly Sales Overview (Last 12 Months)</h2>
            <canvas id="monthlySalesChart" style="max-height: 300px;"></canvas>
        </div>

        <!-- Order Status Distribution -->
        <div class="chart-container">
            <h2>Order Status Distribution</h2>
            <canvas id="statusChart" style="max-height: 300px;"></canvas>
        </div>

        <!-- Top Products -->
        <div class="chart-container">
            <h2>Top Selling Products</h2>
            <?php if (!empty($topProducts)): ?>
                <table style="width: 100%; margin-top: 16px;">
                    <thead>
                        <tr>
                            <th>Product</th>
                            <th style="text-align: right;">Quantity Sold</th>
                            <th style="text-align: right;">Revenue</th>
                            <th style="text-align: center;">Orders</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($topProducts as $product): ?>
                        <tr>
                            <td><strong><?= htmlspecialchars($product['title'], ENT_QUOTES, 'UTF-8') ?></strong></td>
                            <td style="text-align: right;"><?= number_format($product['total_quantity']) ?></td>
                            <td style="text-align: right; color: var(--success);"><strong>KSh <?= number_format($product['total_revenue'], 2) ?></strong></td>
                            <td style="text-align: center;"><?= number_format($product['order_count']) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p style="text-align: center; padding: 40px; color: var(--muted);">No product sales data available.</p>
            <?php endif; ?>
        </div>

        <!-- Top Counties -->
        <div class="chart-container">
            <h2>Top Counties by Orders</h2>
            <?php if (!empty($topCounties)): ?>
                <table style="width: 100%; margin-top: 16px;">
                    <thead>
                        <tr>
                            <th>County</th>
                            <th style="text-align: center;">Orders</th>
                            <th style="text-align: right;">Revenue</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($topCounties as $county): ?>
                        <tr>
                            <td><strong><?= htmlspecialchars($county['county'], ENT_QUOTES, 'UTF-8') ?></strong></td>
                            <td style="text-align: center;"><?= number_format($county['order_count']) ?></td>
                            <td style="text-align: right; color: var(--success);"><strong>KSh <?= number_format($county['total_revenue'], 2) ?></strong></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p style="text-align: center; padding: 40px; color: var(--muted);">No county data available.</p>
            <?php endif; ?>
        </div>
    </div>

    <script>
        // Daily Sales Chart
        const dailyCtx = document.getElementById('dailySalesChart');
        if (dailyCtx) {
            new Chart(dailyCtx, {
                type: 'line',
                data: {
                    labels: <?= json_encode($dailyLabels) ?>,
                    datasets: [{
                        label: 'Revenue (KSh)',
                        data: <?= json_encode(array_map(function($item) { return $item['revenue']; }, $dailySales)) ?>,
                        borderColor: '#0ea5a4',
                        backgroundColor: 'rgba(14, 165, 164, 0.1)',
                        tension: 0.4,
                        fill: true,
                        yAxisID: 'y'
                    }, {
                        label: 'Orders',
                        data: <?= json_encode(array_map(function($item) { return $item['orders']; }, $dailySales)) ?>,
                        borderColor: '#28a745',
                        backgroundColor: 'rgba(40, 167, 69, 0.1)',
                        tension: 0.4,
                        fill: true,
                        yAxisID: 'y1'
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: true,
                    interaction: {
                        mode: 'index',
                        intersect: false,
                    },
                    scales: {
                        y: {
                            type: 'linear',
                            display: true,
                            position: 'left',
                            beginAtZero: true,
                            ticks: {
                                callback: function(value) {
                                    return 'KSh ' + value.toLocaleString();
                                }
                            }
                        },
                        y1: {
                            type: 'linear',
                            display: true,
                            position: 'right',
                            beginAtZero: true,
                            grid: {
                                drawOnChartArea: false,
                            },
                        }
                    }
                }
            });
        }

        // Monthly Sales Chart
        const monthlyCtx = document.getElementById('monthlySalesChart');
        if (monthlyCtx) {
            new Chart(monthlyCtx, {
                type: 'bar',
                data: {
                    labels: <?= json_encode($monthlyLabels) ?>,
                    datasets: [{
                        label: 'Revenue (KSh)',
                        data: <?= json_encode(array_map(function($item) { return $item['revenue']; }, $monthlySales)) ?>,
                        backgroundColor: '#0ea5a4',
                        borderColor: '#0d9b9a',
                        borderWidth: 1
                    }, {
                        label: 'Orders',
                        data: <?= json_encode(array_map(function($item) { return $item['orders']; }, $monthlySales)) ?>,
                        backgroundColor: '#28a745',
                        borderColor: '#218838',
                        borderWidth: 1
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: true,
                    scales: {
                        y: {
                            beginAtZero: true,
                            ticks: {
                                callback: function(value) {
                                    return 'KSh ' + value.toLocaleString();
                                }
                            }
                        }
                    }
                }
            });
        }

        // Status Distribution Chart
        const statusCtx = document.getElementById('statusChart');
        if (statusCtx) {
            new Chart(statusCtx, {
                type: 'doughnut',
                data: {
                    labels: <?= json_encode($statusLabels) ?>,
                    datasets: [{
                        data: <?= json_encode($statusData) ?>,
                        backgroundColor: [
                            '#ffc107',
                            '#28a745',
                            '#17a2b8',
                            '#dc3545',
                            '#6c757d'
                        ]
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: true,
                    plugins: {
                        legend: {
                            position: 'bottom'
                        }
                    }
                }
            });
        }
    </script>
</body>
</html>

