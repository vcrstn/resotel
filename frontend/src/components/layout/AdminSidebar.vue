<template>
  <v-navigation-drawer
    :model-value="drawer"
    :temporary="isMobile"
    :scrim="isMobile"
    mobile-breakpoint="lg"
    disable-resize-watcher
    order="0"
    :width="width"
    color="sidebar"
    class="admin-sidebar border-0"
    :class="{ 'admin-sidebar--compact': isCompactHeight }"
    @update:model-value="$emit('update:drawer', $event)"
  >
    <!-- Pinned Brand Header -->
    <template #prepend>
      <div
        class="sidebar-brand d-flex flex-column justify-center px-4"
        :class="brandContainerClasses"
      >
        <router-link to="/dashboard" class="text-decoration-none" @click="handleNavClick">
          <ResotelLogo
            :compact="false"
            :stacked="!isCompactHeight"
            :use-global-branding="true"
            :icon-size="logoProps.iconSize"
            :title-size="logoProps.titleSize"
            :tagline-size="logoProps.taglineSize"
          />
        </router-link>
      </div>

      <v-divider class="border-opacity-10 mx-4" color="white" />
    </template>

    <!-- Scrollable Grouped Navigation -->
    <v-list
      nav
      density="compact"
      class="px-3 sidebar-nav"
      :class="isCompactHeight ? 'py-2' : 'py-3'"
    >
      <!-- Standalone Dashboard -->
      <v-list-item
        v-if="showDashboardItem"
        :to="dashboardNavItem.to"
        :exact="dashboardNavItem.exact"
        :prepend-icon="dashboardNavItem.icon"
        :title="dashboardNavItem.title"
        rounded="lg"
        class="sidebar-nav-item"
        :class="isCompactHeight ? 'sidebar-nav-item--compact' : 'mb-1'"
        active-class="sidebar-nav-item--active"
        @click="handleNavClick"
      />

      <!-- Grouped Navigation Sections -->
      <template v-for="(section, sectionIndex) in visibleNavSections" :key="section.id">
        <v-divider
          v-if="sectionIndex > 0"
          class="sidebar-section-divider mx-2"
          :class="isCompactHeight ? 'my-2' : 'my-3'"
        />

        <div
          class="sidebar-section-header"
          :class="[
            isCompactHeight ? 'sidebar-section-header--compact' : '',
            sectionIndex === 0 && showDashboardItem ? 'mt-2' : '',
          ]"
        >
          <span class="sidebar-section-label">{{ section.label }}</span>

          <button
            type="button"
            class="sidebar-section-info-btn"
            :aria-label="`About ${section.label}: ${section.tooltip}`"
          >
            <v-icon icon="mdi-information-outline" size="15" />
            <v-tooltip
              activator="parent"
              location="right"
              :offset="10"
              max-width="220"
              :open-on-hover="true"
              :open-on-focus="true"
              :open-on-click="true"
              content-class="resotel-nav-tooltip"
            >
              {{ section.tooltip }}
            </v-tooltip>
          </button>
        </div>

        <v-list-item
          v-for="item in section.items"
          :key="item.to"
          :to="item.to"
          :exact="item.exact"
          :prepend-icon="item.icon"
          :title="item.title"
          rounded="lg"
          class="sidebar-nav-item"
          :class="isCompactHeight ? 'sidebar-nav-item--compact' : 'mb-1'"
          active-class="sidebar-nav-item--active"
          @click="handleNavClick"
        />
      </template>
    </v-list>

    <!-- Bottom-Anchored Admin User Card -->
    <template #append>
      <v-divider class="border-opacity-10 mx-4" color="white" />
      <div :class="isCompactHeight ? 'pa-2' : 'pa-3'">
        <v-menu location="top start" offset="8">
          <template #activator="{ props }">
            <v-list-item
              v-bind="props"
              rounded="lg"
              class="sidebar-user-card px-2"
              :class="isCompactHeight ? 'py-1' : 'py-2'"
            >
              <template #prepend>
                <v-avatar :size="isCompactHeight ? 34 : 38" class="resotel-user-avatar sidebar-user-avatar font-weight-bold">
                  <img
                    v-if="userAvatarUrl && !avatarLoadFailed"
                    :src="userAvatarUrl"
                    :alt="displayName"
                    class="sidebar-user-avatar-img"
                    @error="avatarLoadFailed = true"
                  />
                  <span v-else class="text-caption font-weight-bold">{{ userInitials }}</span>
                </v-avatar>
              </template>
              <v-list-item-title class="text-white font-weight-semibold text-body-2">
                {{ displayName }}
              </v-list-item-title>
              <v-list-item-subtitle class="text-grey-lighten-1 text-caption">
                {{ displayRole }}
              </v-list-item-subtitle>
              <template #append>
                <v-icon icon="mdi-chevron-up" size="18" color="grey-lighten-1" />
              </template>
            </v-list-item>
          </template>

          <v-card min-width="210" class="pa-1 resotel-card">
            <v-list density="compact">
              <v-list-item
                prepend-icon="mdi-account-cog-outline"
                title="Account & Settings"
                to="/settings"
                @click="handleNavClick"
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
    </template>
  </v-navigation-drawer>
