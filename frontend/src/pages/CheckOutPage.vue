<template>
  <div>
    <PageHeader
      title="Check Out"
      subtitle="Verify folio balances, check out guests, and release assigned rooms."
    >
      <template #actions>
        <v-btn
          :to="{ name: 'CheckIn' }"
          variant="tonal"
          height="38"
          prepend-icon="mdi-door-open"
          class="text-none font-weight-semibold px-4"
        >
          Go to Check In
        </v-btn>
      </template>
    </PageHeader>

    <v-card class="resotel-card pa-4">
      <div class="d-flex flex-column flex-sm-row align-stretch align-sm-center justify-space-between ga-3 mb-4">
        <div class="text-body-2 text-medium-emphasis tabular-nums">
          Currently Checked-In Guests:
          <strong class="text-high-emphasis">{{ filteredCheckedIn.length }}</strong>
        </div>

        <div class="checkout-search-field">
          <v-text-field
            v-model="searchQuery"
            placeholder="Search ID, guest, or room..."
            prepend-inner-icon="mdi-magnify"
            density="compact"
            variant="outlined"
            hide-details
            clearable
          />
        </div>
      </div>

      <v-table class="resotel-table checkout-table">
        <thead>
          <tr>
            <th>Reservation ID</th>
            <th>Guest Name</th>
            <th>Assigned Room</th>
            <th>Room Type</th>
            <th>Actual Check-In</th>
            <th>Expected Check-Out</th>
            <th>Payment Status</th>
            <th class="text-right">Outstanding Balance</th>
            <th class="text-right">Action</th>
          </tr>
        </thead>

        <tbody>
          <template v-if="filteredCheckedIn.length > 0">
            <tr v-for="item in filteredCheckedIn" :key="item.id">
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

              <td class="font-weight-semibold text-no-wrap tabular-nums">
                {{ formatAssignedRoom(item.roomNumber) }}
              </td>

              <td>
                {{ item.roomType }}
              </td>

              <td class="text-no-wrap text-medium-emphasis tabular-nums py-2">
                <div>{{ splitTimestampParts(item.actualCheckInLabel).date }}</div>
                <div
                  v-if="splitTimestampParts(item.actualCheckInLabel).time"
                  class="text-caption text-medium-emphasis"
                >
                  {{ splitTimestampParts(item.actualCheckInLabel).time }}
                </div>
              </td>

              <td class="text-no-wrap text-medium-emphasis tabular-nums">
                {{ item.checkOut }}
              </td>

              <td>
                <StatusChip :status="item.paymentStatus || 'Pending'" />
              </td>

              <td class="font-weight-semibold text-no-wrap tabular-nums text-right">
                <span :class="item.outstandingBalance > 0 ? 'text-warning' : 'text-medium-emphasis'">
                  {{ formatPesoExact(item.outstandingBalance) }}
                </span>
              </td>

              <td class="text-right text-no-wrap">
                <v-btn
                  size="small"
                  class="btn-gold px-3"
                  prepend-icon="mdi-exit-run"
                  @click="openCheckOutDialog(item)"
                >
                  Check Out
                </v-btn>
              </td>
            </tr>
          </template>

          <tr v-else>
            <td colspan="9" class="text-center py-8 text-medium-emphasis">
              <v-icon icon="mdi-exit-run" size="26" class="mb-2 d-block mx-auto" />
              {{ searchQuery ? 'No checked-in guests match your search.' : 'No guests are currently checked in.' }}
            </td>
          </tr>
        </tbody>
      </v-table>
    </v-card>

    <CheckOutDialog
      v-model="checkOutDialogOpen"
      :reservation="activeReservation"
      @confirmed="handleCheckOutConfirmed"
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
import CheckOutDialog from '@/components/check-in-out/CheckOutDialog.vue'
import ReservationDetailsDialog from '@/components/reservations/ReservationDetailsDialog.vue'
import ReservationFormDialog from '@/components/reservations/ReservationFormDialog.vue'
import { useCheckInOutManagement } from '@/composables/useCheckInOutManagement'
import { formatPesoExact } from '@/composables/usePaymentsManagement'

const { checkOutQueue } = useCheckInOutManagement()

const searchQuery = ref('')
const checkOutDialogOpen = ref(false)
const activeReservation = ref(null)

const detailsDialogOpen = ref(false)
const viewingReservation = ref(null)
const editDialogOpen = ref(false)
const editingReservation = ref(null)

const snackbar = ref({
  visible: false,
  text: '',
})

const filteredCheckedIn = computed(() => {
  const q = (searchQuery.value || '').trim().toLowerCase()
  if (!q) return checkOutQueue.value
  return checkOutQueue.value.filter(
    (r) =>
      String(r.id).toLowerCase().includes(q) ||
      String(r.guestName || '').toLowerCase().includes(q) ||
      String(r.roomNumber || '').toLowerCase().includes(q)
  )
})

function formatAssignedRoom(roomNumber) {
  if (!roomNumber || String(roomNumber).toLowerCase() === 'unassigned') return 'Unassigned'
  return `Room ${roomNumber}`
}

function splitTimestampParts(label) {
  if (!label) return { date: '—', time: '' }
  const parts = String(label).split('•')
  return {
    date: (parts[0] || '').trim() || '—',
    time: (parts[1] || '').trim(),
  }
}

function openCheckOutDialog(reservation) {
  activeReservation.value = reservation
  checkOutDialogOpen.value = true
}

function handleCheckOutConfirmed({ reservation, room }) {
  const roomPart = room ? ` Room ${room.room_number} is now ${room.status}.` : ''
  snackbar.value = {
    visible: true,
    text: `${reservation.guestName} (${reservation.id}) checked out.${roomPart}`,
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
.checkout-search-field {
  width: 100%;
  max-width: 340px;
}

@media (min-width: 600px) {
  .checkout-search-field {
    min-width: 290px;
  }
}

.checkout-table :deep(th) {
  padding-left: 10px !important;
  padding-right: 10px !important;
  white-space: normal !important;
  line-height: 1.25;
}

.checkout-table :deep(td) {
  padding-left: 10px !important;
  padding-right: 10px !important;
}
</style>
