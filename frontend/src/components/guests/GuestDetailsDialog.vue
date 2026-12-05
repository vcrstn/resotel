<template>
  <v-dialog
    :model-value="modelValue"
    max-width="920"
    @update:model-value="$emit('update:modelValue', $event)"
  >
    <v-card v-if="guest" class="resotel-card pa-5">
      <!-- Header -->
      <div class="d-flex align-start justify-space-between mb-3">
        <div>
          <div class="text-caption text-medium-emphasis tabular-nums">{{ guest.id }}</div>
          <div class="d-flex align-center flex-wrap ga-2 mt-1">
            <h3 class="text-h6 font-weight-bold">{{ guest.fullDisplayName || guest.name }}</h3>
            <StatusChip
              v-if="guest.isCurrentlyStaying"
              status="Checked In"
              :label="guest.currentStayLabel"
            />
          </div>
        </div>
        <v-btn
          icon="mdi-close"
          variant="text"
          size="small"
          aria-label="Close"
          @click="$emit('update:modelValue', false)"
        />
      </div>

      <v-divider class="mb-4" />

      <!-- Guest Information & Stay Summary Row -->
      <v-row dense class="mb-4 text-body-2">
        <!-- Contact & Personal Info -->
        <v-col cols="12" md="7">
          <div class="profile-section pa-3 rounded-lg h-100">
            <div class="text-caption font-weight-semibold text-uppercase text-medium-emphasis mb-2">
              Guest Information
            </div>
            <div class="d-flex justify-space-between py-1 ga-3">
              <span class="text-medium-emphasis">Full Name</span>
              <span class="font-weight-semibold text-right">{{ guest.fullDisplayName || guest.name }}</span>
            </div>
            <div class="d-flex justify-space-between py-1 ga-3">
              <span class="text-medium-emphasis">Email</span>
              <span class="text-right">{{ guest.email }}</span>
            </div>
            <div class="d-flex justify-space-between py-1 ga-3 tabular-nums">
              <span class="text-medium-emphasis">Contact Number</span>
              <span class="text-right">{{ guest.phone }}</span>
            </div>
            <div v-if="guest.address" class="d-flex justify-space-between py-1 ga-3">
              <span class="text-medium-emphasis">Address</span>
              <span class="text-right">{{ guest.address }}</span>
            </div>
          </div>
        </v-col>

        <!-- Compact Reservation Summary -->
        <v-col cols="12" md="5">
          <div class="profile-section pa-3 rounded-lg h-100 d-flex flex-column justify-space-between tabular-nums">
            <div class="text-caption font-weight-semibold text-uppercase text-medium-emphasis mb-2">
              Stay Summary
            </div>
            <div class="d-flex justify-space-between py-1">
              <span class="text-medium-emphasis">Total Reservations</span>
              <span class="font-weight-bold">{{ guest.totalReservations }}</span>
            </div>
            <div class="d-flex justify-space-between py-1">
              <span class="text-medium-emphasis">Completed Stays</span>
              <span class="font-weight-semibold">{{ guest.completedStays }}</span>
            </div>
            <div class="d-flex justify-space-between py-1">
              <span class="text-medium-emphasis">Upcoming Reservations</span>
              <span class="font-weight-semibold">{{ guest.upcomingReservations }}</span>
            </div>
            <div class="d-flex justify-space-between py-1">
              <span class="text-medium-emphasis">Last Stay</span>
              <span class="font-weight-medium">{{ guest.lastStayLabel }}</span>
            </div>
          </div>
        </v-col>
      </v-row>

      <!-- Reservation History Table -->
      <div class="text-caption font-weight-semibold text-uppercase text-medium-emphasis mb-2">
        Reservation History
      </div>

      <div class="profile-section rounded-lg overflow-hidden">
        <v-table
          v-if="guest.reservations && guest.reservations.length > 0"
          density="compact"
          class="resotel-table history-table"
        >
          <thead>
            <tr>
              <th>Reservation ID</th>
              <th>Room Type</th>
              <th>Check-in</th>
              <th>Check-out</th>
              <th>Total Amount</th>
              <th>Status</th>
            </tr>
          </thead>
          <tbody>
            <tr
              v-for="res in guest.reservations"
              :key="res.id"
              class="history-row"
              @click="$emit('inspect-reservation', res)"
            >
              <td class="font-weight-semibold tabular-nums text-no-wrap">
                <button
                  type="button"
                  class="reservation-link-btn tabular-nums"
                  @click.stop="$emit('inspect-reservation', res)"
                >
                  {{ res.id }}
                </button>
              </td>
              <td class="text-no-wrap">{{ res.roomType }}</td>
              <td class="text-medium-emphasis tabular-nums text-no-wrap">{{ res.checkIn }}</td>
              <td class="text-medium-emphasis tabular-nums text-no-wrap">{{ res.checkOut }}</td>
              <td class="font-weight-semibold tabular-nums text-no-wrap">{{ res.amount }}</td>
              <td class="text-no-wrap">
                <StatusChip :status="res.status" />
              </td>
            </tr>
          </tbody>
        </v-table>

        <div v-else class="text-center py-6 text-body-2 text-medium-emphasis">
          No reservation records associated with this guest yet.
        </div>
      </div>

      <v-divider class="my-4" />

      <!-- Footer Actions: Close | Secondary New Reservation | Primary Edit Guest -->
      <div class="d-flex flex-wrap justify-end align-center ga-2">
        <v-btn
          variant="text"
          size="small"
          class="text-none font-weight-semibold px-3"
          @click="$emit('update:modelValue', false)"
        >
          Close
        </v-btn>
        <v-btn
          variant="tonal"
          color="primary"
          height="38"
          class="px-4 text-none font-weight-semibold"
          prepend-icon="mdi-calendar-plus"
          @click="$emit('new-reservation', guest)"
        >
          New Reservation
        </v-btn>
        <v-btn
          class="btn-gold px-4"
          height="38"
          prepend-icon="mdi-pencil-outline"
          @click="$emit('edit', guest)"
        >
          Edit Guest
        </v-btn>
      </div>
    </v-card>
  </v-dialog>
</template>

<script setup>
import StatusChip from '@/components/common/StatusChip.vue'

defineProps({
  modelValue: {
    type: Boolean,
    default: false,
  },
  guest: {
    type: Object,
    default: null,
  },
})

defineEmits(['update:modelValue', 'edit', 'inspect-reservation', 'new-reservation'])
</script>

<style scoped>
.profile-section {
  background-color: rgba(20, 34, 71, 0.03);
  border: 1px solid rgba(148, 163, 184, 0.16);
}

.v-theme--resotelDark .profile-section {
  background-color: rgba(255, 255, 255, 0.03);
  border-color: rgba(255, 255, 255, 0.08);
}

.history-table :deep(th),
.history-table :deep(td) {
  padding-left: 12px !important;
  padding-right: 12px !important;
}

.history-row {
  cursor: pointer;
  transition: background-color 0.14s ease;
}

.history-row:hover {
  background-color: rgba(239, 191, 4, 0.06);
}

.reservation-link-btn {
  background: transparent;
  border: none;
  padding: 0;
  color: inherit;
  font-weight: 600;
  font-family: inherit;
  cursor: pointer;
  text-decoration: underline;
  text-decoration-color: rgba(239, 191, 4, 0.7);
  text-underline-offset: 3px;
  white-space: nowrap;
}

.reservation-link-btn:hover {
  color: #EFBF04;
}
</style>
