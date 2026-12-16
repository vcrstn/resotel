<template>
  <v-dialog
    :model-value="modelValue"
    max-width="760"
    @update:model-value="$emit('update:modelValue', $event)"
  >
    <v-card v-if="activeReservation" class="resotel-card reservation-details-card">
      <!-- Header -->
      <div class="d-flex align-start justify-space-between px-5 pt-4 pb-3">
        <div>
          <div class="text-caption text-medium-emphasis tabular-nums">
            Reservation #{{ activeReservation.id }}
          </div>
          <div class="d-flex align-center flex-wrap ga-2 mt-1">
            <h3 class="text-h6 font-weight-bold tabular-nums mb-0">
              {{ activeReservation.reservation_code }}
            </h3>
            <StatusChip
              :status="activeReservation.status"
              :label="activeReservation.status_label"
            />
            <StatusChip
              :status="activeReservation.payment_status || 'unpaid'"
              :label="activeReservation.payment_status_label"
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

      <v-divider />

      <div class="px-5 py-4 reservation-details-body">
        <v-progress-linear
          v-if="isLoadingDetails"
          indeterminate
          color="secondary"
          height="2"
          class="mb-3 rounded"
        />

        <v-alert
          v-if="detailError"
          type="warning"
          variant="tonal"
          density="compact"
          class="mb-3 text-caption"
        >
          <div class="d-flex align-center justify-space-between ga-2">
            <span>{{ detailError }}</span>
            <v-btn size="x-small" variant="text" color="warning" class="text-none" @click="loadDetails">
              Retry
            </v-btn>
          </div>
        </v-alert>

        <!-- Guest & Stay Summary Grid -->
        <v-row dense class="text-body-2 mb-3">
          <!-- Primary & Additional Guests -->
          <v-col cols="12" sm="6">
            <div class="detail-section pa-3 rounded-lg h-100">
              <div class="text-caption font-weight-semibold text-uppercase text-medium-emphasis mb-2">
                Guest Information
              </div>

              <div class="font-weight-semibold">
                {{ primaryGuestName }}
                <span
                  v-if="activeReservation.primary_guest_id"
                  class="text-caption text-medium-emphasis font-weight-regular tabular-nums"
                >
                  (#{{ activeReservation.primary_guest_id }})
                </span>
              </div>
              <div class="text-caption text-medium-emphasis mt-1">
                {{ activeReservation.primary_guest?.email || 'No email on file' }}
              </div>
              <div class="text-caption text-medium-emphasis tabular-nums">
                {{ activeReservation.primary_guest?.phone || '—' }}
              </div>

              <div v-if="additionalGuests.length > 0" class="mt-3 pt-2 section-subdivider">
                <div class="text-caption text-medium-emphasis mb-1">
                  Additional Guests ({{ additionalGuests.length }})
                </div>
                <div class="d-flex flex-wrap ga-1">
                  <v-chip
                    v-for="companion in additionalGuests"
                    :key="companion.id"
                    size="x-small"
                    variant="tonal"
                  >
                    {{ companion.full_name }} (#{{ companion.id }})
                  </v-chip>
                </div>
              </div>
            </div>
          </v-col>

          <!-- Stay & Payment Metadata -->
          <v-col cols="12" sm="6">
            <div class="detail-section pa-3 rounded-lg h-100 tabular-nums">
              <div class="text-caption font-weight-semibold text-uppercase text-medium-emphasis mb-2">
                Stay &amp; Payment Summary
              </div>

              <div class="d-flex justify-space-between py-1 ga-2">
                <span class="text-medium-emphasis">Check-in</span>
                <span class="font-weight-medium">
                  {{ formatStayDate(activeReservation.check_in_date) }}
                </span>
              </div>
              <div class="d-flex justify-space-between py-1 ga-2">
                <span class="text-medium-emphasis">Check-out</span>
                <span class="font-weight-medium">
                  {{ formatStayDate(activeReservation.check_out_date) }}
                </span>
              </div>
              <div class="d-flex justify-space-between py-1 ga-2">
                <span class="text-medium-emphasis">Length of Stay</span>
                <span class="font-weight-medium">
                  {{ stayNights }} {{ stayNights === 1 ? 'night' : 'nights' }}
                </span>
              </div>
              <div class="d-flex justify-space-between py-1 ga-2">
                <span class="text-medium-emphasis">Guests / Rooms</span>
                <span class="font-weight-medium">
                  {{ activeReservation.guests_count ?? 0 }} guest(s) • {{ reservationRooms.length }} room(s)
                </span>
              </div>
              <div class="d-flex justify-space-between py-1 ga-2">
                <span class="text-medium-emphasis">Preferred Payment</span>
                <span class="font-weight-medium">
                  {{ preferredPaymentLabel }}
                </span>
              </div>
            </div>
          </v-col>
        </v-row>

        <!-- Room Lines & Rate Snapshots -->
        <div class="mb-2 d-flex align-center justify-space-between">
          <span class="text-caption font-weight-semibold text-uppercase text-medium-emphasis">
            Reserved Rooms &amp; Rate Snapshots
          </span>
          <span class="text-caption text-medium-emphasis tabular-nums">
            {{ reservationRooms.length }} {{ reservationRooms.length === 1 ? 'room' : 'rooms' }}
          </span>
        </div>

        <div class="detail-section rounded-lg overflow-hidden mb-3">
          <v-table
            v-if="reservationRooms.length > 0"
            density="compact"
            class="resotel-table rooms-breakdown-table"
          >
            <thead>
              <tr>
                <th>Room Type</th>
                <th>Assigned Room</th>
                <th class="text-right">Rate / Night</th>
                <th class="text-right">Subtotal</th>
                <th>Status</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="line in reservationRooms" :key="line.id">
                <td>
                  <div class="font-weight-semibold">
                    {{ line.room_type?.name || `Room Type #${line.room_type_id}` }}
                  </div>
                  <div v-if="line.room_type?.bed_type" class="text-caption text-medium-emphasis">
                    {{ line.room_type.bed_type }}
                  </div>
                </td>
                <td class="tabular-nums text-no-wrap">
                  <template v-if="line.room?.room_number">
                    <div class="font-weight-medium">Room {{ line.room.room_number }}</div>
                    <div
                      v-if="line.room.floor !== null && line.room.floor !== undefined"
                      class="text-caption text-medium-emphasis"
                    >
                      Floor {{ line.room.floor }}
                    </div>
                  </template>
                  <span v-else class="text-medium-emphasis">Assigned at Check-in</span>
                </td>
                <td class="text-right tabular-nums text-no-wrap">
                  {{ formatReservationCurrency(line.rate_per_night) }}
                </td>
                <td class="text-right font-weight-semibold tabular-nums text-no-wrap">
                  {{ formatReservationCurrency(line.subtotal) }}
                </td>
                <td>
                  <StatusChip :status="line.status || 'reserved'" :label="line.status_label" />
                  <div
                    v-if="line.checked_in_at"
                    class="text-caption text-medium-emphasis mt-1 tabular-nums"
                  >
                    In: {{ formatTimestamp(line.checked_in_at) }}
                  </div>
                  <div
                    v-if="line.checked_out_at"
                    class="text-caption text-medium-emphasis tabular-nums"
                  >
                    Out: {{ formatTimestamp(line.checked_out_at) }}
                  </div>
                </td>
              </tr>
            </tbody>
          </v-table>

          <div v-else class="text-center py-4 text-caption text-medium-emphasis">
            No room lines recorded.
          </div>

          <div class="d-flex align-center justify-space-between px-4 py-3 total-footer-bar tabular-nums">
            <span class="text-body-2 font-weight-bold">Total Amount</span>
            <span class="text-h6 font-weight-bold total-gold">
              {{ formatReservationCurrency(activeReservation.total_amount) }}
            </span>
          </div>
        </div>

        <!-- Special Requests -->
        <div v-if="activeReservation.special_requests" class="detail-section pa-3 rounded-lg text-body-2 mb-3">
          <div class="text-caption font-weight-semibold text-uppercase text-medium-emphasis mb-1">
            Special Requests
          </div>
          <div class="text-body-2">{{ activeReservation.special_requests }}</div>
        </div>

        <!-- Cancellation Metadata -->
        <div
          v-if="
            activeReservation.status === 'cancelled' ||
            activeReservation.cancelled_at ||
            activeReservation.cancellation_reason
          "
          class="cancellation-section pa-3 rounded-lg text-body-2 mb-3"
        >
          <div class="text-caption font-weight-semibold text-uppercase text-error mb-1">
            Cancellation Details
          </div>
          <div v-if="activeReservation.cancelled_at" class="text-caption text-medium-emphasis tabular-nums mb-1">
            Cancelled at: {{ formatTimestamp(activeReservation.cancelled_at) }}
          </div>
          <div class="text-body-2">
            {{ activeReservation.cancellation_reason || 'No cancellation reason recorded.' }}
          </div>
        </div>

        <!-- Record Timestamps (Actual Backend Metadata Only) -->
        <div class="detail-section px-3 py-2 rounded-lg text-caption text-medium-emphasis d-flex flex-wrap justify-space-between ga-2 tabular-nums">
          <span>Created: {{ formatTimestamp(activeReservation.created_at) }}</span>
          <span>Last Updated: {{ formatTimestamp(activeReservation.updated_at) }}</span>
        </div>
      </div>

      <v-divider />

      <!-- Footer Actions -->
      <div class="d-flex flex-wrap justify-end align-center ga-2 px-5 py-3">
        <v-btn
          variant="text"
          size="small"
          class="text-none font-weight-semibold px-3"
          @click="$emit('update:modelValue', false)"
        >
          Close
        </v-btn>
        <v-btn
          v-if="showCancelButton"
          variant="tonal"
          color="error"
          height="38"
          class="px-4 text-none font-weight-semibold"
          prepend-icon="mdi-cancel"
          @click="handleCancelClick"
        >
          Cancel Reservation
        </v-btn>
        <v-btn
          v-if="showEditButton"
          class="btn-gold px-4"
          height="38"
          prepend-icon="mdi-pencil-outline"
          @click="handleEditClick"
        >
          Edit Reservation
        </v-btn>
      </div>
    </v-card>
  </v-dialog>
</template>

<script setup>
import { ref, computed, watch } from 'vue'
import StatusChip from '@/components/common/StatusChip.vue'
import { useAuth } from '@/composables/useAuth'
import {
  useReservationsApi,
  calculateStayNights,
  formatStayDate,
  formatReservationCurrency,
  canEditReservation,
  canCancelReservation,
} from '@/composables/useReservationsApi'
import { parseApiError } from '@/services/errorUtils'

const props = defineProps({
  modelValue: {
    type: Boolean,
    default: false,
  },
  reservation: {
    type: Object,
    default: null,
  },
})

const emit = defineEmits(['update:modelValue', 'edit', 'cancel'])

const { can } = useAuth()
const { fetchReservationDetails } = useReservationsApi()

const canUpdate = computed(() => can('reservations.update'))
const canCancel = computed(() => can('reservations.cancel'))

const detailedReservation = ref(null)
const isLoadingDetails = ref(false)
const detailError = ref('')

let latestLoadId = 0

const activeReservation = computed(() => detailedReservation.value || props.reservation)

const primaryGuestName = computed(() => {
  const r = activeReservation.value
  return r?.primary_guest?.full_name || `Guest #${r?.primary_guest_id ?? '—'}`
})

const additionalGuests = computed(() => {
  const r = activeReservation.value
  if (!Array.isArray(r?.guests)) return []
  const primaryId = Number(r.primary_guest_id)
  return r.guests.filter((g) => Number(g?.id) !== primaryId)
})

const reservationRooms = computed(() =>
  Array.isArray(activeReservation.value?.reservation_rooms)
    ? activeReservation.value.reservation_rooms
    : []
)

const stayNights = computed(() => {
  const r = activeReservation.value
  if (typeof r?.nights === 'number' && r.nights > 0) return r.nights
  return calculateStayNights(r?.check_in_date, r?.check_out_date)
})

const preferredPaymentLabel = computed(() => {
  const r = activeReservation.value
  if (r?.preferred_payment_method_label) return r.preferred_payment_method_label
  if (!r?.preferred_payment_method) return 'Not specified'
  return String(r.preferred_payment_method).charAt(0).toUpperCase() + String(r.preferred_payment_method).slice(1)
})

const showEditButton = computed(
  () => canUpdate.value && canEditReservation(activeReservation.value)
)

const showCancelButton = computed(
  () => canCancel.value && canCancelReservation(activeReservation.value)
)

function formatTimestamp(isoString) {
  if (!isoString) return '—'
  const dt = new Date(isoString)
  if (Number.isNaN(dt.getTime())) return String(isoString)
  return dt.toLocaleString('en-US', {
    month: 'short',
    day: 'numeric',
    year: 'numeric',
    hour: 'numeric',
    minute: '2-digit',
  })
}

function handleEditClick() {
  if (!showEditButton.value || !activeReservation.value) return
  emit('edit', activeReservation.value)
}

function handleCancelClick() {
  if (!showCancelButton.value || !activeReservation.value) return
  emit('cancel', activeReservation.value)
}

async function loadDetails() {
  const targetId = props.reservation?.id
  if (!targetId) return

  const loadId = ++latestLoadId
  detailedReservation.value = props.reservation
  detailError.value = ''
  isLoadingDetails.value = true

  try {
    const fresh = await fetchReservationDetails(targetId)
    if (loadId === latestLoadId && fresh) {
      detailedReservation.value = fresh
    }
  } catch (error) {
    if (loadId === latestLoadId) {
      detailError.value = parseApiError(error, 'Unable to refresh latest reservation details.').message
    }
  } finally {
    if (loadId === latestLoadId) {
      isLoadingDetails.value = false
    }
  }
}

watch(
  [() => props.modelValue, () => props.reservation?.id],
  ([open, reservationId]) => {
    if (open && reservationId) {
      loadDetails()
    } else if (!open) {
      latestLoadId++
      detailedReservation.value = null
      detailError.value = ''
      isLoadingDetails.value = false
    }
  },
  { immediate: true }
)
</script>

<style scoped>
.reservation-details-card {
  max-height: 92vh;
  display: flex;
  flex-direction: column;
}

.reservation-details-body {
  overflow-y: auto;
}

.detail-section {
  background-color: rgba(20, 34, 71, 0.03);
  border: 1px solid rgba(148, 163, 184, 0.16);
}

.v-theme--resotelDark .detail-section {
  background-color: rgba(255, 255, 255, 0.03);
  border-color: rgba(255, 255, 255, 0.08);
}

.cancellation-section {
  background-color: rgba(197, 48, 48, 0.06);
  border: 1px solid rgba(197, 48, 48, 0.24);
}

.section-subdivider {
  border-top: 1px dashed rgba(148, 163, 184, 0.2);
}

.total-footer-bar {
  border-top: 1px solid rgba(148, 163, 184, 0.18);
  background-color: rgba(20, 34, 71, 0.025);
}

.v-theme--resotelDark .total-footer-bar {
  border-top-color: rgba(255, 255, 255, 0.08);
  background-color: rgba(255, 255, 255, 0.025);
}

.total-gold {
  color: #efbf04;
}

.rooms-breakdown-table :deep(th),
.rooms-breakdown-table :deep(td) {
  padding-left: 12px !important;
  padding-right: 12px !important;
}
</style>
