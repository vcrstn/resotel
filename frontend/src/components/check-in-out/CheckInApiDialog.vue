<template>
  <v-dialog
    :model-value="modelValue"
    max-width="700"
    persistent
    @update:model-value="handleDialogModelUpdate"
  >
    <v-card v-if="reservation" class="resotel-card checkin-modal-card">
      <!-- Header -->
      <div class="d-flex align-center justify-space-between px-5 py-3 flex-shrink-0">
        <div>
          <h3 class="text-subtitle-1 font-weight-bold mb-0">
            Confirm Check-In
          </h3>
          <div class="d-flex align-center flex-wrap ga-2 mt-1">
            <span class="text-caption text-medium-emphasis tabular-nums">
              {{ reservation.reservation_code }}
            </span>
            <StatusChip
              :status="reservation.status || 'confirmed'"
              :label="reservation.status_label"
            />
          </div>
        </div>

        <v-btn
          icon="mdi-close"
          variant="text"
          size="small"
          density="comfortable"
          aria-label="Close"
          :disabled="isSubmitting"
          @click="closeDialog"
        />
      </div>

      <v-divider class="flex-shrink-0" />

      <div class="px-5 py-4 checkin-modal-body">
        <v-progress-linear
          v-if="isLoadingRooms"
          indeterminate
          color="secondary"
          height="2"
          class="mb-3 rounded"
        />

        <!-- Advisory Eligibility Banner (Backend remains authoritative) -->
        <v-alert
          v-if="!eligibility.canStartCheckInFlow"
          type="error"
          variant="tonal"
          density="compact"
          class="mb-3 text-body-2"
        >
          {{ eligibility.reason }}
        </v-alert>

        <v-alert
          v-else-if="eligibility.code === 'ROOMS_UNASSIGNED' || eligibility.code === 'ASSIGNED_ROOM_NOT_AVAILABLE' || eligibility.code === 'DUPLICATE_ROOM_ASSIGNMENT'"
          type="info"
          variant="tonal"
          density="compact"
          class="mb-3 text-caption"
        >
          {{ eligibility.reason }}
        </v-alert>

        <v-alert
          v-if="roomsLoadError"
          type="warning"
          variant="tonal"
          density="compact"
          class="mb-3 text-caption"
        >
          <div class="d-flex align-center justify-space-between ga-2">
            <span>{{ roomsLoadError }}</span>
            <v-btn
              size="x-small"
              variant="text"
              color="warning"
              class="text-none"
              @click="loadCandidateRooms"
            >
              Retry
            </v-btn>
          </div>
        </v-alert>

        <v-alert
          v-if="submitError"
          type="error"
          variant="tonal"
          density="compact"
          class="mb-3 text-body-2"
          closable
          @click:close="submitError = ''"
        >
          {{ submitError }}
        </v-alert>

        <!-- Guest & Reservation Summary -->
        <div class="detail-box px-4 py-3 rounded-lg mb-4 tabular-nums">
          <div class="d-flex align-center justify-space-between flex-wrap ga-2 mb-2">
            <div>
              <div class="text-caption text-medium-emphasis">Primary Guest</div>
              <div class="text-body-1 font-weight-bold">{{ primaryGuestName }}</div>
            </div>
            <div class="d-flex align-center ga-2">
              <div v-if="displayOutstandingBalance !== null" class="text-right">
                <div class="text-caption text-medium-emphasis" style="font-size: 0.7rem; line-height: 1.1">
                  Balance
                </div>
                <div
                  class="text-caption font-weight-bold tabular-nums"
                  :class="displayOutstandingBalance > 0 ? 'text-warning' : 'text-success'"
                >
                  {{ formatPaymentCurrency(displayOutstandingBalance) }}
                </div>
              </div>
              <StatusChip
                :status="effectivePaymentStatus"
                :label="effectivePaymentStatusLabel"
              />
            </div>
          </div>

          <v-divider class="my-2" />

          <v-row dense class="text-body-2">
            <v-col cols="6" sm="4">
              <span class="text-caption text-medium-emphasis d-block">Check-In Date</span>
              <span class="font-weight-medium">{{ formatStayDate(reservation.check_in_date) }}</span>
            </v-col>
            <v-col cols="6" sm="4">
              <span class="text-caption text-medium-emphasis d-block">Check-Out Date</span>
              <span class="font-weight-medium">{{ formatStayDate(reservation.check_out_date) }}</span>
            </v-col>
            <v-col cols="12" sm="4" class="mt-1 mt-sm-0">
              <span class="text-caption text-medium-emphasis d-block">Stay &amp; Rooms</span>
              <span class="font-weight-medium">
                {{ stayNights }} {{ stayNights === 1 ? 'night' : 'nights' }} · {{ activeLines.length }}
                {{ activeLines.length === 1 ? 'room' : 'rooms' }}
              </span>
            </v-col>
          </v-row>
        </div>

        <v-alert
          v-if="hasDuplicateSelections"
          type="error"
          variant="tonal"
          density="compact"
          class="mb-3 text-caption"
        >
          The same physical room cannot be assigned to multiple room lines.
        </v-alert>

        <!-- Per-Line Room Assignment Form -->
        <v-form
          v-if="activeLines.length > 0"
          id="checkin-api-form"
          ref="formRef"
          @submit.prevent="handleSubmit"
        >
          <div class="text-caption font-weight-semibold text-uppercase text-medium-emphasis mb-2">
            Physical Room Assignments ({{ activeLines.length }})
          </div>

          <div class="d-flex flex-column ga-3 mb-4">
            <div
              v-for="(line, index) in activeLines"
              :key="line.id"
              class="room-line-box pa-3 rounded-lg"
            >
              <div class="d-flex align-center justify-space-between flex-wrap ga-2 mb-2">
                <div>
                  <span class="text-body-2 font-weight-semibold">
                    {{ activeLines.length > 1 ? `Room ${index + 1}: ` : '' }}{{ line.room_type?.name || `Room Type #${line.room_type_id}` }}
                  </span>
                  <span class="text-caption text-medium-emphasis ml-2 tabular-nums">
                    Line #{{ line.id }}
                  </span>
                </div>

                <v-chip
                  v-if="line.room"
                  size="x-small"
                  :color="line.room.status === 'available' ? 'success' : 'warning'"
                  variant="tonal"
                  class="font-weight-semibold tabular-nums"
                >
                  Pre-assigned: Room {{ line.room.room_number }} ({{ line.room.status }})
                </v-chip>
                <v-chip
                  v-else
                  size="x-small"
                  color="warning"
                  variant="tonal"
                  class="font-weight-semibold"
                >
                  Needs Room
                </v-chip>
              </div>

              <v-select
                v-model="selectedRoomByLineId[line.id]"
                :items="getRoomOptionsForLine(line)"
                item-title="title"
                item-value="id"
                :item-props="getItemProps"
                placeholder="Select available physical room"
                no-data-text="No available physical rooms for this room type"
                density="compact"
                variant="outlined"
                hide-details="auto"
                :loading="isLoadingRooms"
                :disabled="isSubmitting || !eligibility.canStartCheckInFlow"
                :rules="getLineRules(line)"
                :error-messages="getLineFieldError(line.id)"
                @update:model-value="handleLineSelectionChange(line.id)"
              >
                <template #item="{ props: itemProps, item }">
                  <v-list-item
                    v-bind="itemProps"
                    :title="item.raw.title"
                    :subtitle="item.raw.subtitle"
                  >
                    <template #append>
                      <StatusChip :status="item.raw.status || 'available'" />
                    </template>
                  </v-list-item>
                </template>
              </v-select>

              <div
                v-if="isLinePreassignedUnavailable(line) && !selectedRoomByLineId[line.id]"
                class="text-caption text-warning mt-1"
              >
                Previously assigned Room {{ line.room?.room_number }} is currently {{ line.room?.status }}; choose an available room.
              </div>
            </div>
          </div>

          <!-- Atomic Check-In Confirmation Strip -->
          <div
            v-if="allLinesAssignedValidly && eligibility.canStartCheckInFlow"
            class="summary-strip px-4 py-3 rounded-lg text-body-2"
          >
            <div class="d-flex align-center justify-space-between flex-wrap ga-2">
              <span class="text-medium-emphasis">Selected Room(s)</span>
              <span class="font-weight-bold tabular-nums">
                {{ selectedRoomsSummaryLabel }}
              </span>
            </div>
            <div class="d-flex align-center justify-space-between flex-wrap ga-2 mt-1">
              <span class="text-medium-emphasis">Atomic Status Update</span>
              <span class="font-weight-semibold">
                Reservation → Checked In · Room(s) → Occupied
              </span>
            </div>
          </div>
        </v-form>
      </div>

      <v-divider class="flex-shrink-0" />

      <div class="d-flex align-center justify-end ga-2 px-5 py-3 flex-shrink-0">
        <v-btn
          variant="text"
          height="38"
          class="text-none font-weight-semibold px-4"
          :disabled="isSubmitting"
          @click="closeDialog"
        >
          Cancel
        </v-btn>

        <v-btn
          type="submit"
          form="checkin-api-form"
          class="btn-gold px-5"
          height="38"
          prepend-icon="mdi-door-open"
          :loading="isSubmitting"
          :disabled="isSubmitDisabled"
        >
          Confirm Check-In
        </v-btn>
      </div>
    </v-card>
  </v-dialog>
