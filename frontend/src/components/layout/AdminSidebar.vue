<template>
  <v-navigation-drawer
    :model-value="drawer"
    :rail="rail && !isMobile"
    :permanent="!isMobile"
    :temporary="isMobile"
    width="260"
    rail-width="76"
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
      <router-link to="/" class="text-decoration-none">
        <ResotelLogo
          :compact="isRailCollapsed"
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
        v-for="item in primaryNavItems"
        :key="item.to"
        :to="item.to"
        :exact="item.exact"
        :prepend-icon="item.icon"
        :title="item.title"
        rounded="lg"
        class="sidebar-nav-item"
        :class="isCompactHeight ? 'sidebar-nav-item--compact' : 'mb-1'"
        active-class="sidebar-nav-item--active"
      >
        <template v-if="isRailCollapsed" #append>
          <v-tooltip activator="parent" location="end">
            {{ item.title }}
          </v-tooltip>
        </template>
      </v-list-item>

      <!-- Collapsible "More" Group (Expanded / Mobile Drawer) -->
      <template v-if="!isRailCollapsed">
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
              v-for="item in moreNavItems"
              :key="item.to"
              :to="item.to"
              :prepend-icon="item.icon"
              :title="item.title"
              rounded="lg"
              class="sidebar-nav-item sidebar-sub-item"
              :class="isCompactHeight ? 'sidebar-nav-item--compact' : 'mb-1'"
              active-class="sidebar-nav-item--active"
            />
          </div>
        </v-expand-transition>
      </template>

      <!-- Collapsed Rail Popover Menu for "More" Items -->
      <v-menu v-else location="end" offset="8">
        <template #activator="{ props }">
          <v-list-item
            v-bind="props"
            prepend-icon="mdi-dots-horizontal"
            title="More"
            rounded="lg"
            class="sidebar-nav-item sidebar-more-toggle"
            :class="[
              isCompactHeight ? 'sidebar-nav-item--compact' : 'mb-1',
              { 'sidebar-more-toggle--active-child': isMoreRouteActive },
            ]"
          >
            <template #append>
              <v-tooltip activator="parent" location="end">
                More
              </v-tooltip>
            </template>
          </v-list-item>
        </template>

        <v-card min-width="200" class="pa-1 resotel-card">
          <div class="text-caption font-weight-semibold px-3 py-1 text-medium-emphasis text-uppercase">
            More
          </div>
          <v-divider class="mb-1" />
          <v-list density="compact" nav>
            <v-list-item
              v-for="item in moreNavItems"
              :key="item.to"
              :to="item.to"
              :prepend-icon="item.icon"
              :title="item.title"
              rounded="lg"
              active-class="sidebar-rail-menu-item--active"
            />
          </v-list>
        </v-card>
      </v-menu>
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
                  <span>AA</span>
                </v-avatar>
              </template>
              <v-list-item-title class="text-white font-weight-semibold text-body-2">
                Admin User
              </v-list-item-title>
              <v-list-item-subtitle class="text-grey-lighten-1 text-caption">
                System Admin
              </v-list-item-subtitle>
              <template #append>
                <v-icon icon="mdi-chevron-up" size="18" color="grey-lighten-1" />
              </template>
            </v-list-item>
          </template>

          <v-card min-width="210" class="pa-1 resotel-card">
            <v-list density="compact">
              <v-list-item
                prepend-icon="mdi-cog-outline"
                title="Account Settings"
                to="/settings"
              />
              <v-divider class="my-1" />
              <v-list-item
                prepend-icon="mdi-logout"
                title="Sign Out (Login UI)"
                to="/login"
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
import { useRoute } from 'vue-router'
import { useDisplay } from 'vuetify'
import ResotelLogo from '@/components/common/ResotelLogo.vue'

const props = defineProps({
  drawer: {
    type: Boolean,
    default: true,
  },
  rail: {
    type: Boolean,
    default: false,
  },
  isMobile: {
    type: Boolean,
    default: false,
  },
})

defineEmits(['update:drawer', 'toggle-rail'])

const route = useRoute()
const { height } = useDisplay()

const primaryNavItems = [
  { title: 'Dashboard', icon: 'mdi-home-outline', to: '/', exact: true },
  { title: 'Check In', icon: 'mdi-door-open', to: '/check-in' },
  { title: 'Check Out', icon: 'mdi-exit-run', to: '/check-out' },
  { title: 'Reservations', icon: 'mdi-calendar-check-outline', to: '/reservations' },
  { title: 'Rooms', icon: 'mdi-bed-outline', to: '/rooms' },
  { title: 'Guests', icon: 'mdi-account-group-outline', to: '/guests' },
  { title: 'Payments', icon: 'mdi-credit-card-outline', to: '/payments' },
]

const moreNavItems = [
  { title: 'Housekeeping', icon: 'mdi-broom', to: '/housekeeping' },
  { title: 'Maintenance', icon: 'mdi-tools', to: '/maintenance' },
  { title: 'Reports', icon: 'mdi-chart-box-outline', to: '/reports' },
  { title: 'Settings', icon: 'mdi-cog-outline', to: '/settings' },
]

const isRailCollapsed = computed(() => props.rail && !props.isMobile)

// Compact layout for shorter laptop screens (e.g. 1366x768)
const isCompactHeight = computed(() => height.value > 0 && height.value <= 820)

const isMoreRouteActive = computed(() =>
  moreNavItems.some((item) => route.path === item.to || route.path.startsWith(`${item.to}/`))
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

const brandContainerClasses = computed(() => {
  if (isRailCollapsed.value) {
    return isCompactHeight.value ? 'align-center py-3' : 'align-center py-4'
  }
  return isCompactHeight.value ? 'align-start py-3' : 'align-center pt-6 pb-4'
})

const logoProps = computed(() => {
  if (isRailCollapsed.value) {
    return {
      iconSize: isCompactHeight.value ? 36 : 42,
      titleSize: '1.1rem',
      taglineSize: '0.62rem',
    }
  }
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
}

.v-theme--resotelDark .admin-sidebar {
  background: #142247 !important;
  border-right: 1px solid rgba(255, 255, 255, 0.08) !important;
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

.sidebar-rail-menu-item--active {
  background: rgba(239, 191, 4, 0.16) !important;
  color: #142247 !important;
  font-weight: 600 !important;
}

.v-theme--resotelDark .sidebar-rail-menu-item--active {
  color: #EFBF04 !important;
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
