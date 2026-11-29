<template>
  <v-dialog
    :model-value="modelValue"
    max-width="720"
    @update:model-value="$emit('update:modelValue', $event)"
  >
    <v-card v-if="guest" class="resotel-card pa-5">
      <!-- Header -->
      <div class="d-flex align-start justify-space-between mb-3">
        <div>
          <div class="text-caption text-medium-emphasis tabular-nums">{{ guest.id }}</div>
          <div class="d-flex align-center ga-2 mt-1">
            <h3 class="text-h6 font-weight-bold">{{ guest.fullDisplayName || guest.name }}</h3>
            <StatusChip
              v-if="guest.isCurrentlyStaying"
              status="Checked In"
            />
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

      <!-- Guest Information & Stay Summary Row -->
      <v-row dense class="mb-4 text-body-2">
        <!-- Contact & Personal Info -->
        <v-col cols="12" md="7">
          <div class="profile-section pa-3 rounded-lg h-100">
            <div class="text-caption font-weight-semibold text-uppercase text-medium-emphasis mb-2">
              Guest Information
            </div>
            <div class="d-flex justify-space-between py-1">
              <span class="text-medium-emphasis">Full Name</span>
              <span class="font-weight-semibold">{{ guest.fullDisplayName || guest.name }}</span>
            </div>
            <div class="d-flex justify-space-between py-1">
              <span class="text-medium-emphasis">Email</span>
              <span>{{ guest.email }}</span>
            </div>
            <div class="d-flex justify-space-between py-1 tabular-nums">
              <span class="text-medium-emphasis">Contact Number</span>
              <span>{{ guest.phone }}</span>
            </div>
            <div v-if="guest.address" class="d-flex justify-space-between py-1">
              <span class="text-medium-emphasis">Address</span>
              <span>{{ guest.address }}</span>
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
        <v-table v-if="guest.reservations && guest.reservations.length > 0" density="compact" class="resotel-table">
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
              <td class="font-weight-semibold tabular-nums">
                <span class="reservation-link">{{ res.id }}</span>
              </td>
              <td>{{ res.roomType }}</td>
              <td class="text-medium-emphasis tabular-nums text-no-wrap">{{ res.checkIn }}</td>
              <td class="text-medium-emphasis tabular-nums text-no-wrap">{{ res.checkOut }}</td>
              <td class="font-weight-semibold tabular-nums text-no-wrap">{{ res.amount }}</td>
              <td>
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

      <div class="d-flex justify-end ga-2">
        <v-btn
          variant="text"
          size="small"
          class="text-none font-weight-semibold px-3"
          @click="$emit('update:modelValue', false)"
        >
          Close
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

defineEmits(['update:modelValue', 'edit', 'inspect-reservation'])
</script>

<style scoped>
.profile-section {
  background-color: rgba(20, 43, 73, 0.03);
  border: 1px solid rgba(148, 163, 184, 0.16);
}

.v-theme--resotelDark .profile-section {
  background-color: rgba(255, 255, 255, 0.03);
  border-color: rgba(255, 255, 255, 0.08);
}

.history-row {
  cursor: pointer;
  transition: background-color 0.14s ease;
}

.history-row:hover {
  background-color: rgba(213, 173, 82, 0.06);
}

.reservation-link {
  text-decoration: underline;
  text-decoration-color: rgba(213, 173, 82, 0.6);
  text-underline-offset: 3px;
}
</style>