</template>

<script setup>
import { ref, computed, watch, nextTick } from 'vue'
import StatusChip from '@/components/common/StatusChip.vue'
import { useAuth } from '@/composables/useAuth'
import {
  useFrontDeskApi,
  getTodayManilaIsoDate,
  getCheckInEligibility,
} from '@/composables/useFrontDeskApi'
import { usePaymentsApi, formatPaymentCurrency } from '@/composables/usePaymentsApi'
import { formatStayDate, calculateStayNights } from '@/composables/useReservationsApi'
import { searchAvailability } from '@/services/reservationsService'
import { listRooms } from '@/services/roomsService'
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

const emit = defineEmits(['update:modelValue', 'checked-in'])

const { can } = useAuth()
const { checkInReservation } = useFrontDeskApi()
const { fetchReservationPayments } = usePaymentsApi()

const canViewPayments = computed(() => can('payments.view'))

const formRef = ref(null)
const isLoadingRooms = ref(false)
const roomsLoadError = ref('')
const isSubmitting = ref(false)
const submitError = ref('')
const fieldErrors = ref({})
const paymentSummary = ref(null)

const availableRoomsByType = ref({})
const selectedRoomByLineId = ref({})
const originalRoomIdByLineId = ref({})
const todayManila = ref(getTodayManilaIsoDate())
let lastSubmittedLineOrder = []
let latestLoadRequestId = 0
let latestPaymentRequestId = 0

