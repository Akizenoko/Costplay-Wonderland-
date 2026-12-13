# 🎭 Costplay Wonderland — Anime Cosplay E-Commerce & Rental Platform

Welcome to **Costplay Wonderland**, an anime convention-themed multi-vendor cosplay e-commerce and costume rental platform built with **Vanilla HTML, CSS, JavaScript, PHP, and MySQL**.

---

## ✨ Features

- **🛒 Buy & Rent Cosplay Costumes:**
  - Full e-commerce purchasing with size selection, quantity adjustment, and multi-vendor carts.
  - Rental system with date pickers, automatic duration & cost calculation, refundable security deposit, and late return penalty warnings.
- **🏪 Multi-Vendor Store System (Shopee-style):**
  - Sellers have their own customized store pages, banner images, bio, and product listings.
  - Seller dashboard with order fulfillment, rental tracking, return inspection modal, and revenue metrics.
- **🛡️ Strict Return & Damage Inspection Flow:**
  - Return records track costume condition on return (`perfect`, `minor_damage`, `major_damage`, `lost`).
  - Damage fee calculation and automated deposit refund accounting.
- **👑 5-Tier Role System:**
  - `super_admin`: Full system control, activity logs, system configuration, maintenance mode toggle.
  - `admin`: User management, store verification, product moderation, order/rental oversight, return audits.
  - `seller`: Store management, product catalog CRUD, store order & rental fulfillment, return inspections.
  - `customer`: Browse shop, search & filter by franchise/category, cart, checkout, order & rental history, reviews, wishlist.
  - `guest`: Browse catalog, view store profiles, register or login.
- **✨ Anime Convention Design:**
  - Dark synthwave/convention aesthetic (`#0d0d1a`), neon pink (`#ff1493`), glowing cyan (`#00e5ff`), and royal purple (`#7c4dff`).
  - Font styling with **Cinzel** (titles) & **Nunito** (body text).
  - Collapsible sidebar with burger toggle button (persists collapse state in `localStorage`).
  - Live search suggestions (`/api/products.php`), interactive modals, toast notification system.

---

## ⚠️ Demo vs. Production Notes

This project is a complete, working demo of the commerce and rental flow. Before using it as a real store, note the following:

- **Payments are simulated.** Checkout records demo payment references; no real gateway (GCash, Maya, cards) is charged. COD orders capture payment when fulfilled as delivered.
- **Notifications are in-app only.** No email/SMS is sent. The in-app bell and order/rental status pages are the source of truth.
- **Admin → System Settings is presentation-only.** The General, Rental Policy, and Maintenance controls render but are not persisted to the database yet, so they do not change site behavior.
- **Rental availability is a unit counter.** `products.rental_stock` prevents over-booking the number of costumes, but it does not detect overlapping date ranges for separate bookings.
- **Overdue rentals are not auto-detected.** An admin can flag a rental as overdue; there is no scheduled job.
- **Built-in protections:** CSRF tokens on all state-changing forms/APIs, login throttling after repeated failures, prepared SQL statements, upload MIME/extension checks, and role-based access control.

---

## 🧩 Database Normalization (3NF)

Every table uses a surrogate primary key, and each non-key column depends on the key, the whole key, and nothing but the key. The remaining normalization defects were fixed in `database/migrations/20261213_third_normal_form.sql`:

- **1NF (atomic values):** `products.images` (a JSON array) was split into the `product_images` table; the unused `products.tags` and `reviews.images` repeating groups were dropped; `products.size` no longer stores comma-joined lists.
- **3NF (no transitive dependencies):**
  - `return_records.rental_id` was determined by `rental_item_id` → removed.
  - `rental_items.subtotal` (= `daily_rate × days_count`) → computed in queries instead of stored.
  - `customer_profiles.first_name/last_name/phone` duplicated `user_accounts` → `user_accounts` is the single source of truth.
  - `stores.owner_full_name` duplicated the owner's name → joined from `user_accounts`.

**Deliberately retained denormalization** (documented, not a defect):

- **Snapshot columns** — `order_items.unit_price`, `orders.total_amount`, `rentals.total_amount`/`deposit_amount`, `payments.amount`, `return_records.damage_fee`/`deposit_returned` preserve the exact amount charged at transaction time even if catalog prices change later. This is a standard requirement for financial records.
- **Materialized counters** — `stores.rating`, `stores.total_sales`, `products.view_count` are cached aggregates for read performance.
- **`payments.reference_type`/`reference_id`** — a deliberate polymorphic reference to either an order or a rental.
- **`products.size`/`stock_quantity` alongside `product_size_options`** — when size rows exist they are authoritative; the base fields are the single-size fallback.

---

## 🔑 Demo Accounts

All demo accounts use the password: `password`

| Role | Email | Password |
| :--- | :--- | :--- |
| **Super Admin** | `superadmin@costplay.com` | `password` |
| **Admin** | `admin@costplay.com` | `password` |
| **Seller** (Otaku Store PH) | `otakustore@example.com` | `password` |
| **Seller** (Anime Haven) | `animehaven@example.com` | `password` |
| **Seller** (Sakura Crafts) | `sakura@example.com` | `password` |
| **Customer** | `sakura_chan@example.com` | `password` |
| **Customer** | `tanjiro@example.com` | `password` |

