# Admin Account Setup Guide

## 🔐 Initial Admin Account Creation

The Smart Chrism Shop automatically creates an admin account on first login if no admins exist in the database.

### Option 1: Automatic Setup (Recommended for Git Hosting)

1. **First-time login (No admins exist):**
   - Visit `/login.php`
   - Enter any email and password
   - The system will automatically create an admin account with those credentials
   - **⚠️ Important:** This only works if NO admins exist in the database

2. **Using default credentials (if configured):**
   - Set `ADMIN_EMAIL` and `ADMIN_PASSWORD` in environment variables or `config.php`
   - Visit `/login.php`
   - Use the configured default credentials
   - Admin will be auto-created if it doesn't exist

2. **Default Credentials (if using environment variables):**
   - Set `ADMIN_EMAIL` and `ADMIN_PASSWORD` in your environment or `config.php`
   - Or use the setup script: `/setup_admin.php`

### Option 2: Manual Setup via Setup Script

1. **Visit setup page:**
   ```
   http://yourdomain.com/setup_admin.php
   ```

2. **Enter admin details:**
   - Email address
   - Password (will be hashed automatically)
   - Name (optional)

3. **Submit form** - Admin account will be created

### Option 3: Environment Variables

Set these in your environment or `config.php`:

```php
// In config.php (before require_once)
$_ENV['ADMIN_EMAIL'] = 'your-admin@example.com';
$_ENV['ADMIN_PASSWORD'] = 'your-secure-password-here';
```

### Option 4: Database Direct Insert

If you prefer to create the admin directly in the database:

```sql
INSERT INTO admins (email, password, name) 
VALUES (
    'admin@example.com', 
    '$2y$10$YourHashedPasswordHere', 
    'Admin Name'
);
```

**Note:** Use `password_hash('your-password', PASSWORD_DEFAULT)` to generate the hash.

## 🔒 Security Best Practices

1. **Change Default Password Immediately**
   - After first login, change the password via admin panel
   - Use a strong password (12+ characters, mixed case, numbers, symbols)

2. **Use Environment Variables**
   - Never hardcode credentials in source code
   - Use `.env` file or server environment variables
   - Keep `config.php` out of version control

3. **Remove Setup Files After Installation**
   - Delete or protect `setup_admin.php` after creating admin
   - Add to `.htaccess` to block access:
   ```apache
   <FilesMatch "setup_admin\.php">
       Order allow,deny
       Deny from all
   </FilesMatch>
   ```

4. **Enable HTTPS**
   - Always use HTTPS in production
   - Protects login credentials during transmission

## 📝 Default Credentials (Development Only)

For development/testing, you can set default credentials in `config.php`:

```php
// Development only - remove in production
if (!defined('ADMIN_EMAIL')) {
    define('ADMIN_EMAIL', 'admin@example.com');
}
if (!defined('ADMIN_PASSWORD')) {
    define('ADMIN_PASSWORD', 'ChangeThisPassword123!');
}
```

**⚠️ WARNING:** Never commit default credentials to Git! Always use environment variables or remove after setup.

## 🚨 Troubleshooting

### Can't Login After Setup

1. **Check database connection** - Verify `config.php` credentials
2. **Check admin exists** - Query: `SELECT * FROM admins;`
3. **Reset password** - Use `/forgot_password.php` or reset via database
4. **Check error logs** - Review `error_log` file for details

### Auto-creation Not Working

1. Ensure `admins` table exists
2. Check database permissions
3. Verify no existing admins (auto-creation only works if table is empty)
4. Check error logs for database errors

## 📞 Support

If you encounter issues:
1. Check the error logs
2. Verify database connection
3. Ensure PHP version is 7.4+
4. Check file permissions

---

**Remember:** Always change default passwords and remove setup files before going to production!

