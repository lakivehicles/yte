# Publishing to Git Hosting - Checklist

## ✅ Pre-Publishing Checklist

Before pushing to Git (GitHub, GitLab, Bitbucket, etc.), ensure:

### 1. Security & Sensitive Data
- [ ] `config.php` is in `.gitignore` (contains database credentials)
- [ ] All sensitive credentials removed from code
- [ ] `config.example.php` exists with placeholder values
- [ ] No API keys or secrets in code
- [ ] No hardcoded passwords

### 2. Files to Exclude
- [ ] Test files (`test_*.php`) excluded
- [ ] Debug files (`debug_*.php`) excluded
- [ ] Log files (`error_log`, `*.log`) excluded
- [ ] Uploaded product images excluded
- [ ] Database files (`*.sql`, `*.db`) excluded
- [ ] Setup files protected or excluded

### 3. Documentation
- [ ] `README.md` updated with setup instructions
- [ ] `SETUP.md` created with detailed setup guide
- [ ] `LICENSE` file included (if applicable)
- [ ] `.gitattributes` configured for line endings
- [ ] `.gitignore` properly configured

### 4. Code Quality
- [ ] No hardcoded localhost paths
- [ ] All paths are relative or use BASE_URL
- [ ] Error messages don't expose sensitive info
- [ ] Code is properly commented
- [ ] No console.log with sensitive data

### 5. Configuration
- [ ] `config.example.php` has clear instructions
- [ ] All environment-specific values are configurable
- [ ] Base URL auto-detects or uses environment variable

## 🚀 Publishing Steps

### 1. Initialize Git Repository (if not already done)

```bash
git init
git add .
git commit -m "Initial commit: Smart Chrism Shop"
```

### 2. Add Remote Repository

```bash
# GitHub
git remote add origin https://github.com/yourusername/smart-chrism-shop.git

# GitLab
git remote add origin https://gitlab.com/yourusername/smart-chrism-shop.git

# Bitbucket
git remote add origin https://bitbucket.org/yourusername/smart-chrism-shop.git
```

### 3. Verify Files to Commit

```bash
# Check what will be committed
git status

# Verify .gitignore is working
git status --ignored
```

### 4. Commit and Push

```bash
git add .
git commit -m "Ready for production: Complete e-commerce platform"
git branch -M main
git push -u origin main
```

## 📋 Files That Should NOT Be Committed

These files are in `.gitignore` and should NOT be committed:

- `config.php` - Contains real database credentials
- `error_log` - Contains error logs
- `test_*.php` - Test files
- `debug_*.php` - Debug files
- `product_*.jpg` - Uploaded product images
- `*.sql` - Database dumps
- `uploads/*` - User uploaded files

## 🔒 Security Reminders

1. **Never commit:**
   - Real database passwords
   - API keys or secrets
   - Personal information
   - Production credentials

2. **Always use:**
   - `config.example.php` for templates
   - Environment variables for sensitive data
   - `.gitignore` to exclude sensitive files

3. **Before pushing:**
   - Review all changes: `git diff`
   - Check for secrets: `git grep -i "password\|secret\|key"`
   - Verify `.gitignore` is working

## 📝 Repository Description Template

Use this for your Git hosting repository description:

```
Complete e-commerce platform with M-Pesa payment integration, admin dashboard, and product management. Built with PHP, MySQL, and vanilla JavaScript.
```

## 🏷️ Recommended Tags

- `e-commerce`
- `php`
- `mysql`
- `mpesa`
- `shopping-cart`
- `admin-dashboard`
- `kenya`

## 📄 License

Update `LICENSE` file with your license type:
- Proprietary (current)
- MIT
- GPL
- Apache 2.0

## 🎯 Post-Publishing

After publishing:

1. **Update README.md** with your actual repository URL
2. **Add repository description** on Git hosting platform
3. **Set up branch protection** (if using GitHub/GitLab)
4. **Enable issues** for bug reports
5. **Add topics/tags** for discoverability

## 🔄 Updating Repository

When making updates:

```bash
# Check status
git status

# Add changes
git add .

# Commit with descriptive message
git commit -m "Description of changes"

# Push to remote
git push origin main
```

---

**Remember:** Always review your changes before committing to ensure no sensitive data is included!

