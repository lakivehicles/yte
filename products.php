<?php
require_once("config.php");
session_start();
if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit();
}

// Ensure products table exists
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

$products = $conn->query("SELECT * FROM products ORDER BY id DESC");
if (!$products) {
    error_log("Failed to fetch products: " . $conn->error);
    $products = false; // Will be handled in the while loop
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Products - Smart Chrism Shop</title>
  <link rel="stylesheet" href="style.css">
</head>
<body class="admin-body">
  <div class="sidebar">
      <h2>Smart Chrism</h2>
      <ul>
          <li><a href="dashboard.php" class="<?= basename($_SERVER['PHP_SELF']) == 'dashboard.php' ? 'active' : '' ?>">📊 Dashboard</a></li>
          <li><a href="add_product.php" class="<?= basename($_SERVER['PHP_SELF']) == 'add_product.php' ? 'active' : '' ?>">➕ Add Product</a></li>
          <li><a href="products.php" class="<?= basename($_SERVER['PHP_SELF']) == 'products.php' ? 'active' : '' ?>">📦 Manage Products</a></li>
          <li><a href="orders.php" class="<?= basename($_SERVER['PHP_SELF']) == 'orders.php' ? 'active' : '' ?>">🛒 Orders</a></li>
          <li><a href="contact_messages.php" class="<?= basename($_SERVER['PHP_SELF']) == 'contact_messages.php' ? 'active' : '' ?>">📧 Messages</a></li>
          <li><a href="analytics.php" class="<?= basename($_SERVER['PHP_SELF']) == 'analytics.php' ? 'active' : '' ?>">📈 Analytics</a></li>
          <li><a href="setup_mpesa.php" class="<?= basename($_SERVER['PHP_SELF']) == 'setup_mpesa.php' ? 'active' : '' ?>">⚙️ M-Pesa Setup</a></li>
          <li><a href="logout.php">🚪 Logout</a></li>
      </ul>
  </div>

  <div class="content">
    <h1>Products</h1>
    <a href="add_product.php" class="btn">Add Product</a>
    <table>
      <tr><th>ID</th><th>Image</th><th>Name</th><th>Price</th><th>Category</th><th>Action</th></tr>
      <?php if ($products): ?>
        <?php while($p = $products->fetch_assoc()): ?>
      <tr>
        <td><?php echo (int)$p['id']; ?></td>
        <td>
          <?php
            $img = $p['image'] ?? '';
            // If full URL already stored, use it as-is; otherwise prefix with "./"
            $imgSrc = (strpos($img, 'http://') === 0 || strpos($img, 'https://') === 0)
              ? $img
              : './' . ltrim($img, '/');
          ?>
          <?php if ($img): ?>
            <img src="<?php echo htmlspecialchars($imgSrc, ENT_QUOTES, 'UTF-8'); ?>" width="50" alt="Product image">
          <?php else: ?>
            <span>No image</span>
          <?php endif; ?>
        </td>
        <td><?php echo htmlspecialchars($p['name'], ENT_QUOTES, 'UTF-8'); ?></td>
        <td>KSh <?php echo number_format($p['price'],2); ?></td>
        <td><?php echo htmlspecialchars($p['category'], ENT_QUOTES, 'UTF-8'); ?></td>
        <td>
          <a href="edit_product.php?id=<?php echo (int)$p['id']; ?>" class="btn" style="padding: 6px 12px; font-size: 12px; text-decoration: none; display: inline-block; margin-right: 8px;">✏️ Edit</a>
          <a href="delete.php?id=<?php echo (int)$p['id']; ?>" class="btn btn-danger" style="padding: 6px 12px; font-size: 12px; text-decoration: none; display: inline-block;" onclick="return confirm('Are you sure you want to delete this product?');">🗑️ Delete</a>
        </td>
      </tr>
        <?php endwhile; ?>
      <?php else: ?>
        <tr><td colspan="6" style="text-align:center;padding:20px">No products found or database error.</td></tr>
      <?php endif; ?>
    </table>
  </div>
</body>
</html>
