<template>
  <v-dialog
    :model-value="modelValue"
    max-width="560"
    @update:model-value="$emit('update:modelValue', $event)"
  >
    <v-card v-if="reservation" class="resotel-card pa-5">
      <!-- Header -->
      <div class="d-flex align-start justify-space-between mb-3">
        <div>
          <div class="text-caption text-medium-emphasis">Reservation Record</div>
          <div class="d-flex align-center ga-2 mt-1">
            <h3 class="text-h6 font-weight-bold tabular-nums">{{ reservation.id }}</h3>
            <StatusChip :status="reservation.status" />
          </div>
        </div>
        <v-btn
          icon="mdi-close"
          variant="text"
          size="small"
          @click="$emit('update:modelValue', false)"
        />
      </div>

      <v-divider class="mb-4" />

      <!-- Guest & Stay Grid -->
      <v-row dense class="text-body-2 mb-3">
        <!-- Guest Information -->
        <v-col cols="12" sm="6">
          <div class="detail-section pa-3 rounded-lg h-100">
            <div class="text-caption font-weight-semibold text-uppercase text-medium-emphasis mb-2">
              Guest Information
            </div>
            <div class="font-weight-semibold mb-1">{{ reservation.guestName }}</div>
            <div class="text-caption text-medium-emphasis">{{ reservation.guestEmail }}</div>
            <div class="text-caption text-medium-emphasis tabular-nums">
              {{ reservation.guestPhone || '—' }}
            </div>
          </div>
        </v-col>

        <!-- Room & Occupancy -->
        <v-col cols="12" sm="6">
          <div class="detail-section pa-3 rounded-lg h-100">
            <div class="text-caption font-weight-semibold text-uppercase text-medium-emphasis mb-2">
              Accommodation
            </div>
            <div class="font-weight-semibold mb-1">{{ reservation.roomType }}</div>
            <div class="text-caption text-medium-emphasis tabular-nums">
              {{ reservation.roomsCount || 1 }} room(s) • {{ reservation.guestsCount || 2 }} guest(s)
            </div>
            <div class="text-caption text-medium-emphasis tabular-nums">
              Physical Room:
              <span class="font-weight-medium">
                {{ reservation.roomNumber && reservation.roomNumber !== 'Unassigned' ? `Room ${reservation.roomNumber}` : 'Assigned at Check-in' }}
              </span>
            </div>
          </div>
        </v-col>
      </v-row>

      <!-- Booking Dates & Pricing Breakdown -->
      <div class="detail-section pa-3 rounded-lg text-body-2 mb-3 tabular-nums">
        <div class="text-caption font-weight-semibold text-uppercase text-medium-emphasis mb-2">
          Stay &amp; Pricing Breakdown
        </div>

        <div class="d-flex justify-space-between mb-1">
          <span class="text-medium-emphasis">Check-in</span>
          <span class="font-weight-medium">{{ reservation.checkIn }}</span>
        </div>
        <div class="d-flex justify-space-between mb-1">
          <span class="text-medium-emphasis">Check-out</span>
          <span class="font-weight-medium">{{ reservation.checkOut }}</span>
        </div>
        <div class="d-flex justify-space-between mb-1">
          <span class="text-medium-emphasis">Length of Stay</span>
          <span class="font-weight-medium">
            {{ reservation.nights }} {{ reservation.nights === 1 ? 'night' : 'nights' }}
          </span>
        </div>
        <div class="d-flex justify-space-between mb-2">
          <span class="text-medium-emphasis">Rate Calculation</span>
          <span>
            {{ formatPeso(reservation.baseRate || 3500) }} × {{ reservation.nights }} night(s) × {{ reservation.roomsCount || 1 }} room(s)
          </span>
        </div>

        <v-divider class="my-2" />

        <div class="d-flex justify-space-between align-center">
          <div>
            <span class="text-caption text-medium-emphasis mr-2">
              Payment ({{ reservation.paymentMethod || 'Card' }}):
            </span>
            <StatusChip :status="reservation.paymentStatus || 'Paid'" />
          </div>
          <div class="text-right">
            <span class="text-caption text-medium-emphasis mr-2">Total Amount</span>
            <span class="text-subtitle-1 font-weight-bold">{{ reservation.amount }}</span>
          </div>
        </div>
      </div>

      <!-- Reservation History -->
      <div
        v-if="reservation.history && reservation.history.length"
        class="detail-section pa-3 rounded-lg text-body-2"
      >
        <div class="text-caption font-weight-semibold text-uppercase text-medium-emphasis mb-2">
          Activity History
        </div>
        <div
          v-for="(entry, idx) in reservation.history"
          :key="idx"
          class="d-flex align-center justify-space-between text-caption py-1"
        >
          <span>{{ entry.action }}</span>
          <span class="text-medium-emphasis tabular-nums ml-2">{{ entry.timestamp }}</span>
        </div>
      </div>

      <v-divider class="my-4" />

      <div class="d-flex justify-end ga-2">
        <v-btn
          variant="text"
          class="text-none"
          @click="$emit('update:modelValue', false)"
        >
          Close
        </v-btn>
        <v-btn
          class="btn-gold"
          prepend-icon="mdi-pencil-outline"
          @click="$emit('edit', reservation)"
        >
          Edit Reservation
        </v-btn>
      </div>
    </v-card>
  </v-dialog>
</template>

<script setup>
import StatusChip from '@/components/common/StatusChip.vue'
import { formatPeso } from '@/composables/useReservationsManagement'

defineProps({
  modelValue: {
    type: Boolean,
    default: false,
  },
  reservation: {
    type: Object,
    default: null,
  },
})

defineEmits(['update:modelValue', 'edit'])
</script>

<style scoped>
.detail-section {
  background-color: rgba(20, 34, 71, 0.03);
  border: 1px solid rgba(148, 163, 184, 0.16);
}

.v-theme--resotelDark .detail-section {
  background-color: rgba(255, 255, 255, 0.03);
  border-color: rgba(255, 255, 255, 0.08);
}
</style>