</template>

<script setup>
import { ref, computed, watch } from 'vue'
import { useRouter } from 'vue-router'
import { useDisplay } from 'vuetify'
import ResotelLogo from '@/components/common/ResotelLogo.vue'
import { useAuth } from '@/composables/useAuth'

const props = defineProps({
  drawer: {
    type: Boolean,
    default: false,
  },
  width: {
    type: [Number, String],
    default: 260,
  },
  isMobile: {
    type: Boolean,
    default: false,
  },
})

const emit = defineEmits(['update:drawer'])

const router = useRouter()
const { height } = useDisplay()
const { user, userInitials, userAvatarUrl, can, logout } = useAuth()

const isLoggingOut = ref(false)
const avatarLoadFailed = ref(false)
const displayName = computed(() => user.value?.name || 'Resotel User')
const displayRole = computed(() => user.value?.role_label || user.value?.role || 'Staff')

watch(userAvatarUrl, () => {
  avatarLoadFailed.value = false
})

async function handleSignOut() {
  if (isLoggingOut.value) return
  isLoggingOut.value = true
  try {
    handleNavClick()
    await logout()
    await router.replace('/login')
  } finally {
    isLoggingOut.value = false
  }
}

const dashboardNavItem = {
  title: 'Dashboard',
  icon: 'mdi-view-grid-outline',
  to: '/dashboard',
  exact: true,
  permission: 'dashboard.view',
}

const navSections = [
  {
    id: 'front-desk',
    label: 'FRONT DESK',
    tooltip: 'Manage reservations, guest check-ins, and check-outs.',
    items: [
      { title: 'Reservations', icon: 'mdi-calendar-check-outline', to: '/reservations', permission: 'reservations.view' },
      { title: 'Check In', icon: 'mdi-login', to: '/check-in', permission: 'front_desk.check_in' },
      { title: 'Check Out', icon: 'mdi-logout', to: '/check-out', permission: 'front_desk.check_out' },
    ],
  },
  {
    id: 'hotel-management',
    label: 'HOTEL MANAGEMENT',
    tooltip: 'Manage guest records, room information, and payments.',
    items: [
      { title: 'Guests', icon: 'mdi-account-group-outline', to: '/guests', permission: 'guests.view' },
      { title: 'Rooms', icon: 'mdi-bed-outline', to: '/rooms', permission: 'rooms.view' },
      { title: 'Payments', icon: 'mdi-credit-card-outline', to: '/payments', permission: 'payments.view' },
    ],
  },
  {
    id: 'more',
    label: 'MORE',
    tooltip: 'Access additional hotel operations, reports, and system settings.',
    items: [
      { title: 'Housekeeping', icon: 'mdi-shimmer', to: '/housekeeping', permission: 'housekeeping.view' },
      { title: 'Maintenance', icon: 'mdi-wrench-outline', to: '/maintenance', permission: 'maintenance.view' },
      { title: 'Inquiries', icon: 'mdi-inbox-arrow-down-outline', to: '/inquiries', permission: 'inquiries.view' },
      { title: 'Staff Directory', icon: 'mdi-badge-account-horizontal-outline', to: '/staff', permission: 'staff_profiles.view' },
      { title: 'Reports', icon: 'mdi-chart-bar', to: '/reports', permission: 'reports.view' },
      { title: 'Settings', icon: 'mdi-cog-outline', to: '/settings' },
    ],
  },
]

