<template>
  <v-layout class="admin-shell">
    <!-- Collapsible Sidebar Navigation -->
    <AdminSidebar
      v-model:drawer="drawer"
      :rail="rail"
      :is-mobile="mobile"
    />

    <!-- Top Navigation Bar -->
    <AdminTopbar
      :rail="rail"
      :is-mobile="mobile"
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
import { ref, watch } from 'vue'
import { useDisplay } from 'vuetify'
import AdminSidebar from '@/components/layout/AdminSidebar.vue'
import AdminTopbar from '@/components/layout/AdminTopbar.vue'

const { mobile } = useDisplay()

const drawer = ref(true)
const rail = ref(false)

watch(
  mobile,
  (isMobileView) => {
    if (isMobileView) {
      drawer.value = false
      rail.value = false
    } else {
      drawer.value = true
    }
  },
  { immediate: true }
)

function handleToggleSidebar() {
  if (mobile.value) {
    drawer.value = !drawer.value
  } else {
    rail.value = !rail.value
  }
}
</script>

<style scoped>
.admin-shell {
  height: 100vh;
  overflow: hidden;
}

.admin-main {
  height: 100vh;
  display: flex;
  flex-direction: column;
}

.admin-scroll-area {
  flex: 1 1 auto;
  overflow-y: auto;
  overflow-x: hidden;
}
</style>
