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

$current = basename($_SERVER['PHP_SELF']);
$msg = "";
$msgType = "";
$name = "";
$price = "";
$cat = "";
$desc = "";

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Sanitize and validate input
    $name = trim($_POST['name'] ?? '');
    $price = filter_var($_POST['price'] ?? 0, FILTER_VALIDATE_FLOAT);
    $cat = trim($_POST['category'] ?? '');
    $desc = trim($_POST['description'] ?? '');

    // Validate inputs
    if (empty($name)) {
        $msg = "Product name is required.";
        $msgType = "error";
    } elseif ($price === false || $price <= 0) {
        $msg = "Please enter a valid price.";
        $msgType = "error";
    } elseif (!isset($_FILES['image']) || $_FILES['image']['error'] !== UPLOAD_ERR_OK) {
        $msg = "Please select a valid image file.";
        $msgType = "error";
    } else {
        // Validate file upload
        $allowedTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif', 'image/webp'];
        $fileType = $_FILES['image']['type'];
        $fileSize = $_FILES['image']['size'];
        $maxSize = 5 * 1024 * 1024; // 5MB

        if (!in_array($fileType, $allowedTypes)) {
            $msg = "Invalid file type. Please upload an image (JPEG, PNG, GIF, or WebP).";
            $msgType = "error";
        } elseif ($fileSize > $maxSize) {
            $msg = "File size too large. Maximum size is 5MB.";
            $msgType = "error";
        } else {
            // Generate unique filename
            $extension = pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION);
            $filename = uniqid('product_', true) . '.' . $extension;

            // Store images in the root directory so they are accessible online
            // Physical path on server
            $uploadDir = __DIR__ . '/';

            // Full filesystem path and relative web path
            $imagePath   = $uploadDir . $filename;
            $relativePath = $filename;

            // Move uploaded file
            if (move_uploaded_file($_FILES['image']['tmp_name'], $imagePath)) {
                // Use prepared statement to prevent SQL injection
                $stmt = $conn->prepare("INSERT INTO products (name, price, category, description, image) VALUES (?, ?, ?, ?, ?)");
                
                if ($stmt) {
                    $stmt->bind_param("sdsss", $name, $price, $cat, $desc, $relativePath);
                    
                    if ($stmt->execute()) {
                        $productId = $conn->insert_id;
                        $msg = "Product added successfully!";
                        $msgType = "success";
                        // Clear form data
                        $name = $price = $cat = $desc = "";
                        
                        // Redirect to products page after 2 seconds to see the new product
                        header("Refresh: 2; url=products.php");
                    } else {
                        $msg = "Error adding product: " . $stmt->error;
                        $msgType = "error";
                        // Remove uploaded file if database insert failed
                        if (file_exists($imagePath)) {
                            unlink($imagePath);
                        }
                    }
                    $stmt->close();
                } else {
                    $msg = "Database error: " . $conn->error;
                    $msgType = "error";
                    // Remove uploaded file if database prepare failed
                    if (file_exists($imagePath)) {
                        unlink($imagePath);
                    }
                }
            } else {
                $msg = "Error uploading file. Please try again.";
                $msgType = "error";
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Add Product - Smart Chrism Shop</title>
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
        <h1>Add Product</h1>
        <?php if ($msg): ?>
            <p class="<?= $msgType ?>"><?= htmlspecialchars($msg) ?></p>
        <?php endif; ?>
        <form method="POST" enctype="multipart/form-data">
            <input type="text" name="name" placeholder="Product Name" value="<?= htmlspecialchars($name) ?>" required>
            <input type="number" name="price" step="0.01" min="0" placeholder="Price" value="<?= htmlspecialchars($price) ?>" required>
            <input type="text" name="category" placeholder="Category" value="<?= htmlspecialchars($cat) ?>">
            <textarea name="description" placeholder="Description"><?= htmlspecialchars($desc) ?></textarea>
            <input type="file" name="image" accept="image/jpeg,image/jpg,image/png,image/gif,image/webp" required>
            <button class="btn" type="submit">Save</button>
        </form>
    </div>
</body>
</html>