const showDashboardItem = computed(
  () => !dashboardNavItem.permission || can(dashboardNavItem.permission)
)

const visibleNavSections = computed(() =>
  navSections
    .map((section) => ({
      ...section,
      items: section.items.filter((item) => !item.permission || can(item.permission)),
    }))
    .filter((section) => section.items.length > 0)
)

// Compact layout for shorter laptop screens (e.g. 1366x768)
const isCompactHeight = computed(() => height.value > 0 && height.value <= 820)

function handleNavClick() {
  if (props.isMobile) {
    emit('update:drawer', false)
  }
}

const brandContainerClasses = computed(() =>
  isCompactHeight.value ? 'align-start py-3' : 'align-center pt-5 pb-4'
)

const logoProps = computed(() => {
  if (isCompactHeight.value) {
    return {
      iconSize: 38,
      titleSize: '1.14rem',
      taglineSize: '0.62rem',
    }
  }
  return {
    iconSize: 56,
    titleSize: '1.26rem',
    taglineSize: '0.66rem',
  }
})
</script>

<style scoped>
.admin-sidebar {
  background: #142247 !important;
  transition-duration: 0.3s !important;
  transition-timing-function: cubic-bezier(0.4, 0, 0.2, 1) !important;
}

.v-theme--resotelDark .admin-sidebar {
  background: #0B132B !important;
  border-right: 1px solid #2C3B56 !important;
}

/* Subtle slim scrollbar inside the scrollable navigation region */
.admin-sidebar :deep(.v-navigation-drawer__content) {
  scrollbar-width: thin;
  scrollbar-color: transparent transparent;
}

.admin-sidebar :deep(.v-navigation-drawer__content:hover) {
  scrollbar-color: rgba(255, 255, 255, 0.2) transparent;
}

.admin-sidebar :deep(.v-navigation-drawer__content::-webkit-scrollbar) {
  width: 5px;
}

.admin-sidebar :deep(.v-navigation-drawer__content::-webkit-scrollbar-track) {
  background: transparent;
}

.admin-sidebar :deep(.v-navigation-drawer__content::-webkit-scrollbar-thumb) {
  background: transparent;
  border-radius: 9999px;
}

.admin-sidebar :deep(.v-navigation-drawer__content:hover::-webkit-scrollbar-thumb) {
  background: rgba(255, 255, 255, 0.2);
}

@media (prefers-reduced-motion: reduce) {
  .admin-sidebar {
    transition: none !important;
  }
}

.sidebar-section-divider {
  border-color: rgba(255, 255, 255, 0.08) !important;
  opacity: 1 !important;
}

.v-theme--resotelDark .sidebar-section-divider {
  border-color: rgba(44, 59, 86, 0.72) !important;
}

.sidebar-section-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 10px 10px 6px 12px;
}

.sidebar-section-header--compact {
  padding: 6px 10px 4px 12px;
}

.sidebar-section-label {
  font-size: 0.6875rem;
  font-weight: 600;
  letter-spacing: 0.08em;
  text-transform: uppercase;
  color: rgba(255, 255, 255, 0.52);
  line-height: 1.2;
  user-select: none;
}

.v-theme--resotelDark .sidebar-section-label {
  color: #78869F;
}

