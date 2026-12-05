<template>
  <div>
    <PageHeader
      title="Check In"
      subtitle="Assign physical rooms and check in arriving guests."
    >
      <template #actions>
        <v-btn
          :to="{ name: 'CheckOut' }"
          variant="tonal"
          height="38"
          prepend-icon="mdi-exit-run"
          class="text-none font-weight-semibold px-4"
        >
          Go to Check Out
        </v-btn>
      </template>
    </PageHeader>

    <v-card class="resotel-card pa-4">
      <div class="d-flex flex-column flex-sm-row align-stretch align-sm-center justify-space-between ga-3 mb-4">
        <div class="text-body-2 text-medium-emphasis tabular-nums">
          Arrivals Ready for Check-In:
          <strong class="text-high-emphasis">{{ filteredArrivals.length }}</strong>
        </div>

        <div class="checkin-search-field">
          <v-text-field
            v-model="searchQuery"
            placeholder="Search ID or guest name..."
            prepend-inner-icon="mdi-magnify"
            density="compact"
            variant="outlined"
            hide-details
            clearable
          />
        </div>
      </div>

      <v-table class="resotel-table">
        <thead>
          <tr>
            <th>Reservation ID</th>
            <th>Guest Name</th>
            <th>Room Type</th>
            <th>Check-in Date</th>
            <th>Check-out Date</th>
            <th>Payment Status</th>
            <th class="text-right">Action</th>
          </tr>
        </thead>

        <tbody>
          <template v-if="filteredArrivals.length > 0">
            <tr v-for="item in filteredArrivals" :key="item.id">
              <td class="font-weight-semibold text-no-wrap tabular-nums">
                <button
                  type="button"
                  class="id-link font-weight-semibold tabular-nums text-no-wrap"
                  @click="openReservationDetails(item)"
                >
                  {{ item.id }}
                </button>
              </td>

              <td class="font-weight-medium">
                {{ item.guestName }}
              </td>

              <td>
                <span>{{ item.roomType }}</span>
                <span
                  v-if="item.roomsCount && item.roomsCount > 1"
                  class="text-caption text-medium-emphasis ml-1 tabular-nums"
                >
                  (×{{ item.roomsCount }})
                </span>
              </td>

              <td class="text-no-wrap text-medium-emphasis tabular-nums">
                {{ item.checkIn }}
              </td>

              <td class="text-no-wrap text-medium-emphasis tabular-nums">
                {{ item.checkOut }}
              </td>

              <td>
                <StatusChip :status="item.paymentStatus || 'Pending'" />
              </td>

              <td class="text-right text-no-wrap">
                <v-btn
                  size="small"
                  class="btn-gold px-3"
                  prepend-icon="mdi-door-open"
                  @click="openCheckInDialog(item)"
                >
                  Check In
                </v-btn>
              </td>
            </tr>
          </template>

          <tr v-else>
            <td colspan="7" class="text-center py-8 text-medium-emphasis">
              <v-icon icon="mdi-calendar-check-outline" size="26" class="mb-2 d-block mx-auto" />
              {{ searchQuery ? 'No arriving reservations match your search.' : 'No reservations scheduled for check-in.' }}
            </td>
          </tr>
        </tbody>
      </v-table>
    </v-card>

    <CheckInDialog
      v-model="checkInDialogOpen"
      :reservation="activeReservation"
      @confirmed="handleCheckInConfirmed"
    />

    <ReservationDetailsDialog
      v-model="detailsDialogOpen"
      :reservation="viewingReservation"
      @edit="switchFromViewToEdit"
    />

    <ReservationFormDialog
      v-model="editDialogOpen"
      :editing-reservation="editingReservation"
      @saved="handleReservationEdited"
    />

    <v-snackbar
      v-model="snackbar.visible"
      :timeout="3500"
      color="primary"
      location="bottom right"
    >
      <div class="d-flex align-center ga-2 text-body-2">
        <v-icon icon="mdi-check-circle-outline" color="secondary" size="18" />
        <span>{{ snackbar.text }}</span>
      </div>
    </v-snackbar>
  </div>
</template>

<script setup>
import { ref, computed } from 'vue'
import PageHeader from '@/components/common/PageHeader.vue'
import StatusChip from '@/components/common/StatusChip.vue'
import CheckInDialog from '@/components/check-in-out/CheckInDialog.vue'
import ReservationDetailsDialog from '@/components/reservations/ReservationDetailsDialog.vue'
import ReservationFormDialog from '@/components/reservations/ReservationFormDialog.vue'
import { useCheckInOutManagement } from '@/composables/useCheckInOutManagement'

const { checkInQueue } = useCheckInOutManagement()

const searchQuery = ref('')
const checkInDialogOpen = ref(false)
const activeReservation = ref(null)

const detailsDialogOpen = ref(false)
const viewingReservation = ref(null)
const editDialogOpen = ref(false)
const editingReservation = ref(null)

const snackbar = ref({
  visible: false,
  text: '',
})

const filteredArrivals = computed(() => {
  const q = (searchQuery.value || '').trim().toLowerCase()
  if (!q) return checkInQueue.value
  return checkInQueue.value.filter(
    (r) =>
      String(r.id).toLowerCase().includes(q) ||
      String(r.guestName || '').toLowerCase().includes(q)
  )
})

function openCheckInDialog(reservation) {
  activeReservation.value = reservation
  checkInDialogOpen.value = true
}

function handleCheckInConfirmed({ reservation, room }) {
  snackbar.value = {
    visible: true,
    text: `${reservation.guestName} (${reservation.id}) checked in to Room ${room.room_number}.`,
  }
}

function openReservationDetails(reservation) {
  viewingReservation.value = reservation
  detailsDialogOpen.value = true
}

function switchFromViewToEdit(reservation) {
  detailsDialogOpen.value = false
  editingReservation.value = reservation
  editDialogOpen.value = true
}

function handleReservationEdited({ reservation }) {
  if (!reservation) return
  snackbar.value = {
    visible: true,
    text: `Reservation ${reservation.id} updated.`,
  }
}
</script>

<style scoped>
.checkin-search-field {
  width: 100%;
  max-width: 340px;
}

@media (min-width: 600px) {
  .checkin-search-field {
    min-width: 290px;
  }
}
</style>
