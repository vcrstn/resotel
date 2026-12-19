<template>
  <v-dialog
    :model-value="modelValue"
    max-width="680"
    persistent
    @update:model-value="handleDialogModelUpdate"
  >
    <v-card v-if="reservation" class="resotel-card assign-modal-card">
      <!-- Header -->
      <div class="d-flex align-center justify-space-between px-5 py-3 flex-shrink-0">
        <div>
          <h3 class="text-subtitle-1 font-weight-bold mb-0">
            Assign Physical Rooms
          </h3>
          <div class="d-flex align-center flex-wrap ga-2 mt-1">
            <span class="text-caption text-medium-emphasis tabular-nums">
              {{ reservation.reservation_code }}
            </span>
            <StatusChip
              :status="reservation.status || 'pending'"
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

      <div class="px-5 py-4 assign-modal-body">
        <v-progress-linear
          v-if="isLoadingRooms"
          indeterminate
          color="secondary"
          height="2"
          class="mb-3 rounded"
        />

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

        <!-- Reservation & Guest Context -->
        <div class="detail-box px-4 py-3 rounded-lg mb-4 tabular-nums">
          <div class="d-flex align-center justify-space-between flex-wrap ga-2 mb-2">
            <div>
              <div class="text-caption text-medium-emphasis">Primary Guest</div>
              <div class="text-body-1 font-weight-bold">{{ primaryGuestName }}</div>
            </div>
            <StatusChip
              :status="reservation.payment_status || 'unpaid'"
              :label="reservation.payment_status_label"
            />
          </div>

          <v-divider class="my-2" />

          <v-row dense class="text-body-2">
            <v-col cols="6" sm="4">
              <span class="text-caption text-medium-emphasis d-block">Check-In</span>
              <span class="font-weight-medium">{{ formatStayDate(reservation.check_in_date) }}</span>
            </v-col>
            <v-col cols="6" sm="4">
              <span class="text-caption text-medium-emphasis d-block">Check-Out</span>
              <span class="font-weight-medium">{{ formatStayDate(reservation.check_out_date) }}</span>
            </v-col>
            <v-col cols="12" sm="4" class="mt-1 mt-sm-0">
              <span class="text-caption text-medium-emphasis d-block">Stay &amp; Guests</span>
              <span class="font-weight-medium">
                {{ stayNights }} {{ stayNights === 1 ? 'night' : 'nights' }} · {{ reservation.guests_count || 1 }}
                {{ Number(reservation.guests_count || 1) === 1 ? 'guest' : 'guests' }}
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
          Each reservation room line must be assigned a unique physical room.
        </v-alert>

        <v-alert
          v-if="activeLines.length === 0"
          type="warning"
          variant="tonal"
          density="compact"
          class="mb-3 text-body-2"
        >
          This reservation has no active room lines eligible for room assignment.
        </v-alert>

        <!-- Per-Line Physical Room Assignment Form -->
        <v-form
          v-else
          id="assign-rooms-api-form"
          ref="formRef"
          @submit.prevent="handleSubmit"
        >
          <div class="text-caption font-weight-semibold text-uppercase text-medium-emphasis mb-2">
            Booked Room Lines ({{ activeLines.length }})
          </div>

          <div class="d-flex flex-column ga-3">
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
                  Current: Room {{ line.room.room_number }} ({{ line.room.status }})
                </v-chip>
                <v-chip
                  v-else
                  size="x-small"
                  color="warning"
                  variant="tonal"
                  class="font-weight-semibold"
                >
                  Unassigned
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
                :clearable="!line.room_id"
                :loading="isLoadingRooms"
                :disabled="isSubmitting || line.status !== 'reserved'"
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
                v-if="isSelectedRoomUnavailable(line)"
                class="text-caption text-warning mt-1"
              >
                Currently assigned room is {{ line.room?.status }} and cannot be kept for check-in; select an available room.
              </div>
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
          form="assign-rooms-api-form"
          class="btn-gold px-5"
          height="38"
          prepend-icon="mdi-key-variant"
          :loading="isSubmitting"
          :disabled="isSubmitDisabled"
        >
          Save Assignments
        </v-btn>
      </div>
    </v-card>
  </v-dialog>
</template>

<script setup>
import { ref, computed, watch, nextTick } from 'vue'
import StatusChip from '@/components/common/StatusChip.vue'
import { useFrontDeskApi } from '@/composables/useFrontDeskApi'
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

const emit = defineEmits(['update:modelValue', 'assigned'])

const { assignRooms } = useFrontDeskApi()

const formRef = ref(null)
const isLoadingRooms = ref(false)
const roomsLoadError = ref('')
const isSubmitting = ref(false)
const submitError = ref('')
const fieldErrors = ref({})

// Map of room_type_id -> Array<{ id, room_number, floor, status }>
const availableRoomsByType = ref({})
// Map of reservation_room.id -> selected room_id | null
const selectedRoomByLineId = ref({})
// Track payload index -> reservation_room_id for mapping indexed 422 errors
let lastSubmittedLineOrder = []
let latestLoadRequestId = 0

const activeLines = computed(() =>
  Array.isArray(props.reservation?.reservation_rooms)
    ? props.reservation.reservation_rooms.filter((rr) => rr && rr.status !== 'cancelled')
    : []
)

const primaryGuestName = computed(
  () => props.reservation?.primary_guest?.full_name || `Guest #${props.reservation?.primary_guest_id || '—'}`
)

const stayNights = computed(() => {
  if (props.reservation?.nights) return Number(props.reservation.nights)
  return calculateStayNights(props.reservation?.check_in_date, props.reservation?.check_out_date)
})

