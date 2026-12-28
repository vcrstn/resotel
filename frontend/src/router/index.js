import { createRouter, createWebHistory } from 'vue-router'
import { setOnUnauthorizedHandler, useAuth } from '@/composables/useAuth'

import LandingPage from '@/pages/LandingPage.vue'
import LoginPage from '@/pages/LoginPage.vue'

// Lazy-load admin layout and protected management modules so public '/' loads fast
const AdminLayout = () => import('@/layouts/AdminLayout.vue')
const DashboardPage = () => import('@/pages/DashboardPage.vue')
const RoomsPage = () => import('@/pages/RoomsPage.vue')
const ReservationsPage = () => import('@/pages/ReservationsPage.vue')
const InquiriesPage = () => import('@/pages/InquiriesPage.vue')
const GuestsPage = () => import('@/pages/GuestsPage.vue')
const PaymentsPage = () => import('@/pages/PaymentsPage.vue')
const CheckInPage = () => import('@/pages/CheckInPage.vue')
const CheckOutPage = () => import('@/pages/CheckOutPage.vue')
const HousekeepingPage = () => import('@/pages/HousekeepingPage.vue')
const MaintenancePage = () => import('@/pages/MaintenancePage.vue')
const ReportsPage = () => import('@/pages/ReportsPage.vue')
const SettingsPage = () => import('@/pages/SettingsPage.vue')
const StaffDirectoryPage = () => import('@/pages/StaffDirectoryPage.vue')
const UnauthorizedPage = () => import('@/pages/UnauthorizedPage.vue')

