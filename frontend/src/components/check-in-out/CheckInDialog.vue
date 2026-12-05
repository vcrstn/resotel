<template>
  <v-dialog
    :model-value="modelValue"
    max-width="580"
    persistent
    @update:model-value="$emit('update:modelValue', $event)"
  >
    <v-card v-if="reservation" class="resotel-card checkin-modal-card">
      <!-- Header -->
      <div class="d-flex align-center justify-space-between px-5 py-3">
        <h3 class="text-subtitle-1 font-weight-bold mb-0">
          Confirm Check-In
        </h3>
        <v-btn
          icon="mdi-close"
          variant="text"
          size="small"
          density="comfortable"
          aria-label="Close"
          @click="closeDialog"
        />
      </div>

      <v-divider />

      <v-form ref="formRef" class="px-5 py-4" @submit.prevent="handleConfirm">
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
          <div class="d-flex align-center justify-space-between mb-2">
            <div>
              <div class="text-caption text-medium-emphasis">Primary Guest</div>
              <div class="text-body-1 font-weight-bold">{{ reservation.guestName }}</div>
            </div>
            <StatusChip :status="reservation.paymentStatus || 'Pending'" />
          </div>

          <v-divider class="my-2" />

          <v-row dense class="text-body-2">
            <v-col cols="6">
              <span class="text-caption text-medium-emphasis d-block">Reservation ID</span>
              <span class="font-weight-semibold">{{ reservation.id }}</span>
            </v-col>
            <v-col cols="6">
              <span class="text-caption text-medium-emphasis d-block">Reserved Room Type</span>
              <span class="font-weight-semibold">{{ reservation.roomType }}</span>
            </v-col>
            <v-col cols="6" class="mt-2">
              <span class="text-caption text-medium-emphasis d-block">Check-in</span>
              <span>{{ reservation.checkIn }}</span>
            </v-col>
            <v-col cols="6" class="mt-2">
              <span class="text-caption text-medium-emphasis d-block">Check-out</span>
              <span>{{ reservation.checkOut }}</span>
            </v-col>
          </v-row>
        </div>

        <!-- Physical Room Assignment -->
        <div class="mb-3">
          <label class="field-label">Assign Physical Room ({{ reservation.roomType }})</label>

          <v-select
            v-if="availableRooms.length > 0"
            v-model="selectedRoomId"
            :items="roomOptions"
            item-title="label"
            item-value="id"
            placeholder="Select available room"
            density="compact"
            variant="outlined"
            hide-details="auto"
            :rules="[(v) => !!v || 'Please select an available room']"
          >
            <template #item="{ props: itemProps, item }">
              <v-list-item
                v-bind="itemProps"
                :title="`Room ${item.raw.room_number}`"
                :subtitle="item.raw.floor"
              />
            </template>
          </v-select>

          <v-alert
            v-else
            type="warning"
            variant="tonal"
            density="compact"
            class="text-body-2"
          >
            No available physical rooms belong to {{ reservation.roomType }}.
          </v-alert>
        </div>

        <!-- Concise Confirmation Summary -->
        <div
          v-if="selectedRoom"
          class="summary-strip px-4 py-3 rounded-lg text-body-2 mb-4"
        >
          <div class="d-flex align-center justify-space-between">
            <span class="text-medium-emphasis">Assigned Room</span>
            <span class="font-weight-bold tabular-nums">
              Room {{ selectedRoom.room_number }} ({{ selectedRoom.floor }})
            </span>
          </div>
          <div class="d-flex align-center justify-space-between mt-1">
            <span class="text-medium-emphasis">Status Update</span>
            <span class="font-weight-semibold">Checked In • Room Occupied</span>
          </div>
        </div>

        <v-divider class="mb-3" />

        <!-- Footer -->
        <div class="d-flex align-center justify-end ga-2">
          <v-btn
            variant="text"
            class="text-none font-weight-semibold px-4"
            :disabled="isSubmitting"
            @click="closeDialog"
          >
            Cancel
          </v-btn>
          <v-btn
            type="submit"
            class="btn-gold px-5"
            height="38"
            prepend-icon="mdi-check"
            :loading="isSubmitting"
            :disabled="isSubmitting || !selectedRoomId || availableRooms.length === 0"
          >
            Confirm Check-In
          </v-btn>
        </div>
      </v-form>
    </v-card>
  </v-dialog>
</template>

<script setup>
import { ref, computed, watch, nextTick } from 'vue'
import StatusChip from '@/components/common/StatusChip.vue'
import { useCheckInOutManagement } from '@/composables/useCheckInOutManagement'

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

const emit = defineEmits(['update:modelValue', 'confirmed'])

const { getAvailableRoomsForReservation, confirmCheckIn } = useCheckInOutManagement()

const formRef = ref(null)
const selectedRoomId = ref(null)
const isSubmitting = ref(false)
const submitError = ref('')

const availableRooms = computed(() =>
  props.reservation ? getAvailableRoomsForReservation(props.reservation) : []
)

const roomOptions = computed(() =>
  availableRooms.value.map((rm) => ({
    ...rm,
    label: `Room ${rm.room_number} — ${rm.floor}`,
  }))
)

const selectedRoom = computed(() =>
  availableRooms.value.find((rm) => rm.id === selectedRoomId.value) || null
)

watch(
  () => [props.modelValue, props.reservation?.id],
  async ([isOpen]) => {
    if (!isOpen) return
    submitError.value = ''
    isSubmitting.value = false
    selectedRoomId.value = availableRooms.value.length === 1 ? availableRooms.value[0].id : null
    await nextTick()
    formRef.value?.resetValidation()
  }
)

function closeDialog() {
  if (isSubmitting.value) return
  emit('update:modelValue', false)
}

async function handleConfirm() {
  if (isSubmitting.value || !props.reservation || !selectedRoomId.value) return
  submitError.value = ''

  if (formRef.value) {
    const { valid } = await formRef.value.validate()
    if (!valid) return
  }

  isSubmitting.value = true
  try {
    const result = confirmCheckIn(props.reservation.id, selectedRoomId.value)
    emit('confirmed', result)
    emit('update:modelValue', false)
  } catch (err) {
    submitError.value = err?.message || 'Unable to complete check-in.'
  } finally {
    isSubmitting.value = false
  }
}
</script>

<style scoped>
.checkin-modal-card {
  overflow: hidden;
}

.field-label {
  display: block;
  font-size: 0.78rem;
  font-weight: 500;
  opacity: 0.8;
  margin-bottom: 6px;
}

.detail-box,
.summary-strip {
  background-color: rgba(20, 34, 71, 0.035);
  border: 1px solid rgba(148, 163, 184, 0.18);
}

.v-theme--resotelDark .detail-box,
.v-theme--resotelDark .summary-strip {
  background-color: rgba(255, 255, 255, 0.035);
  border-color: rgba(255, 255, 255, 0.08);
}
</style>
