<?php
require_once("config.php");
session_start();

// Ensure admin is logged in
if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit();
}

$current = basename($_SERVER['PHP_SELF']);

// Ensure contact_messages table exists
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

// Handle status update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_status'])) {
    $messageId = intval($_POST['message_id'] ?? 0);
    $newStatus = trim($_POST['status'] ?? '');
    
    if ($messageId > 0 && in_array($newStatus, ['new', 'read', 'replied'])) {
        $updateStmt = $conn->prepare("UPDATE contact_messages SET status = ? WHERE id = ?");
        if ($updateStmt) {
            $updateStmt->bind_param("si", $newStatus, $messageId);
            $updateStmt->execute();
            $updateStmt->close();
            header("Location: contact_messages.php?updated=1");
            exit();
        }
    }
}

// Get all messages
$messages = [];
$messagesQuery = $conn->query("SELECT * FROM contact_messages ORDER BY created_at DESC");
if ($messagesQuery) {
    while ($row = $messagesQuery->fetch_assoc()) {
        $messages[] = $row;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Contact Messages - Smart Chrism Shop</title>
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
        <h1>Contact Messages</h1>
        
        <?php if (isset($_GET['updated'])): ?>
            <div class="message success">Message status updated successfully!</div>
        <?php endif; ?>
        
        <?php if (!empty($messages)): ?>
            <table style="width: 100%; border-collapse: collapse; margin-top: 20px;">
                <thead>
                    <tr style="background: #f8f9fa; border-bottom: 2px solid #dee2e6;">
                        <th style="padding: 12px; text-align: left;">ID</th>
                        <th style="padding: 12px; text-align: left;">Name</th>
                        <th style="padding: 12px; text-align: left;">Email</th>
                        <th style="padding: 12px; text-align: left;">Message</th>
                        <th style="padding: 12px; text-align: center;">Status</th>
                        <th style="padding: 12px; text-align: left;">Date</th>
                        <th style="padding: 12px; text-align: center;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($messages as $msg): 
                        $statusClass = '';
                        switch(strtolower($msg['status'])) {
                            case 'new':
                                $statusClass = 'background: #4ecdc4; color: #fff;';
                                break;
                            case 'read':
                                $statusClass = 'background: #17a2b8; color: #fff;';
                                break;
                            case 'replied':
                                $statusClass = 'background: #28a745; color: #fff;';
                                break;
                        }
                    ?>
                    <tr style="border-bottom: 1px solid #dee2e6;">
                        <td style="padding: 12px;">#<?= htmlspecialchars($msg['id'], ENT_QUOTES, 'UTF-8') ?></td>
                        <td style="padding: 12px;"><strong><?= htmlspecialchars($msg['name'], ENT_QUOTES, 'UTF-8') ?></strong></td>
                        <td style="padding: 12px;"><a href="mailto:<?= htmlspecialchars($msg['email'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($msg['email'], ENT_QUOTES, 'UTF-8') ?></a></td>
                        <td style="padding: 12px; max-width: 400px;">
                            <div style="max-height: 100px; overflow-y: auto;">
                                <?= nl2br(htmlspecialchars($msg['message'], ENT_QUOTES, 'UTF-8')) ?>
                            </div>
                        </td>
                        <td style="padding: 12px; text-align: center;">
                            <span style="padding: 4px 12px; border-radius: 12px; font-size: 11px; font-weight: bold; <?= $statusClass ?>">
                                <?= ucfirst($msg['status']) ?>
                            </span>
                        </td>
                        <td style="padding: 12px;"><?= date('M j, Y H:i', strtotime($msg['created_at'])) ?></td>
                        <td style="padding: 12px; text-align: center;">
                            <form method="POST" style="display: inline-block;">
                                <input type="hidden" name="message_id" value="<?= $msg['id'] ?>">
                                <select name="status" onchange="this.form.submit()" style="padding: 4px 8px; border: 1px solid #ddd; border-radius: 4px;">
                                    <option value="new" <?= $msg['status'] == 'new' ? 'selected' : '' ?>>New</option>
                                    <option value="read" <?= $msg['status'] == 'read' ? 'selected' : '' ?>>Read</option>
                                    <option value="replied" <?= $msg['status'] == 'replied' ? 'selected' : '' ?>>Replied</option>
                                </select>
                                <input type="hidden" name="update_status" value="1">
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?>
            <p style="text-align: center; padding: 40px; color: #666;">No messages found.</p>
        <?php endif; ?>
    </div>
</body>
</html>

