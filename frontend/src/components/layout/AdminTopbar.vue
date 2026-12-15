<template>
  <v-app-bar
    flat
    height="72"
    :order="order"
    color="surface"
    class="admin-topbar px-4"
  >
    <!-- GitHub-Style Hamburger Menu Toggle -->
    <v-btn
      icon
      variant="text"
      size="small"
      class="mr-2 topbar-menu-toggle"
      :aria-expanded="drawer"
      :aria-label="drawer ? 'Close menu' : 'Open menu'"
      @click="$emit('toggle-sidebar')"
    >
      <v-icon icon="mdi-menu" size="22" />
      <v-tooltip
        activator="parent"
        location="bottom"
        :offset="8"
        content-class="resotel-nav-tooltip"
      >
        {{ drawer ? 'Close menu' : 'Open menu' }}
      </v-tooltip>
    </v-btn>

    <!-- Breadcrumb / Active Module Indicator (visible on medium+ screens) -->
    <div class="d-none d-md-flex align-center mr-4">
      <span class="text-caption text-medium-emphasis">Resotel</span>
      <v-icon icon="mdi-chevron-right" size="16" class="mx-1 text-medium-emphasis" />
      <span class="text-body-2 font-weight-semibold">{{ pageTitle }}</span>
    </div>

    <!-- Search Bar matching UI design -->
    <div class="topbar-search-wrapper flex-grow-1" style="max-width: 380px">
      <v-text-field
        v-model="searchQuery"
        :placeholder="searchPlaceholder"
        prepend-inner-icon="mdi-magnify"
        variant="solo-filled"
        flat
        density="compact"
        rounded="pill"
        hide-details
        clearable
        class="topbar-search"
      />
    </div>

    <v-spacer />

    <!-- Right Actions: Theme Switch, Notifications, User Profile -->
    <div class="d-flex align-center ga-2">
      <!-- Pill-style Light / Dark Theme Toggle matching UI design -->
      <button
        type="button"
        class="theme-pill-toggle"
        :class="{ 'theme-pill-toggle--dark': isDark }"
        :aria-label="isDark ? 'Switch to Light Mode' : 'Switch to Dark Mode'"
        @click="toggleTheme"
      >
        <span class="theme-pill-toggle__track">
          <v-icon
            icon="mdi-white-balance-sunny"
            size="16"
            class="theme-pill-toggle__sun"
          />
          <v-icon
            icon="mdi-weather-night"
            size="15"
            class="theme-pill-toggle__moon"
          />
          <span class="theme-pill-toggle__thumb" />
        </span>
        <v-tooltip activator="parent" location="bottom">
          {{ isDark ? 'Dark Mode active (Click for Light)' : 'Light Mode active (Click for Dark)' }}
        </v-tooltip>
      </button>

      <!-- Notification Dropdown -->
      <v-menu location="bottom end" offset="10">
        <template #activator="{ props }">
          <v-btn
            v-bind="props"
            icon
            variant="text"
            size="small"
            class="mx-1"
            aria-label="Notifications"
          >
            <v-badge color="error" content="3" offset-x="2" offset-y="2">
              <v-icon icon="mdi-bell-outline" size="22" />
            </v-badge>
          </v-btn>
        </template>

        <v-card width="330" class="resotel-card pa-2">
          <div class="d-flex align-center justify-space-between px-3 py-2">
            <span class="text-subtitle-2 font-weight-bold">Notifications</span>
          </div>
          <v-divider class="mb-1" />
          <v-list density="compact" lines="two">
            <v-list-item
              v-for="item in sampleNotifications"
              :key="item.id"
              :title="item.title"
              :subtitle="item.time"
              rounded="md"
            >
              <template #prepend>
                <v-avatar size="34" :color="item.color" variant="tonal">
                  <v-icon :icon="item.icon" size="18" />
                </v-avatar>
              </template>
            </v-list-item>
          </v-list>
        </v-card>
      </v-menu>

      <!-- User Profile Dropdown -->
      <v-menu location="bottom end" offset="10">
        <template #activator="{ props }">
          <v-btn
            v-bind="props"
            variant="text"
            rounded="pill"
            class="px-2 text-none"
          >
            <v-avatar size="36" color="primary" class="mr-2 elevation-1">
              <span class="text-caption font-weight-bold" style="color: #EFBF04">{{ userInitials }}</span>
            </v-avatar>
            <div class="d-none d-sm-flex flex-column align-start mr-1 text-left">
              <span class="text-body-2 font-weight-semibold leading-tight">{{ displayName }}</span>
              <span class="text-caption text-medium-emphasis" style="font-size: 0.7rem; line-height: 1">
                {{ displayRole }}
              </span>
            </div>
            <v-icon icon="mdi-chevron-down" size="18" class="text-medium-emphasis" />
          </v-btn>
        </template>

        <v-card min-width="220" class="resotel-card pa-1">
          <div class="px-4 py-3">
            <div class="text-subtitle-2 font-weight-bold">{{ displayName }}</div>
            <div class="text-caption text-medium-emphasis">{{ displayEmail }}</div>
          </div>
          <v-divider />
          <v-list density="compact" class="py-1">
            <v-list-item
              v-if="can('dashboard.view')"
              prepend-icon="mdi-view-dashboard-outline"
              title="Dashboard"
              to="/"
            />
            <v-list-item
              v-if="can('settings.view')"
              prepend-icon="mdi-cog-outline"
              title="System Settings"
              to="/settings"
            />
            <v-divider v-if="can('dashboard.view') || can('settings.view')" class="my-1" />
            <v-list-item
              prepend-icon="mdi-logout"
              title="Sign Out"
              :disabled="isLoggingOut"
              @click="handleSignOut"
            />
          </v-list>
        </v-card>
      </v-menu>
    </div>
  </v-app-bar>
