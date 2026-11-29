<template>
  <v-layout class="fill-height">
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

    <!-- Main Content Container -->
    <v-main class="bg-background">
      <v-container fluid class="pa-5 pa-md-7" style="max-width: 1480px">
        <router-view />
      </v-container>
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
