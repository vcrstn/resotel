# Resotel – Hotel Reservation Management System

> **Stay. Relax. Reconnect.**

## Project Description

**Resotel** is a web-based Hotel Reservation Management System designed to streamline daily hotel operations, reservation tracking, front-desk workflows, and guest management through a modern, elegant administrative interface.

---

## Project Objectives

- Provide a centralized, intuitive administrative interface for managing hotel bookings, rooms, and guest records.
- Streamline front-desk check-in/check-out, payment tracking, housekeeping schedules, and facility maintenance workflows.
- Deliver clear operational visibility through real-time dashboard analytics, room availability summaries, and reporting views.
- Establish a clean, scalable frontend-backend separation that supports consistent user experiences across light and dark themes.

---

## Technology Stack

### Frontend (Implemented Foundation)
- **Vue 3** (Composition API with `<script setup>`)
- **Vite** (Frontend build tool and development server)
- **JavaScript** (ES Modules)
- **Vuetify 3** (Material Design component framework and theme engine)
- **Vue Router 4** (Client-side routing and navigation)
- **Axios** (HTTP client pre-configured for future API integration)
- **Material Design Icons** (`@mdi/font`)

### Backend (Planned — Not Yet Implemented)
- **Laravel** (RESTful API & business logic)
- **MySQL** (Relational database)

> **Note:** The `backend/` directory is currently reserved for upcoming Laravel development. No backend or database functionality is implemented in this initial commit.

---

## Current Features

The current repository contains the **initial frontend foundation** with sample/dummy data for UI preview:

- **Admin Login Interface (`/login`)**: Split-panel brand showcase and sign-in form (UI only; authentication logic is not yet connected).
- **Admin Dashboard (`/`)**:
  - Summary KPI cards (*Total Rooms*, *Total Reservations*, *Total Guests*, *Total Revenue*) displaying sample metrics.
  - **Reservations Overview** weekly comparison line chart (sample data).
  - **Room Availability** occupancy donut chart and status breakdown (sample data).
  - **Recent Reservations** data table with status chips (sample data).
- **Collapsible Sidebar & Top Navigation Bar**:
  - Branded Navy Blue (`#142B49`) and Gold (`#D5AD52`) navigation drawer with active route highlighting and rail/collapse mode.
  - Contextual search input, sample notification dropdown, and user profile menu.
- **Light and Dark Mode**:
  - Built with Vuetify's theme system (`resotelLight` and `resotelDark`).
  - Topbar sun/moon theme toggle with selection persisted in `localStorage`.
- **Reusable UI Components**:
  - Custom `ResotelLogo`, `StatCard`, `StatusChip`, and `PageHeader` components.
- **Placeholder Pages for System Modules**:
  - Initial UI views with clearly labeled `Dummy Data Preview` / `Sample Data` badges for *Rooms*, *Reservations*, *Guests*, *Payments*, *Check-in / Check-out*, *Housekeeping*, *Maintenance*, *Reports*, and *Settings*.

---

## Planned Modules

1. **Dashboard** – Real-time operational metrics, occupancy insights, and recent booking activity.
2. **Rooms Management** – Room inventory, room types, pricing tiers, and availability states.
3. **Reservations Management** – Booking creation, status lifecycle tracking, and schedule management.
4. **Guest Management** – Guest profiles, contact details, and stay history.
5. **Payments** – Transaction records, billing folios, and payment method tracking.
6. **Check-in / Check-out** – Front-desk arrival and departure processing.
7. **Housekeeping** – Room cleaning schedules, status updates, and staff assignments.
8. **Maintenance** – Facility repair requests, work orders, and room maintenance blocks.
9. **Reports** – Revenue, occupancy, reservation, and guest analytics.
10. **Settings** – Hotel profile configuration, user roles, and system preferences.

---

## Project Structure

```text
Resotel/
├── backend/                        # Reserved for future Laravel API development
├── frontend/                       # Vue 3 + Vite + Vuetify 3 frontend application
│   ├── public/
│   │   └── favicon.svg
│   ├── src/
│   │   ├── assets/                 # Static brand assets
│   │   ├── components/
│   │   │   ├── common/             # Reusable UI components (ResotelLogo, StatCard, StatusChip, PageHeader)
│   │   │   └── layout/             # Layout subcomponents (AdminSidebar, AdminTopbar)
│   │   ├── composables/            # Vue composables (useAppTheme)
│   │   ├── layouts/                # Page layouts (AdminLayout)
│   │   ├── pages/                  # Route views (Login, Dashboard, and module placeholder pages)
│   │   ├── plugins/                # Vuetify 3 configuration and theme definitions
│   │   ├── router/                 # Vue Router 4 route definitions
│   │   ├── services/               # Axios API client setup and isolated dummyData.js
│   │   ├── styles/                 # Global stylesheet and design tokens
│   │   ├── App.vue
│   │   └── main.js
│   ├── index.html
│   ├── package.json
│   └── vite.config.js
├── .gitignore
└── README.md
```

---

## Installation and Setup

### Prerequisites

- **Node.js** (v18.0.0 or higher recommended)
- **npm** (v9.0.0 or higher)

### Running the Frontend Locally

```bash
cd frontend
npm install
npm run dev
```

Once the development server starts, open the local URL displayed in your terminal (typically `http://localhost:5173`).

### Building for Production

```bash
cd frontend
npm run build
```

---

## Development Status

**Current Stage:** Initial Frontend Foundation (Phase 1)

- The user interface, layout architecture, navigation routing, theme system, and module placeholders are established.
- All displayed metrics, charts, and records currently use static dummy data (`frontend/src/services/dummyData.js`).
- Backend API endpoints, database migrations, and live authentication will be introduced in subsequent development phases.

---

## Team / Contributors

- *Project contributors to be listed here.*
