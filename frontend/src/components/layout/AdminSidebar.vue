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
    <!-- Brand Header (compact horizontal on shorter laptop viewports; spacious stacked on taller screens) -->
    <div
      class="sidebar-brand d-flex flex-column justify-center px-4"
      :class="brandContainerClasses"
    >
      <router-link to="/dashboard" class="text-decoration-none" @click="handleNavClick">
        <ResotelLogo
          :compact="false"
          :stacked="!isCompactHeight"
          :icon-size="logoProps.iconSize"
          :title-size="logoProps.titleSize"
          :tagline-size="logoProps.taglineSize"
        />
      </router-link>
    </div>

    <v-divider class="border-opacity-10 mx-4" :class="isCompactHeight ? 'mb-1' : 'mb-2'" color="white" />

    <!-- Primary & Collapsible More Navigation -->
    <v-list
      nav
      density="compact"
      class="px-3 sidebar-nav"
      :class="isCompactHeight ? 'py-1' : 'py-2'"
    >
      <!-- Primary Frequently Used Modules -->
      <v-list-item
        v-for="item in visiblePrimaryNavItems"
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

      <!-- Collapsible "More" Group -->
      <template v-if="visibleMoreNavItems.length > 0">
        <v-list-item
          prepend-icon="mdi-dots-horizontal"
          title="More"
          rounded="lg"
          class="sidebar-nav-item sidebar-more-toggle"
          :class="[
            isCompactHeight ? 'sidebar-nav-item--compact' : 'mb-1',
            { 'sidebar-more-toggle--active-child': isMoreRouteActive && !moreExpanded },
          ]"
          :aria-expanded="moreExpanded"
          @click="moreExpanded = !moreExpanded"
        >
          <template #append>
            <v-icon
              :icon="moreExpanded ? 'mdi-chevron-up' : 'mdi-chevron-down'"
              size="18"
              class="sidebar-more-chevron"
            />
          </template>
        </v-list-item>

        <v-expand-transition>
          <div v-show="moreExpanded" class="sidebar-more-group pl-2">
            <v-list-item
              v-for="item in visibleMoreNavItems"
              :key="item.to"
              :to="item.to"
              :prepend-icon="item.icon"
              :title="item.title"
              rounded="lg"
              class="sidebar-nav-item sidebar-sub-item"
              :class="isCompactHeight ? 'sidebar-nav-item--compact' : 'mb-1'"
              active-class="sidebar-nav-item--active"
              @click="handleNavClick"
            />
          </div>
        </v-expand-transition>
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
                <v-avatar :size="isCompactHeight ? 34 : 38" color="secondary" class="font-weight-bold text-primary">
                  <span>{{ userInitials }}</span>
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
              <template v-if="can('settings.view')">
                <v-list-item
                  prepend-icon="mdi-cog-outline"
                  title="Account Settings"
                  to="/settings"
                  @click="handleNavClick"
                />
                <v-divider class="my-1" />
              </template>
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
import { useRoute, useRouter } from 'vue-router'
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

const route = useRoute()
const router = useRouter()
const { height } = useDisplay()
const { user, userInitials, can, logout } = useAuth()

const isLoggingOut = ref(false)
const displayName = computed(() => user.value?.name || 'Resotel User')
const displayRole = computed(() => user.value?.role_label || user.value?.role || 'Staff')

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

const primaryNavItems = [
  { title: 'Dashboard', icon: 'mdi-home-outline', to: '/dashboard', exact: true, permission: 'dashboard.view' },
  { title: 'Check In', icon: 'mdi-door-open', to: '/check-in', permission: 'front_desk.check_in' },
  { title: 'Check Out', icon: 'mdi-exit-run', to: '/check-out', permission: 'front_desk.check_out' },
  { title: 'Reservations', icon: 'mdi-calendar-check-outline', to: '/reservations', permission: 'reservations.view' },
  { title: 'Rooms', icon: 'mdi-bed-outline', to: '/rooms', permission: 'rooms.view' },
  { title: 'Guests', icon: 'mdi-account-group-outline', to: '/guests', permission: 'guests.view' },
  { title: 'Payments', icon: 'mdi-credit-card-outline', to: '/payments', permission: 'payments.view' },
]

