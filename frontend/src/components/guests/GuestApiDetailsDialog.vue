<template>
  <v-dialog
    :model-value="modelValue"
    max-width="920"
    @update:model-value="$emit('update:modelValue', $event)"
  >
    <v-card v-if="activeGuest" class="resotel-card pa-5">
      <!-- Header -->
      <div class="d-flex align-start justify-space-between mb-3">
        <div>
          <div class="text-caption text-medium-emphasis tabular-nums">#{{ activeGuest.id }}</div>
          <div class="d-flex align-center flex-wrap ga-2 mt-1">
            <h3 class="text-h6 font-weight-bold">{{ activeGuest.full_name }}</h3>
            <StatusChip
              v-if="activeGuest.is_currently_staying"
              status="checked_in"
              label="Currently Staying"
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

      <v-progress-linear
        v-if="isLoadingDetails"
        indeterminate
        color="secondary"
        height="2"
        class="mb-3 rounded"
      />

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
              <span class="font-weight-semibold text-right">{{ activeGuest.full_name }}</span>
            </div>
            <div class="d-flex justify-space-between py-1 ga-3">
              <span class="text-medium-emphasis">Email</span>
              <span class="text-right">{{ activeGuest.email || '—' }}</span>
            </div>
            <div class="d-flex justify-space-between py-1 ga-3 tabular-nums">
              <span class="text-medium-emphasis">Contact Number</span>
              <span class="text-right">{{ activeGuest.phone || '—' }}</span>
            </div>
            <div v-if="activeGuest.address" class="d-flex justify-space-between py-1 ga-3">
              <span class="text-medium-emphasis">Address</span>
              <span class="text-right">{{ activeGuest.address }}</span>
            </div>
            <div v-if="activeGuest.nationality" class="d-flex justify-space-between py-1 ga-3">
              <span class="text-medium-emphasis">Nationality</span>
              <span class="text-right">{{ activeGuest.nationality }}</span>
            </div>
            <div
              v-if="activeGuest.id_type || activeGuest.id_number"
              class="d-flex justify-space-between py-1 ga-3 tabular-nums"
            >
              <span class="text-medium-emphasis">Identification</span>
              <span class="text-right">{{ formattedIdentification }}</span>
            </div>
            <div v-if="activeGuest.notes" class="mt-2 pt-2 notes-divider">
              <div class="text-caption text-medium-emphasis mb-1">Notes</div>
              <div class="text-body-2">{{ activeGuest.notes }}</div>
            </div>
          </div>
        </v-col>

        <!-- Stay Summary -->
        <v-col cols="12" md="5">
          <div class="profile-section pa-3 rounded-lg h-100 d-flex flex-column justify-space-between tabular-nums">
            <div class="text-caption font-weight-semibold text-uppercase text-medium-emphasis mb-2">
              Stay Summary
            </div>
            <div class="d-flex justify-space-between py-1">
              <span class="text-medium-emphasis">Total Reservations</span>
              <span class="font-weight-bold">{{ totalReservationsCount }}</span>
            </div>
            <div class="d-flex justify-space-between py-1">
              <span class="text-medium-emphasis">Completed Stays</span>
              <span class="font-weight-semibold">{{ completedStaysCount }}</span>
            </div>
            <div class="d-flex justify-space-between py-1">
              <span class="text-medium-emphasis">Upcoming Reservations</span>
              <span class="font-weight-semibold">{{ upcomingReservationsCount }}</span>
            </div>
            <div class="d-flex justify-space-between py-1">
              <span class="text-medium-emphasis">Last Stay</span>
              <span class="font-weight-medium">
                {{ formatGuestDisplayDate(activeGuest.last_stay_date) }}
              </span>
            </div>
          </div>
        </v-col>
      </v-row>

      <!-- Reservation History Table -->
      <div class="d-flex align-center justify-space-between mb-2">
        <span class="text-caption font-weight-semibold text-uppercase text-medium-emphasis">
          Reservation History
        </span>
        <span v-if="guestReservations.length > 0" class="text-caption text-medium-emphasis tabular-nums">
          {{ guestReservations.length }} {{ guestReservations.length === 1 ? 'record' : 'records' }}
        </span>
      </div>

      <v-alert
        v-if="historyError"
        type="error"
        variant="tonal"
        density="compact"
        class="mb-3"
      >
        <div class="d-flex align-center justify-space-between ga-2">
          <span class="text-body-2">{{ historyError }}</span>
          <v-btn size="x-small" variant="text" color="error" class="text-none" @click="loadGuestData">
            Retry
          </v-btn>
        </div>
      </v-alert>

      <div
        v-if="isLoadingHistory || guestReservations.length > 0 || (hasLoadedHistory && !historyError)"
        class="profile-section rounded-lg overflow-hidden"
      >
        <div
          v-if="isLoadingHistory && guestReservations.length === 0"
          class="text-center py-6 text-body-2 text-medium-emphasis"
        >
          Loading reservation history...
        </div>

        <v-table
          v-else-if="guestReservations.length > 0"
          density="compact"
          class="resotel-table history-table"
        >
          <thead>
            <tr>
              <th>Reservation Code</th>
              <th>Room Type</th>
              <th>Check-in</th>
              <th>Check-out</th>
              <th>Total Amount</th>
              <th>Status</th>
            </tr>
          </thead>
          <tbody>
            <tr
              v-for="res in guestReservations"
              :key="res.id"
              class="clickable-row"
              tabindex="0"
              role="button"
              :aria-label="`Open reservation ${res.reservation_code}`"
              @click="$emit('inspect-reservation', res)"
              @keydown="onClickableRowKeydown($event, () => $emit('inspect-reservation', res))"
            >
              <td class="font-weight-semibold tabular-nums text-no-wrap">
                <span class="clickable-row__title">
                  {{ res.reservation_code }}
                </span>
              </td>
              <td class="text-no-wrap">{{ summarizeRoomTypes(res) }}</td>
              <td class="text-medium-emphasis tabular-nums text-no-wrap">
                {{ formatStayDate(res.check_in_date) }}
              </td>
              <td class="text-medium-emphasis tabular-nums text-no-wrap">
                {{ formatStayDate(res.check_out_date) }}
              </td>
              <td class="font-weight-semibold tabular-nums text-no-wrap">
                {{ formatReservationCurrency(res.total_amount) }}
              </td>
              <td class="text-no-wrap">
                <StatusChip :status="res.status" :label="res.status_label" />
              </td>
            </tr>
          </tbody>
        </v-table>

        <div
          v-else-if="hasLoadedHistory"
          class="text-center py-6 text-body-2 text-medium-emphasis"
        >
          No reservation records associated with this guest yet.
        </div>
      </div>

      <v-divider class="my-4" />

      <!-- Footer Actions -->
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
          v-if="canCreateReservation"
          variant="tonal"
          color="primary"
          height="38"
          class="px-4 text-none font-weight-semibold"
          prepend-icon="mdi-calendar-plus"
          @click="handleNewReservationClick"
        >
          New Reservation
        </v-btn>
        <v-btn
          v-if="canUpdateGuest"
          class="btn-gold px-4"
          height="38"
          prepend-icon="mdi-pencil-outline"
          @click="$emit('edit', activeGuest)"
        >
          Edit Guest
        </v-btn>
      </div>
    </v-card>
  </v-dialog>
