<?php
// Products API Endpoint
// GET: Returns JSON with all products from database
// POST: Creates a new product

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Content-Type: application/json');

// Handle preflight OPTIONS request
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once('config.php');
// Only start session for POST requests (admin operations)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    session_start();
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

// Handle POST request - Create new product
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Check admin authentication
    if (!isset($_SESSION['admin_id'])) {
        http_response_code(401);
        echo json_encode([
            'ok' => false,
            'error' => 'Unauthorized. Admin login required.'
        ]);
        exit;
    }
    
    // Get JSON input
    $input = file_get_contents('php://input');
    $data = json_decode($input, true);
    
    // If JSON decode failed, try form data
    if (!$data) {
        $data = $_POST;
    }
    
    // Extract and validate data
    $name = trim($data['name'] ?? $data['title'] ?? '');
    $price = filter_var($data['price'] ?? 0, FILTER_VALIDATE_FLOAT);
    $category = trim($data['category'] ?? '');
    $description = trim($data['description'] ?? '');
    $image = trim($data['image'] ?? '');
    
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
        
        $imagePath = $relativePath;
    }
    
    // Insert product into database
    $stmt = $conn->prepare("INSERT INTO products (name, price, category, description, image) VALUES (?, ?, ?, ?, ?)");
    
    if (!$stmt) {
        error_log("Database prepare error in api_products.php: " . $conn->error);
        http_response_code(500);
        echo json_encode([
            'ok' => false,
            'error' => 'Database error. Please try again.'
        ]);
        exit;
    }
    
    $stmt->bind_param("sdsss", $name, $price, $category, $description, $imagePath);
    
    if (!$stmt->execute()) {
        // Remove uploaded file if database insert failed
        if (isset($relativePath) && file_exists($uploadDir . $relativePath)) {
            @unlink($uploadDir . $relativePath);
        }
        
        error_log("Product insert error: " . $stmt->error);
        http_response_code(500);
        echo json_encode([
            'ok' => false,
            'error' => 'Error adding product. Please try again.'
        ]);
        $stmt->close();
        exit;
    }
    
    $productId = $conn->insert_id;
    $stmt->close();
    
    // Format image path for response
    $imageUrl = $imagePath;
    if ($imageUrl && strpos($imageUrl, 'http://') !== 0 && strpos($imageUrl, 'https://') !== 0) {
        $imageUrl = './' . ltrim($imageUrl, '/');
    }
    
    // Return created product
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
        'message' => 'Product created successfully!'
    ]);
    exit;
}

// Handle GET request - List all products
$products = [];
$productsQuery = $conn->query("SELECT * FROM products ORDER BY created_at DESC");

if (!$productsQuery) {
    // Log error but still return empty array
    error_log("Failed to query products: " . $conn->error);
    echo json_encode([
        'ok' => true,
        'products' => [],
        'error' => 'Database query failed'
    ]);
    exit;
}

while ($row = $productsQuery->fetch_assoc()) {
    // Format image path
    $image = $row['image'] ?? '';
    if ($image && strpos($image, 'http://') !== 0 && strpos($image, 'https://') !== 0) {
        $image = './' . ltrim($image, '/');
    }
    
    $products[] = [
        'id' => (int)$row['id'],
        'title' => $row['name'],  // Map 'name' to 'title' for frontend compatibility
        'name' => $row['name'],   // Also include 'name' for compatibility
        'description' => $row['description'] ?? '',
        'price' => (float)$row['price'],
        'category' => $row['category'] ?? '',
        'image' => $image,
        'stock' => 999 // Default stock value
    ];
}

// Always return JSON, even if empty
echo json_encode([
    'ok' => true,
    'products' => $products,
    'count' => count($products)
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

