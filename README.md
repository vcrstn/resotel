# Resotel — Hotel Reservation Management System

> **Stay. Relax. Reconnect.**

Resotel is a web-based Hotel Reservation Management System designed to streamline hotel operations through a centralized platform for room management, guest records, reservations, payments, and front-desk activities.

The project uses a Vue.js frontend, a Laravel RESTful API backend, and a MySQL relational database.

---

## Project Objectives

- Centralize hotel room, guest, and reservation records.
- Simplify room availability monitoring and booking management.
- Support payment recording, partial payments, refunds, and void transactions.
- Streamline guest arrivals, room assignments, check-in, and check-out.
- Apply role-based access control to hotel operations.
- Support housekeeping and maintenance workflows.
- Provide a modern, responsive administrative interface.

---

## Technology Stack

### Frontend

| Technology | Purpose |
|---|---|
| Vue 3 | Frontend framework |
| Composition API | Component logic |
| JavaScript (ES Modules) | Application language |
| Vite | Development server and build tool |
| Vuetify 3 | UI component framework |
| Vue Router 4 | Client-side routing |
| Axios | HTTP client |
| Material Design Icons | Interface icons |

### Backend

| Technology | Purpose |
|---|---|
| Laravel 13 | Backend framework |
| PHP 8.3+ | Backend programming language |
| Laravel Sanctum | API authentication |
| MySQL 8.0 | Relational database |
| Eloquent ORM | Database interaction |
| RESTful API | Frontend-backend communication |
| PHPUnit | Automated testing |
| Laravel Pint | Code formatting |

---

## System Modules

1. **Dashboard** — Operational overview, room statistics, reservation activity, guest information, and revenue summaries.
2. **Room Management** — Room records, room types, availability, and room status tracking.
3. **Guest Management** — Guest profiles and information associated with reservations.
4. **Reservation Management** — Reservation creation, updates, cancellation, guest associations, room assignments, and availability validation.
5. **Payment Management** — Payment recording, partial and full payments, refunds, voids, and payment status tracking.
6. **Front Desk Operations** — Arrivals, physical room assignments, check-in, in-house guest monitoring, departures, and check-out.
7. **Housekeeping** — Cleaning task assignment, progress tracking, room inspections, and room readiness management.
8. **Maintenance** — Maintenance requests, repair tracking, and room maintenance management.
9. **Reports** — Reporting and operational summaries.
10. **Settings** — System configuration and administrative preferences.

---

## Backend Architecture and Implemented Features

The backend follows a RESTful API architecture built with Laravel.

### Authentication and Authorization

- Laravel Sanctum API authentication.
- Database-driven Role-Based Access Control (RBAC).
- Permission-based API middleware.
- Active account validation.
- Role-specific access to hotel operations.

### Implemented Backend Modules

| Module | Status |
|---|---|
| Database Foundation and Authentication | Completed |
| RBAC and Master Data (Staff Profiles, Room Types) | Completed |
| Room Management | Completed |
| Guest and Reservation Management | Completed |
| Payment Management | Completed |
| Front Desk Operations | Implemented and verified locally; GitHub push pending |
| Housekeeping Workflows | Pending |
| Maintenance Workflows | Pending |

### API Endpoint Groups

The implemented backend includes these API groups:

| Endpoint | Main Operations |
|---|---|
| `/api/health` | API and database health check |
| `/api/auth` | Login, current authenticated user, logout |
| `/api/staff-profiles` | Staff profile management |
| `/api/room-types` | Room type management |
| `/api/rooms` | Room records and status management |
| `/api/guests` | Guest records |
| `/api/reservations` | Reservations, availability, cancellation, reservation payments |
| `/api/payments` | Payment records, refunds, and voids |
| `/api/front-desk` | Arrivals, in-house guests, and departures |

Reservation-specific operations also support physical room assignment, check-in, and check-out. Protected endpoints require authentication and the appropriate permissions. See `backend/routes/api.php` for the authoritative route definitions.

### Important Business Rules

- Room availability is validated against reservation dates to prevent overlapping bookings.
- Reservation room rates are preserved as snapshots so later room price changes do not rewrite historical booking prices.
- Payment amounts use integer centavo calculations to avoid floating-point rounding errors.
- Payment and reservation operations use database transactions and locking for critical updates.
- Room status changes are validated rather than allowing arbitrary transitions.
- A successful check-in changes the assigned room to occupied.
- A successful check-out changes the room to cleaning and automatically creates an unassigned housekeeping cleaning task.
- Unpaid checkout requires an authorized Admin or Manager override, a reason, and audit records.

---

## User Roles

The system uses database-driven roles and permissions to control access.

| Role | General Responsibility |
|---|---|
| Admin | System administration and authorized hotel operations |
| Manager | Hotel supervision and management |
| Front Desk | Guest reservations and front-desk operations |
| Housekeeping | Room cleaning operations |
| Maintenance | Room and facility maintenance |

Not every staff profile requires a system login account. Access is controlled by the permissions assigned to each account.

---

## Room Statuses

| Status | Description |
|---|---|
| Available | Ready for room assignment |
| Occupied | Assigned to a checked-in guest |
| Cleaning | Requires housekeeping operations |
| Maintenance | Unavailable due to maintenance |
| Inactive | Not available for normal hotel operations |

Typical room lifecycle:

`Available → Occupied → Cleaning → Available`

A room should only return to Available after the required housekeeping process confirms that it is ready.

---

## Project Structure