</template>

<script setup>
import { ref, computed, watch } from 'vue'
import StatusChip from '@/components/common/StatusChip.vue'
import { onClickableRowKeydown } from '@/composables/useClickableRow'
import { useAuth } from '@/composables/useAuth'
import { useGuestsApi, formatGuestDisplayDate } from '@/composables/useGuestsApi'
import {
  useReservationsApi,
  formatStayDate,
  formatReservationCurrency,
} from '@/composables/useReservationsApi'
import { parseApiError } from '@/services/errorUtils'

const props = defineProps({
  modelValue: {
    type: Boolean,
    default: false,
  },
  guest: {
    type: Object,
    default: null,
  },
})

const emit = defineEmits(['update:modelValue', 'edit', 'inspect-reservation', 'new-reservation'])

const { can } = useAuth()
const { fetchGuestDetails } = useGuestsApi()
const { fetchGuestReservations } = useReservationsApi()

const canUpdateGuest = computed(() => can('guests.update'))
const canViewReservations = computed(() => can('reservations.view'))
const canCreateReservation = computed(
  () => canViewReservations.value && can('reservations.create')
)

const detailedGuest = ref(null)
const guestReservations = ref([])
const isLoadingDetails = ref(false)
const isLoadingHistory = ref(false)
const hasLoadedHistory = ref(false)
const historyError = ref('')

