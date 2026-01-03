<?php
// Start output buffering immediately
ob_start();

// Start session BEFORE requiring config to avoid any output issues
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once("config.php");

// Redirect if already logged in
if (isset($_SESSION['admin_id'])) {
    // Clear output buffer before redirect
    if (ob_get_level()) {
        ob_end_clean();
    }
    if (!headers_sent()) {
        header("Location: dashboard.php", true, 302);
        exit();
    } else {
        echo '<script>window.location.href = "dashboard.php";</script>';
        exit();
    }
}

// Ensure admins table exists
$conn->query("
    CREATE TABLE IF NOT EXISTS admins (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        email VARCHAR(190) NOT NULL UNIQUE,
        password VARCHAR(255) NOT NULL,
        name VARCHAR(120) DEFAULT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");

$msg = "";
$msgType = "";
$email = "";

// Check for logout success message
if (isset($_GET['logout']) && $_GET['logout'] === 'success') {
    $msg = "You have been successfully logged out.";
    $msgType = "success";
}

// Generate CSRF token if not exists
if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_token'];

// Default admin credentials (for auto-creation on first install)
// These can be overridden via environment variables or config
// For Git hosting: Set ADMIN_EMAIL and ADMIN_PASSWORD in environment or config.php
$defaultEmail = $_ENV['ADMIN_EMAIL'] ?? (defined('ADMIN_EMAIL') ? ADMIN_EMAIL : 'admin@example.com');
$defaultPassword = $_ENV['ADMIN_PASSWORD'] ?? (defined('ADMIN_PASSWORD') ? ADMIN_PASSWORD : 'ChangeThisPassword123!');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Verify CSRF token
    $submittedToken = $_POST['csrf_token'] ?? '';
    if (!isset($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $submittedToken)) {
        error_log("CSRF token validation failed in login");
        $msg = "Security validation failed. Please try again.";
        $msgType = "error";
    } else {
        // Sanitize and validate input
        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        
        // Validation
        if (empty($email)) {
            $msg = "Email is required.";
            $msgType = "error";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $msg = "Invalid email format.";
            $msgType = "error";
        } elseif (empty($password)) {
            $msg = "Password is required.";
            $msgType = "error";
        } else {
        // Use prepared statement to prevent SQL injection
        $stmt = $conn->prepare("SELECT id, email, password FROM admins WHERE email = ? LIMIT 1");
        
        if ($stmt) {
            $stmt->bind_param("s", $email);
            $stmt->execute();
            $result = $stmt->get_result();
            $admin = $result->num_rows > 0 ? $result->fetch_assoc() : null;
            $stmt->close();
            
            // Auto-create admin if it doesn't exist (for first-time setup)
            if (!$admin) {
                // Check if there are any admins in the system
                $anyAdmin = $conn->query("SELECT id FROM admins LIMIT 1");
                $noAdminsExist = (!$anyAdmin || $anyAdmin->num_rows === 0);
                
                // Auto-create admin if:
                // 1. No admins exist at all (first-time setup), OR
                // 2. Using default credentials (if configured)
                if ($noAdminsExist || ($email === $defaultEmail && $password === $defaultPassword)) {
                    // Use provided email/password for first admin, or default if using default credentials
                    $adminEmail = $noAdminsExist ? $email : $defaultEmail;
                    $adminPassword = $noAdminsExist ? $password : $defaultPassword;
                    $adminName = 'Smart Chrism Admin';
                    
                    $hashedPassword = password_hash($adminPassword, PASSWORD_DEFAULT);
                    $insertStmt = $conn->prepare("INSERT INTO admins (email, password, name) VALUES (?, ?, ?)");
                    
                    if ($insertStmt) {
                        $insertStmt->bind_param("sss", $adminEmail, $hashedPassword, $adminName);
                        if ($insertStmt->execute()) {
                            $admin = [
                                'id' => $conn->insert_id,
                                'email' => $adminEmail,
                                'password' => $hashedPassword
                            ];
                            error_log("Auto-created admin account: " . $adminEmail . ($noAdminsExist ? " (first admin)" : " (default credentials)"));
                        }
                        $insertStmt->close();
                    }
                }
            }
            
            // Verify admin exists and password
            if ($admin) {
                $passwordValid = password_verify($password, $admin['password']);
                
                // If password doesn't match but it's the default password, update the hash
                if (!$passwordValid && $email === $defaultEmail && $password === $defaultPassword) {
                    $newHash = password_hash($defaultPassword, PASSWORD_DEFAULT);
                    $updateStmt = $conn->prepare("UPDATE admins SET password = ? WHERE email = ?");
                    if ($updateStmt) {
                        $updateStmt->bind_param("ss", $newHash, $email);
                        $updateStmt->execute();
                        $updateStmt->close();
                        
                        // Verify with new hash
                        if (password_verify($password, $newHash)) {
                            $admin['password'] = $newHash;
                            $passwordValid = true;
                            error_log("Updated password hash for admin: " . $email);
                        }
                    }
                }
                
                if ($passwordValid) {
                    // Set session variables
                    $_SESSION['admin'] = $admin['email'];
                    $_SESSION['admin_id'] = $admin['id'];
                    
                    // Regenerate session ID for security
                    session_regenerate_id(true);
                    
                    error_log("Successful admin login: " . $email);
                    
                    // Clear output buffer before redirect
                    if (ob_get_level()) {
                        ob_end_clean();
                    }
                    
                    // Redirect to dashboard
                    if (!headers_sent()) {
                        header("Location: dashboard.php", true, 302);
                        exit();
                    } else {
                        // Headers already sent - use JavaScript redirect as fallback
                        echo '<script>window.location.href = "dashboard.php";</script>';
                        exit();
                    }
                } else {
                    error_log("Failed admin login attempt - wrong password for email: " . $email);
                    // Generic error message to prevent user enumeration
                    $msg = "Invalid email or password.";
                    $msgType = "error";
                }
            } else {
                error_log("Failed admin login attempt - account not found for email: " . $email);
                // Generic error message to prevent user enumeration
                $msg = "Invalid email or password.";
                $msgType = "error";
            }
        } else {
            error_log("Database error in login: " . $conn->error);
            $msg = "Database error. Please try again later.";
            $msgType = "error";
        }
    }
    }
}

// Flush output buffer and set proper headers before HTML output
if (ob_get_level()) {
    ob_end_flush();
}

// Set proper content type
if (!headers_sent()) {
    header("Content-Type: text/html; charset=UTF-8");
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Login - Smart Chrism Shop</title>
    <link rel="stylesheet" href="style.css">
    <link rel="icon" type="image/x-icon" href="favicon.ico">
    <style>
        #togglePassword:hover {
            color: #333;
        }
        #loginBtn:disabled {
            opacity: 0.6;
            cursor: not-allowed;
        }
    </style>
