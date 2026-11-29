<template>
  <v-chip
    :color="chipConfig.color"
    variant="tonal"
    size="small"
    class="font-weight-semibold px-3"
  >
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
    case 'confirmed':
    case 'checked in':
    case 'paid':
    case 'completed':
      return { color: 'success' }
    case 'occupied':
    case 'in progress':
      return { color: 'info' }
    case 'checked out':
      return { color: 'secondary' }
    case 'maintenance':
    case 'pending':
      return { color: 'warning' }
    case 'cancelled':
      return { color: 'error' }
    default:
      return { color: 'primary' }
  }
})
</script>
