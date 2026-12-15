<template>
  <div class="d-flex align-center justify-center py-10 py-md-16">
    <v-card class="resotel-card pa-8 text-center" max-width="520" width="100%">
      <v-avatar color="error" variant="tonal" size="68" class="mb-5">
        <v-icon icon="mdi-shield-lock-outline" size="36" />
      </v-avatar>

      <h1 class="text-h5 font-weight-bold mb-2">Access Restricted</h1>

      <p class="text-body-2 text-medium-emphasis mb-4">
        Your current account role
        <span v-if="roleLabel" class="font-weight-semibold text-high-emphasis">({{ roleLabel }})</span>
        does not have permission to access this module.
      </p>

      <v-alert
        v-if="attemptedPath"
        type="warning"
        variant="tonal"
        density="compact"
        class="text-left text-caption mb-6"
      >
        Restricted page: <span class="font-weight-semibold">{{ attemptedPath }}</span>
      </v-alert>

      <div class="d-flex flex-wrap justify-center ga-3">
        <v-btn
          v-if="can('dashboard.view')"
          color="primary"
          variant="flat"
          prepend-icon="mdi-home-outline"
          class="text-none"
          :to="{ name: 'Dashboard' }"
        >
          Back to Dashboard
        </v-btn>

        <v-btn
          variant="outlined"
          color="primary"
          prepend-icon="mdi-arrow-left"
          class="text-none"
          @click="handleGoBack"
        >
          Go Back
        </v-btn>
      </div>
    </v-card>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuth } from '@/composables/useAuth'

const route = useRoute()
const router = useRouter()
const { user, can } = useAuth()

const roleLabel = computed(() => user.value?.role_label || user.value?.role || '')
const attemptedPath = computed(() => {
  const from = route.query?.from
  if (typeof from === 'string' && from.startsWith('/') && !from.startsWith('//')) {
    return from
  }
  return ''
})

function handleGoBack() {
  if (window.history.length > 1) {
    router.back()
    return
  }

  if (can('dashboard.view')) {
    router.replace({ name: 'Dashboard' })
  }
}
</script>
