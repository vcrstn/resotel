# Resotel — Hotel Reservation Management System

> **Stay. Relax. Reconnect.**

Resotel is a full-stack Hotel Reservation Management System that centralizes room inventory, guest profiles, reservations, payments, front-desk operations, housekeeping, maintenance, staff directory records, and public reservation inquiries.

It uses a **Vue 3 + Vuetify 3** single-page application frontend, a **Laravel 13 RESTful API** backend with **Sanctum** authentication and database-driven RBAC, and a **MySQL 8.0-compatible** relational database (**TiDB Cloud Starter** in production).

---

## Accessing the Live System

Groupmates, testers, and evaluators can access the deployed application using the links below:

| Service | URL |
|---|---|
| **Public Website** | https://resotel-beta.vercel.app/ |
| **Staff Login** | https://resotel-beta.vercel.app/login |
| **Backend API** | https://resotel-api.onrender.com/api |
| **API Health Check** | https://resotel-api.onrender.com/api/health |

### Getting Started (Live Demo)

1. Open the **Public Website** at https://resotel-beta.vercel.app/.
2. Submit a test inquiry from the Reservation Inquiry section if testing the public flow. Inquiries are **requests only** and are **not** automatically confirmed reservations.
3. Click **Staff Login** (or go directly to https://resotel-beta.vercel.app/login) to open the staff portal.
4. Sign in using the account credentials provided privately by the project administrator. There is **no public staff self-registration**.
5. Available sidebar modules and actions depend on the permissions assigned to your account's role.

> **Note on startup time:** The backend runs on a Render free-tier web service and may take a short time to wake up after periods of inactivity. If the first request feels slow, wait a few seconds or open the [API Health Check](https://resotel-api.onrender.com/api/health) first.

---

## Key Features

All modules below are implemented across both the Laravel API and the Vue 3 frontend:

- **Staff Authentication & RBAC** — Laravel Sanctum Bearer token authentication with configurable token expiration, active-account enforcement, login rate limiting, security audit logging, and database-driven role-based permissions.
- **Dashboard** — Operational overview with KPIs, reservation activity, room availability summary, financial net revenue, and recent reservations (with least-privilege guest identity fields).
- **Reservations & Availability** — Multi-room, multi-guest booking creation, date-based availability checks (preventing overlapping stays), updates with grandfathered room-rate snapshots, and cancellation with reason tracking.
- **Room & Room Type Management** — CRUD for bookable room categories and physical room inventory, validated room status lifecycle transitions, and room status logs.
- **Guest Management** — Guest directory, stay history indicators, search/filtering, and guarded deletion when linked to reservations or payments.
- **Payments** — Full and partial payment recording, integer-centavo calculations, refunds, voids, duplicate-reference prevention, bidirectional audit reconciliation, and reservation locking.
- **Check-In & Check-Out (Front Desk)** — Arrivals, in-house guests, departures queues, physical room assignment, check-in (`Available → Occupied`), check-out (`Occupied → Cleaning` with automatic unassigned housekeeping task creation), and authorized unpaid-checkout overrides.
- **Staff Directory & Admin-Only Account Provisioning** — Employee directory supporting non-login Housekeeping and Maintenance staff, plus an Admin-only **Create Login Account** workflow (`POST /api/users`) to provision **Hotel Manager** or **Front Desk Staff** accounts with optional atomic linking to eligible unlinked profiles.
- **Housekeeping** — Cleaning task creation, staff assignment (Manager/Admin), start, reported completion, room readiness inspection, and cancellation.
- **Maintenance** — Guest room and common-area maintenance requests, staff assignment (Manager/Admin), progress/completion logging, verification/closure, and cancellation.
- **Reports & Settings** — Reservation, revenue, occupancy, and guest analytics with rate-limited CSV exports (`reports.export`), plus grouped hotel settings (Admin read/write, Manager read-only).
- **Public Landing Page & Reservation Inquiry Workflow** — Public hospitality showcase with a rate-limited, honeypot-protected inquiry form and a staff-side Inquiries workspace to filter, search, update follow-up status, and record internal notes.

---

## Technology Stack

### Frontend

| Technology | Version / Purpose |
|---|---|
| Vue 3 | `^3.5.13` — Frontend framework (Composition API) |
| Vite | `^6.0.5` — Dev server and production bundler |
| Vuetify 3 | `^3.7.6` — UI component framework with light/dark themes |
| Vue Router 4 | `^4.5.0` — Client-side routing with auth & permission guards |
| Axios | `^1.7.9` — REST API client with Bearer token and session handling |
| GSAP | `^3.15.1` — Landing page animations |
| Material Design Icons | `@mdi/font ^7.4.47` — Iconography |

### Backend

| Technology | Version / Purpose |
|---|---|
| PHP | `>= 8.4.1` (`composer.json` declares `^8.3`; `composer.lock` locks Symfony v8.2 packages requiring `>= 8.4.1`; Docker uses `php:8.4-fpm-alpine`) |
| Laravel Framework | `^13.0` — RESTful API backend |
| Laravel Sanctum | `^4.0` — Bearer token API authentication |
| Laravel Tinker | `^3.0` — Interactive console |
| PHPUnit | `^12.5.12` — Automated feature and unit testing |
| Laravel Pint | `^1.27` — PHP code style formatter |

### Database & Deployment Infrastructure

| Technology | Purpose |
|---|---|
| MySQL 8.0 / TiDB Cloud Starter | Relational database (MySQL 8.0 local, TiDB Cloud Starter production) |
| Docker, Nginx, PHP-FPM, Supervisor | Containerized backend runtime (`backend/Dockerfile`, `backend/docker/`) |
| Render | Production backend API hosting |
| Vercel | Production frontend SPA hosting |

---

## System Roles and Permissions

Resotel uses **database-driven RBAC** seeded by `backend/database/seeders/RolePermissionSeeder.php`. There are **3 system login roles** and **48 permissions** total. Housekeeping and Maintenance personnel exist as non-login employee records in `staff_profiles` and do not receive system login accounts.

| Role | Slug | Seeded Permissions | Access Summary |
|---|---|---|---|
| **System Admin** | `admin` | **48 / 48** | Full access, including system settings and hotel profile updates, read-only global Audit Logs (`activity_logs.view`), creating Hotel Manager and Front Desk login accounts (`users.create`), deleting unlinked guest profiles (`guests.delete`), user/role management permissions, and all operational modules. |
| **Hotel Manager** | `manager` | **39 / 48** | Hotel-wide operations: Dashboard, Inquiries, Reservations, Guests (view/create/update; cannot delete), Rooms/Room Types, Payments (incl. refunds & voids), Housekeeping/Maintenance assignment & verification, Staff Directory CRUD (cannot link/unlink `user_id` or create login accounts), Reports & exports, and read-only Settings view (no Audit Logs access). |
| **Front Desk Staff** | `front_desk` | **25 / 48** | Daily front-office operations: Dashboard, Inquiries, Reservations, Guests (view/create/update; cannot delete), Check-In/Check-Out, Payment recording, Housekeeping start/report/confirm readiness, Maintenance reporting/status updates, and read-only Rooms, Room Types, and Staff Directory views. No access to Reports, hotel configuration Settings, Audit Logs, Refunds/Voids, Staff/Room management, guest deletion, or account creation. |

> **Important account provisioning rules:** Only **System Admin** (`users.create`) can create login accounts via `POST /api/users`. Provisioning accepts only `manager` and `front_desk` roles — creating additional `admin` accounts through the staff provisioning endpoint is rejected (`HTTP 422`).

---

## Group Testing Guide

Use the accounts provided privately by the project administrator to test each role on the live site (https://resotel-beta.vercel.app/login) or locally:

### 1. Public Visitor (No Login)
- Open `/` and scroll to the **Reservation Inquiry** form.
- Verify empty/invalid field validation errors appear.
- Submit a valid inquiry and confirm a reference number (`INQ-YYYYMMDD-XXXXX`) is displayed.
- Confirm the inquiry does **not** automatically create a confirmed reservation.

### 2. Front Desk Staff
- Sign in with the Front Desk account.
- Verify access to **Dashboard**, **Check In**, **Check Out**, **Reservations**, **Inquiries**, **Guests**, **Payments** (record only), **Rooms**, **Housekeeping**, **Maintenance**, and **Staff Directory** (read-only).
- Confirm **Reports** and **Settings** are hidden in the sidebar and direct navigation to `/reports` or `/settings` redirects to `/unauthorized`.
- Confirm **Create Login Account**, **Add Staff Member**, payment **Refund**, and payment **Void** actions are unavailable.
- Confirm linked account details (emails) are not exposed in the **Staff Directory** View Details dialog.

### 3. Hotel Manager
- Sign in with the Hotel Manager account.
- Verify access to **Reports** (and exports), read-only **Settings**, **Housekeeping/Maintenance** staff assignment, **Payments** refunds/voids, and **Staff Directory** management (**Add Staff Member** / **Edit**).
- Confirm **Create Login Account** is **not** visible and Settings cannot be modified.

### 4. System Admin
- Sign in with the Administrator account.
- Verify full access across all modules, including updating **Settings**.
- Open **Staff Directory** and verify the **Create Login Account** button is visible.
- Verify the Role dropdown offers only **Hotel Manager** and **Front Desk Staff** (never Admin), and the optional Staff Profile dropdown excludes **Housekeeping** and **Maintenance** profiles.

---

## System Architecture

Resotel uses a decoupled SPA + REST API architecture. The Vue 3 frontend communicates exclusively over HTTPS/JSON with the Laravel 13 API using Axios and Sanctum Bearer tokens.

```mermaid
flowchart LR
    Visitor["Public Visitor / Browser"] --> FE["Vue 3 + Vuetify 3 SPA<br/>Prod: Vercel HTTPS<br/>Local: Vite :5173"]
    Staff["Staff User<br/>(Admin / Manager / Front Desk)"] --> FE
    FE -->|"HTTPS / JSON API<br/>(Bearer Token for staff)"| API["Laravel 13 REST API<br/>Prod: Render HTTPS ($PORT, default 10000)<br/>Local: Artisan Serve :8000"]
    API --> DB[("MySQL 8.0 (Local) /<br/>TiDB Cloud Starter (Prod)")]
```

### Local vs. Production Ports

| Component | Local Development | Production |
|---|---|---|
| **Frontend (Vue 3 / Vite)** | `http://localhost:5173` (`frontend/vite.config.js`, port `5173`) | `https://resotel-beta.vercel.app/` (Vercel HTTPS) |
| **Backend (Laravel API)** | `http://localhost:8000` / `http://127.0.0.1:8000` (`php artisan serve`, port `8000`) | `https://resotel-api.onrender.com/api` (Render HTTPS; container Nginx listens on `$PORT`, default `10000` in `backend/Dockerfile`) |
| **Database** | MySQL 8.0 (`127.0.0.1:3306` or Docker service) | TiDB Cloud Starter (configured via Render environment variables) |

### API Route Groups (`backend/routes/api.php`)

| Prefix | Auth | Purpose |
|---|---|---|
| `/api/health` | Public (throttled) | API and database connectivity check |
| `/api/public/inquiries` | Public (throttled) | Guest reservation inquiry submission |
| `/api/auth` | Mixed | `POST /login` (throttled), `POST /forgot-password` (throttled), `POST /reset-password` (throttled), `GET /me`, `POST /password`, `POST /logout` |
| `/api/dashboard` | Sanctum + Active | Dashboard KPIs, availability, recent reservations |
| `/api/users` | Sanctum + Active | Admin-only login account provisioning (`POST /`) |
| `/api/staff-profiles` | Sanctum + Active | Employee directory CRUD |
| `/api/room-types` | Sanctum + Active | Room category CRUD |
| `/api/rooms` | Sanctum + Active | Physical room inventory, status transitions, logs |
| `/api/guests` | Sanctum + Active | Guest directory and guarded deletion |
| `/api/reservations` | Sanctum + Active | Availability, booking CRUD, cancel, check-in/out, reservation payments |
| `/api/inquiries` | Sanctum + Active | Staff inquiry listing, filtering, status/notes updates |
| `/api/front-desk` | Sanctum + Active | Arrivals, in-house, and departures queues |
| `/api/payments` | Sanctum + Active | Payment listing, detail, refund, and void |
| `/api/housekeeping-tasks` | Sanctum + Active | Cleaning workflow and readiness confirmation |
| `/api/maintenance-requests` | Sanctum + Active | Repair workflow and verification/closure |
| `/api/reports` | Sanctum + Active | Analytics endpoints and throttled CSV exports |
| `/api/settings` | Sanctum + Active | Grouped hotel settings |

#### Payment API Endpoints (`auth:sanctum` + `active`)

| Method & Endpoint | Required Permission | Purpose |
|---|---|---|
| `GET /api/reservations/{reservation}/payments` | `payments.view` | List payment records for a reservation |
| `POST /api/reservations/{reservation}/payments` | `payments.record` | Record a payment for a reservation |
| `GET /api/payments` | `payments.view` | List payment records |
| `GET /api/payments/{payment}` | `payments.view` | View a single payment record |
| `POST /api/payments/{payment}/refund` | `payments.refund` | Issue a refund for a payment |
| `POST /api/payments/{payment}/void` | `payments.void` | Void a payment record |

---

## Project Structure

```text
Resotel/
├── backend/
│   ├── app/
│   │   ├── Enums/                  # Domain status & role enums
│   │   ├── Http/
│   │   │   ├── Controllers/Api/    # 16 REST API controllers
│   │   │   ├── Middleware/         # Active account, permission, security headers
│   │   │   ├── Requests/           # FormRequest validation & authorization
│   │   │   └── Resources/          # Permission-aware JSON API resources
│   │   ├── Models/                 # 16 Eloquent models
│   │   ├── Providers/              # Rate limiters and Gates
│   │   ├── Services/               # Domain & transaction services
│   │   └── Support/                # Shared helpers (e.g., SqlLike escaping)
│   ├── database/
│   │   ├── factories/
│   │   ├── migrations/             # 26 database migrations
│   │   └── seeders/                # RolePermission, AdminUser, DemoUser (local only)
│   ├── docker/                     # Nginx, PHP-FPM, Supervisor, entrypoint scripts
│   ├── routes/api.php              # Authoritative API route definitions
│   ├── tests/Feature/              # Feature tests across all 16 modules
│   ├── Dockerfile                  # Multi-stage dev & production image
│   ├── composer.json
│   └── .env.example
├── frontend/
│   ├── src/
│   │   ├── assets/                 # Images and brand assets
│   │   ├── components/             # Shared & feature-specific UI dialogs/widgets
│   │   ├── composables/            # Auth, theme, and API state composables
│   │   ├── layouts/                # AdminLayout shell
│   │   ├── pages/                  # Landing, Login, and all management views
│   │   ├── plugins/                # Vuetify light/dark theme setup
│   │   ├── router/                 # Route definitions & permission guards
│   │   ├── services/               # Axios client & per-module API services
│   │   └── styles/                 # Global typography & component styles
│   ├── package.json
│   ├── vite.config.js
│   └── .env.example
├── docs/
│   └── local-demo-credentials.md   # Local development demo setup notes (dev only)
├── .gitattributes
├── .gitignore
└── README.md
```

---

## Prerequisites

- **Git**
- **PHP 8.4.1+** *(while `backend/composer.json` declares `^8.3`, `backend/composer.lock` locks Symfony v8.2 packages requiring `>= 8.4.1`; `backend/Dockerfile` uses `php:8.4-fpm-alpine`)*
- **Composer 2**
- **Node.js** and **npm** (for Vite 6 / Vue 3 frontend)
- **MySQL 8.0-compatible database** (local MySQL 8.0, Docker MySQL, or TiDB Cloud)

---

## Local Installation and Setup

### 1. Clone the Repository

```bash
git clone https://github.com/vcrstn/resotel.git
cd resotel
```

### 2. Backend Setup (`backend/`)

```bash
cd backend
composer install
```

Copy the environment template and generate an application key:

```bash
# macOS / Linux
cp .env.example .env

# Windows Command Prompt
copy .env.example .env

php artisan key:generate
```

Configure `backend/.env` with your local database connection and an initial admin password (use your own strong local values — **never commit `.env`**):

```env
APP_ENV=local
APP_DEBUG=true
APP_URL=http://localhost:8000

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=resotel
DB_USERNAME=<your_db_user>
DB_PASSWORD=<your_db_password>
DB_TIMEZONE=+08:00

CORS_ALLOWED_ORIGINS=http://localhost:5173,http://127.0.0.1:5173,http://localhost:4173

RESOTEL_ADMIN_NAME="Admin User"
RESOTEL_ADMIN_EMAIL=<your_admin_email>
RESOTEL_ADMIN_PASSWORD=<your_strong_admin_password>
```

Run database migrations and the default seeders (`RolePermissionSeeder` and `AdminUserSeeder`):

```bash
php artisan migrate
php artisan db:seed
```

Start the Laravel development server:

```bash
php artisan serve
```

The API will run at `http://127.0.0.1:8000` (health check: `http://127.0.0.1:8000/api/health`).

### 3. Frontend Setup (`frontend/`)

Open a new terminal:

```bash
cd frontend
npm install
```

Create `frontend/.env` from `frontend/.env.example`:

```bash
# macOS / Linux
cp .env.example .env

# Windows Command Prompt
copy .env.example .env
```

Ensure `frontend/.env` points to your local Laravel backend:

```env
VITE_API_BASE_URL=http://localhost:8000/api
```

*(If running on Windows Docker Desktop bind mounts and hot reload misses file edits, set `VITE_USE_POLLING=true`.)*

Start the Vite development server:

```bash
npm run dev
```

Open the local URL printed by Vite (typically `http://localhost:5173`).

---

## Demo and Test Accounts (Local Development Only)

For local testing and evaluation, Resotel includes a separate, **local-only** `DemoUserSeeder` that creates three sample staff accounts (one each for `admin`, `manager`, and `front_desk`).

- `DatabaseSeeder` does **not** call `DemoUserSeeder`.
- `DemoUserSeeder` explicitly throws a `RuntimeException` and refuses to run outside `local` or `testing` environments (`production`, `staging`, and `demo` are all blocked, even with `--force`).
- It is idempotent and leaves non-demo user accounts untouched.

To seed local demo accounts while `APP_ENV=local`:

```bash
cd backend
php artisan db:seed --class=DemoUserSeeder
```

Refer to `docs/local-demo-credentials.md` for local-only development setup details.

> **Security Warning:** Never run `DemoUserSeeder` or use local demo passwords in staging, public demos, or production environments.

---

## Testing and Quality Checks

### Backend Tests (PHPUnit)

```bash
cd backend
php artisan test
```

You can also run the Composer script defined in `backend/composer.json` (clears cached config first):

```bash
cd backend
composer test
```

### Backend Formatting (Laravel Pint)

```bash
cd backend
vendor/bin/pint --test
```

### Frontend Production Build

```bash
cd frontend
npm run build
```

*(To preview the production build locally: `npm run preview`. No frontend lint or unit-test script is currently configured in `frontend/package.json`.)*

### Latest Verified Results

Results from the most recent verification runs:

- **Backend PHPUnit suite (`php artisan test`):** `174 passed (2,734 assertions)`, 0 failed, 0 skipped.
  - Covers authentication, login security hardening (14 tests in `LoginSecurityHardeningTest`), authorization/RBAC, demo seeder guards, user provisioning, staff profiles, rooms/room types, guests, reservations, payments, front desk, housekeeping, maintenance, inquiries, dashboard, reports, and settings.
- **Laravel Pint (`vendor/bin/pint --test`):** Passed on all modified/created PHP files.
- **Frontend production build (`npm run build`):** Passed (520 modules transformed; only Vite's advisory warning about chunks over 500 kB).
- **Frontend automated tests / linting:** Not configured.
- **Live Production Verification (`https://resotel-api.onrender.com`, post-`8cc6134`):**
  - **Health endpoint (`GET /api/health`):** `HTTP 200`, `{"status":"ok","service":"resotel-api","database":"connected"}`, `Strict-Transport-Security: max-age=31536000; includeSubDomains`.
  - **Login rate-limit probe (`POST /api/auth/login`, disposable `@resotel.invalid` email within a single 60-second window):** Attempts 1–5 returned `HTTP 401` (`{"message":"Invalid email or password."}`) with `X-RateLimit-Remaining` decrementing monotonically (`4, 3, 2, 1, 0`). Attempt 6 returned `HTTP 429` with `Retry-After: 35`, `Access-Control-Expose-Headers: Retry-After`, and JSON `{"message":"Too many login attempts. Please wait before trying again.","retry_after":35}`.

---

## Development Progress

Status below reflects what exists in the repository and what has been verified. A route or page existing is **not** treated as proof of completion; each row cites the supporting backend tests or verification.

| Area | Status | Evidence / Notes |
|---|---|---|
| Database foundation & authentication (Sanctum, 26 migrations) | Complete | `AuthenticationTest` (19 tests) & `LoginSecurityHardeningTest` (14 tests): login, remember-me, logout, inactive accounts, rate limiting, generic errors, password policy/recovery, session inactivity timeout, trusted proxy resolution, audit logging, security headers, token expiration |
| RBAC & master data (3 roles, 48 permissions, staff profiles, room types) | Complete | `AuthorizationTest`, `Phase1SchemaAndRelationshipsTest`, `StaffProfileApiTest`, `RoomTypeApiTest` |
| Room management | Complete | `RoomApiTest`; UI uses `useRoomsApi` / `useRoomTypesApi` |
| Guest & reservation management | Complete | `GuestApiTest`, `ReservationApiTest`; UI uses `useGuestsApi` / `useReservationsApi` |
| Payment management (payments, refunds, voids) | Complete | `PaymentApiTest` (20 tests): integer-centavo math, duplicate-reference prevention, refund reconciliation, locking |
| Front desk operations (check-in / check-out) | Complete | `FrontDeskOperationsApiTest` (10 tests); dedicated Check In / Check Out pages use `useFrontDeskApi` |
| Housekeeping workflow | Implemented (API + UI), covered by feature tests | `HousekeepingWorkflowApiTest` (6 tests); `HousekeepingPage` uses `useHousekeepingApi`. Dedicated browser QA of this module is not documented here |
| Maintenance workflow | Implemented (API + UI), covered by feature tests | `MaintenanceWorkflowApiTest` (6 tests); `MaintenancePage` uses `useMaintenanceApi`. Dedicated browser QA of this module is not documented here |
| Dashboard, reports & settings | Implemented (API + UI), covered by feature tests | `DashboardApiTest`, `ReportApiTest`, `SettingApiTest`; Dashboard, Reports, and Settings pages use their API composables |
| Public landing page & Reservation Inquiry workflow | Complete | `InquiryApiTest` (13 tests); public form and staff `/inquiries` workspace were also verified in a local browser QA session (Admin, Manager, Front Desk, light/dark mode) |
| Admin-only login account provisioning (`POST /api/users`) | Complete for account **creation** | `UserApiTest` (6 tests) plus staff-profile `user_id` protection test; verified in a local browser QA session. Listing, editing, and deactivating existing accounts from the UI is **not** implemented |
| Frontend ↔ backend integration (staff portal) | Complete | Every staff page imports its `use*Api` composable and calls the Laravel API. Legacy `use*Management` composables, `dummyData.js`, and unused legacy dialogs remain in the codebase as unreferenced code; removing them is a pending cleanup |
| System testing & QA | Partially complete | Backend: 174 automated PHPUnit tests (2,734 assertions). Frontend: production build verified; no unit/E2E test runner configured. Local browser E2E UAT and safe production login rate-limit/health checks have been completed |
| Security hardening | Implemented and verified locally + production rate-limit smoke test | Login security hardening (`e96dcc6`) and Render/Cloudflare trusted proxy fix (`8cc6134`) are deployed. No formal third-party penetration test has been performed; Administrator 2FA is deferred |
| Deployment: frontend (Vercel) | Deployed | `https://resotel-beta.vercel.app/` responded with HTTP 200 over HTTPS. `frontend/vercel.json` provides the Vite build settings and SPA rewrite |
| Deployment: backend (Render, Docker) | Live, Deploy succeeded | `backend/Dockerfile` (`production` target, Nginx + PHP-FPM + Supervisor, `PORT=10000`) and `backend/docker/` are deployed. Verified live after `8cc6134` with `GET /api/health` returning `HTTP 200` and `POST /api/auth/login` enforcing `4, 3, 2, 1, 0 → 429` |
| Deployment: database (TiDB Cloud Starter) | Connected | `GET /api/health` on Render reports `database: connected`; TLS is supported through `MYSQL_ATTR_SSL_CA` |
| Documentation | In progress | This README and `docs/local-demo-credentials.md`. No API reference or user manual exists yet |

### Known Gaps and Pending Work

- Administrator two-factor authentication (TOTP MFA) is deferred.
- No formal third-party penetration test has been conducted.
- Production SMTP mail delivery for password recovery emails requires configuring an SMTP/provider mailer on Render (`MAIL_MAILER`, `MAIL_HOST`, etc.) and verifying live email delivery.
- No automated frontend tests (unit or E2E).
- Remove unreferenced legacy frontend code (`use*Management` composables using `dummyData.js`, legacy dialogs, `CheckInOutPage.vue`).
- UI for listing, editing, or deactivating existing login accounts.

---

## Deployment

Resotel's production setup uses three services. Their status is described in the **Development Progress** table above.

- **Frontend (Vercel):** Hosts the built Vue 3 + Vuetify 3 SPA at https://resotel-beta.vercel.app/. `frontend/vercel.json` sets the Vite build and rewrites all routes to `index.html` for client-side routing. The Vercel project needs `VITE_API_BASE_URL` set (in the Vercel dashboard, not in the repository) to the Render API base URL.
- **Backend (Render via Docker):** Built from `backend/Dockerfile` (`production` target using `php:8.4-fpm-alpine`, Nginx, PHP-FPM, and Supervisor), listening on Render's `$PORT` (default `10000`). The live API base is https://resotel-api.onrender.com/api (latest deployment: **Live, Deploy succeeded**).
- **Database (TiDB Cloud Starter):** MySQL-compatible managed database. The backend reads its connection settings from environment variables configured in Render, and supports TLS through `MYSQL_ATTR_SSL_CA`.
- **Key Security Commits Deployed:**
  - `e96dcc6` — Login authentication, password recovery, session inactivity, and audit logging hardening.
  - `8cc6134` — Trusted proxy resolution fix for Render + Cloudflare multi-hop client IP stability and login rate limiting.
- **Recommended Render Auth Environment Variables:** `FRONTEND_URL`, `CORS_ALLOWED_ORIGINS`, `CACHE_STORE=database`, `RESOTEL_AUTH_TOKEN_TTL_MINUTES` (default `1440`), `RESOTEL_AUTH_REMEMBER_TTL_MINUTES` (default `43200`), `RESOTEL_AUTH_INACTIVITY_TIMEOUT_MINUTES` (default `120`), and optional `TRUSTED_PROXIES` override.

Never commit production `.env` files, database credentials, SSL keys, or `APP_KEY` values to Git.

---

## Reservation Inquiry Workflow and Limitations

- **Public inquiries are not bookings:** Submitting the form on the landing page creates a `reservation_inquiries` record only (`POST /api/public/inquiries`). It does **not** check live room inventory, create a `Guest` record, create a `Reservation`, or process any payment.
- **Staff follow-up:** Authorized staff review inquiries in **Inquiries** (`/inquiries`), update follow-up status (`new`, `contacted`, `in_progress`, `resolved`, `rejected`), record internal notes, and manually create confirmed reservations in the **Reservations** module after verifying availability.
- **Current scope limitations:**
  - Online payment gateways and guest self-service booking/cancellation are not implemented.
  - Admin user management currently covers **account creation** (`POST /api/users`) with optional staff profile linking; a full UI for listing/editing/deactivating existing user accounts is not yet implemented.
  - Housekeeping and Maintenance employees are non-login directory records tracked by front-office/management staff.
  - Automated frontend unit/E2E tests are not yet configured in `frontend/package.json`.

---

## Security Notes

- **Login Rate Limiting:** `POST /api/auth/login` enforces **5 attempts/minute per normalized email + IP** and **20 attempts/minute per IP** via Laravel's `RateLimiter` (`AppServiceProvider.php`), returning `HTTP 429` with `Retry-After` header and matching JSON `retry_after`. `Retry-After` is exposed through CORS (`Access-Control-Expose-Headers: Retry-After`), and the login page displays a live cooldown countdown. Password recovery endpoints are independently rate-limited (`5/min` per email+IP, `15/min` per IP).
- **Generic Authentication Errors & Timing Mitigation:** Nonexistent emails, incorrect passwords, and inactive accounts all return an identical `HTTP 401` (`"Invalid email or password."`) to prevent account enumeration. A precomputed 12-round bcrypt dummy hash runs on nonexistent-email checks to reduce response-time discrepancy.
- **Password Policy & Recovery Protections:** `App\Support\PasswordPolicy` enforces a 12-character minimum (max 128), supports passphrases, and rejects common/repeated/whitespace-only passwords on staff creation, password reset, and password change. Password recovery uses single-use, 60-minute expiring tokens, returns generic `HTTP 200` responses regardless of account existence or SMTP transport failures (auditing `delivery_failed`), revokes all existing Sanctum tokens on reset, and clears `reset_token` from the browser URL immediately on mount.
- **Token Expiration, Revocation & Session Inactivity Timeout:** Sanctum Bearer tokens have configurable lifetimes (`24h` default, `30d` remember-me ceiling) plus a bounded global `sanctum.expiration`. Server-side session inactivity expiration (`RESOTEL_AUTH_INACTIVITY_TIMEOUT_MINUTES`, default `120` minutes) is enforced via `Sanctum::authenticateAccessTokensUsing`, deleting and auditing idle tokens (set to `0` only if intentionally disabled). Logout revokes the current token; password change revokes other device tokens (or all tokens if requested); password reset revokes all tokens.
- **Inactive Account Protection:** Inactive staff accounts are rejected on login (generic `401`), blocked from triggering or completing password recovery, and have previously issued tokens immediately revoked with `HTTP 403` (`account_inactive`) by `EnsureUserIsActive` across all protected API routes.
- **Authentication Audit Logging:** `App\Support\AuthAuditLogger` records `auth.login_succeeded`, `auth.login_failed`, `auth.login_rejected_inactive`, `auth.login_throttled`, `auth.logout`, `auth.token_revoked_inactive`, `auth.session_expired_inactivity`, `auth.password_reset_requested`, `auth.password_reset_completed`, `auth.password_reset_failed`, `auth.password_changed`, and `auth.password_change_failed` with hashed email identifiers, IP address, truncated user agent, and outcome. Plaintext passwords, access tokens, and reset tokens are never logged.
- **HTTPS, HSTS, CORS & Secure Cookies:** Production API responses emit `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: strict-origin-when-cross-origin`, `Content-Security-Policy: default-src 'none'; frame-ancestors 'none'`, and `Strict-Transport-Security: max-age=31536000; includeSubDomains` on HTTPS production requests. CORS origins must be explicitly configured outside `local`/`testing`, and `SESSION_SECURE_COOKIE` defaults to `true` in production.
- **Trusted Proxy & Client IP Resolution:** `App\Support\TrustedProxyConfig` configures Laravel's `TrustProxies` middleware with `'REMOTE_ADDR'`, internal Render network CIDRs, and Cloudflare's published IPv4/IPv6 edge CIDRs (with optional `TRUSTED_PROXIES` env override). Symfony strips trusted hops from the right of `X-Forwarded-For` to resolve the real client IP consistently while ignoring spoofed leftmost headers and never trusting arbitrary client-supplied headers (`CF-Connecting-IP`, `True-Client-IP`).
- **Authorization & Least-Privilege Data Exposure:** Every protected API route enforces `auth:sanctum`, `active`, and granular database-driven `permission:*` middleware (plus FormRequest `authorize()` checks). Dashboard reservations, nested guest records, staff directory responses, and inquiry handler metadata omit unnecessary PII when the caller lacks the corresponding view permissions.
- **Financial & Concurrency Integrity:** Payments use integer-centavo math, database transactions, row locking, duplicate-reference prevention (with advisory locks on MySQL), and bidirectional `ActivityLog` refund reconciliation.
- **Input & Environment Hygiene:** FormRequests validate and normalize input, SQL `LIKE` searches escape wildcards (`App\Support\SqlLike`), public inquiries enforce rate limiting and honeypot checks, `.env` files/certificates/dumps are gitignored and excluded by `.dockerignore`, `AdminUserSeeder` requires `RESOTEL_ADMIN_PASSWORD` from env, and `DemoUserSeeder` is blocked outside `local` and `testing`.
- **Security Limitations:** Administrator two-factor authentication (TOTP MFA) is deferred, and no formal third-party penetration test has been conducted. While the implemented controls significantly reduce common authentication and API risks, the application should not be considered completely vulnerability-free.

---

## Design and Branding

- **Tagline:** Stay. Relax. Reconnect.
- **Primary Brand Palette:**
  - Navy: `#142247`
  - Gold: `#E5B45C`
  - Dark background: `#111C2B`
  - Light background: `#F5F6F8`
- **Theme Support:** Light and dark modes across the staff portal.

---

## Repository & License

- **GitHub:** https://github.com/vcrstn/resotel
- **License:** Developed for academic and educational purposes.