const moreNavItems = [
  { title: 'Inquiries', icon: 'mdi-inbox-arrow-down-outline', to: '/inquiries', permission: 'inquiries.view' },
  { title: 'Housekeeping', icon: 'mdi-broom', to: '/housekeeping', permission: 'housekeeping.view' },
  { title: 'Maintenance', icon: 'mdi-tools', to: '/maintenance', permission: 'maintenance.view' },
  { title: 'Staff Directory', icon: 'mdi-badge-account-horizontal-outline', to: '/staff', permission: 'staff_profiles.view' },
  { title: 'Reports', icon: 'mdi-chart-box-outline', to: '/reports', permission: 'reports.view' },
  { title: 'Settings', icon: 'mdi-cog-outline', to: '/settings', permission: 'settings.view' },
]

const visiblePrimaryNavItems = computed(() =>
  primaryNavItems.filter((item) => !item.permission || can(item.permission))
)

const visibleMoreNavItems = computed(() =>
  moreNavItems.filter((item) => !item.permission || can(item.permission))
)

// Compact layout for shorter laptop screens (e.g. 1366x768)
const isCompactHeight = computed(() => height.value > 0 && height.value <= 820)

const isMoreRouteActive = computed(() =>
  visibleMoreNavItems.value.some((item) => route.path === item.to || route.path.startsWith(`${item.to}/`))
)

const moreExpanded = ref(isMoreRouteActive.value)

watch(
  () => route.path,
  () => {
    if (isMoreRouteActive.value) {
      moreExpanded.value = true
    }
  }
)

function handleNavClick() {
  if (props.isMobile) {
    emit('update:drawer', false)
  }
}

const brandContainerClasses = computed(() =>
  isCompactHeight.value ? 'align-start py-3' : 'align-center pt-6 pb-4'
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
    iconSize: 62,
    titleSize: '1.28rem',
    taglineSize: '0.68rem',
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
  background: #142247 !important;
  border-right: 1px solid rgba(255, 255, 255, 0.08) !important;
}

@media (prefers-reduced-motion: reduce) {
  .admin-sidebar {
    transition: none !important;
  }
}

.sidebar-nav-item {
  color: rgba(255, 255, 255, 0.78) !important;
  font-weight: 500;
  min-height: 43px !important;
  transition: all 0.16s ease;
}

.sidebar-nav-item--compact {
  min-height: 40px !important;
  margin-bottom: 2px !important;
}

.sidebar-sub-item {
  min-height: 40px !important;
}

.sidebar-nav-item:hover {
  background-color: rgba(239, 191, 4, 0.14) !important;
  color: #FFFFFF !important;
}

.sidebar-more-toggle {
  cursor: pointer;
}

.sidebar-more-toggle--active-child {
  background-color: rgba(239, 191, 4, 0.14) !important;
  color: #EFBF04 !important;
}

.sidebar-more-group {
  border-left: 1px solid rgba(255, 255, 255, 0.12);
  margin-left: 14px;
}

/* Gold active item matching Resotel branding */
.sidebar-nav-item--active {
  background: linear-gradient(90deg, #EFBF04 0%, #D9AD04 100%) !important;
  color: #142247 !important;
  font-weight: 700 !important;
  box-shadow: 0 4px 12px rgba(239, 191, 4, 0.25);
}

.sidebar-nav-item--active :deep(.v-icon) {
  color: #142247 !important;
  opacity: 1 !important;
}

.sidebar-user-card {
  background-color: rgba(255, 255, 255, 0.05);
  cursor: pointer;
}

.sidebar-user-card:hover {
  background-color: rgba(255, 255, 255, 0.1);
}

@media (max-height: 820px) {
  .sidebar-nav-item {
    min-height: 40px !important;
  }
}
</style>