</template>

<script setup>
import { ref, computed } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAppTheme } from '@/composables/useAppTheme'
import { useAuth } from '@/composables/useAuth'

defineProps({
  drawer: {
    type: Boolean,
    default: false,
  },
  order: {
    type: [Number, String],
    default: 1,
  },
})

defineEmits(['toggle-sidebar'])

const route = useRoute()
const router = useRouter()
const { isDark, toggleTheme } = useAppTheme()
const { user, userInitials, can, logout } = useAuth()

const searchQuery = ref('')
const isLoggingOut = ref(false)

const displayName = computed(() => user.value?.name || 'Resotel User')
const displayEmail = computed(() => user.value?.email || '')
const displayRole = computed(() => user.value?.role_label || user.value?.role || 'Staff')

async function handleSignOut() {
  if (isLoggingOut.value) return
  isLoggingOut.value = true
  try {
    await logout()
    await router.replace('/login')
  } finally {
    isLoggingOut.value = false
  }
}

const pageTitle = computed(() => route.meta?.title || 'Dashboard')
const searchPlaceholder = computed(
  () => route.meta?.searchPlaceholder || 'Search anything...'
)

const sampleNotifications = [
  {
    id: 1,
    title: 'New reservation RSV-2026-1124 (Maria Santos)',
    time: '5 minutes ago',
    icon: 'mdi-calendar-plus',
    color: 'secondary',
  },
  {
    id: 2,
    title: 'Room 304 marked Clean & Ready by Housekeeping',
    time: '22 minutes ago',
    icon: 'mdi-broom',
    color: 'success',
  },
  {
    id: 3,
    title: 'Maintenance request logged for Family Room 402',
    time: '1 hour ago',
    icon: 'mdi-tools',
    color: 'warning',
  },
]
</script>

<style scoped>
.admin-topbar {
  border-bottom: 1px solid rgba(148, 163, 184, 0.16) !important;
  transition-duration: 0.3s !important;
  transition-timing-function: cubic-bezier(0.4, 0, 0.2, 1) !important;
}

.v-theme--resotelDark .admin-topbar {
  border-bottom: 1px solid rgba(255, 255, 255, 0.07) !important;
}

@media (prefers-reduced-motion: reduce) {
  .admin-topbar {
    transition-property: box-shadow !important;
  }
}

.topbar-search :deep(.v-field) {
  background-color: rgba(148, 163, 184, 0.12) !important;
  font-size: 0.875rem;
}

.v-theme--resotelDark .topbar-search :deep(.v-field) {
  background-color: rgba(255, 255, 255, 0.06) !important;
}

/* Custom Sun / Moon Pill Toggle matching UI Mockup */
.theme-pill-toggle {
  border: none;
  background: transparent;
  padding: 0;
  cursor: pointer;
  display: inline-flex;
  align-items: center;
}

.theme-pill-toggle__track {
  position: relative;
  width: 60px;
  height: 30px;
  border-radius: 999px;
  background-color: rgba(20, 34, 71, 0.08);
  border: 1px solid rgba(239, 191, 4, 0.45);
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 0 7px;
  transition: background-color 0.2s ease, border-color 0.2s ease;
}

.theme-pill-toggle--dark .theme-pill-toggle__track {
  background-color: rgba(239, 191, 4, 0.15);
  border-color: rgba(239, 191, 4, 0.65);
}

.theme-pill-toggle__sun {
  color: #EFBF04;
  z-index: 1;
}

.theme-pill-toggle__moon {
  color: #94A3B8;
  z-index: 1;
}

.theme-pill-toggle--dark .theme-pill-toggle__moon {
  color: #F8DA5B;
}

.theme-pill-toggle__thumb {
  position: absolute;
  top: 3px;
  left: 3px;
  width: 22px;
  height: 22px;
  border-radius: 50%;
  background: rgba(239, 191, 4, 0.28);
  transition: transform 0.22s cubic-bezier(0.4, 0, 0.2, 1);
}

.theme-pill-toggle--dark .theme-pill-toggle__thumb {
  transform: translateX(30px);
  background: rgba(239, 191, 4, 0.35);
}
</style>
