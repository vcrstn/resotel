# Resotel — Local Demo Login Credentials (Development Only)

> **WARNING: FOR LOCAL DEVELOPMENT & TESTING ONLY**
>
> These demo accounts use a shared, publicly documented password (`ResotelDemo2026!`).
> **Never seed, enable, or deploy these credentials in staging or production environments.**
> `DemoUserSeeder` is excluded from `DatabaseSeeder` and explicitly refuses to run outside `local` or `testing` environments.

## Demo Staff Accounts

Resotel defines exactly three system login roles (`admin`, `manager`, `front_desk`). Housekeeping and maintenance personnel are non-login employee records managed in the Staff Directory (`staff_profiles`) and do not have system login accounts.

| Role | Role Slug | Email | Shared Local Password | Key Access Summary |
|---|---|---|---|---|
| **Administrator** | `admin` | `admin@resotel.test` | `ResotelDemo2026!` | Full system access (all 46 permissions), including Settings updates, Reports & exports, Staff/Room management, and admin RBAC permissions. |
| **Manager** | `manager` | `manager@resotel.test` | `ResotelDemo2026!` | Hotel-wide operations (40 permissions): Dashboard, Inquiries, Reservations, Guests, Rooms/Room Types, Payments (incl. Refund/Void & unpaid checkout override), Housekeeping/Maintenance assignment & verification, Staff Directory management, Reports & exports, and read-only Settings view. |
| **Front Desk** | `front_desk` | `frontdesk@resotel.test` | `ResotelDemo2026!` | Daily front-office operations (25 permissions): Dashboard, Inquiries, Reservations, Guests, Check-In/Check-Out (settled), Payment recording, Housekeeping start/report/confirm, Maintenance reporting/status updates, and read-only Rooms/Room Types/Staff Directory. No access to Reports, Settings, Refunds/Voids, or Staff/Room management. |

## How to Seed Demo Accounts Locally

Run the dedicated seeder from the `backend/` directory while `APP_ENV` is `local` (or `testing` during automated test runs):

```bash
cd backend
php artisan db:seed --class=DemoUserSeeder
```

### Seeding Safety Guarantees
- **Idempotent:** Running the command multiple times will not create duplicate accounts.
- **Non-destructive:** Only manages the three `@resotel.test` demo accounts; existing users and real staff accounts are untouched.
- **Production-blocked:** Throws a `RuntimeException` if invoked when `APP_ENV=production` or any environment outside `local` or `testing` (including `staging` and `demo`).
- **Separate from production seeds:** `DatabaseSeeder` does **not** call `DemoUserSeeder`.
