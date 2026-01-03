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
$product = null;

// Get product ID
$productId = isset($_GET['id']) ? intval($_GET['id']) : 0;

if ($productId <= 0) {
    $_SESSION['error'] = "Invalid product ID.";
    header("Location: products.php");
    exit();
}

// Fetch product data
$stmt = $conn->prepare("SELECT * FROM products WHERE id = ? LIMIT 1");
if (!$stmt) {
    $_SESSION['error'] = "Database error. Please try again.";
    header("Location: products.php");
    exit();
}

$stmt->bind_param("i", $productId);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    $stmt->close();
    $_SESSION['error'] = "Product not found.";
    header("Location: products.php");
    exit();
}

$product = $result->fetch_assoc();
$stmt->close();

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Sanitize and validate input
    $name = trim($_POST['name'] ?? '');
    $price = filter_var($_POST['price'] ?? 0, FILTER_VALIDATE_FLOAT);
    $cat = trim($_POST['category'] ?? '');
    $desc = trim($_POST['description'] ?? '');
    $currentImage = $product['image'] ?? '';
    $newImage = $currentImage; // Default to current image

    // Validation
    if (empty($name)) {
        $msg = "Product name is required.";
        $msgType = "error";
    } elseif ($price === false || $price <= 0) {
        $msg = "Please enter a valid price.";
        $msgType = "error";
    } else {
        // Handle image upload if new file is provided
        if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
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

                // Store images in the root directory
                $uploadDir = __DIR__ . '/';
                $imagePath = $uploadDir . $filename;
                $relativePath = $filename;

                // Move uploaded file
                if (move_uploaded_file($_FILES['image']['tmp_name'], $imagePath)) {
                    // Delete old image if it exists and is different
                    if (!empty($currentImage) && $currentImage !== $relativePath) {
                        $oldImagePath = __DIR__ . '/' . ltrim($currentImage, '/');
                        if (file_exists($oldImagePath) && is_file($oldImagePath)) {
                            @unlink($oldImagePath);
                        }
                    }
                    $newImage = $relativePath;
                } else {
                    $msg = "Error uploading file. Please try again.";
                    $msgType = "error";
                }
            }
        }

        // Update product if no errors
        if ($msgType !== "error") {
            $updateStmt = $conn->prepare("UPDATE products SET name = ?, price = ?, category = ?, description = ?, image = ? WHERE id = ?");
            
            if ($updateStmt) {
                $updateStmt->bind_param("sdsssi", $name, $price, $cat, $desc, $newImage, $productId);
                
                if ($updateStmt->execute()) {
                    $msg = "Product updated successfully!";
                    $msgType = "success";
                    
                    // Refresh product data
                    $product['name'] = $name;
                    $product['price'] = $price;
                    $product['category'] = $cat;
                    $product['description'] = $desc;
                    $product['image'] = $newImage;
                    
                    // Redirect after 2 seconds
                    header("Refresh: 2; url=products.php");
                } else {
                    $msg = "Error updating product: " . $updateStmt->error;
                    $msgType = "error";
                }
                $updateStmt->close();
            } else {
                $msg = "Database error: " . $conn->error;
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
    <title>Edit Product - Smart Chrism Shop</title>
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
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
            <h1>Edit Product</h1>
            <a href="products.php" class="btn ghost">← Back to Products</a>
        </div>
        
        <?php if ($msg): ?>
            <div class="message <?= htmlspecialchars($msgType, ENT_QUOTES, 'UTF-8') ?>">
                <?= htmlspecialchars($msg, ENT_QUOTES, 'UTF-8') ?>
                <?php if ($msgType === 'success'): ?>
                    <br><small>Redirecting to products page...</small>
                <?php endif; ?>
            </div>
        <?php endif; ?>
        
        <?php if ($product): ?>
            <form method="POST" enctype="multipart/form-data" class="form-group">
                <div class="form-group">
                    <label for="name">Product Name *</label>
                    <input 
                        type="text" 
                        id="name"
                        name="name" 
                        placeholder="Enter product name" 
                        value="<?= htmlspecialchars($product['name'], ENT_QUOTES, 'UTF-8') ?>" 
                        required
                    >
                </div>
                
                <div class="form-group">
                    <label for="price">Price (KSh) *</label>
                    <input 
                        type="number" 
                        id="price"
                        name="price" 
                        step="0.01" 
                        min="0" 
                        placeholder="Enter price" 
                        value="<?= htmlspecialchars($product['price'], ENT_QUOTES, 'UTF-8') ?>" 
                        required
                    >
                </div>
                
                <div class="form-group">
                    <label for="category">Category</label>
                    <input 
                        type="text" 
                        id="category"
                        name="category" 
                        placeholder="Enter category (optional)" 
                        value="<?= htmlspecialchars($product['category'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                    >
                </div>
                
                <div class="form-group">
                    <label for="description">Description</label>
                    <textarea 
                        id="description"
                        name="description" 
                        rows="4" 
                        placeholder="Enter product description (optional)"
                    ><?= htmlspecialchars($product['description'] ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>
                </div>
                
                <div class="form-group">
                    <label for="image">Product Image</label>
                    <?php if (!empty($product['image'])): 
                        $imgSrc = (strpos($product['image'], 'http://') === 0 || strpos($product['image'], 'https://') === 0)
                            ? $product['image']
                            : './' . ltrim($product['image'], '/');
                    ?>
                        <div style="margin-bottom: 12px;">
                            <p style="font-size: 13px; color: var(--muted); margin-bottom: 8px;">Current Image:</p>
                            <img 
                                src="<?= htmlspecialchars($imgSrc, ENT_QUOTES, 'UTF-8') ?>" 
                                alt="Current product image" 
                                style="max-width: 200px; max-height: 200px; border-radius: 8px; border: 1px solid var(--border);"
                                onerror="this.style.display='none'"
                            >
                        </div>
                    <?php endif; ?>
                    <input 
                        type="file" 
                        id="image"
                        name="image" 
                        accept="image/jpeg,image/jpg,image/png,image/gif,image/webp"
                    >
                    <small style="display: block; margin-top: 6px; color: var(--muted); font-size: 12px;">
                        Leave empty to keep current image. Upload new image to replace.
                    </small>
                </div>
                
                <div style="display: flex; gap: 12px; margin-top: 24px;">
                    <button type="submit" class="btn btn-primary">💾 Update Product</button>
                    <a href="products.php" class="btn ghost">Cancel</a>
                </div>
            </form>
        <?php else: ?>
            <div class="message error">
                Product not found. <a href="products.php">Go back to products</a>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>

