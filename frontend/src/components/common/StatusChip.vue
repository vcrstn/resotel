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
    {{ displayLabel }}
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

const STATUS_LABELS = {
  available: 'Available',
  active: 'Active',
  confirmed: 'Confirmed',
  paid: 'Paid',
  completed: 'Completed',
  checked_in: 'Checked In',
  checked_out: 'Checked Out',
  occupied: 'Occupied',
  in_progress: 'In Progress',
  reserved: 'Reserved',
  cleaning: 'Cleaning',
  refunded: 'Refunded',
  awaiting_inspection: 'Awaiting Inspection',
  awaiting_verification: 'Awaiting Verification',
  maintenance: 'Maintenance',
  pending: 'Pending',
  partial: 'Partial',
  partially_paid: 'Partially Paid',
  unpaid: 'Unpaid',
  on_leave: 'On Leave',
  cancelled: 'Cancelled',
  inactive: 'Inactive',
  voided: 'Voided',
  no_show: 'No Show',
  terminated: 'Terminated',
}

function normalizeStatusKey(value) {
  return String(value || '')
    .trim()
    .toLowerCase()
    .replace(/[\s-]+/g, '_')
}

function formatStatusLabel(value) {
  const raw = String(value || '').trim()
  if (!raw) return ''

  const normalized = normalizeStatusKey(raw)
  if (STATUS_LABELS[normalized]) {
    return STATUS_LABELS[normalized]
  }

  // Only auto-title-case lowercase or snake_case tokens so custom labels (e.g. "VIP") remain intact.
  if (raw.includes('_') || raw === raw.toLowerCase()) {
    return raw
      .replace(/[_-]+/g, ' ')
      .replace(/\s+/g, ' ')
      .trim()
      .split(' ')
      .map((word) => (word ? word[0].toUpperCase() + word.slice(1).toLowerCase() : ''))
      .join(' ')
  }

  return raw
}

const displayLabel = computed(() => props.label || formatStatusLabel(props.status))

const chipConfig = computed(() => {
  const normalized = normalizeStatusKey(props.status)
  switch (normalized) {
    case 'available':
    case 'active':
    case 'confirmed':
    case 'paid':
    case 'completed':
      return { color: 'success', icon: 'mdi-check-circle-outline' }
    case 'checked_in':
    case 'occupied':
      return { color: 'info', icon: 'mdi-account-check-outline' }
    case 'in_progress':
    case 'reserved':
      return { color: 'info', icon: 'mdi-progress-clock' }
    case 'cleaning':
    case 'checked_out':
    case 'refunded':
    case 'awaiting_inspection':
    case 'awaiting_verification':
      return { color: 'secondary', icon: 'mdi-clock-check-outline' }
    case 'maintenance':
    case 'pending':
    case 'partial':
    case 'partially_paid':
    case 'unpaid':
    case 'on_leave':
      return { color: 'warning', icon: 'mdi-clock-outline' }
    case 'cancelled':
    case 'inactive':
    case 'voided':
    case 'no_show':
    case 'terminated':
      return { color: 'error', icon: 'mdi-close-circle-outline' }
    default:
      return { color: 'primary', icon: '' }
  }
})
</script>
