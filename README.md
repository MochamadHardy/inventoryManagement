# Multi-Branch Inventory & POS System

A full-stack **Multi-Branch Inventory Management & Point of Sale (POS)** application built with a decoupled **Laravel 11 RESTful API** backend and **Vue 3 (Composition API + Pinia)** Single Page Application frontend.

Designed for retail and distribution businesses operating a central warehouse alongside multiple store branches—featuring concurrency-safe stock transfers, double-entry inventory ledgers, real-time safety stock alerts, multi-unit conversion, tiered retail/wholesale pricing, and a keyboard-driven POS cashier.

---

## Key Features (Implemented)

### 1. Role-Based Access Control (RBAC) & Authentication
- Token-based authentication powered by **Laravel Sanctum** with Axios request/response interceptors and Vue Router navigation guards.
- Three distinct roles with isolated permissions:
  - **Super Admin (Owner):** Full global access across all branches, master data, transfer oversight, sales/profit visibility, and system configuration.
  - **Central Warehouse (`central_warehouse`):** Product/variant registration, initial warehouse stock allocation, outbound transfer dispatch, and safety stock threshold management.
  - **Branch Cashier (`branch_cashier`):** Scoped strictly to their assigned branch for POS checkout, branch stock monitoring, transfer receipt confirmation, and branch-level alerts.

### 2. Multi-Variant Master Data, Multi-Unit & Tiered Pricing
- **Products & Variants:** Manage parent products with dynamic variants (SKU, barcode, JSON attributes such as color/size, and unit HPP cost).
- **Unit Conversion:** Support base units (e.g., `pcs`) and larger selling units (e.g., `lsn` with `conversion_factor = 12`, `dus`).
- **Tiered Pricing:** Configure both **Retail** and **Wholesale** pricing tiers with minimum quantity rules per variant/unit.
- Atomic product creation wrapped in `DB::transaction()` with automatic initial stock movement audit entries.

### 3. Inter-Branch Stock Transfers & Double-Entry Ledger
- Structured logistics workflow state machine: **`Pending` → `In Transit (Reserved)` → `Received`**.
- Automatic delivery order numbering (`SJ-YYYYMM-XXXX`).
- **Concurrency Safety:** Uses pessimistic row locking (`lockForUpdate()`) inside `DB::transaction()` to prevent negative stock or race conditions.
- **Reserved Stock Tracking:** Dispatched inventory moves to `reserved_quantity` at the origin branch until confirmed received at the destination branch.
- **Audit Trail (`stock_movements`):** Double-entry stock ledger logging every stock change (`in`, `transfer_out`, `transfer_in`, `sale`) with `stock_before`, `stock_after`, reference morphs, and operator ID.

### 4. Safety Stock Alert Monitoring
- SQL conditional aggregation (`COUNT`, `CASE WHEN`, `GROUP BY`) detecting variants where `quantity <= min_stock_alert`.
- **In-Transit (`OTW`) Deduplication:** Displays incoming `in_transit` transfer quantities alongside alerts to avoid duplicate restock requests.
- **Reactive Notification Badges:** Shared Pinia `useAlertStore` with periodic polling displaying real-time badges in the Topbar notification dropdown, Sidebar, and Dashboard.
- **1-Click Restock:** Directly pre-fills a new Stock Transfer modal from any low-stock alert row.

### 5. Fast POS Cashier, Thermal Receipt & Barcode Scanner
- Dedicated fullscreen cashier workspace (`PosLayout`) with real-time branch stock visibility.
- **Keyboard Shortcuts:** `F2` (focus barcode/search input), `F4` (open camera scanner), `Enter` (auto-add exact barcode/SKU match), `F8` (open payment modal), and `ESC` (close modal/clear search).
- **Dual Barcode Scanning:** Supports both hardware USB scanners (keyboard-wedge listener) and device webcam/phone camera scanning powered by **`html5-qrcode`** (EAN-13, Code 128, QR, plus image file fallback).
- **Authoritative Server Pricing:** Automatically resolves unit conversion (`pcs` vs `lsn`) and wholesale tier pricing on both the Pinia cart preview and Laravel checkout controller.
- **HPP & Profit Snapshot:** Records exact `hpp` cost and `profit` per `sale_item` at transaction time, deducts branch stock atomically with `lockForUpdate()`, and supports `cash` (with quick cash presets & automatic change), `qris`, `transfer`, and `debit`.
- **Thermal & PDF Receipt Printing:** Direct hidden-iframe thermal printing (`58mm` & `80mm`) with optional auto-print after checkout, plus server-rendered PDF receipts (`58mm`, `80mm`, `A4`) powered by **`barryvdh/laravel-dompdf`**.
- **Sales History (`/sales`):** Filterable invoice history with line-item detail modal, thermal reprint, and PDF download.

### 6. Sales Analytics, Gross Profit (HPP) & Excel Export
- **Sales Revenue Reports (`/reports/sales`):** Daily & monthly SQL aggregations filterable by date range, branch, cashier, and payment method with branch contribution breakdown.
- **Gross Profit Analysis (`/reports/profit-loss`):** Accurate net revenue vs. snapshot HPP cost reconciliation, profit margin percentages, branch profitability comparison, and per-variant profit rankings.
- **Multi-Sheet Excel Export (`.xlsx`):** Styled 3-sheet workbooks (*Ringkasan & Cabang*, *Rincian Transaksi*, *Rincian Item & HPP*) generated via **`maatwebsite/excel`**.

### 7. Role-Tailored Live Dashboards & User Management
- **Dynamic Role Dashboards (`/dashboard`):** Separate real-time KPI cards, 7-day sales/profit trends, and warehouse stock health visualizations powered by **ApexCharts** for Super Admin, Central Warehouse, and Branch Cashier roles.
- **Staff & Role Management (`/users`):** Super Admin CRUD interface to create/manage warehouse staff and branch cashiers with branch assignment and account activation controls.