const activeLines = computed(() =>
  Array.isArray(props.reservation?.reservation_rooms)
    ? props.reservation.reservation_rooms.filter((rr) => rr && rr.status !== 'cancelled')
    : []
)

const eligibility = computed(() =>
  getCheckInEligibility(props.reservation, todayManila.value)
)

const primaryGuestName = computed(
  () => props.reservation?.primary_guest?.full_name || `Guest #${props.reservation?.primary_guest_id || '—'}`
)

const stayNights = computed(() => {
  if (props.reservation?.nights) return Number(props.reservation.nights)
  return calculateStayNights(props.reservation?.check_in_date, props.reservation?.check_out_date)
})

const effectivePaymentStatus = computed(
  () => paymentSummary.value?.payment_status || props.reservation?.payment_status || 'unpaid'
)

const effectivePaymentStatusLabel = computed(
  () => paymentSummary.value?.payment_status_label || props.reservation?.payment_status_label || ''
)

const displayOutstandingBalance = computed(() => {
  if (paymentSummary.value && typeof paymentSummary.value.outstanding_balance === 'number') {
    return paymentSummary.value.outstanding_balance
  }
  if (typeof props.reservation?.outstanding_balance === 'number') {
    return props.reservation.outstanding_balance
  }
  if (
    props.reservation?.payment_status === 'unpaid' &&
    typeof props.reservation?.total_amount === 'number'
  ) {
    return props.reservation.total_amount
  }
  if (props.reservation?.payment_status === 'paid') {
    return 0
  }
  return null
})

