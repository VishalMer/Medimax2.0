<p align="center">
  <img src="public/images/assets/MediMax_Logo2_rounded.png" alt="MediMax Pharmacy Logo" width="220" />
</p>

<h1 align="center">MediMax — Online Pharmacy &amp; Admin Management System</h1>

<p align="center">
  A full-stack PHP &amp; MySQL e-commerce pharmacy storefront and role-based administration console featuring Razorpay online payments, prescription uploads, live search autocomplete, discount coupons, OTP password recovery, and a customer support inbox.
</p>

<p align="center">
  <img src="https://img.shields.io/badge/PHP-8.x-777BB4?style=flat-square&logo=php&logoColor=white" alt="PHP 8.x" />
  <img src="https://img.shields.io/badge/MySQL-MariaDB-4479A1?style=flat-square&logo=mysql&logoColor=white" alt="MySQL / MariaDB" />
  <img src="https://img.shields.io/badge/Bootstrap-5-7952B3?style=flat-square&logo=bootstrap&logoColor=white" alt="Bootstrap 5" />
  <img src="https://img.shields.io/badge/Razorpay-Checkout-0C2451?style=flat-square&logo=razorpay&logoColor=white" alt="Razorpay Checkout" />
</p>

---

## Table of Contents

- [Overview](#overview)
- [Key Features](#key-features)
- [Screenshots](#screenshots)
- [Tech Stack](#tech-stack)
- [Project Structure](#project-structure)
- [Quick Start & Installation](#quick-start--installation)
- [Environment Configuration (`.env`)](#environment-configuration-env)
- [Database Schema & Seed Data](#database-schema--seed-data)
- [Route Reference](#route-reference)
- [Role & Security Rules](#role--security-rules)
- [Verification & Syntax Checks](#verification--syntax-checks)

---

## Overview

MediMax is built on a custom PHP MVC architecture (`app/core/Router.php`, `app/core/Controller.php`, `app/core/Database.php`) designed to run cleanly on XAMPP (Apache + MySQL/MariaDB) without requiring Composer or a Node build step. It provides:

1. **Customer Storefront** — Browse 9 pharmacy & wellness categories, run tokenized/fuzzy live searches, manage persistent wishlists and shopping carts, apply category-scoped promo codes, upload prescriptions, and pay via **Razorpay** or **Cash on Delivery (COD)**.
2. **Admin & Owner Console** — Manage products, stock, orders, payment/delivery statuses, discount coupons, user accounts/roles, and customer support inquiries from a protected dashboard.

> [!NOTE]
> **Demo & Educational Disclaimer:** MediMax is a demonstration and educational e-commerce pharmacy project—not a licensed clinical or commercial dispensing platform. Use **Razorpay Test Mode** keys (`rzp_test_...`) in development and do not upload real patient prescriptions or sensitive medical records on public or shared demo deployments.

---

## Key Features

### Storefront, Catalogue & Search
- **9 Pharmacy Categories**: `Vitamins`, `Supplements`, `Skincare`, `Hair Care`, `First Aid`, `Baby Care`, `Personal Care`, `Beverages`, and `Ayurveda & Herbal`.
- **Smart Search & Live Autocomplete**: Multi-field, tokenized, relevance-ranked search with `levenshtein`/`similar_text` fuzzy fallback and an instant navbar autocomplete dropdown (`?page=products/search`).
- **Product Detail Pages**: Pack/variant info, stock indicators, quantity steppers, prescription requirement badges (`requires_prescription`), and quick add-to-cart / wishlist actions.

### Cart, Wishlist & Discount Coupons
- **Guest & Authenticated Sync**: Guest session carts and wishlists sync into MySQL (`cart_items`, `wishlist`) on login, with AJAX updates and bottom-right toast feedback (`#mmSessionToast`).
- **Delivery Threshold Progress**: Free delivery automatically unlocks at `₹499.00` (otherwise `₹49.00` standard fee).
- **Dynamic Coupons**: Displays active database offers on the cart page and supports in-place promo code validation on checkout with expiry checks, `usage_limit` vs `used_count`, optional `applicable_category_id` scoping, and `coupon_redemptions` audit logging.

### Checkout, Prescriptions & Payments
- **Saved Delivery Addresses**: Load and persist shipping addresses from `user_addresses`.
- **Prescription Uploads**: Enforces `JPG`, `JPEG`, `PNG`, `WebP`, or `PDF` uploads (up to 5 MB) when cart items have `requires_prescription` enabled (optional otherwise). Files are validated and stored under `public/uploads/prescriptions/` and linked on customer order history and admin order details.
- **Atomic Stock Locking**: Order placement validates and decrements `products.stock_quantity` inside a database transaction (`FOR UPDATE`).
- **Razorpay & Cash on Delivery**:
  - **Razorpay Standard Checkout** via `app/core/RazorpayService.php` (Orders API v1 in paise + HMAC-SHA256 signature verification via `?page=checkout/razorpay-order` and `?page=checkout/verify-razorpay`).
  - **Cash on Delivery (COD)** support with full persistence to `orders` and `payments`.
  - **Printable Order Confirmation** (`?page=order-success`) and customer order history (`?page=orders`).

### Authentication, Security & Profile Management
- **Registration & Email Verification**: Account signup (`?page=register`), live duplicate email checks (`?page=check-duplicate-email`), and token-based email verification (`?page=verify-email`) sent through bundled PHPMailer SMTP (`app/core/mailer.php`).
- **3-Step OTP Password Reset**: `forgot-password` → `verify-otp` → `reset-password` backed by `password_reset_otps` and rate-limiting in `password_reset_attempts`.
- **Profile & Account Controls**: Profile editing, custom profile picture uploads, password changes, and customer self-deactivation.

### Contact & Pharmacy Support Inbox
- **Customer Inquiry Form** (`?page=contact`): Authenticated user prefill, optional `?subject=` query prefill, database persistence in `contact_messages`, and PHPMailer confirmation emails.
- **Admin Support Desk** (`?page=admin-messages`, `?page=admin-message-detail`): Unread count badge in the admin sidebar, search & status filtering, automatic `unread` → `read` transition on open, email replies from the console, and `admin_reply` / `replied_by` / `replied_at` audit tracking.

### Admin & Owner Console
- **KPI Dashboard** (`?page=admin`): Store metrics, stat cards, and quick management navigation.
- **Products, Orders, Discounts & Users**: Paginated tables with inline status toggles, full admin Order Detail view (`?page=admin-order-detail`), discount coupon builder, role-enforced user editor, and persistent sidebar scroll across page reloads.

---

## Screenshots

### Storefront, Cart & Customer Pages
<table>
  <tr>
    <td align="center" width="50%">
      <strong>Homepage &amp; Categories</strong><br />
      <img src="docs/screenshots/Home.webp" alt="MediMax Homepage" width="380" />
    </td>
    <td align="center" width="50%">
      <strong>Product Catalogue</strong><br />
      <img src="docs/screenshots/Products.webp" alt="MediMax Products Catalogue" width="380" />
    </td>
  </tr>
  <tr>
    <td align="center" width="50%">
      <strong>Product Detail Page</strong><br />
      <img src="docs/screenshots/product-detail.webp" alt="Product Detail View" width="380" />
    </td>
    <td align="center" width="50%">
      <strong>Cart &amp; Discount Coupons</strong><br />
      <img src="docs/screenshots/cart-coupons.webp" alt="Cart and Discount Coupons" width="380" />
    </td>
  </tr>
  <tr>
    <td align="center" width="50%">
      <strong>Customer Orders</strong><br />
      <img src="docs/screenshots/orders.webp" alt="Customer Order History" width="380" />
    </td>
    <td align="center" width="50%">
      <strong>Contact &amp; Support Form</strong><br />
      <img src="docs/screenshots/contact.webp" alt="Contact Support Page" width="380" />
    </td>
  </tr>
</table>

### Razorpay Checkout & Admin Console
<table>
  <tr>
    <td align="center" width="50%">
      <strong>Checkout &amp; Razorpay Payment</strong><br />
      <img src="docs/screenshots/checkout-razorpay.webp" alt="Checkout with Razorpay" width="440" />
    </td>
    <td align="center" width="50%">
      <strong>Admin KPI Dashboard</strong><br />
      <img src="docs/screenshots/admin-dashboard.webp" alt="Admin Dashboard" width="440" />
    </td>
  </tr>
  <tr>
    <td align="center" width="50%">
      <strong>Admin Order Management</strong><br />
      <img src="docs/screenshots/admin-orders.webp" alt="Admin Orders Management" width="440" />
    </td>
    <td align="center" width="50%">
      <strong>Admin Support Inbox</strong><br />
      <img src="docs/screenshots/admin-message.webp" alt="Admin Support Messages" width="440" />
    </td>
  </tr>
</table>

---

## Tech Stack

| Layer | Technology |
| :--- | :--- |
| **Backend** | PHP 8.x (custom MVC, PDO MySQL, cURL, OpenSSL, mbstring) |
| **Database** | MySQL / MariaDB (`medimax_db`, 14 tables) |
| **Frontend** | HTML5, CSS3 (`public/css/custom.css`), Vanilla JavaScript (`public/js/app.js`), Bootstrap 5 & Font Awesome (CDN) |
| **Payments** | Razorpay Orders API v1 & Checkout.js + Cash on Delivery |
| **Email** | Bundled PHPMailer (`app/core/PHPMailer/`) via SMTP |
| **Server** | Apache + MySQL (XAMPP recommended) |

---

## Project Structure

```text
MediMax/
├── index.php                       # Front controller & request entrypoint
├── .env.example                    # Environment template (App, DB, SMTP, Razorpay)
├── .gitignore                      # Excludes .env, vendor/, sqlite/db files, public/uploads/
├── config/
│   └── app.php                     # Constants, BASE_URL, DB/Razorpay config & URL helpers
├── routes/
│   └── routes.php                  # Query-parameter route table (?page=...)
├── app/
│   ├── core/
│   │   ├── Controller.php          # Base controller (view rendering, redirects, helpers)
│   │   ├── Database.php            # PDO MySQL singleton connection wrapper
│   │   ├── RazorpayService.php     # Razorpay cURL Orders API & HMAC-SHA256 verification
│   │   ├── Router.php              # Route dispatcher
│   │   ├── env.php                 # .env loader
│   │   ├── mailer.php              # SMTP sendEmail() helper
│   │   └── PHPMailer/              # Bundled PHPMailer library
│   ├── controllers/
│   │   ├── AboutController.php
│   │   ├── AdminController.php
│   │   ├── AuthController.php
│   │   ├── CartController.php
│   │   ├── CheckoutController.php
│   │   ├── ContactController.php
│   │   ├── HomeController.php
│   │   ├── OrderController.php
│   │   ├── ProductController.php
│   │   └── WishlistController.php
│   └── views/
│       ├── components/             # admin_pagination, empty_state, product_card, stat_card
│       ├── layouts/                # header, footer, admin_layout, admin_sidebar
│       └── pages/                  # Storefront views + pages/admin/ management views
├── database/
│   ├── create_database.php         # Idempotent CLI & web database initializer
│   ├── medimax_schema.sql          # Full 14-table schema & initial seed data
│   └── seed_products.sql           # Product catalogue seed SQL
└── public/
    ├── css/custom.css
    ├── js/app.js
    └── images/                     # Brand assets & product imagery (uploads/ ignored in Git)
```

---

## Quick Start & Installation

### 1. Place the Project in XAMPP
Clone or copy the repository into your XAMPP web root so it sits at:
```text
d:\Xampp\htdocs\MediMax
```
*(If you serve MediMax from a different folder path or virtual host, update `BASE_URL` in `config/app.php` accordingly—by default `BASE_URL` is `/MediMax/`.)*

### 2. Configure Environment Variables
Copy `.env.example` to `.env` and fill in your local credentials:
```powershell
Copy-Item .env.example .env
```

### 3. Initialize the Database
Make sure **Apache** and **MySQL** are running in the XAMPP Control Panel, then run the idempotent database setup script from the project root:
```powershell
php database/create_database.php
```
Alternatively, you can trigger the setup script in your browser after starting Apache & MySQL by visiting:
```text
http://localhost/MediMax/?page=setup-db
```

### 4. Open the Application
Launch MediMax in your browser:
```text
http://localhost/MediMax/
```

---

## Environment Configuration (`.env`)

All configuration variables are defined in `.env.example`:

```dotenv
# Application Settings
APP_NAME=MediMax
APP_ENV=development
APP_URL=http://localhost/MediMax

# Database Settings
DB_HOST=127.0.0.1
DB_PORT=3306
DB_NAME=medimax_db
DB_USER=root
DB_PASS=

# SMTP Mailer Settings (Gmail App Password recommended)
SMTP_HOST=smtp.gmail.com
SMTP_PORT=587
SMTP_SECURE=tls
SMTP_USERNAME=your-email@gmail.com
SMTP_PASSWORD=your-app-password
SMTP_FROM_EMAIL=your-email@gmail.com
SMTP_FROM_NAME=MediMax Pharmacy

# Razorpay Payment Gateway Settings (Test Mode)
RAZORPAY_KEY_ID=rzp_test_your_key_id
RAZORPAY_KEY_SECRET=your_razorpay_key_secret
RAZORPAY_CURRENCY=INR
```

> **Note:** Email verification, OTP password recovery, and contact support replies require valid SMTP credentials. Online checkout requires valid `RAZORPAY_KEY_ID` and `RAZORPAY_KEY_SECRET` keys (Cash on Delivery works out of the box without Razorpay keys).

---

## Database Schema & Seed Data

`database/create_database.php` creates `medimax_db` and verifies/creates all **14 tables**:

- **Catalogue & Promotions**: `categories`, `products`, `coupons`, `coupon_redemptions`
- **Users & Auth Security**: `users`, `user_addresses`, `password_reset_otps`, `password_reset_attempts`
- **Shopping & Orders**: `cart_items`, `wishlist`, `orders`, `order_items`, `payments`
- **Support**: `contact_messages`

### Seeded Accounts (`database/medimax_schema.sql`)
- `admin@medimax.com` — Role: `owner`
- `user01@medimax.com` — Role: `customer`
- `rahul@medimax.com` — Role: `customer`

*(Passwords are stored as bcrypt hashes in SQL. Register a new customer account via `?page=register` or reset/update an account password for local testing.)*

---

## Route Reference

MediMax routes requests via query parameters (`?page=<route>`) defined in `routes/routes.php`:

### Storefront, Account & Checkout
| Route | Description |
| :--- | :--- |
| `home` | Storefront homepage |
| `products`, `products/search` | Product catalogue & live search JSON autocomplete |
| `product` | Product detail page (`&id=...`) |
| `cart`, `cart/add`, `cart/update`, `cart/remove`, `cart/clear` | Shopping cart view & mutations |
| `cart/move-to-wishlist`, `cart/apply-coupon`, `cart/remove-coupon` | Cart-to-wishlist & promo code endpoints |
| `wishlist`, `wishlist/add`, `wishlist/remove`, `wishlist/toggle`, `wishlist/clear` | Wishlist view & actions |
| `checkout`, `checkout/place-order` | Checkout form & COD order placement |
| `checkout/razorpay-order`, `checkout/verify-razorpay` | Razorpay order creation & signature verification |
| `order-success`, `orders` | Printable confirmation & customer order history |
| `contact`, `contact/submit`, `about` | Support inquiry form & About page |
| `login`, `register`, `verify-email`, `logout` | Session authentication & email verification |
| `forgot-password`, `verify-otp`, `reset-password` | 3-step OTP password recovery |
| `profile`, `change-password`, `user-deactivate-profile` | Profile, password & account deactivation |
| `setup-db` | Web entrypoint for database setup |

### Admin Console
| Route | Description |
| :--- | :--- |
| `admin` | Admin KPI dashboard |
| `admin-products`, `admin-add-product`, `admin-edit-product` | Product catalogue management |
| `admin-orders`, `admin-order-detail`, `admin-update-order-status` | Order management, detail view & status updates |
| `admin-discounts`, `admin-add-discount`, `admin-edit-discount` | Coupon & discount management |
| `admin-users`, `admin-add-user`, `admin-edit-user` | User & role management |
| `admin-messages`, `admin-message-detail`, `admin-update-message` | Customer support inbox & replies |
| `admin-toggle-status` | Active/inactive status toggle across admin entities |
| `admin-update-profile`, `admin-update-password` | Admin account settings |

---

## Role & Security Rules

Account editing and deactivation follow strict role hierarchy rules:
- **Owner (`owner`)**: Cannot be deactivated or downgraded. Only an `owner` can create, edit, or deactivate `admin` accounts.
- **Admin (`admin`)**: Can manage `customer` accounts, products, orders, discounts, and support messages, but cannot deactivate or alter `owner` or fellow `admin` accounts.
- **Customer (`customer`)**: Access limited to storefront features, personal orders, addresses, profile settings, and self-deactivation.

---

## Verification & Syntax Checks

Check all PHP files for syntax errors using PowerShell from the project root:

```powershell
Get-ChildItem -Recurse -Filter *.php | ForEach-Object { php -l $_.FullName }
```

Verify PHP extensions required by MediMax (`pdo_mysql`, `curl`, `openssl`, `mbstring`):

```powershell
php -m
```
