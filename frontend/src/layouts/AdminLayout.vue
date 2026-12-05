<template>
  <v-layout class="admin-shell">
    <!-- Sidebar Navigation: Pushes layout on desktop (lg+), fixed overlay drawer on < lg -->
    <AdminSidebar
      v-model:drawer="drawer"
      :width="SIDEBAR_WIDTH"
      :is-mobile="mobile"
    />

    <!-- Top Navigation Bar (shifts right on desktop when sidebar opens; stays above scrim on mobile/tablet) -->
    <AdminTopbar
      :drawer="drawer"
      :order="mobile ? -1 : 1"
      @toggle-sidebar="handleToggleSidebar"
    />

    <!-- Main Content Container with Spotify-style hover scrollbar -->
    <v-main class="bg-background admin-main">
      <div class="admin-scroll-area spotify-scroll">
        <v-container fluid class="pa-4 pa-md-6" style="max-width: 1480px">
          <router-view />
        </v-container>
      </div>
    </v-main>
  </v-layout>
</template>

<script setup>
import { ref } from 'vue'
import { useDisplay } from 'vuetify'
import AdminSidebar from '@/components/layout/AdminSidebar.vue'
import AdminTopbar from '@/components/layout/AdminTopbar.vue'

// Shared single source of truth for sidebar width (used by Vuetify layout for desktop push offset)
const SIDEBAR_WIDTH = 260

// Vuetify mobile breakpoint defaults to 'lg' (1280px): true on < lg, false on lg+
const { mobile } = useDisplay()

// Single source of truth for GitHub-style sidebar state (closed on initial load)
const drawer = ref(false)

function handleToggleSidebar() {
  drawer.value = !drawer.value
}
</script>

<style scoped>
.admin-shell {
  height: 100vh;
  overflow: hidden;
}

.admin-main {
  height: 100vh;
  width: 100%;
  min-width: 0;
  display: flex;
  flex-direction: column;
  transition: padding 0.3s cubic-bezier(0.4, 0, 0.2, 1) !important;
}

.admin-scroll-area {
  flex: 1 1 auto;
  min-width: 0;
  overflow-y: auto;
  overflow-x: hidden;
}

.admin-shell :deep(.v-navigation-drawer__scrim) {
  background-color: #0D162E !important;
  opacity: 0.42 !important;
}

@media (prefers-reduced-motion: reduce) {
  .admin-main {
    transition: none !important;
  }
}
</style>