async function loadAuthoritativePaymentSummary() {
  const resId = props.reservation?.id
  if (!resId || !canViewPayments.value) {
    paymentSummary.value = null
    return
  }

  const requestId = ++latestPaymentRequestId
  try {
    const result = await fetchReservationPayments(resId)
    if (requestId === latestPaymentRequestId && result?.summary) {
      paymentSummary.value = result.summary
    }
  } catch {
    // Non-blocking advisory balance display; check-in never depends on payment fetch
  }
}

function isLinePreassignedUnavailable(line) {
  return Boolean(line?.room && line.room.status && line.room.status !== 'available')
}

function getOtherSelectedRoomIds(currentLineId) {
  const set = new Set()
  for (const line of activeLines.value) {
    if (line.id === currentLineId) continue
    const roomId = Number(selectedRoomByLineId.value[line.id])
    if (Number.isInteger(roomId) && roomId > 0) {
      set.add(roomId)
    }
  }
  return set
}

function getRoomOptionsForLine(line) {
  const typeId = Number(line.room_type_id)
  const candidates = availableRoomsByType.value[typeId] || []
  const usedElsewhere = getOtherSelectedRoomIds(line.id)

  const options = candidates.map((rm) => {
    const takenByOtherLine = usedElsewhere.has(Number(rm.id))
    const floorText = rm.floor !== undefined && rm.floor !== null ? `Floor ${rm.floor}` : ''
    return {
      id: Number(rm.id),
      room_number: rm.room_number,
      floor: rm.floor,
      status: rm.status,
      title: `Room ${rm.room_number}${floorText ? ` — ${floorText}` : ''}`,
      subtitle: takenByOtherLine ? 'Selected on another room line' : floorText || 'Available',
      disabled: takenByOtherLine || rm.status !== 'available',
    }
  })

  // Keep valid pre-assigned available room in the list even if searchAvailability omitted it
  if (
    line.room &&
    line.room.status === 'available' &&
    !options.some((opt) => opt.id === Number(line.room.id))
  ) {
    const takenByOtherLine = usedElsewhere.has(Number(line.room.id))
    const floorText = line.room.floor !== undefined && line.room.floor !== null ? `Floor ${line.room.floor}` : ''
    options.unshift({
      id: Number(line.room.id),
      room_number: line.room.room_number,
      floor: line.room.floor,
      status: line.room.status,
      title: `Room ${line.room.room_number}${floorText ? ` — ${floorText}` : ''}`,
      subtitle: takenByOtherLine ? 'Selected on another room line' : 'Pre-assigned to this reservation',
      disabled: takenByOtherLine,
    })
  }

  return options
}

function getItemProps(item) {
  return {
    disabled: Boolean(item?.disabled),
  }
}

const selectedRoomIds = computed(() =>
  activeLines.value
    .map((line) => Number(selectedRoomByLineId.value[line.id]))
    .filter((id) => Number.isInteger(id) && id > 0)
)

const hasDuplicateSelections = computed(
  () => new Set(selectedRoomIds.value).size !== selectedRoomIds.value.length
)

function isSelectionValidForLine(line) {
  const chosenId = Number(selectedRoomByLineId.value[line.id])
  if (!Number.isInteger(chosenId) || chosenId <= 0) return false
  if (line.room && Number(line.room.id) === chosenId && line.room.status === 'available') {
    return true
  }
  const candidates = availableRoomsByType.value[Number(line.room_type_id)] || []
  return candidates.some((rm) => Number(rm.id) === chosenId && rm.status === 'available')
}

const allLinesAssignedValidly = computed(
  () =>
    activeLines.value.length > 0 &&
    !hasDuplicateSelections.value &&
    activeLines.value.every((line) => isSelectionValidForLine(line))
)

const hasInlineAssignmentChanges = computed(() =>
  activeLines.value.some((line) => {
    const originalId = originalRoomIdByLineId.value[line.id] ?? null
    const currentId = selectedRoomByLineId.value[line.id] ? Number(selectedRoomByLineId.value[line.id]) : null
    return originalId !== currentId
  })
)