.sidebar-section-info-btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 22px;
  height: 22px;
  padding: 0;
  border: none;
  border-radius: 9999px;
  background: transparent;
  color: rgba(255, 255, 255, 0.42);
  cursor: pointer;
  transition: color 0.16s ease, background-color 0.16s ease;
}

.sidebar-section-info-btn:hover,
.sidebar-section-info-btn:focus-visible {
  color: #E5B45C;
  background-color: rgba(229, 180, 92, 0.12);
}

.sidebar-section-info-btn:focus-visible {
  outline: 2px solid rgba(229, 180, 92, 0.7);
  outline-offset: 1px;
}

.sidebar-nav-item {
  color: rgba(255, 255, 255, 0.8) !important;
  font-weight: 500;
  min-height: 41px !important;
  transition: background-color 0.16s ease, color 0.16s ease;
}

.sidebar-nav-item--compact {
  min-height: 38px !important;
  margin-bottom: 2px !important;
}

.sidebar-nav-item:hover {
  background-color: rgba(229, 180, 92, 0.12) !important;
  color: #FFFFFF !important;
}

.v-theme--resotelDark .sidebar-nav-item {
  color: #AAB5CC !important;
}

.v-theme--resotelDark .sidebar-nav-item:hover {
  background-color: rgba(255, 255, 255, 0.05) !important;
  color: #F4F5F8 !important;
}

/* Gold active item matching Resotel branding (Light Mode: restrained soft-gold; Dark Mode: translucent gold + 3px bar) */
.sidebar-nav-item--active {
  position: relative;
  background: #FBF4E8 !important;
  color: #142247 !important;
  font-weight: 600 !important;
  border: 1px solid #E8D3AD;
  box-shadow: 0 2px 6px rgba(11, 19, 43, 0.18);
}

.sidebar-nav-item--active::before {
  content: '';
  position: absolute;
  left: 0;
  top: 6px;
  bottom: 6px;
  width: 3px;
  border-radius: 0 3px 3px 0;
  background-color: #C89340;
}

.sidebar-nav-item--active :deep(.v-icon) {
  color: #9A6B22 !important;
  opacity: 1 !important;
}

.v-theme--resotelDark .sidebar-nav-item--active {
  position: relative;
  background: rgba(229, 180, 92, 0.12) !important;
  color: #E5B45C !important;
  font-weight: 600 !important;
  border: none;
  box-shadow: none !important;
}

.v-theme--resotelDark .sidebar-nav-item--active::before {
  content: '';
  position: absolute;
  left: 0;
  top: 6px;
  bottom: 6px;
  width: 3px;
  border-radius: 0 3px 3px 0;
  background-color: #E5B45C;
}

.v-theme--resotelDark .sidebar-nav-item--active :deep(.v-icon) {
  color: #E5B45C !important;
  opacity: 1 !important;
}

.sidebar-user-avatar {
  background-color: #1E3261 !important;
  color: #E5B45C !important;
  border: 1px solid rgba(229, 180, 92, 0.42);
  overflow: hidden;
}

.sidebar-user-avatar-img {
  width: 100%;
  height: 100%;
  object-fit: cover;
  display: block;
}

.v-theme--resotelDark .sidebar-user-avatar {
  background-color: #192640 !important;
  color: #E5B45C !important;
  border: 1px solid rgba(229, 180, 92, 0.42);
}

.sidebar-user-card {
  background-color: rgba(255, 255, 255, 0.05);
  cursor: pointer;
}

.v-theme--resotelDark .sidebar-user-card {
  background-color: rgba(25, 38, 64, 0.65);
  border: 1px solid rgba(44, 59, 86, 0.6);
}

.sidebar-user-card:hover {
  background-color: rgba(255, 255, 255, 0.1);
}

.v-theme--resotelDark .sidebar-user-card:hover {
  background-color: #202E49;
}

@media (max-height: 820px) {
  .sidebar-nav-item {
    min-height: 38px !important;
  }
}
</style>
