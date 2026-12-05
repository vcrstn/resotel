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
    {{ label || status }}
  </v-chip>
</template>

<script setup>
import { computed } from 'vue'

const props = defineProps({
  status: {
    type: String,
    required: true,
  },
  label: {
    type: String,
    default: '',
  },
})

const chipConfig = computed(() => {
  const normalized = (props.status || '').toLowerCase()
  switch (normalized) {
    case 'available':
    case 'active':
    case 'confirmed':
    case 'paid':
    case 'completed':
      return { color: 'success', icon: 'mdi-check-circle-outline' }
    case 'checked in':
    case 'occupied':
    case 'in progress':
      return { color: 'info', icon: 'mdi-account-check-outline' }
    case 'cleaning':
    case 'checked out':
    case 'refunded':
      return { color: 'secondary', icon: 'mdi-clock-check-outline' }
    case 'maintenance':
    case 'pending':
    case 'partial':
    case 'unpaid':
      return { color: 'warning', icon: 'mdi-clock-outline' }
    case 'cancelled':
    case 'inactive':
      return { color: 'error', icon: 'mdi-close-circle-outline' }
    default:
      return { color: 'primary', icon: '' }
  }
})
</script>
