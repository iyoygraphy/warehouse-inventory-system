# Warehouse Inventory & Camera Barcode Scanner

[![CI](https://github.com/iyoygraphy/warehouse-inventory-system/actions/workflows/ci.yml/badge.svg)](https://github.com/iyoygraphy/warehouse-inventory-system/actions/workflows/ci.yml)
[![Live Demo](https://img.shields.io/badge/Live_Demo-warehouse--demo.iyoygraphy.com-111827?style=flat-square&logo=googlechrome&logoColor=white)](https://warehouse-demo.iyoygraphy.com)
[![Laravel](https://img.shields.io/badge/Laravel-13-FF2D20?style=flat-square&logo=laravel&logoColor=white)](https://laravel.com)
[![PHP](https://img.shields.io/badge/PHP-8.4+-777BB4?style=flat-square&logo=php&logoColor=white)](https://www.php.net)
[![License: MIT](https://img.shields.io/badge/License-MIT-green.svg?style=flat-square)](composer.json)

Laravel 13 warehouse inventory application with Tabler UI, DataTables, Select2, a camera barcode scanner, stock ledger, warehouse scoped access, and white-label settings.

## Requirements

- PHP 8.4.1 or newer. Use the newest PHP release supported by your hosting environment.
- MySQL 8+ or compatible MariaDB, with a database created for the application.
- PHP extensions: `pdo_mysql`, `gd`, `mbstring`, `intl`, `openssl`, `fileinfo`, and `zip`.
- Composer 2.8+.
- HTTPS for camera access on phones.

## Install

1. Install PHP and Composer, then run `composer install` in this folder.
2. Copy `.env.example` to `.env` if `.env` does not exist.
3. Run `php artisan key:generate`.
4. Start the app with `php artisan serve`.
5. Open `http://127.0.0.1:8000/install`, enter MySQL credentials, and create the first Super Admin.
6. On a deployed server, configure the web server to serve Laravel's `public/` directory and enable HTTPS.

The setup wizard checks PHP, required extensions, upload directory access, MySQL connectivity, migrations, and the first administrator account. It seeds the four default roles, standard units, and can create demo warehouse data. Once installation is marked complete, `/install` redirects to login.

## Included in this V1

- White-label business identity, light/dark logos, mini logo, favicon, currency, language, timezone, date format, accent color, transaction prefixes, SMTP, and SQL database download.
- Login, logout, password reset, profile/password updates, role/permission management, and warehouse scope.
- Warehouses and racks, categories, units, suppliers/customers, products, CSV import template, and Code 128 / EAN-13 / QR label printing.
- Quick camera scan and sequential camera / USB / Bluetooth scanning in transaction forms.
- Stock in, stock out with no-negative-stock protection, draft/in-transit/received transfer, and approval-based stock count/adjustment.
- Stock ledger, stock valuation, reorder and movement reports, CSV exports, transaction print layouts, and audit trail.
- Email low-stock alerts when a product crosses its minimum stock threshold.

Printed transaction documents can be saved as PDF from the browser print dialog. CSV is the report export format in this build.

## Roles

- **Super Admin**: full access.
- **Warehouse Manager**: manage master data, create transactions, approve stock counts/adjustments, view reports.
- **Staff Gudang**: view products and record transactions/scans within assigned warehouse scope.
- **Auditor / Viewer**: view dashboard, products, reports, and audit trail.

Custom roles and module permissions can be configured from **User & Roles**. An empty scope for Staff Gudang grants access to no warehouse; an empty scope for manager/viewer means all warehouses.

## Scanner and storage notes

Camera scanning uses the MIT-licensed `html5-qrcode` browser library from a CDN. The computer must have internet access to load UI and scanner libraries. A physical scanner that types into the focused field works without camera permission. User uploads are stored under Laravel's public storage disk; the installer creates the upload directory and the `public/storage` link.

## Upsell scope

Batch/lot and expiry tracking, PO workflows, WhatsApp gateway, ecommerce synchronization, and accounting integration are not included in this V1.
