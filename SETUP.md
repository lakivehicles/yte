# Setup Guide - Smart Chrism Shop

## 📋 Prerequisites

Before setting up the application, ensure you have:

- **PHP 7.4+** (8.0+ recommended)
- **MySQL 5.7+** or **MariaDB 10.3+**
- **Apache** or **Nginx** web server
- **cURL** PHP extension (for M-Pesa API)
- **GD** PHP extension (for image processing)
- **mod_rewrite** enabled (Apache)

## 🚀 Installation Steps

### 1. Clone or Download Repository

```bash
git clone https://github.com/yourusername/smart-chrism-shop.git
cd smart-chrism-shop
```

Or download and extract the ZIP file to your web server directory.

### 2. Configure Database

1. **Copy the example configuration file:**
   ```bash
   cp config.example.php config.php
   ```

2. **Edit `config.php` with your database credentials:**
   ```php
   $servername = "localhost";  // or your DB host
   $username = "your_db_user";
   $password = "your_db_password";
   $dbname = "smartchrism";
   $port = 3306; // or 3307 for XAMPP
   ```

3. **Create the database:**
   - The application will auto-create the database if it doesn't exist
   - Or manually create it: `CREATE DATABASE smartchrism CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;`

### 3. Set File Permissions

```bash
# Make uploads directory writable
chmod 755 uploads/
chmod 644 *.php
chmod 644 *.html
chmod 644 *.css
chmod 644 *.js
```

### 4. Configure Web Server

#### Apache (.htaccess already included)

The `.htaccess` file is already configured. Ensure:
- `mod_rewrite` is enabled
- `AllowOverride All` is set in Apache config

#### Nginx

Add to your Nginx configuration:
```nginx
location / {
    try_files $uri $uri/ /index.html;
}

location ~ \.php$ {
    fastcgi_pass unix:/var/run/php/php8.2-fpm.sock;
    fastcgi_index index.php;
    include fastcgi_params;
    fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
}
```

### 5. Access the Application

1. **Homepage:** `http://yourdomain.com/` or `http://localhost/kk/`
2. **Admin Login:** `http://yourdomain.com/login.php`
3. **Default Admin Credentials:**
   - Email: Set via `ADMIN_EMAIL` environment variable or use `setup_admin.php`
   - Password: Check `login.php` for auto-generated password

### 6. First-Time Setup

1. **Login to Admin Panel:**
   - Visit `/login.php`
   - Use default credentials (or create new admin)

2. **Add Products:**
   - Go to "Add Product" in admin panel
   - Upload product images
   - Fill in product details

3. **Configure M-Pesa (Optional):**
   - Visit `/setup_mpesa.php`
   - Enter your M-Pesa Daraja API credentials
   - Get credentials from: https://developer.safaricom.co.ke/

## 🔧 Configuration

### Database Configuration

Edit `config.php`:
```php
$servername = "localhost";
$username = "your_username";
$password = "your_password";
$dbname = "smartchrism";
$port = 3306;
```

### M-Pesa Configuration

1. Register at: https://developer.safaricom.co.ke/
2. Create an app and get:
   - Consumer Key
   - Consumer Secret
   - Shortcode (Paybill number)
   - Passkey
3. Update `config.php` with these values

### Base URL Configuration

The application auto-detects the base URL. For custom paths, edit `config.php`:
```php
define("BASE_URL", "https://yourdomain.com/kk/");
```

## 🗄️ Database Structure

The application automatically creates these tables:
- `admins` - Admin users
- `products` - Product catalog
- `orders` - Customer orders
- `order_items` - Order line items
- `users` - Customer accounts (optional)
- `contact_messages` - Contact form submissions

## 🔒 Security Checklist

- [ ] Change default admin password
- [ ] Set proper file permissions (644 for files, 755 for directories)
- [ ] Enable HTTPS/SSL
- [ ] Remove or protect test/debug files
- [ ] Update `config.php` with secure credentials
- [ ] Set `display_errors = 0` in production
- [ ] Review `.htaccess` security settings

## 🐛 Troubleshooting

### Database Connection Failed
- Check MySQL service is running
- Verify credentials in `config.php`
- Check port number (3306 or 3307)
- Ensure database exists

### Products Not Displaying
- Check `api_products.php` is accessible
- Verify database connection
- Check browser console for errors
- Clear browser cache

### Image Upload Fails
- Check `uploads/` directory permissions
- Verify PHP `upload_max_filesize` setting
- Check `post_max_size` in php.ini

### 500 Internal Server Error
- Check PHP error logs
- Verify `.htaccess` syntax
- Check file permissions
- Ensure all required PHP extensions are installed

## 📞 Support

For issues or questions:
1. Check the error logs: `error_log` file
2. Review browser console for JavaScript errors
3. Check PHP error logs
4. Visit debug pages: `/debug_products.php` or `/test_setup.php`

## 🎯 Next Steps

After setup:
1. Add your products via admin panel
2. Test the checkout process
3. Configure M-Pesa payment (if needed)
4. Customize the design (edit `style.css`)
5. Set up email notifications (configure PHPMailer)

---

**Note:** Remove or protect test/debug files (`test_*.php`, `debug_*.php`) before going to production.

