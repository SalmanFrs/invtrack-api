# InvTrack API

[![Laravel 13](https://img.shields.io/badge/Laravel_13-FF2D20?style=for-the-badge&logo=laravel&logoColor=white)](https://laravel.com/)
[![PHP 8.3+](https://img.shields.io/badge/PHP_8.3%2B-777BB4?style=for-the-badge&logo=php&logoColor=white)](https://www.php.net/)
[![PostgreSQL](https://img.shields.io/badge/PostgreSQL-4169E1?style=for-the-badge&logo=postgresql&logoColor=white)](https://www.postgresql.org/)
[![Laravel Sanctum](https://img.shields.io/badge/Laravel_Sanctum-20232A?style=for-the-badge&logo=laravel&logoColor=FF2D20)](https://laravel.com/docs/sanctum)
[![Spatie Permission](https://img.shields.io/badge/Spatie_Permission-000000?style=for-the-badge&logo=laravel&logoColor=white)](https://spatie.be/docs/laravel-permission)
[![Dedoc Scramble](https://img.shields.io/badge/Dedoc_Scramble-0EA5E9?style=for-the-badge&logo=openapiinitiative&logoColor=white)](https://scramble.dedoc.co/)
[![PHPUnit 12](https://img.shields.io/badge/PHPUnit_12-3C9CD7?style=for-the-badge&logo=php&logoColor=white)](https://phpunit.de/)

Multi-warehouse inventory management, stock mutation audit trail, and inter-warehouse stock transfer REST API built with **Laravel 13** and **PostgreSQL**.

- 🌐 **Live Frontend Demo:** [https://invtrack-web.vercel.app](https://invtrack-web.vercel.app)
- 📖 **Interactive API Docs (Scramble):** [https://invtrack-api.vercel.app/docs/api](https://invtrack-api.vercel.app/docs/api)
- 📁 **Frontend Repository:** [SalmanFrs/invtrack-web](https://github.com/SalmanFrs/invtrack-web)

---

## Project Overview

**InvTrack API** is a backend service designed for multi-branch warehouse operations. It provides token-based authentication, role-based access control (RBAC) with per-warehouse data scoping, concurrency-safe stock mutations, an immutable stock mutation audit trail, an approval-driven inter-warehouse transfer workflow, and a real-time KPI dashboard summary.

---

## Key Features

- **RBAC & Warehouse Scoping**: Powered by **Laravel Sanctum** and **Spatie Laravel Permission** with three roles (`super_admin`, `warehouse_lead`, `staff`). Non-admin users are automatically scoped to their assigned warehouse.
- **Transaction-Safe Stock Mutations**: Supports `inbound`, `outbound`, and `adjustment` (physical stocktake) mutations wrapped in `DB::transaction()` with `lockForUpdate()` row-level locking to prevent race conditions.
- **Immutable Audit Trail**: Every stock change (including inter-warehouse transfers) records `stock_before`, `qty_change`, `stock_after`, `reference_no`, `notes`, and the acting user in `stock_mutations`.
- **Inter-Warehouse Transfers**: Multi-item transfer lifecycle (`requested` → `in_transit` → `received` or `rejected`) with source-warehouse approval, automatic stock deduction on dispatch, and destination-warehouse stock increment on receipt.
- **Dashboard KPI Summary**: Aggregated metrics (`total_warehouses`, `total_products`, `total_stock_quantity`, `low_stock_count`, `pending_transfers_count`), top 5 low-stock items, and 5 most recent stock mutations.

---

## API Endpoints Summary

All endpoints are prefixed with `/api` and require `Authorization: Bearer <token>` unless marked public.

| Method   | Endpoint                                       | Access                          | Description                                                       |
| :------- | :--------------------------------------------- | :------------------------------ | :---------------------------------------------------------------- |
| `POST`   | `/api/login`                                   | Public                          | Authenticate and issue a Sanctum Bearer token                     |
| `GET`    | `/api/me`                                      | Authenticated                   | Get the authenticated user's profile and warehouse                |
| `POST`   | `/api/logout`                                  | Authenticated                   | Revoke the current access token                                   |
| `GET`    | `/api/warehouses`                              | All roles                       | List all warehouses                                               |
| `GET`    | `/api/warehouses/{warehouse}`                  | All roles                       | Get warehouse details                                             |
| `POST`   | `/api/warehouses`                              | `super_admin`                   | Create a new warehouse                                            |
| `PUT`    | `/api/warehouses/{warehouse}`                  | `super_admin`                   | Update a warehouse                                                |
| `DELETE` | `/api/warehouses/{warehouse}`                  | `super_admin`                   | Delete a warehouse                                                |
| `GET`    | `/api/categories`                              | All roles                       | List all categories                                               |
| `GET`    | `/api/categories/{category}`                   | All roles                       | Get category details                                              |
| `POST`   | `/api/categories`                              | `super_admin`, `warehouse_lead` | Create a new category                                             |
| `PUT`    | `/api/categories/{category}`                   | `super_admin`, `warehouse_lead` | Update a category                                                 |
| `DELETE` | `/api/categories/{category}`                   | `super_admin`, `warehouse_lead` | Delete a category                                                 |
| `GET`    | `/api/products`                                | All roles                       | List products (supports `search` and `category_id` filters)       |
| `GET`    | `/api/products/{product}`                      | All roles                       | Get product details                                               |
| `POST`   | `/api/products`                                | `super_admin`, `warehouse_lead` | Create a new product                                              |
| `PUT`    | `/api/products/{product}`                      | `super_admin`, `warehouse_lead` | Update a product                                                  |
| `DELETE` | `/api/products/{product}`                      | `super_admin`, `warehouse_lead` | Delete a product                                                  |
| `GET`    | `/api/inventories`                             | All roles (scoped)              | List warehouse stock levels (`warehouse_id`, `low_stock` filters) |
| `POST`   | `/api/inventories/mutate`                      | All roles (scoped)              | Record `inbound`, `outbound`, or `adjustment` mutation            |
| `GET`    | `/api/stock-mutations`                         | All roles (scoped)              | View stock mutation audit trail                                   |
| `GET`    | `/api/stock-transfers`                         | All roles (scoped)              | List inter-warehouse stock transfers (`status` filter)            |
| `POST`   | `/api/stock-transfers`                         | All roles (scoped)              | Create a transfer request (`requested`)                           |
| `GET`    | `/api/stock-transfers/{stockTransfer}`         | All roles (scoped)              | Get transfer details                                              |
| `POST`   | `/api/stock-transfers/{stockTransfer}/approve` | `super_admin`, `warehouse_lead` | Approve & dispatch transfer (`requested` → `in_transit`)          |
| `POST`   | `/api/stock-transfers/{stockTransfer}/reject`  | `super_admin`, `warehouse_lead` | Reject transfer request (`requested` → `rejected`)                |
| `POST`   | `/api/stock-transfers/{stockTransfer}/receive` | All roles (destination)         | Receive transfer (`in_transit` → `received`)                      |
| `GET`    | `/api/dashboard/summary`                       | All roles (scoped)              | Get KPI summary, low-stock items, and recent mutations            |

---

## Local Setup (PostgreSQL)

1. **Clone the repository and install dependencies**

    ```bash
    git clone [https://github.com/SalmanFrs/invtrack-api.git](https://github.com/SalmanFrs/invtrack-api.git)
    cd invtrack-api
    composer install
    ```

2. **Configure environment**

    ```bash
    cp .env.example .env
    php artisan key:generate
    ```

    Update `.env` with your PostgreSQL credentials:

    ```env
    DB_CONNECTION=pgsql
    DB_HOST=127.0.0.1
    DB_PORT=5432
    DB_DATABASE=invtrack
    DB_USERNAME=postgres
    DB_PASSWORD=your_password
    ```

3. **Run migrations and seed demo data**

    ```bash
    php artisan migrate --seed
    ```

4. **Start the development server**

    ```bash
    php artisan serve
    ```

    Once running, the local interactive API documentation (Dedoc Scramble) is available at `http://127.0.0.1:8000/docs/api`.

---

## Demo Accounts

All seeded accounts use the password `password123`:

| Role             | Email                     | Assigned Warehouse                      |
| :--------------- | :------------------------ | :-------------------------------------- |
| `super_admin`    | `admin@invtrack.test`     | All warehouses                          |
| `warehouse_lead` | `lead.jkt@invtrack.test`  | Jakarta Central Warehouse (`WH-JKT-01`) |
| `staff`          | `staff.bdg@invtrack.test` | Bandung Branch Warehouse (`WH-BDG-01`)  |

---

## Running Tests

Run the PHPUnit test suite:

```bash
php artisan test
```

---

## Deployment & Infrastructure

- **Backend Hosting:** Deployed on **Vercel** (`https://invtrack-api.vercel.app/api`) using the serverless PHP runtime (`vercel-php` via `api/index.php` and `vercel.json`).
- **Production Database:** **PostgreSQL** hosted on **Neon** (Singapore region).