</head>
<body class="login-page">
    <div class="login-container">
        <div class="login-form-wrapper">
            <div class="login-header">
                <h1>Smart Chrism Shop</h1>
                <h2>Admin Login</h2>
            </div>
            
            <?php if ($msg): ?>
                <div class="message <?= htmlspecialchars($msgType, ENT_QUOTES, 'UTF-8') ?>">
                    <?= htmlspecialchars($msg, ENT_QUOTES, 'UTF-8') ?>
                </div>
            <?php endif; ?>
            
            <form method="POST" class="login-form" action="">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                <div class="form-group">
                    <label for="email">Email Address</label>
                    <input 
                        type="email" 
                        id="email"
                        name="email" 
                        placeholder="Enter your email" 
                        value="<?= !empty($email) ? htmlspecialchars($email, ENT_QUOTES, 'UTF-8') : '' ?>"
                        required
                        autocomplete="email"
                        autofocus
                    >
                </div>
                
                <div class="form-group">
                    <label for="password">Password</label>
                    <div style="position: relative;">
                        <input 
                            type="password" 
                            id="password"
                            name="password" 
                            placeholder="Enter your password" 
                            required
                            autocomplete="current-password"
                            style="padding-right: 40px; width: 100%;"
                        >
                        <button 
                            type="button" 
                            id="togglePassword" 
                            style="position: absolute; right: 8px; top: 50%; transform: translateY(-50%); background: none; border: none; cursor: pointer; padding: 4px; color: #666; font-size: 18px;"
                            aria-label="Toggle password visibility"
                        >
                            👁️
                        </button>
                    </div>
                </div>
                
                <button type="submit" class="btn btn-primary" id="loginBtn">Login</button>
                
                <div class="login-footer" style="text-align:center;margin-top:12px">
                    <p><a href="forgot_password.php" style="color:#0ea5a4;text-decoration:none;font-size:14px">Forgot Password?</a></p>
                    <p style="margin-top:12px"><a href="index.html">← Back to Home</a></p>
                </div>
            </form>
        </div>
    </div>
    <script>
        // Password visibility toggle
        const togglePassword = document.getElementById('togglePassword');
        const passwordInput = document.getElementById('password');
        
        if (togglePassword && passwordInput) {
            togglePassword.addEventListener('click', function() {
                const type = passwordInput.getAttribute('type') === 'password' ? 'text' : 'password';
                passwordInput.setAttribute('type', type);
                togglePassword.textContent = type === 'password' ? '👁️' : '🙈';
            });
        }
        
        // Form submission loading state
        const loginForm = document.querySelector('.login-form');
        const loginBtn = document.getElementById('loginBtn');
        
        if (loginForm && loginBtn) {
            loginForm.addEventListener('submit', function() {
                loginBtn.disabled = true;
                loginBtn.textContent = 'Logging in...';
            });
        }
    </script>
</body>
</html>

