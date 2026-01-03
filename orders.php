<?php
require_once("config.php");
session_start();

// Ensure admin is logged in
if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit();
}

$current = basename($_SERVER['PHP_SELF']);

// Ensure orders table exists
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

// Get all orders
$orders = [];
$ordersQuery = $conn->query("SELECT * FROM orders ORDER BY created_at DESC");
if ($ordersQuery) {
    while ($row = $ordersQuery->fetch_assoc()) {
        $orders[] = $row;
    }
}

// Handle status update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_status'])) {
    $orderId = intval($_POST['order_id'] ?? 0);
    $newStatus = trim($_POST['status'] ?? '');
    
    if ($orderId > 0 && in_array($newStatus, ['pending', 'paid', 'shipped', 'cancelled'])) {
        $updateStmt = $conn->prepare("UPDATE orders SET status = ? WHERE id = ?");
        if ($updateStmt) {
            $updateStmt->bind_param("si", $newStatus, $orderId);
            if ($updateStmt->execute()) {
                header("Location: orders.php?updated=1");
                exit();
            }
            $updateStmt->close();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Orders - Smart Chrism Shop</title>
    <link rel="stylesheet" href="style.css">
</head>
<body class="admin-body">
    <div class="sidebar">
        <h2>Smart Chrism</h2>
        <ul>
            <li><a href="dashboard.php" class="<?= $current == 'dashboard.php' ? 'active' : '' ?>">📊 Dashboard</a></li>
            <li><a href="add_product.php" class="<?= $current == 'add_product.php' ? 'active' : '' ?>">➕ Add Product</a></li>
            <li><a href="products.php" class="<?= $current == 'products.php' ? 'active' : '' ?>">📦 Manage Products</a></li>
            <li><a href="orders.php" class="<?= $current == 'orders.php' ? 'active' : '' ?>">🛒 Orders</a></li>
            <li><a href="contact_messages.php" class="<?= $current == 'contact_messages.php' ? 'active' : '' ?>">📧 Messages</a></li>
            <li><a href="analytics.php" class="<?= $current == 'analytics.php' ? 'active' : '' ?>">📈 Analytics</a></li>
            <li><a href="setup_mpesa.php" class="<?= $current == 'setup_mpesa.php' ? 'active' : '' ?>">⚙️ M-Pesa Setup</a></li>
            <li><a href="logout.php">🚪 Logout</a></li>
        </ul>
    </div>

    <div class="content">
        <h1>Orders Management</h1>
        
        <?php if (isset($_GET['updated'])): ?>
            <div class="message success">Order status updated successfully!</div>
        <?php endif; ?>
        
        <?php if (!empty($orders)): ?>
            <table style="width: 100%; border-collapse: collapse; margin-top: 20px;">
                <thead>
                    <tr style="background: #f8f9fa; border-bottom: 2px solid #dee2e6;">
                        <th style="padding: 12px; text-align: left;">Order ID</th>
                        <th style="padding: 12px; text-align: left;">Customer</th>
                        <th style="padding: 12px; text-align: left;">Contact</th>
                        <th style="padding: 12px; text-align: left;">Address</th>
                        <th style="padding: 12px; text-align: right;">Amount</th>
                        <th style="padding: 12px; text-align: center;">Status</th>
                        <th style="padding: 12px; text-align: left;">M-Pesa Code</th>
                        <th style="padding: 12px; text-align: left;">Date</th>
                        <th style="padding: 12px; text-align: center;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($orders as $order): 
                        $statusClass = '';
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
                        }
                    ?>
                    <tr style="border-bottom: 1px solid #dee2e6;">
                        <td style="padding: 12px;">#<?= htmlspecialchars($order['id'], ENT_QUOTES, 'UTF-8') ?></td>
                        <td style="padding: 12px;">
                            <strong><?= htmlspecialchars($order['customer_name'], ENT_QUOTES, 'UTF-8') ?></strong><br>
                            <small style="color: #666;"><?= htmlspecialchars($order['customer_email'], ENT_QUOTES, 'UTF-8') ?></small>
                        </td>
                        <td style="padding: 12px;"><?= htmlspecialchars($order['customer_phone'], ENT_QUOTES, 'UTF-8') ?></td>
                        <td style="padding: 12px;">
                            <?= htmlspecialchars($order['shipping_addr'], ENT_QUOTES, 'UTF-8') ?>
                            <?php if (!empty($order['county']) || !empty($order['division'])): ?>
                                <br><small style="color: #666;">
                                    <?= htmlspecialchars($order['division'] ?? '', ENT_QUOTES, 'UTF-8') ?>
                                    <?php if (!empty($order['division']) && !empty($order['county'])): ?>, <?php endif; ?>
                                    <?= htmlspecialchars($order['county'] ?? '', ENT_QUOTES, 'UTF-8') ?>
                                </small>
                            <?php endif; ?>
                        </td>
                        <td style="padding: 12px; text-align: right;"><strong>KSh <?= number_format($order['total_amount'], 2) ?></strong></td>
                        <td style="padding: 12px; text-align: center;">
                            <span style="padding: 4px 12px; border-radius: 12px; font-size: 11px; font-weight: bold; <?= $statusClass ?>">
                                <?= ucfirst($order['status']) ?>
                            </span>
                        </td>
                        <td style="padding: 12px;">
                            <?php if (!empty($order['mpesa_code'])): ?>
                                <code style="background: #f0f0f0; padding: 4px 8px; border-radius: 4px;"><?= htmlspecialchars($order['mpesa_code'], ENT_QUOTES, 'UTF-8') ?></code>
                            <?php else: ?>
                                <span style="color: #999;">-</span>
                            <?php endif; ?>
                        </td>
                        <td style="padding: 12px;"><?= date('M j, Y H:i', strtotime($order['created_at'])) ?></td>
                        <td style="padding: 12px; text-align: center;">
                            <form method="POST" style="display: inline-block;">
                                <input type="hidden" name="order_id" value="<?= $order['id'] ?>">
                                <select name="status" onchange="this.form.submit()" style="padding: 4px 8px; border: 1px solid #ddd; border-radius: 4px;">
                                    <option value="pending" <?= $order['status'] == 'pending' ? 'selected' : '' ?>>Pending</option>
                                    <option value="paid" <?= $order['status'] == 'paid' ? 'selected' : '' ?>>Paid</option>
                                    <option value="shipped" <?= $order['status'] == 'shipped' ? 'selected' : '' ?>>Shipped</option>
                                    <option value="cancelled" <?= $order['status'] == 'cancelled' ? 'selected' : '' ?>>Cancelled</option>
                                </select>
                                <input type="hidden" name="update_status" value="1">
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?>
            <p style="text-align: center; padding: 40px; color: #666;">No orders found.</p>
        <?php endif; ?>
    </div>
</body>
</html>

