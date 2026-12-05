import { createRouter, createWebHistory } from 'vue-router'

import AdminLayout from '@/layouts/AdminLayout.vue'
import LoginPage from '@/pages/LoginPage.vue'
import DashboardPage from '@/pages/DashboardPage.vue'
import RoomsPage from '@/pages/RoomsPage.vue'
import ReservationsPage from '@/pages/ReservationsPage.vue'
import GuestsPage from '@/pages/GuestsPage.vue'
import PaymentsPage from '@/pages/PaymentsPage.vue'
import CheckInOutPage from '@/pages/CheckInOutPage.vue'
import CheckInPage from '@/pages/CheckInPage.vue'
import CheckOutPage from '@/pages/CheckOutPage.vue'
import HousekeepingPage from '@/pages/HousekeepingPage.vue'
import MaintenancePage from '@/pages/MaintenancePage.vue'
import ReportsPage from '@/pages/ReportsPage.vue'
import SettingsPage from '@/pages/SettingsPage.vue'

const routes = [
  {
    path: '/login',
    name: 'Login',
    component: LoginPage,
    meta: {
      title: 'Sign In',
      subtitle: 'Access the Resotel Management Portal',
    },
  },
  {
    path: '/',
    component: AdminLayout,
    children: [
      {
        path: '',
        name: 'Dashboard',
        component: DashboardPage,
        meta: {
          title: 'Dashboard',
          subtitle: "Here's what's happening at Resotel today.",
          searchPlaceholder: 'Search anything...',
        },
      },
      {
        path: 'rooms',
        name: 'Rooms',
        component: RoomsPage,
        meta: {
          title: 'Rooms',
          subtitle: "Manage your hotel's room inventory.",
          searchPlaceholder: 'Search rooms...',
        },
      },
      {
        path: 'reservations',
        name: 'Reservations',
        component: ReservationsPage,
        meta: {
          title: 'Reservations',
          subtitle: 'Manage guest bookings and reservation records.',
          searchPlaceholder: 'Search reservations...',
        },
      },
      {
        path: 'guests',
        name: 'Guests',
        component: GuestsPage,
        meta: {
          title: 'Guests',
          subtitle: 'Manage guest profiles and information.',
          searchPlaceholder: 'Search guests...',
        },
      },
      {
        path: 'payments',
        name: 'Payments',
        component: PaymentsPage,
        meta: {
          title: 'Payments',
          subtitle: 'Manage transactions and payments.',
          searchPlaceholder: 'Search payments...',
        },
      },
      {
        path: 'check-in-out',
        name: 'CheckInOut',
        component: CheckInOutPage,
        meta: {
          title: 'Check-in / Check-out',
          subtitle: 'Manage guest check-ins and check-outs.',
          searchPlaceholder: 'Search reservation...',
        },
      },
      {
        path: 'check-in-out/check-in',
        name: 'CheckIn',
        component: CheckInPage,
        meta: {
          title: 'Check In',
          subtitle: 'Assign physical rooms and check in arriving guests.',
          searchPlaceholder: 'Search arrivals...',
        },
      },
      {
        path: 'check-in-out/check-out',
        name: 'CheckOut',
        component: CheckOutPage,
        meta: {
          title: 'Check Out',
          subtitle: 'Verify balances and check out departing guests.',
          searchPlaceholder: 'Search checked-in guests...',
        },
      },
      {
        path: 'housekeeping',
        name: 'Housekeeping',
        component: HousekeepingPage,
        meta: {
          title: 'Housekeeping',
          subtitle: 'Track room cleaning schedules and housekeeping assignments.',
          searchPlaceholder: 'Search housekeeping tasks...',
        },
      },
      {
        path: 'maintenance',
        name: 'Maintenance',
        component: MaintenancePage,
        meta: {
          title: 'Maintenance',
          subtitle: 'Monitor facility maintenance requests and room repairs.',
          searchPlaceholder: 'Search maintenance logs...',
        },
      },
      {
        path: 'reports',
        name: 'Reports',
        component: ReportsPage,
        meta: {
          title: 'Reports',
          subtitle: 'View reports and analytics.',
          searchPlaceholder: 'Search reports...',
        },
      },
      {
        path: 'settings',
        name: 'Settings',
        component: SettingsPage,
        meta: {
          title: 'Settings',
          subtitle: 'Configure hotel preferences, rates, and system options.',
          searchPlaceholder: 'Search settings...',
        },
      },
    ],
  },
  {
    path: '/:pathMatch(.*)*',
    redirect: '/',
  },
]

const router = createRouter({
  history: createWebHistory(),
  routes,
})

router.afterEach((to) => {
  const pageTitle = to.meta?.title ? `${to.meta.title} — Resotel` : 'Resotel'
  document.title = pageTitle
})

export default router