let latestLoadId = 0

const activeGuest = computed(() => detailedGuest.value || props.guest)

const formattedIdentification = computed(() => {
  const g = activeGuest.value
  if (!g) return '—'
  if (g.id_type && g.id_number) return `${g.id_type} · ${g.id_number}`
  return g.id_type || g.id_number || '—'
})

const totalReservationsCount = computed(() => {
  const g = activeGuest.value
  if (typeof g?.primary_reservations_count === 'number') {
    return g.primary_reservations_count
  }
  return guestReservations.value.length
})

const completedStaysCount = computed(() =>
  guestReservations.value.filter((r) => r.status === 'checked_out').length
)

const upcomingReservationsCount = computed(() =>
  guestReservations.value.filter((r) => r.status === 'confirmed' || r.status === 'pending').length
)

function summarizeRoomTypes(reservation) {
  const rooms = Array.isArray(reservation?.reservation_rooms) ? reservation.reservation_rooms : []
  if (rooms.length === 0) return '—'

  const counts = new Map()
  for (const line of rooms) {
    const name = line?.room_type?.name || 'Room'
    counts.set(name, (counts.get(name) || 0) + 1)
  }

  return Array.from(counts.entries())
    .map(([name, qty]) => (qty > 1 ? `${name} (×${qty})` : name))
    .join(', ')
}

function handleNewReservationClick() {
  if (!canCreateReservation.value || !activeGuest.value) return
  emit('new-reservation', activeGuest.value)
}

async function loadGuestData() {
  const targetId = props.guest?.id
  if (!targetId) return

  const loadId = ++latestLoadId
  detailedGuest.value = props.guest
  guestReservations.value = []
  historyError.value = ''
  hasLoadedHistory.value = false
  isLoadingDetails.value = true
  isLoadingHistory.value = canViewReservations.value

  const detailPromise = fetchGuestDetails(targetId)
    .then((fresh) => {
      if (loadId === latestLoadId && fresh) {
        detailedGuest.value = fresh
      }
    })
    .catch(() => {
      // Retain list-row guest snapshot if detail refresh fails
    })
    .finally(() => {
      if (loadId === latestLoadId) {
        isLoadingDetails.value = false
      }
    })

  const historyPromise = canViewReservations.value
    ? fetchGuestReservations(targetId)
        .then((rows) => {
          if (loadId === latestLoadId) {
            guestReservations.value = rows
            hasLoadedHistory.value = true
          }
        })
        .catch((error) => {
          if (loadId === latestLoadId) {
            historyError.value = parseApiError(error, 'Unable to load reservation history.').message
          }
        })
        .finally(() => {
          if (loadId === latestLoadId) {
            isLoadingHistory.value = false
          }
        })
    : Promise.resolve()

  await Promise.all([detailPromise, historyPromise])
}

watch(
  [() => props.modelValue, () => props.guest?.id],
  ([open, guestId]) => {
    if (open && guestId) {
      loadGuestData()
    } else if (!open) {
      latestLoadId++
      detailedGuest.value = null
      guestReservations.value = []
      historyError.value = ''
      hasLoadedHistory.value = false
      isLoadingDetails.value = false
      isLoadingHistory.value = false
    }
  },
  { immediate: true }
)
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

.notes-divider {
  border-top: 1px solid rgba(148, 163, 184, 0.16);
}

.v-theme--resotelDark .notes-divider {
  border-top-color: rgba(255, 255, 255, 0.08);
}

.history-table :deep(th),
.history-table :deep(td) {
  padding-left: 12px !important;
  padding-right: 12px !important;
}
</style>
