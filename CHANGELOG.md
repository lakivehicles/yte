# Changelog

All notable changes to Smart Chrism Shop will be documented in this file.

## [Unreleased]

### Added
- Manual M-Pesa Paybill payment with confirmation code submission
- M-Pesa code input field in checkout form (10-20 alphanumeric characters)
- Cart modal display with scroll navigation
- Scroll navigation buttons for checkout form
- Footer with Laki Tech Solution credit link
- Background logo image support
- Forgot password functionality (restricted to admin email)
- Kenya locations dropdown (County and Division/Sub-County)
- WhatsApp integration for order notifications
- Enhanced checkout form with navigation

### Changed
- Payment method: Manual M-Pesa Paybill (Paybill: 247247, Account: 0705399169)
- Updated cart calculations to prevent NaN errors
- Improved checkout form UX with conditional display
- Updated header design with centered title and transparent background
- Removed Equity STK Push payment integration
- Updated logo display (removed, using background image instead)
- Enhanced mobile responsiveness

### Fixed
- NaN error in cart total calculations
- Cart price/quantity parsing issues
- Background image path for online deployment
- Login link configuration
- OD login link styling and functionality
- PHP file execution issue (added .htaccess configuration)

### Security
- Improved error messages to prevent user enumeration
- Added error logging for failed login attempts
- Enhanced password security in admin login

### Fixed
- Payment processing flow improvements
- Better error handling in payment API calls

## [1.0.0] - Initial Release

### Features
- Product catalog with image management
- Shopping cart functionality
- Admin dashboard
- Order management
- M-Pesa payment integration
- Contact form with WhatsApp integration
- Responsive design
- Secure authentication

---

**Note:** This project follows [Semantic Versioning](https://semver.org/)

