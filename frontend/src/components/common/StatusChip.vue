<template>
  <v-chip
    :color="chipConfig.color"
    variant="tonal"
    size="small"
    class="font-weight-semibold px-3"
  >
    <v-icon
      v-if="chipConfig.icon"
      :icon="chipConfig.icon"
      size="13"
      start
    />
    {{ status }}
  </v-chip>
</template>

<script setup>
import { computed } from 'vue'

const props = defineProps({
  status: {
    type: String,
    required: true,
  },
})

const chipConfig = computed(() => {
  const normalized = (props.status || '').toLowerCase()
  switch (normalized) {
    case 'available':
    case 'active':
    case 'confirmed':
    case 'checked in':
    case 'paid':
    case 'completed':
      return { color: 'success', icon: 'mdi-check-circle-outline' }
    case 'occupied':
    case 'in progress':
      return { color: 'info', icon: 'mdi-account-clock-outline' }
    case 'cleaning':
    case 'checked out':
      return { color: 'secondary', icon: 'mdi-sparkles' }
    case 'maintenance':
    case 'pending':
      return { color: 'warning', icon: 'mdi-wrench-clock' }
    case 'cancelled':
    case 'inactive':
      return { color: 'error', icon: 'mdi-close-circle-outline' }
    default:
      return { color: 'primary', icon: '' }
  }
})
</script>
