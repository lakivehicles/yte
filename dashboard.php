<?php
// Start output buffering immediately to catch any output
ob_start();

// Start session BEFORE requiring config to avoid any output issues
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once("config.php");

// Ensure admin is logged in
if (!isset($_SESSION['admin_id'])) {
    // Clean all output buffers
    while (ob_get_level()) {
        ob_end_clean();
    }
    
    // Set proper content type before redirect
    if (!headers_sent()) {
        header("Content-Type: text/html; charset=UTF-8", true);
        header("Location: login.php", true, 302);
        exit();
    } else {
        // If headers already sent, output minimal HTML with redirect
        echo '<!DOCTYPE html><html><head><meta charset="UTF-8"><meta http-equiv="refresh" content="0;url=login.php"></head><body><script>window.location.href="login.php";</script></body></html>';
        exit();
    }
}

// Continue with dashboard - flush output buffer
if (ob_get_level()) {
    ob_end_flush();
}

// Set proper content type for dashboard
if (!headers_sent()) {
    header("Content-Type: text/html; charset=UTF-8");
}

$current = basename($_SERVER['PHP_SELF']);

// Ensure required tables exist
// Products table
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

// Orders table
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

// Users table (for customers)
$conn->query("
    CREATE TABLE IF NOT EXISTS users (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        email VARCHAR(190) UNIQUE,
        password VARCHAR(255),
        name VARCHAR(120),
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");

// Contact messages table
$conn->query("
    CREATE TABLE IF NOT EXISTS contact_messages (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(255) NOT NULL,
        email VARCHAR(255) NOT NULL,
        message TEXT NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        status ENUM('new', 'read', 'replied') DEFAULT 'new'
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");

// Get statistics with error handling
// Products
$products = 0;
$productsResult = $conn->query("SELECT COUNT(*) AS total FROM products");
if ($productsResult) {
    $products = (int)$productsResult->fetch_assoc()['total'];
}

// Orders - Total
$orders = 0;
$ordersResult = $conn->query("SELECT COUNT(*) AS total FROM orders");
if ($ordersResult) {
    $orders = (int)$ordersResult->fetch_assoc()['total'];
}

// Orders by status
$pendingOrders = 0;
$paidOrders = 0;
$shippedOrders = 0;
$cancelledOrders = 0;

$statusResult = $conn->query("SELECT status, COUNT(*) AS total FROM orders GROUP BY status");
if ($statusResult) {
    while ($row = $statusResult->fetch_assoc()) {
        $status = strtolower($row['status'] ?? '');
        $count = (int)$row['total'];
        switch ($status) {
            case 'pending':
                $pendingOrders = $count;
                break;
            case 'paid':
                $paidOrders = $count;
                break;
            case 'shipped':
                $shippedOrders = $count;
                break;
            case 'cancelled':
                $cancelledOrders = $count;
                break;
        }
    }
}

// Total revenue from all paid orders
$income = 0.0;
$incomeResult = $conn->query("SELECT SUM(total_amount) AS total FROM orders WHERE status IN ('paid', 'shipped')");
if ($incomeResult) {
    $incomeRow = $incomeResult->fetch_assoc();
    $income = (float)($incomeRow['total'] ?? 0);
}

// Admin accounts
$admins = 0;
$adminsResult = $conn->query("SELECT COUNT(*) AS total FROM admins");
if ($adminsResult) {
    $admins = (int)$adminsResult->fetch_assoc()['total'];
}

// Registered customers (users table)
$users = 0;
$usersResult = $conn->query("SELECT COUNT(*) AS total FROM users");
if ($usersResult) {
    $users = (int)$usersResult->fetch_assoc()['total'];
}

// Get recent orders count (last 7 days)
$recentOrders = 0;
$recentOrdersResult = $conn->query("SELECT COUNT(*) AS total FROM orders WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)");
if ($recentOrdersResult) {
    $recentOrders = (int)$recentOrdersResult->fetch_assoc()['total'];
}

// Get contact messages count (check if table exists first)
$newMessages = 0;
$totalMessages = 0;
$tableCheck = $conn->query("SHOW TABLES LIKE 'contact_messages'");
if ($tableCheck && $tableCheck->num_rows > 0) {
    $newMessagesResult = $conn->query("SELECT COUNT(*) AS total FROM contact_messages WHERE status = 'new'");
    $newMessages = $newMessagesResult ? (int)$newMessagesResult->fetch_assoc()['total'] : 0;

    $allMessagesResult = $conn->query("SELECT COUNT(*) AS total FROM contact_messages");
    $totalMessages = $allMessagesResult ? (int)$allMessagesResult->fetch_assoc()['total'] : 0;
}

// Get recent sales data for chart (last 7 days)
$salesData = [];
$salesLabels = [];
$salesQuery = $conn->query("SELECT DATE(created_at) as day, SUM(total_amount) as total FROM orders WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) GROUP BY DATE(created_at) ORDER BY day ASC");
if ($salesQuery) {
    while ($row = $salesQuery->fetch_assoc()) {
        $salesLabels[] = htmlspecialchars(date('M j', strtotime($row['day'])), ENT_QUOTES, 'UTF-8');
        $salesData[] = floatval($row['total'] ?? 0);
    }
}

// If no sales data, create empty arrays
if (empty($salesData)) {
    $salesLabels = ['No data'];
    $salesData = [0];
}

// Get recent orders (last 10)
$recentOrdersList = [];
$recentOrdersQuery = $conn->query("SELECT id, customer_name, customer_email, customer_phone, total_amount, status, created_at FROM orders ORDER BY created_at DESC LIMIT 10");
if ($recentOrdersQuery) {
    while ($row = $recentOrdersQuery->fetch_assoc()) {
        $recentOrdersList[] = $row;
    }
}

// Get admin name for display
$adminName = 'Admin';
$adminQuery = $conn->prepare("SELECT name, email FROM admins WHERE id = ? LIMIT 1");
if ($adminQuery) {
    $adminQuery->bind_param("i", $_SESSION['admin_id']);
    $adminQuery->execute();
    $adminResult = $adminQuery->get_result();
    if ($adminRow = $adminResult->fetch_assoc()) {
        $adminName = !empty($adminRow['name']) ? $adminRow['name'] : $adminRow['email'];
    }
    $adminQuery->close();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - Smart Chrism Shop</title>
    <link rel="stylesheet" href="style.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body class="admin-body">
    <div class="sidebar">
        <h2>Smart Chrism</h2>
        <div style="padding: 10px; color: #666; font-size: 12px; border-bottom: 1px solid #eee;">
            <strong><?= htmlspecialchars($adminName, ENT_QUOTES, 'UTF-8') ?></strong>
        </div>
        <ul>
            <li><a href="dashboard.php" class="<?= $current == 'dashboard.php' ? 'active' : '' ?>">📊 Dashboard</a></li>
            <li><a href="add_product.php" class="<?= $current == 'add_product.php' ? 'active' : '' ?>">➕ Add Product</a></li>
            <li><a href="products.php" class="<?= $current == 'products.php' ? 'active' : '' ?>">📦 Manage Products</a></li>
            <li><a href="orders.php" class="<?= $current == 'orders.php' ? 'active' : '' ?>">🛒 Orders <?php if ($pendingOrders > 0): ?><span style="background: #ff6b6b; color: white; padding: 2px 6px; border-radius: 10px; font-size: 10px; margin-left: 5px;"><?= $pendingOrders ?></span><?php endif; ?></a></li>
            <li><a href="contact_messages.php" class="<?= $current == 'contact_messages.php' ? 'active' : '' ?>">📧 Messages <?php if ($newMessages > 0): ?><span style="background: #4ecdc4; color: white; padding: 2px 6px; border-radius: 10px; font-size: 10px; margin-left: 5px;"><?= $newMessages ?></span><?php endif; ?></a></li>
            <li><a href="analytics.php" class="<?= $current == 'analytics.php' ? 'active' : '' ?>">📈 Analytics</a></li>
            <li><a href="setup_mpesa.php" class="<?= $current == 'setup_mpesa.php' ? 'active' : '' ?>">⚙️ M-Pesa Setup</a></li>
            <li><a href="logout.php">🚪 Logout</a></li>
        </ul>
    </div>

    <div class="content">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
            <h1>Dashboard</h1>
            <div style="display: flex; gap: 10px;">
                <a href="add_product.php" class="btn" style="background: #28a745;">➕ Add Product</a>
                <a href="orders.php" class="btn" style="background: #007bff;">🛒 View Orders</a>
            </div>
        </div>
        
        <div class="cards">
            <div class="card">
                <h3>Total Products</h3>
                <p><?= number_format($products) ?></p>
            </div>
            <div class="card">
                <h3>Total Orders</h3>
                <p><?= number_format($orders) ?></p>
            </div>
            <div class="card">
                <h3>Total Revenue</h3>
                <p>KSh <?= number_format($income, 2) ?></p>
            </div>
            <div class="card">
                <h3>Recent Orders (7 days)</h3>
                <p><?= number_format($recentOrders) ?></p>
            </div>
            <?php if ($newMessages > 0): ?>
            <div class="card">
                <h3>New Messages</h3>
                <p><?= number_format($newMessages) ?></p>
            </div>
            <?php endif; ?>
        </div>

        <div class="chart-container">
            <h2>Sales (Last 7 Days)</h2>
            <canvas id="salesChart"></canvas>
        </div>

        <div class="chart-container">
            <h2>Order Status Breakdown</h2>
            <canvas id="statusChart"></canvas>
        </div>

        <div class="chart-container">
            <h2>Business Summary</h2>
            <canvas id="summaryChart"></canvas>
        </div>

        <div class="chart-container">
            <h2>Recent Orders 
                <a href="orders.php" style="font-size: 12px; color: #007bff; text-decoration: none; margin-left: 10px;">View All →</a>
            </h2>
            <?php if (!empty($recentOrdersList)): ?>
                <table style="width: 100%; border-collapse: collapse; margin-top: 15px;">
                    <thead>
                        <tr style="background: #f8f9fa; border-bottom: 2px solid #dee2e6;">
                            <th style="padding: 12px; text-align: left;">Order ID</th>
                            <th style="padding: 12px; text-align: left;">Customer</th>
                            <th style="padding: 12px; text-align: left;">Phone</th>
                            <th style="padding: 12px; text-align: right;">Amount</th>
                            <th style="padding: 12px; text-align: center;">Status</th>
                            <th style="padding: 12px; text-align: left;">Date</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recentOrdersList as $order): 
                            $statusClass = '';
                            $statusText = ucfirst($order['status']);
                            switch(strtolower($order['status'])) {
                                case 'pending':
                                    $statusClass = 'background: #ffc107; color: #000;';
                                    break;
                                case 'paid':
                                    $statusClass = 'background: #28a745; color: #fff;';
                                    break;
                                case 'shipped':
                                    $statusClass = 'background: #17a2b8; color: #fff;';
                                    break;
                                case 'cancelled':
                                    $statusClass = 'background: #dc3545; color: #fff;';
                                    break;
                                default:
                                    $statusClass = 'background: #6c757d; color: #fff;';
                            }
                        ?>
                        <tr style="border-bottom: 1px solid #dee2e6;">
                            <td style="padding: 12px;">#<?= htmlspecialchars($order['id'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td style="padding: 12px;">
                                <strong><?= htmlspecialchars($order['customer_name'], ENT_QUOTES, 'UTF-8') ?></strong><br>
                                <small style="color: #666;"><?= htmlspecialchars($order['customer_email'], ENT_QUOTES, 'UTF-8') ?></small>
                            </td>
                            <td style="padding: 12px;"><?= htmlspecialchars($order['customer_phone'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td style="padding: 12px; text-align: right;"><strong>KSh <?= number_format($order['total_amount'], 2) ?></strong></td>
                            <td style="padding: 12px; text-align: center;">
                                <span style="padding: 4px 12px; border-radius: 12px; font-size: 11px; font-weight: bold; <?= $statusClass ?>">
                                    <?= $statusText ?>
                                </span>
                            </td>
                            <td style="padding: 12px;"><?= date('M j, Y H:i', strtotime($order['created_at'])) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p style="text-align: center; padding: 40px; color: #666;">No orders yet.</p>
            <?php endif; ?>
        </div>

        <div class="chart-container">
            <h2>Quick Analytics 
                <a href="analytics.php" class="btn" style="font-size:12px;padding:6px 12px;margin-left:10px;text-decoration:none;display:inline-block" title="View detailed analytics">
                    📈 View Full Analytics →
                </a>
                <button id="refreshSummary" class="btn ghost" style="font-size:12px;padding:4px 8px;margin-left:10px" title="Refresh data">
                    🔄 Refresh
                </button>
            </h2>
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px; margin-top: 16px;">
                <div style="background: var(--bg); padding: 16px; border-radius: 8px; border-left: 4px solid var(--success);">
                    <div style="font-size: 12px; color: var(--muted); text-transform: uppercase; margin-bottom: 8px;">Avg Order Value</div>
                    <div style="font-size: 24px; font-weight: 700; color: var(--success);">
                        KSh <?= $orders > 0 ? number_format($income / max($paidOrders + $shippedOrders, 1), 2) : '0.00' ?>
                    </div>
                </div>
                <div style="background: var(--bg); padding: 16px; border-radius: 8px; border-left: 4px solid var(--info);">
                    <div style="font-size: 12px; color: var(--muted); text-transform: uppercase; margin-bottom: 8px;">Conversion Rate</div>
                    <div style="font-size: 24px; font-weight: 700; color: var(--info);">
                        <?= $orders > 0 ? number_format((($paidOrders + $shippedOrders) / $orders) * 100, 1) : '0' ?>%
                    </div>
                </div>
                <div style="background: var(--bg); padding: 16px; border-radius: 8px; border-left: 4px solid var(--warning);">
                    <div style="font-size: 12px; color: var(--muted); text-transform: uppercase; margin-bottom: 8px;">Pending Rate</div>
                    <div style="font-size: 24px; font-weight: 700; color: var(--warning);">
                        <?= $orders > 0 ? number_format(($pendingOrders / $orders) * 100, 1) : '0' ?>%
                    </div>
                </div>
            </div>
        </div>

        <div class="chart-container">
            <h2>Records Summary 
                <button id="refreshSummary" class="btn ghost" style="font-size:12px;padding:4px 8px;margin-left:10px" title="Refresh data">
                    🔄 Refresh
                </button>
            </h2>
            <table class="records-summary" id="recordsSummaryTable">
                <thead>
                    <tr>
                        <th>Record Type</th>
                        <th>Total</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td><strong>Admins</strong></td>
                        <td id="stat-admins"><?= number_format($admins) ?></td>
                    </tr>
                    <tr>
                        <td><strong>Customers (Users)</strong></td>
                        <td id="stat-users"><?= number_format($users) ?></td>
                    </tr>
                    <tr>
                        <td><strong>Products</strong></td>
                        <td id="stat-products"><?= number_format($products) ?></td>
                    </tr>
                    <tr>
                        <td><strong>Total Orders</strong></td>
                        <td id="stat-orders"><?= number_format($orders) ?></td>
                    </tr>
                    <tr>
                        <td>&nbsp;&nbsp;Pending Orders</td>
                        <td id="stat-pending"><?= number_format($pendingOrders) ?></td>
                    </tr>
                    <tr>
                        <td>&nbsp;&nbsp;Paid Orders</td>
                        <td id="stat-paid"><?= number_format($paidOrders) ?></td>
                    </tr>
                    <tr>
                        <td>&nbsp;&nbsp;Shipped Orders</td>
                        <td id="stat-shipped"><?= number_format($shippedOrders) ?></td>
                    </tr>
                    <tr>
                        <td>&nbsp;&nbsp;Cancelled Orders</td>
                        <td id="stat-cancelled"><?= number_format($cancelledOrders) ?></td>
                    </tr>
                    <tr>
                        <td><strong>Contact Messages (New)</strong></td>
                        <td id="stat-new-messages"><?= number_format($newMessages) ?></td>
                    </tr>
                    <tr>
                        <td><strong>Contact Messages (All)</strong></td>
                        <td id="stat-total-messages"><?= number_format($totalMessages) ?></td>
                    </tr>
                    <tr style="background-color:#f0f8ff;font-weight:bold">
                        <td><strong>Total Revenue (KSh)</strong></td>
                        <td id="stat-revenue"><?= number_format($income, 2) ?></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <script>
        // Sales Chart
        const salesCtx = document.getElementById('salesChart');
        if (salesCtx) {
            new Chart(salesCtx, {
                type: 'line',
                data: {
                    labels: <?= json_encode($salesLabels) ?>,
                    datasets: [{
                        label: 'Sales (KSh)',
                        data: <?= json_encode($salesData) ?>,
                        borderColor: '#007BFF',
                        backgroundColor: 'rgba(0, 123, 255, 0.1)',
                        tension: 0.4,
                        fill: true
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: true,
                    scales: {
                        y: {
                            beginAtZero: true
                        }
                    }
                }
            });
        }

        // Order Status Chart
        const statusCtx = document.getElementById('statusChart');
        if (statusCtx) {
            new Chart(statusCtx, {
                type: 'doughnut',
                data: {
                    labels: ['Pending', 'Paid', 'Shipped', 'Cancelled'],
                    datasets: [{
                        data: [
                            <?= intval($pendingOrders) ?>,
                            <?= intval($paidOrders) ?>,
                            <?= intval($shippedOrders) ?>,
                            <?= intval($cancelledOrders) ?>
                        ],
                        backgroundColor: ['#ffc107', '#28a745', '#17a2b8', '#dc3545']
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

        // Summary Chart
        const summaryCtx = document.getElementById('summaryChart');
        if (summaryCtx) {
            // Normalize data for chart (income might be much larger than products/orders)
            const productsCount = <?= intval($products) ?>;
            const ordersCount = <?= intval($orders) ?>;
            const incomeValue = <?= floatval($income) ?>;
            
            new Chart(summaryCtx, {
                type: 'bar',
                data: {
                    labels: ['Products', 'Orders', 'Revenue (KSh)'],
                    datasets: [{
                        label: 'Business Summary',
                        data: [productsCount, ordersCount, incomeValue],
                        backgroundColor: ['#007BFF', '#17A2B8', '#28A745']
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: true,
                    scales: {
                        y: {
                            beginAtZero: true
                        }
                    },
                    plugins: {
                        legend: {
                            display: false
                        }
                    }
                }
            });
        }

        // Auto-refresh summary every 30 seconds
        let refreshInterval = null;
        
        async function refreshSummary() {
            try {
                const response = await fetch('dashboard_stats.php', {
                    credentials: 'include'
                });
                if (response.ok) {
                    const data = await response.json();
                    if (data.ok) {
                        // Update all statistics
                        document.getElementById('stat-admins').textContent = data.admins.toLocaleString();
                        document.getElementById('stat-users').textContent = data.users.toLocaleString();
                        document.getElementById('stat-products').textContent = data.products.toLocaleString();
                        document.getElementById('stat-orders').textContent = data.orders.toLocaleString();
                        document.getElementById('stat-pending').textContent = data.pendingOrders.toLocaleString();
                        document.getElementById('stat-paid').textContent = data.paidOrders.toLocaleString();
                        document.getElementById('stat-shipped').textContent = data.shippedOrders.toLocaleString();
                        document.getElementById('stat-cancelled').textContent = data.cancelledOrders.toLocaleString();
                        document.getElementById('stat-new-messages').textContent = data.newMessages.toLocaleString();
                        document.getElementById('stat-total-messages').textContent = data.totalMessages.toLocaleString();
                        document.getElementById('stat-revenue').textContent = parseFloat(data.revenue).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});
                        
                        // Update cards
                        document.querySelector('.card:nth-child(1) p').textContent = data.products.toLocaleString();
                        document.querySelector('.card:nth-child(2) p').textContent = data.orders.toLocaleString();
                        document.querySelector('.card:nth-child(3) p').textContent = 'KSh ' + parseFloat(data.revenue).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});
                        document.querySelector('.card:nth-child(4) p').textContent = data.recentOrders.toLocaleString();
                    }
                }
            } catch (err) {
                console.error('Failed to refresh summary:', err);
            }
        }

        // Manual refresh button
        document.getElementById('refreshSummary').addEventListener('click', () => {
            const btn = document.getElementById('refreshSummary');
            btn.textContent = '⏳ Refreshing...';
            btn.disabled = true;
            refreshSummary().then(() => {
                btn.textContent = '🔄 Refresh';
                btn.disabled = false;
            });
        });

        // Auto-refresh every 30 seconds
        refreshInterval = setInterval(refreshSummary, 30000);
        
        // Cleanup on page unload
        window.addEventListener('beforeunload', () => {
            if (refreshInterval) {
                clearInterval(refreshInterval);
            }
        });
    </script>
</body>
</html>