const selectedRoomsSummaryLabel = computed(() => {
  const labels = activeLines.value.map((line) => {
    const chosenId = Number(selectedRoomByLineId.value[line.id])
    const opt = getRoomOptionsForLine(line).find((item) => item.id === chosenId)
    return opt ? `Room ${opt.room_number}` : `Room #${chosenId}`
  })
  return labels.join(', ')
})

const isSubmitDisabled = computed(() => {
  if (isSubmitting.value || isLoadingRooms.value) return true
  if (!eligibility.value.canStartCheckInFlow) return true
  if (!allLinesAssignedValidly.value) return true
  return false
})

function getLineRules(line) {
  return [
    (v) => (Number.isInteger(Number(v)) && Number(v) > 0) || 'Please select an available physical room',
    (v) => {
      if (!v) return true
      const usedElsewhere = getOtherSelectedRoomIds(line.id)
      if (usedElsewhere.has(Number(v))) {
        return 'This physical room is already selected on another line'
      }
      return true
    },
  ]
}

function getLineFieldError(lineId) {
  const idx = lastSubmittedLineOrder.indexOf(lineId)
  if (idx === -1) return ''
  return (
    fieldErrors.value[`room_assignments.${idx}.room_id`] ||
    fieldErrors.value[`room_assignments.${idx}.reservation_room_id`] ||
    ''
  )
}

function handleLineSelectionChange(lineId) {
  submitError.value = ''
  const idx = lastSubmittedLineOrder.indexOf(lineId)
  if (idx !== -1) {
    const next = { ...fieldErrors.value }
    delete next[`room_assignments.${idx}.room_id`]
    delete next[`room_assignments.${idx}.reservation_room_id`]
    fieldErrors.value = next
  }
}

async function loadCandidateRooms() {
  const res = props.reservation
  if (!res) return

  const requestId = ++latestLoadRequestId
  isLoadingRooms.value = true
  roomsLoadError.value = ''

  const bookedTypeIds = Array.from(
    new Set(
      activeLines.value
        .map((line) => Number(line.room_type_id))
        .filter((id) => Number.isInteger(id) && id > 0)
    )
  )

  if (bookedTypeIds.length === 0) {
    availableRoomsByType.value = {}
    isLoadingRooms.value = false
    return
  }

  const nextByType = {}
  let searchAvailabilityFailed = false

  try {
    const availResp = await searchAvailability({
      check_in_date: String(res.check_in_date || '').slice(0, 10),
      check_out_date: String(res.check_out_date || '').slice(0, 10),
      exclude_reservation_id: res.id,
    })
    if (requestId !== latestLoadRequestId) return

    const roomTypes = Array.isArray(availResp?.data?.room_types) ? availResp.data.room_types : []
    for (const entry of roomTypes) {
      const typeId = Number(entry?.room_type?.id)
      if (!bookedTypeIds.includes(typeId)) continue
      const rooms = Array.isArray(entry?.available_rooms) ? entry.available_rooms : []
      nextByType[typeId] = rooms.filter((rm) => rm && rm.status === 'available')
    }
  } catch (error) {
    if (requestId !== latestLoadRequestId) return
    searchAvailabilityFailed = true
    const parsed = parseApiError(error, 'Availability lookup failed; falling back to physical room list.')
    roomsLoadError.value = parsed.message
  }

  // Fallback to roomsService.listRooms() ONLY when searchAvailability failed or omitted a booked room type
  const missingTypeIds = bookedTypeIds.filter(
    (typeId) => searchAvailabilityFailed || !Object.prototype.hasOwnProperty.call(nextByType, typeId)
  )

  if (missingTypeIds.length > 0) {
    try {
      const fallbackResponses = await Promise.all(
        missingTypeIds.map((typeId) =>
          listRooms({
            room_type_id: typeId,
            status: 'available',
            per_page: 100,
          }).then((resp) => ({ typeId, data: Array.isArray(resp?.data) ? resp.data : [] }))
        )
      )
      if (requestId !== latestLoadRequestId) return

      for (const { typeId, data } of fallbackResponses) {
        nextByType[typeId] = data.filter((rm) => rm && rm.status === 'available')
      }
      if (roomsLoadError.value) {
        roomsLoadError.value = ''
      }
    } catch (error) {
      if (requestId !== latestLoadRequestId) return
      const parsed = parseApiError(error, 'Unable to load available physical rooms.')
      roomsLoadError.value = parsed.message
    }
  }

  if (requestId === latestLoadRequestId) {
    availableRoomsByType.value = nextByType
    isLoadingRooms.value = false
  }
}

