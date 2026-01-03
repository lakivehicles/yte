# Deployment Checklist for Git Upload & Hosting

Use this checklist before uploading to Git and deploying to production.

## ✅ Pre-Upload Checklist

### Security Verification
- [x] `config.php` is excluded in `.gitignore`
- [x] `config.example.php` exists with placeholder values only
- [x] No hardcoded credentials in source code
- [x] No API keys or secrets in code files
- [x] Test files excluded (`test_*.php`, `debug_*.php`)
- [x] Setup files excluded (optional, can be kept)

### File Structure
- [x] `.gitignore` properly configured
- [x] `uploads/.gitkeep` exists to preserve directory structure
- [x] `uploads/.htaccess` exists for security
- [x] `uploads/logo.jpg` included for background image
- [x] All necessary documentation files present

### Documentation
- [x] `README.md` updated with current features
- [x] `DEPLOYMENT.md` has deployment instructions
- [x] `GIT_SETUP.md` has Git setup instructions
- [x] `CHANGELOG.md` documents version history
- [x] `LICENSE` file included

## 📦 Files to Commit

### ✅ Should Be Committed
- All PHP source files (except config.php)
- HTML/CSS/JavaScript files
- Configuration template (`config.example.php`)
- Documentation files (`.md` files)
- License file
- `uploads/.gitkeep`
- `uploads/.htaccess`
- `uploads/logo.jpg` (background image)
- `.gitignore`

### ❌ Should NOT Be Committed
- `config.php` (contains sensitive credentials)
- `*.log` files
- User-uploaded images (except logo.jpg)
- Test files (`test_*.php`)
- Debug files (`debug_*.php`)
- Setup files (if excluded in .gitignore)
- Database files (`*.sql`, `*.db`)

## 🚀 Git Upload Steps

1. **Initialize Git Repository** (if not already done)
   ```bash
   git init
   ```

2. **Verify .gitignore**
   ```bash
   git check-ignore config.php
   # Should output: config.php
   ```

3. **Check What Will Be Committed**
   ```bash
   git status
   git add .
   git status  # Review again
   ```

4. **Initial Commit**
   ```bash
   git commit -m "Initial commit: CHRISM SMART SHOES e-commerce platform"
   ```

5. **Create Remote Repository**
   - Create a new repository on GitHub/GitLab/Bitbucket
   - Copy the repository URL

6. **Add Remote and Push**
   ```bash
   git remote add origin https://github.com/yourusername/your-repo.git
   git branch -M main
   git push -u origin main
   ```

## 🌐 Production Deployment

After cloning the repository on your server:

1. **Copy Configuration**
   ```bash
   cp config.example.php config.php
   ```

2. **Edit config.php**
   - Database credentials
   - M-Pesa API credentials (if needed)
   - Base URL

3. **Set Permissions**
   ```bash
   chmod 755 uploads/
   chmod 644 config.php
   chmod 644 uploads/.htaccess
   ```

4. **Run Setup** (if setup files are included)
   - Visit `setup_database.php` to create tables
   - Visit `setup_admin.php` to create admin account
   - Delete setup files after use (recommended)

5. **Verify**
   - Test homepage loads correctly
   - Test product display
   - Test cart functionality
   - Test checkout process
   - Test admin login

## 🔒 Security Reminders

- Never commit `config.php`
- Never commit real API keys or secrets
- Use environment variables in production (if possible)
- Enable HTTPS on production server
- Regularly update dependencies
- Keep backups of database and files

## 📝 Notes

- Logo image (`uploads/logo.jpg`) is included for background display
- Setup files can be kept for initial deployment or removed after setup
- Test files are excluded but can be added if needed for CI/CD