const routes = [
  {
    path: '/',
    name: 'Landing',
    component: LandingPage,
    meta: {
      title: 'Resotel',
      public: true,
    },
  },
  {
    path: '/login',
    name: 'Login',
    component: LoginPage,
    meta: {
      title: 'Sign In',
      subtitle: 'Access the Resotel Management Portal',
      guestOnly: true,
    },
  },
  {
    path: '/_admin',
    component: AdminLayout,
    meta: {
      requiresAuth: true,
    },
    children: [
      {
        path: '/dashboard',
        name: 'Dashboard',
        component: DashboardPage,
        meta: {
          title: 'Dashboard',
          subtitle: "Here's what's happening at Resotel today.",
          searchPlaceholder: 'Search anything...',
          permission: 'dashboard.view',
        },
      },
      {
        path: '/check-in',
        name: 'CheckIn',
        component: CheckInPage,
        meta: {
          title: 'Check In',
          subtitle: 'Assign physical rooms and check in arriving guests.',
          searchPlaceholder: 'Search arrivals...',
          permission: 'front_desk.check_in',
        },
      },
      {
        path: '/check-out',
        name: 'CheckOut',
        component: CheckOutPage,
        meta: {
          title: 'Check Out',
          subtitle: 'Verify folio balances, check out guests, and release assigned rooms.',
          searchPlaceholder: 'Search checked-in guests...',
          permission: 'front_desk.check_out',
        },
      },
      {
        path: '/rooms',
        name: 'Rooms',
        component: RoomsPage,
        meta: {
          title: 'Rooms',
          subtitle: "Manage your hotel's room inventory.",
          searchPlaceholder: 'Search rooms...',
          permission: 'rooms.view',
        },
      },
      {
        path: '/reservations',
        name: 'Reservations',
        component: ReservationsPage,
        meta: {
          title: 'Reservations',
          subtitle: 'Manage guest bookings and reservation records.',
          searchPlaceholder: 'Search reservations...',
          permission: 'reservations.view',
        },
      },
      {
        path: '/inquiries',
        name: 'Inquiries',
        component: InquiriesPage,
        meta: {
          title: 'Inquiries',
          subtitle: 'Review public reservation inquiries and track staff follow-ups.',
          searchPlaceholder: 'Search inquiries...',
          permission: 'inquiries.view',
        },
      },
      {
        path: '/guests',
        name: 'Guests',
        component: GuestsPage,
        meta: {
          title: 'Guests',
          subtitle: 'Manage guest profiles and information.',
          searchPlaceholder: 'Search guests...',
          permission: 'guests.view',
        },
      },
      {
        path: '/payments',
        name: 'Payments',
        component: PaymentsPage,
        meta: {
          title: 'Payments',
          subtitle: 'Manage transactions and payments.',
          searchPlaceholder: 'Search payments...',
          permission: 'payments.view',
        },
      },
      {
        path: '/check-in-out',
        redirect: { name: 'CheckIn' },
      },
      {
        path: '/check-in-out/check-in',
        redirect: { name: 'CheckIn' },
      },
      {
        path: '/check-in-out/check-out',
        redirect: { name: 'CheckOut' },
      },
      {
        path: '/housekeeping',
        name: 'Housekeeping',
        component: HousekeepingPage,
        meta: {
          title: 'Housekeeping',
          subtitle: 'Track room cleaning schedules and housekeeping assignments.',
          searchPlaceholder: 'Search housekeeping tasks...',
          permission: 'housekeeping.view',
        },
      },
      {
        path: '/maintenance',
        name: 'Maintenance',
        component: MaintenancePage,
        meta: {
          title: 'Maintenance',
          subtitle: 'Monitor facility maintenance requests and room repairs.',
          searchPlaceholder: 'Search maintenance logs...',
          permission: 'maintenance.view',
        },
      },
      {
        path: '/staff',
        name: 'StaffDirectory',
        component: StaffDirectoryPage,
        meta: {
          title: 'Staff Directory',
          subtitle: 'Manage hotel employees across housekeeping, maintenance, and front office.',
          searchPlaceholder: 'Search staff...',
          permission: 'staff_profiles.view',
        },
      },
      {
        path: '/reports',
        name: 'Reports',
        component: ReportsPage,
        meta: {
          title: 'Reports',
          subtitle: 'View reports and analytics.',
          searchPlaceholder: 'Search reports...',
          permission: 'reports.view',
        },
      },
      {
        path: '/settings',
        name: 'Settings',
        component: SettingsPage,
        meta: {
          title: 'Settings',
          subtitle: 'Configure hotel preferences, rates, and system options.',
          searchPlaceholder: 'Search settings...',
          permission: 'settings.view',
        },
      },
      {
        path: '/unauthorized',
        name: 'Unauthorized',
        component: UnauthorizedPage,
        meta: {
          title: 'Access Restricted',
          subtitle: 'You do not have permission to view this page.',
          searchPlaceholder: 'Search anything...',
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
  history: createWebHistory(import.meta.env.BASE_URL),
  routes,
  scrollBehavior(to, _from, savedPosition) {
    if (savedPosition) {
      return savedPosition
    }
    if (to.hash) {
      return {
        el: to.hash,
        behavior: 'smooth',
      }
    }
    return { top: 0 }
  },
})

let isRedirectingToLogin = false

setOnUnauthorizedHandler((error) => {
  const current = router.currentRoute.value
  if (current?.name === 'Login' || isRedirectingToLogin) return
  isRedirectingToLogin = true
  const redirect = current?.fullPath && current.fullPath !== '/' ? current.fullPath : undefined
  const reason =
    error?.response?.data?.code === 'account_inactive' ? 'account_inactive' : 'session_expired'
  const query = { reason }
  if (redirect) {
    query.redirect = redirect
  }
  router
    .replace({
      name: 'Login',
      query,
    })
    .finally(() => {
      isRedirectingToLogin = false
    })
})

router.beforeEach(async (to) => {
  const requiresAuth = to.matched.some((record) => record.meta?.requiresAuth)
  const guestOnly = to.matched.some((record) => record.meta?.guestOnly)

  if (!requiresAuth && !guestOnly) {
    return true
  }

  const { ensureAuth, can, canAny } = useAuth()
  const authenticated = await ensureAuth()

  if (requiresAuth && !authenticated) {
    const redirect = to.fullPath && to.fullPath !== '/' ? to.fullPath : undefined
    return {
      name: 'Login',
      query: redirect ? { redirect } : undefined,
    }
  }

  if (guestOnly && authenticated) {
    return can('dashboard.view') ? { name: 'Dashboard' } : { name: 'Unauthorized' }
  }

  if (requiresAuth && authenticated && to.name !== 'Unauthorized') {
    for (const record of to.matched) {
      const requiredPermission = record.meta?.permission
      if (typeof requiredPermission === 'string' && !can(requiredPermission)) {
        return {
          name: 'Unauthorized',
          query: { from: to.fullPath },
        }
      }

      const requiredAnyPermissions = record.meta?.permissions
      if (Array.isArray(requiredAnyPermissions) && requiredAnyPermissions.length > 0 && !canAny(requiredAnyPermissions)) {
        return {
          name: 'Unauthorized',
          query: { from: to.fullPath },
        }
      }
    }
  }

  return true
})

router.afterEach((to) => {
  document.title = to.meta?.title || 'Resotel'
})

export default router