watch(
  [() => props.modelValue, () => props.reservation?.id],
  async ([isOpen]) => {
    if (!isOpen) {
      latestLoadRequestId++
      latestPaymentRequestId++
      return
    }

    todayManila.value = getTodayManilaIsoDate()
    submitError.value = ''
    roomsLoadError.value = ''
    fieldErrors.value = {}
    paymentSummary.value = null
    isSubmitting.value = false
    lastSubmittedLineOrder = []

    const initialSelections = {}
    const originalMap = {}
    for (const line of activeLines.value) {
      const existingId = line.room_id ? Number(line.room_id) : null
      originalMap[line.id] = existingId
      // Pre-fill existing room assignment only if its status is available (or unknown)
      const isExistingReady =
        existingId !== null && (!line.room || !line.room.status || line.room.status === 'available')
      initialSelections[line.id] = isExistingReady ? existingId : null
    }
    originalRoomIdByLineId.value = originalMap
    selectedRoomByLineId.value = initialSelections

    await nextTick()
    formRef.value?.resetValidation()
    await Promise.all([loadCandidateRooms(), loadAuthoritativePaymentSummary()])
  }
)

function handleDialogModelUpdate(val) {
  if (!val && isSubmitting.value) return
  emit('update:modelValue', val)
}

function closeDialog() {
  if (isSubmitting.value) return
  emit('update:modelValue', false)
}

async function handleSubmit() {
  if (isSubmitting.value || isSubmitDisabled.value || !props.reservation || !formRef.value) {
    return
  }

  submitError.value = ''
  fieldErrors.value = {}

  const { valid } = await formRef.value.validate()
  if (!valid) return

  // Submit {} when all pre-assigned rooms are valid and unchanged; otherwise send room_assignments
  const shouldSendInlineAssignments =
    !eligibility.value.canCheckInNow || hasInlineAssignmentChanges.value

  let payload = {}
  if (shouldSendInlineAssignments) {
    const roomAssignments = activeLines.value.map((line) => ({
      reservation_room_id: Number(line.id),
      room_id: Number(selectedRoomByLineId.value[line.id]),
    }))
    lastSubmittedLineOrder = roomAssignments.map((a) => a.reservation_room_id)
    payload = { room_assignments: roomAssignments }
  } else {
    lastSubmittedLineOrder = []
  }

  isSubmitting.value = true
  try {
    const response = await checkInReservation(props.reservation.id, payload)
    emit('checked-in', response)
    emit('update:modelValue', false)
  } catch (error) {
    const parsed = parseApiError(error, 'Unable to complete check-in.')
    submitError.value = parsed.message
    fieldErrors.value = parsed.firstFieldErrors
  } finally {
    isSubmitting.value = false
  }
}
</script>

<style scoped>
.checkin-modal-card {
  display: flex;
  flex-direction: column;
  max-height: 90vh;
  overflow: hidden !important;
}

.checkin-modal-body {
  flex: 1 1 auto;
  min-height: 0;
  overflow-y: auto;
}

.detail-box,
.room-line-box,
.summary-strip {
  background-color: rgba(20, 34, 71, 0.035);
  border: 1px solid rgba(148, 163, 184, 0.18);
}

.v-theme--resotelDark .detail-box,
.v-theme--resotelDark .room-line-box,
.v-theme--resotelDark .summary-strip {
  background-color: rgba(255, 255, 255, 0.035);
  border-color: rgba(255, 255, 255, 0.08);
}
</style>
