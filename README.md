# OrderGo (Standalone PHP Edition)

Standalone PHP and MySQL implementation of **OrderGo**, designed to run on standard Apache/PHP shared hosting without requiring a Node.js runtime or frontend build step.

*(For the React + Node.js + Socket.IO edition, see [`Manish-200793/OrderGo`](https://github.com/Manish-200793/OrderGo).)*

---

## Tech Stack

- **Backend:** PHP 8.0+ (PDO prepared statements, session-based auth, JSON API endpoints)
- **Database:** MySQL 5.7+ / MariaDB (`odg_` prefixed relational tables)
- **Frontend:** HTML5, CSS3, ES6 JavaScript (`fetch`, `localStorage`)
- **Libraries (CDN):** Lucide Icons, QRCode.js, HTML5-QRCode, Chart.js

---

## Project Structure

- `config/` — Environment constants, session setup, and singleton PDO database initializer
- `includes/` — Shared layout headers, navbar, role guards (`auth.php`), and formatters
- `api/` — JSON endpoints for order creation, live kitchen polling, QR verification, menu toggles, and feedback
- `staff/` — Kitchen management console, walk-in counter POS, and camera QR scanner
- `admin/` — KPI dashboard, menu CRUD with image uploads, order logs, and Chart.js analytics
- `queue.php` — Split-column canteen TV display (`Preparing` vs `Please Collect`)
- `schema.sql` / `seed.php` — Database schema and sample data setup

---

## Features

- **Student Ordering:** Category filtering, search, Budget Roulette combo picker, cart persistence, UPI/Cash checkout, pickup QR generation, and dish reviews.
- **Kitchen Staff Console:** Auto-polling order queue (`3.5s`) with audio notification, status transitions (`Pending -> Preparing -> Ready -> Completed`), walk-in POS, and rear-camera QR verification.
- **Admin Dashboard:** Menu CRUD, daily special and availability toggles, order filtering, and 7-day revenue / peak-hour analytics.

---

## Local Setup

1. Clone the repository into your web server root (e.g., `htdocs/` for XAMPP or Apache document root).
2. Update database settings in `config/database.php` (`DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`).
3. Visit `install.php` or import `schema.sql` (and optionally run `seed.php` for sample menu items and accounts).
4. Open `index.php` in your browser.