const selectedRoomIds = computed(() =>
  activeLines.value
    .map((line) => Number(selectedRoomByLineId.value[line.id]))
    .filter((id) => Number.isInteger(id) && id > 0)
)

const hasDuplicateSelections = computed(
  () => new Set(selectedRoomIds.value).size !== selectedRoomIds.value.length
)

function isRoomIdAvailableOption(line, roomId) {
  const numId = Number(roomId)
  if (!Number.isInteger(numId) || numId <= 0) return false
  const list = availableRoomsByType.value[Number(line.room_type_id)] || []
  return list.some((rm) => Number(rm.id) === numId && rm.status === 'available')
}

function isSelectedRoomUnavailable(line) {
  const chosenId = Number(selectedRoomByLineId.value[line.id])
  if (!Number.isInteger(chosenId) || chosenId <= 0) return false
  if (line.room && Number(line.room.id) === chosenId) {
    return line.room.status !== 'available'
  }
  return !isLoadingRooms.value && !isRoomIdAvailableOption(line, chosenId)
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

  // Preserve existing assigned room for visibility even if currently not available
  if (line.room && !options.some((opt) => opt.id === Number(line.room.id))) {
    const floorText = line.room.floor !== undefined && line.room.floor !== null ? `Floor ${line.room.floor}` : ''
    options.unshift({
      id: Number(line.room.id),
      room_number: line.room.room_number,
      floor: line.room.floor,
      status: line.room.status,
      title: `Room ${line.room.room_number}${floorText ? ` — ${floorText}` : ''} (Current)`,
      subtitle:
        line.room.status === 'available'
          ? 'Currently assigned to this line'
          : `Currently ${line.room.status} — reassign to an available room`,
      disabled: line.room.status !== 'available',
    })
  }

  return options
}

function getItemProps(item) {
  return {
    disabled: Boolean(item?.disabled),
  }
}

function getLineRules(line) {
  return [
    (v) => {
      if (!v) return true
      const usedElsewhere = getOtherSelectedRoomIds(line.id)
      if (usedElsewhere.has(Number(v))) {
        return 'This physical room is already selected for another line'
      }
      if (isSelectedRoomUnavailable(line)) {
        return 'Selected room is not currently available'
      }
      return true
    },
  ]
}

function getLineFieldError(lineId) {
  const idx = lastSubmittedLineOrder.indexOf(lineId)
  if (idx === -1) return ''
  return (
    fieldErrors.value[`assignments.${idx}.room_id`] ||
    fieldErrors.value[`assignments.${idx}.reservation_room_id`] ||
    ''
  )
}

function handleLineSelectionChange(lineId) {
  submitError.value = ''
  const idx = lastSubmittedLineOrder.indexOf(lineId)
  if (idx !== -1) {
    const next = { ...fieldErrors.value }
    delete next[`assignments.${idx}.room_id`]
    delete next[`assignments.${idx}.reservation_room_id`]
    fieldErrors.value = next
  }
}

const validPayloadAssignments = computed(() =>
  activeLines.value
    .map((line) => ({
      reservation_room_id: Number(line.id),
      room_id: Number(selectedRoomByLineId.value[line.id]),
      line,
    }))
    .filter((entry) => Number.isInteger(entry.room_id) && entry.room_id > 0)
)

const hasUnavailableSelection = computed(() =>
  validPayloadAssignments.value.some((entry) => isSelectedRoomUnavailable(entry.line))
)

const isSubmitDisabled = computed(() => {
  if (isSubmitting.value || isLoadingRooms.value) return true
  if (activeLines.value.length === 0) return true
  if (validPayloadAssignments.value.length === 0) return true
  if (hasDuplicateSelections.value || hasUnavailableSelection.value) return true
  return false
})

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
      // Only physical rooms with status === 'available' are selectable for assignment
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
      // Clear soft availability warning if fallback succeeded cleanly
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
      return
    }

    submitError.value = ''
    roomsLoadError.value = ''
    fieldErrors.value = {}
    isSubmitting.value = false
    lastSubmittedLineOrder = []

    const initialSelections = {}
    for (const line of activeLines.value) {
      initialSelections[line.id] = line.room_id ? Number(line.room_id) : null
    }
    selectedRoomByLineId.value = initialSelections

    await nextTick()
    formRef.value?.resetValidation()
    await loadCandidateRooms()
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

  const assignments = validPayloadAssignments.value.map((entry) => ({
    reservation_room_id: entry.reservation_room_id,
    room_id: entry.room_id,
  }))
  lastSubmittedLineOrder = assignments.map((a) => a.reservation_room_id)

  isSubmitting.value = true
  try {
    const response = await assignRooms(props.reservation.id, { assignments })
    emit('assigned', response)
    emit('update:modelValue', false)
  } catch (error) {
    const parsed = parseApiError(error, 'Unable to save room assignments.')
    submitError.value = parsed.message
    fieldErrors.value = parsed.firstFieldErrors
  } finally {
    isSubmitting.value = false
  }
}
</script>

<style scoped>
.assign-modal-card {
  display: flex;
  flex-direction: column;
  max-height: 90vh;
  overflow: hidden !important;
}

.assign-modal-body {
  flex: 1 1 auto;
  min-height: 0;
  overflow-y: auto;
}

.detail-box,
.room-line-box {
  background-color: rgba(20, 34, 71, 0.035);
  border: 1px solid rgba(148, 163, 184, 0.18);
}

.v-theme--resotelDark .detail-box,
.v-theme--resotelDark .room-line-box {
  background-color: rgba(255, 255, 255, 0.035);
  border-color: rgba(255, 255, 255, 0.08);
}
</style>