---

## 🚀 Quick Setup Instructions (XAMPP)

### 1. Start XAMPP
1. Open the **XAMPP Control Panel**.
2. Click **Start** for both **Apache** and **MySQL**.

### 2. Import the Database
1. Open [http://localhost/phpmyadmin](http://localhost/phpmyadmin) in your web browser.
2. Click **New** on the left menu, enter the database name: `costplay_wonderland` and click **Create**.
3. Select `costplay_wonderland`, go to the **Import** tab.
4. Click **Choose File** and select:
   ```
   database/costplay_wonderland.sql
   ```
5. Click **Import** (or **Go**). The full schema, foreign keys, and realistic seed data will be loaded!

### 3. Move or Link to XAMPP `htdocs`
Place this folder inside your XAMPP web directory, e.g.:
```
C:\xampp\htdocs\Costplay Wonderland
```
Or create a junction/symlink:
```powershell
New-Item -ItemType SymbolicLink -Path "C:\xampp\htdocs\Costplay Wonderland" -Target "C:\Users\carlm\OneDrive\Documents\Codez\IM project\Costplay Wonderland"
```

### 4. Database Credentials
If your MySQL has a password, update line 7 of [includes/db.php](includes/db.php):
```php
define('DB_PASS', 'your_password_here');
```
*(Default is empty `''` for standard XAMPP).*

For an existing installation, import the schema changes in `database/migrations/20261209_media_types_normalization.sql`, `database/migrations/20261209_shopping_preferences.sql`, and `database/migrations/20261213_third_normal_form.sql` through phpMyAdmin in that order. Fresh installs already include these changes in `database/costplay_wonderland.sql`.

### 5. Launch the App
Visit in your browser:
```
http://localhost/Costplay Wonderland/
```

---

## 📁 Project Architecture

```
Costplay Wonderland/
├── .htaccess                     # Apache clean URL routing & security headers
├── 404.php                       # Custom anime-themed 404 error page
├── index.php                     # Public welcome landing page and platform overview
├── home.php                      # Marketplace homepage (catalog, featured products, stores)
├── shop.php                      # Product catalog with sidebar filters & sorting
├── product.php                   # Product details, image gallery, rental date picker, review form
├── cart.php                      # Shopping cart grouped by vendor
├── checkout.php                  # Multi-item checkout (orders + rentals creation)
├── orders.php                    # Customer order history & order items
├── rentals.php                   # Customer rental tracker & overdue status
├── stores.php                    # Stores directory
├── store.php                     # Individual store showcase
├── profile.php                   # User profile & credentials manager
├── wishlist.php                  # Saved costumes
├── notifications.php             # User notifications & alerts
├── login.php                     # Login page with demo credentials helper
├── register.php                  # Customer registration with phone verification
├── open-store.php                # Seller application (store details + government ID)
├── logout.php                    # Session termination
│
├── admin/                        # 🛡️ Admin & Super Admin Panel
│   ├── dashboard.php             # System KPI cards, recent transactions, charts
│   ├── users.php                 # User moderation & role changes
│   ├── stores.php                # Store verification & status toggling
│   ├── products.php              # Product catalog moderation
│   ├── orders.php                # System-wide order tracking
│   ├── rentals.php               # System-wide rental tracking
│   ├── returns.php               # Return records, damage inspection & deposit audits
│   ├── logs.php                  # Authentication security logs & CSV export
│   └── settings.php              # System configuration & rental policy rules
│
├── seller/                       # 🏪 Seller Portal
│   ├── dashboard.php             # Revenue metrics, store orders & rentals
│   ├── products.php              # Add, edit, delete & toggle cosplay listings
│   ├── orders.php                # Manage customer orders & fulfillment
│   ├── rentals.php               # Manage active rentals & return inspection modal
│   └── store-settings.php        # Store banner, bio & settings editor
│
├── api/                          # ⚡ Dynamic Endpoints (JSON)
│   ├── cart.php                  # Cart add/update/remove/count AJAX
│   ├── products.php              # Live typeahead search suggestions
│   ├── rentals.php               # Rental items fetch for return inspection modal
│   └── wishlist.php              # Wishlist toggle AJAX
│
├── includes/                     # 🧩 Shared Partials & Logic
│   ├── auth.php                  # Authentication, roles, sessions, helpers
│   ├── db.php                    # MySQLi connection & prepared query wrappers
│   ├── header.php                # Navigation bar, notifications bell, search, cart
│   ├── footer.php                # Convention footer & policy links
│   ├── sidebar.php               # Role-based collapsible burger menu
│   └── product_card.php          # Reusable anime product card component
│
├── assets/                       # 🎨 Styling & Client Scripts
│   ├── css/
│   │   └── main.css              # Convention theme, components, animations & layout
│   └── js/
│       └── main.js               # Sidebar toggle, Toast engine, Cart & Modal helpers
│
└── database/
    └── costplay_wonderland.sql   # Complete database schema, foreign keys & seed data
```
#   C o s t p l a y - W o n d e r l a n d -  
 