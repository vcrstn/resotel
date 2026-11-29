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
    @update:model-value="$emit('update:drawer', $event)"
  >
    <!-- Brand Header -->
    <div
      class="sidebar-brand d-flex flex-column align-center justify-center px-3"
      :class="rail && !isMobile ? 'py-4' : 'pt-6 pb-4'"
    >
      <router-link to="/" class="text-decoration-none">
        <ResotelLogo
          :compact="rail && !isMobile"
          :stacked="true"
          :icon-size="rail && !isMobile ? 42 : 62"
          title-size="1.28rem"
          tagline-size="0.68rem"
        />
      </router-link>
    </div>

    <v-divider class="border-opacity-10 mx-4 mb-2" color="white" />

    <!-- Navigation List -->
    <v-list nav density="comfortable" class="px-3 py-2 sidebar-nav">
      <v-list-item
        v-for="item in navItems"
        :key="item.to"
        :to="item.to"
        :exact="item.exact"
        :prepend-icon="item.icon"
        :title="item.title"
        rounded="lg"
        class="sidebar-nav-item mb-1"
        active-class="sidebar-nav-item--active"
      >
        <template v-if="rail && !isMobile" #append>
          <v-tooltip activator="parent" location="end">
            {{ item.title }}
          </v-tooltip>
        </template>
      </v-list-item>
    </v-list>

    <!-- Footer User Summary & Collapse Toggle -->
    <template #append>
      <v-divider class="border-opacity-10 mx-4" color="white" />
      <div class="pa-3">
        <v-menu location="top start" offset="8">
          <template #activator="{ props }">
            <v-list-item
              v-bind="props"
              rounded="lg"
              class="sidebar-user-card px-2 py-2"
            >
              <template #prepend>
                <v-avatar size="38" color="secondary" class="font-weight-bold text-primary">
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
import ResotelLogo from '@/components/common/ResotelLogo.vue'

defineProps({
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

const navItems = [
  { title: 'Dashboard', icon: 'mdi-home-outline', to: '/', exact: true },
  { title: 'Rooms', icon: 'mdi-bed-outline', to: '/rooms' },
  { title: 'Reservations', icon: 'mdi-calendar-check-outline', to: '/reservations' },
  { title: 'Guests', icon: 'mdi-account-group-outline', to: '/guests' },
  { title: 'Payments', icon: 'mdi-credit-card-outline', to: '/payments' },
  { title: 'Check-in / Check-out', icon: 'mdi-door-open', to: '/check-in-out' },
  { title: 'Housekeeping', icon: 'mdi-broom', to: '/housekeeping' },
  { title: 'Maintenance', icon: 'mdi-tools', to: '/maintenance' },
  { title: 'Reports', icon: 'mdi-chart-box-outline', to: '/reports' },
  { title: 'Settings', icon: 'mdi-cog-outline', to: '/settings' },
]
</script>

<style scoped>
.admin-sidebar {
  background: linear-gradient(180deg, #142B49 0%, #10233C 100%) !important;
}

.v-theme--resotelDark .admin-sidebar {
  background: linear-gradient(180deg, #0E1826 0%, #0A121D 100%) !important;
  border-right: 1px solid rgba(255, 255, 255, 0.06) !important;
}

.sidebar-nav-item {
  color: rgba(255, 255, 255, 0.78) !important;
  font-weight: 500;
  transition: all 0.16s ease;
}

.sidebar-nav-item:hover {
  background-color: rgba(213, 173, 82, 0.14) !important;
  color: #FFFFFF !important;
}

/* Gold active item matching the uploaded design mockup */
.sidebar-nav-item--active {
  background: linear-gradient(90deg, #D5AD52 0%, #C79E42 100%) !important;
  color: #142B49 !important;
  font-weight: 700 !important;
  box-shadow: 0 4px 12px rgba(213, 173, 82, 0.25);
}

.sidebar-nav-item--active :deep(.v-icon) {
  color: #142B49 !important;
  opacity: 1 !important;
}

.sidebar-user-card {
  background-color: rgba(255, 255, 255, 0.05);
  cursor: pointer;
}

.sidebar-user-card:hover {
  background-color: rgba(255, 255, 255, 0.1);
}
</style>
