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

    <!-- Breadcrumb / Active Module Indicator -->
    <div class="d-flex align-center mr-4 min-w-0">
      <span class="d-none d-sm-inline text-caption text-medium-emphasis">{{ hotelName }}</span>
      <v-icon
        icon="mdi-chevron-right"
        size="16"
        class="d-none d-sm-inline-flex mx-1 text-medium-emphasis"
      />
      <span class="text-body-2 font-weight-semibold text-truncate">{{ pageTitle }}</span>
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
            <v-icon icon="mdi-bell-outline" size="22" />
          </v-btn>
        </template>

        <v-card width="320" class="resotel-card pa-2">
          <div class="d-flex align-center justify-space-between px-3 py-2">
            <span class="text-subtitle-2 font-weight-bold">Notifications</span>
          </div>
          <v-divider class="mb-2" />
          <div class="d-flex flex-column align-center justify-center text-center px-4 py-6">
            <v-avatar size="40" color="primary" variant="tonal" class="mb-2">
              <v-icon icon="mdi-bell-check-outline" size="20" />
            </v-avatar>
            <div class="text-body-2 font-weight-medium">No notifications</div>
            <div class="text-caption text-medium-emphasis mt-1">
              You're all caught up.
            </div>
          </div>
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
            <v-avatar size="36" class="resotel-user-avatar topbar-user-avatar mr-2">
              <img
                v-if="userAvatarUrl && !avatarLoadFailed"
                :src="userAvatarUrl"
                :alt="displayName"
                class="topbar-user-avatar-img"
                @error="avatarLoadFailed = true"
              />
              <span v-else class="text-caption font-weight-bold">{{ userInitials }}</span>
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
              to="/dashboard"
            />
            <v-list-item
              prepend-icon="mdi-account-cog-outline"
              title="Account & Settings"
              to="/settings"
            />
            <v-divider class="my-1" />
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
import { ref, computed, watch, onMounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAppTheme } from '@/composables/useAppTheme'
import { useAuth } from '@/composables/useAuth'
import { useHotelBranding } from '@/composables/useHotelBranding'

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
const { user, userInitials, userAvatarUrl, can, logout } = useAuth()
const { hotelName, fetchBranding } = useHotelBranding()

const isLoggingOut = ref(false)
const avatarLoadFailed = ref(false)

watch(userAvatarUrl, () => {
  avatarLoadFailed.value = false
})

onMounted(() => {
  fetchBranding()
})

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
</script>

<style scoped>
.admin-topbar {
  border-bottom: 1px solid #CBD5E1 !important;
  box-shadow: 0 1px 4px rgba(20, 34, 71, 0.04) !important;
  transition-duration: 0.3s !important;
  transition-timing-function: cubic-bezier(0.4, 0, 0.2, 1) !important;
}

.v-theme--resotelDark .admin-topbar {
  background-color: #142038 !important;
  border-bottom: 1px solid #2C3B56 !important;
  box-shadow: none !important;
}

@media (prefers-reduced-motion: reduce) {
  .admin-topbar {
    transition-property: box-shadow !important;
  }
}

.topbar-user-avatar {
  overflow: hidden;
}

.topbar-user-avatar-img {
  width: 100%;
  height: 100%;
  object-fit: cover;
  display: block;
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
  background-color: #F8FAFC;
  border: 1px solid #E8D3AD;
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 0 7px;
  transition: background-color 0.2s ease, border-color 0.2s ease;
}

.theme-pill-toggle--dark .theme-pill-toggle__track {
  background-color: rgba(229, 180, 92, 0.12);
  border-color: rgba(229, 180, 92, 0.42);
}

.theme-pill-toggle__sun {
  color: #C89340;
  z-index: 1;
}

.theme-pill-toggle__moon {
  color: #94A3B8;
  z-index: 1;
}

.theme-pill-toggle--dark .theme-pill-toggle__moon {
  color: #E5B45C;
}

.theme-pill-toggle__thumb {
  position: absolute;
  top: 3px;
  left: 3px;
  width: 22px;
  height: 22px;
  border-radius: 50%;
  background: #FBF4E8;
  border: 1px solid #E8D3AD;
  transition: transform 0.22s cubic-bezier(0.4, 0, 0.2, 1);
}

.theme-pill-toggle--dark .theme-pill-toggle__thumb {
  transform: translateX(30px);
  background: rgba(229, 180, 92, 0.28);
  border: none;
}
</style>