```text
Resotel/
├── backend/
│   ├── app/
│   │   ├── Enums/
│   │   ├── Http/
│   │   │   ├── Controllers/
│   │   │   ├── Requests/
│   │   │   └── Resources/
│   │   ├── Models/
│   │   └── Services/
│   ├── database/
│   │   ├── factories/
│   │   ├── migrations/
│   │   └── seeders/
│   ├── routes/
│   │   └── api.php
│   ├── tests/
│   ├── composer.json
│   └── .env.example
├── frontend/
│   ├── public/
│   ├── src/
│   │   ├── assets/
│   │   ├── components/
│   │   ├── composables/
│   │   ├── layouts/
│   │   ├── pages/
│   │   ├── plugins/
│   │   ├── router/
│   │   ├── services/
│   │   └── styles/
│   ├── package.json
│   └── vite.config.js
├── .gitignore
└── README.md
```

---

## Installation and Setup

### Prerequisites

- Git
- Docker Desktop with Docker Compose
- Node.js and npm (for the Vue/Vite frontend)

When PHP, Composer, and MySQL are provided by the project's Docker containers, you do **not** need to install PHP, Composer, or MySQL separately on Windows. Docker does not include these services automatically: the project's Dockerfile and Compose configuration must define the required PHP runtime, Composer tooling, and MySQL service.

**Repository note:** The current GitHub `main` branch does not yet contain a root-level Dockerfile or Docker Compose file. The container configuration used in the local development environment should be committed to the repository before these instructions can be used as a complete, reproducible Docker setup. Until then, follow the existing backend setup below only if running PHP and Composer directly on the host.

### 1. Clone the Repository

```bash
git clone https://github.com/vcrstn/resotel.git
cd resotel
```

### 2. Frontend Setup

```bash
cd frontend
npm install
npm run dev
```

Vite displays the local development URL, typically `http://localhost:5173`.

### 3. Backend Setup

The backend requires PHP 8.3+, Composer, and MySQL 8.0. These may run directly on the host **or inside Docker containers**.

For a Docker-based setup:

1. Start Docker Desktop.
2. Start the project's configured PHP/backend and MySQL services using its Docker Compose configuration.
3. Run Composer and Laravel Artisan commands inside the PHP/backend container, not directly in Windows PowerShell.
4. Configure the backend environment so Laravel connects to the MySQL service using the Compose service name as the database host (not `localhost` from inside the container).
5. Run the database migrations from the backend container.

Example commands below are for a host-based PHP setup. If using Docker, execute the equivalent commands through the configured backend container (for example, with `docker compose exec <backend-service> ...`); replace the service name with the actual name in the Compose file.

```bash
cd backend
composer install
```

Create the environment file:

**Windows Command Prompt:**
```bat
copy .env.example .env
```

**macOS / Linux:**
```bash
cp .env.example .env
```

Generate the application key:

```bash
php artisan key:generate
```

Configure the database connection and other required settings in `backend/.env`. When using Docker Compose, the database host should be the MySQL service name defined in the Compose file.

Run the migrations:

```bash
php artisan migrate
```

For host-based development, start the Laravel development server:

```bash
php artisan serve
```

The backend is normally available at `http://127.0.0.1:8000` when using the host-based Laravel server. With Docker, use the host port mapped by the backend service.

Configure the frontend API base URL to point to the local backend before testing integrated functionality. Use the project's current environment configuration.

**Security note:** Never commit `.env` files, database credentials, API tokens, or other secrets.

---

## Testing and Code Quality

Run the backend test suite:

```bash
cd backend
php artisan test
```

Run Laravel Pint in test mode:

```bash
vendor/bin/pint --test
```

### Latest Backend Verification

The latest completed Phase 2E verification reported:

- **68 PHPUnit tests passed**
- **753 assertions passed**
- **140 PHP files** passed syntax linting with zero errors
- Laravel Pint formatting check passed
- MySQL 8.0.46 rolled-back verification completed successfully

These are the reported results for the current backend test suite. Additional integration, security, and end-to-end testing remains part of the development roadmap.

---

## Development Progress

Resotel is under active development.

| Phase | Description | Status |
|---|---|---|
| Phase 1 | Database Foundation and Authentication | Completed |
| Phase 2A | RBAC and Master Data | Completed |
| Phase 2B | Room Management | Completed |
| Phase 2C | Guest and Reservation Management | Completed |
| Phase 2D | Payment Management | Completed and pushed |
| Phase 2E | Front Desk Operations | Implemented and verified locally; GitHub push pending |
| Phase 2F | Housekeeping and Maintenance Workflows | Pending |
| Phase 3 | Frontend and Backend Integration | Pending |
| Phase 4 | System Testing and Quality Assurance | Pending |
| Phase 5 | Security and Production Readiness | Pending |
| Phase 6 | Deployment and Documentation | Pending |

The frontend contains the administrative interface and module views. Full integration with the implemented backend APIs is still part of the development roadmap.

---

## Design and Branding

Resotel follows a modern, elegant, hospitality-inspired visual identity.

**Tagline:** Stay. Relax. Reconnect.

**Brand colors:**

- Navy Blue: `#142247`
- Gold: `#EFBF04`

The administrative interface supports light and dark themes and uses a responsive layout.

---

## Deployment

The frontend has an existing deployment:

**Frontend:** https://resotel-beta.vercel.app/

Backend production deployment and complete frontend-backend integration remain part of the remaining development work.

---

## Repository

GitHub: https://github.com/vcrstn/resotel

---

## License

This project is developed for academic and educational purposes.