---

## Tech Stack

| Layer | Technology |
| :--- | :--- |
| **Backend** | PHP 8.2+, Laravel 11, Laravel Sanctum, Form Request Validation, Eloquent ORM, DomPDF, Laravel Excel |
| **Frontend** | Vue.js 3 (Composition API), Vite, Pinia, Vue Router 4, Axios, Bootstrap 5, ApexCharts, html5-qrcode |
| **Database** | MySQL (Relational schema across 14 domain tables) |
| **Testing** | PHPUnit Feature Tests (`DatabaseTransactions`), Vite Production Build |

---

## Project Structure

```text
inventoryManagement/
├── backend/                     # Laravel 11 RESTful API
│   ├── app/
│   │   ├── Http/
│   │   │   ├── Controllers/Api/ # Auth, Branch, Category, Unit, Product, Inventory, StockTransfer, Alert, Pos
│   │   │   ├── Middleware/      # RoleMiddleware (RBAC)
│   │   │   └── Requests/        # Form Request validation classes
│   │   └── Models/              # 14 Eloquent models with relationships
│   ├── database/
│   │   ├── migrations/          # Relational schema (branches, variants, prices, stocks, transfers, movements, sales)
│   │   └── seeders/             # Branches, Users, Categories, Units, Initial Products & Stocks
│   ├── routes/api.php           # Sanctum-protected API routes
│   └── tests/Feature/           # Automated feature tests (PosCheckoutTest)
│
└── frontend/                    # Vue 3 + Vite SPA
    ├── public/assets/           # Theme CSS, icons, and fonts
    └── src/
        ├── api/                 # Axios client & Sanctum interceptors
        ├── components/layout/   # Topbar (notification bell), Sidebar, Footer
        ├── layouts/             # AdminLayout & PosLayout
        ├── router/              # Routes & role-based navigation guards
        ├── stores/              # Pinia stores (auth, alert, cart)
        └── views/               # Auth, Dashboard, Master Data, Inventory, Alerts, Transfers, POS, Sales
```

---

## Getting Started (Local Setup)

### Prerequisites
- PHP >= 8.2 & Composer
- Node.js >= 18 & npm
- MySQL Server (e.g., Laragon / XAMPP / standalone MySQL)

### 1. Clone the Repository
```bash
git clone https://github.com/DySkiaa/inventoryManagement.git
cd inventoryManagement
```

### 2. Backend Setup (Laravel 11)
```bash
cd backend
composer install
cp .env.example .env
php artisan key:generate
```

Create a MySQL database (e.g. `inventory_pos`) and update `backend/.env`:
```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=inventory_pos
DB_USERNAME=root
DB_PASSWORD=
```

Run migrations and seed demo data:
```bash
php artisan migrate --seed
php artisan serve --port=8000
```
The API will be available at `http://127.0.0.1:8000/api`.

### 3. Frontend Setup (Vue 3 + Vite)
Open a second terminal:
```bash
cd frontend
npm install
npm run dev -- --port 5173
```
Open **`http://localhost:5173`** in your browser.

> **Note:** By default, [axios.js](frontend/src/api/axios.js) points to `http://localhost:8000/api` (configurable via `VITE_API_BASE_URL`).

---

## Demo Accounts (Seeded)

All seeded accounts share the default password: `password123`

| Role | Email | Branch Scope |
| :--- | :--- | :--- |
| **Super Admin (Owner)** | `owner@pos.com` | Global (All Branches) |
| **Central Warehouse** | `gudang@pos.com` | Gudang Pusat Logistik (`WH-CENTRAL`) |
| **Branch Cashier (JKT)** | `kasir.jkt@pos.com` | Toko Cabang Jakarta Selatan (`BR-JKT01`) |
| **Branch Cashier (BDG)** | `kasir.bdg@pos.com` | Toko Cabang Bandung Dago (`BR-BDG01`) |

*(The login screen also includes 1-click Quick Login shortcuts for easy local evaluation.)*

---

## Running Tests & Build Verification

### Backend Feature Tests
```bash
cd backend
php artisan test
```
*(Runs Feature Tests including `PosCheckoutTest`, `ReportAndExcelTest`, and `DashboardAndUserTest` using database transactions.)*

### Frontend Production Build
```bash
cd frontend
npm run build
```

---
<!-- 
## Roadmap Status

- [x] **Phase 0–1:** Project scaffolding, relational ERD, migrations & seeders
- [x] **Phase 2–3:** Sanctum authentication, RBAC middleware/guards, Admin & POS layouts
- [x] **Phase 4:** Master data CRUD (branches, categories, units, multi-variant & multi-price products)
- [x] **Phase 5:** Inter-branch stock transfers (`Pending` → `In Transit` → `Received`) & double-entry stock ledger
- [x] **Phase 6:** Safety stock alerts, SQL aggregate summaries, reactive Topbar notifications & 1-click restock
- [x] **Phase 7:** Fast POS cashier (`useCartStore`, keyboard shortcuts, multi-unit wholesale resolution, HPP snapshots) & sales history
- [x] **Phase 8:** Thermal receipt printing (`58mm`/`80mm` & DomPDF `58mm`/`80mm`/`A4`) & camera/USB barcode scanner (`html5-qrcode`)
- [x] **Phase 9:** Revenue & gross profit (HPP vs Selling Price) reports with 3-sheet `.xlsx` Excel export (`maatwebsite/excel`)
- [x] **Phase 10:** Integrated live analytics dashboard per role (ApexCharts), staff CRUD (`/users`), & full automated feature tests -->
