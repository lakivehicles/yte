<?php
// Product Update API Endpoint
// PUT/PATCH: Updates an existing product

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: PUT, PATCH, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Content-Type: application/json');

// Handle preflight OPTIONS request
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once('config.php');
session_start();

// Check admin authentication
if (!isset($_SESSION['admin_id'])) {
    http_response_code(401);
    echo json_encode([
        'ok' => false,
        'error' => 'Unauthorized. Admin login required.'
    ]);
    exit;
}

// Get product ID from URL or request
$productId = isset($_GET['id']) ? intval($_GET['id']) : 0;

// Try to get ID from PUT/PATCH request body
if ($productId <= 0) {
    $input = file_get_contents('php://input');
    $data = json_decode($input, true);
    if ($data && isset($data['id'])) {
        $productId = intval($data['id']);
    }
}

if ($productId <= 0) {
    http_response_code(400);
    echo json_encode([
        'ok' => false,
        'error' => 'Invalid product ID.'
    ]);
    exit;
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

// Check if product exists
$checkStmt = $conn->prepare("SELECT * FROM products WHERE id = ? LIMIT 1");
$checkStmt->bind_param("i", $productId);
$checkStmt->execute();
$result = $checkStmt->get_result();

if ($result->num_rows === 0) {
    $checkStmt->close();
    http_response_code(404);
    echo json_encode([
        'ok' => false,
        'error' => 'Product not found.'
    ]);
    exit;
}

$existingProduct = $result->fetch_assoc();
$checkStmt->close();

// Get update data
$input = file_get_contents('php://input');
$data = json_decode($input, true);

// If JSON decode failed, try form data
if (!$data) {
    $data = $_POST;
}

// Extract and validate data (use existing values if not provided)
$name = trim($data['name'] ?? $data['title'] ?? $existingProduct['name']);
$price = isset($data['price']) ? filter_var($data['price'], FILTER_VALIDATE_FLOAT) : $existingProduct['price'];
$category = trim($data['category'] ?? $existingProduct['category'] ?? '');
$description = trim($data['description'] ?? $existingProduct['description'] ?? '');
$image = trim($data['image'] ?? $existingProduct['image'] ?? '');

// Validation
if (empty($name)) {
    http_response_code(400);
    echo json_encode([
        'ok' => false,
        'error' => 'Product name is required.'
    ]);
    exit;
}

if ($price === false || $price <= 0) {
    http_response_code(400);
    echo json_encode([
        'ok' => false,
        'error' => 'Please enter a valid price.'
    ]);
    exit;
}

// Handle image upload if provided
$imagePath = $image;
$oldImagePath = $existingProduct['image'];

if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
    $allowedTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif', 'image/webp'];
    $fileType = $_FILES['image']['type'];
    $fileSize = $_FILES['image']['size'];
    $maxSize = 5 * 1024 * 1024; // 5MB
    
    if (!in_array($fileType, $allowedTypes)) {
        http_response_code(400);
        echo json_encode([
            'ok' => false,
            'error' => 'Invalid file type. Please upload an image (JPEG, PNG, GIF, or WebP).'
        ]);
        exit;
    }
    
    if ($fileSize > $maxSize) {
        http_response_code(400);
        echo json_encode([
            'ok' => false,
            'error' => 'File size too large. Maximum size is 5MB.'
        ]);
        exit;
    }
    
    // Generate unique filename
    $extension = pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION);
    $filename = uniqid('product_', true) . '.' . $extension;
    $uploadDir = __DIR__ . '/';
    $imagePath = $uploadDir . $filename;
    $relativePath = $filename;
    
    // Move uploaded file
    if (!move_uploaded_file($_FILES['image']['tmp_name'], $imagePath)) {
        http_response_code(500);
        echo json_encode([
            'ok' => false,
            'error' => 'Error uploading file. Please try again.'
        ]);
        exit;
    }
    
    // Delete old image if it exists and is different
    if (!empty($oldImagePath) && $oldImagePath !== $relativePath) {
        $oldImageFullPath = __DIR__ . '/' . ltrim($oldImagePath, '/');
        if (file_exists($oldImageFullPath) && is_file($oldImageFullPath)) {
            @unlink($oldImageFullPath);
        }
    }
    
    $imagePath = $relativePath;
}

// Update product in database
$stmt = $conn->prepare("UPDATE products SET name = ?, price = ?, category = ?, description = ?, image = ? WHERE id = ?");

if (!$stmt) {
    // Remove uploaded file if database prepare failed
    if (isset($relativePath) && file_exists($uploadDir . $relativePath)) {
        @unlink($uploadDir . $relativePath);
    }
    
    error_log("Database prepare error in api_product_update.php: " . $conn->error);
    http_response_code(500);
    echo json_encode([
        'ok' => false,
        'error' => 'Database error. Please try again.'
    ]);
    exit;
}

$stmt->bind_param("sdsssi", $name, $price, $category, $description, $imagePath, $productId);

if (!$stmt->execute()) {
    // Remove uploaded file if database update failed
    if (isset($relativePath) && file_exists($uploadDir . $relativePath)) {
        @unlink($uploadDir . $relativePath);
    }
    
    error_log("Product update error: " . $stmt->error);
    http_response_code(500);
    echo json_encode([
        'ok' => false,
        'error' => 'Error updating product. Please try again.'
    ]);
    $stmt->close();
    exit;
}

$stmt->close();

// Format image path for response
$imageUrl = $imagePath;
if ($imageUrl && strpos($imageUrl, 'http://') !== 0 && strpos($imageUrl, 'https://') !== 0) {
    $imageUrl = './' . ltrim($imageUrl, '/');
}

// Return updated product
echo json_encode([
    'ok' => true,
    'product' => [
        'id' => (int)$productId,
        'title' => $name,
        'name' => $name,
        'description' => $description,
        'price' => (float)$price,
        'category' => $category,
        'image' => $imageUrl,
        'stock' => 999
    ],
    'message' => 'Product updated successfully!'
]);

