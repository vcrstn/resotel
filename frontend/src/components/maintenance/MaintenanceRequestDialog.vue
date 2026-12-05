<template>
  <v-dialog
    :model-value="modelValue"
    max-width="640"
    persistent
    @update:model-value="$emit('update:modelValue', $event)"
  >
    <v-card class="resotel-card mnt-modal-card">
      <!-- Header -->
      <div class="d-flex align-center justify-space-between px-5 py-3">
        <h3 class="text-subtitle-1 font-weight-bold mb-0">
          {{ dialogTitle }}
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

      <v-form ref="formRef" class="px-5 py-4" @submit.prevent="handleSubmit">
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

        <!-- Reassign Context -->
        <div
          v-if="isReassignMode && editingRequest"
          class="context-box px-4 py-3 rounded-lg mb-3 tabular-nums"
        >
          <div class="d-flex align-center justify-space-between text-body-2">
            <span class="font-weight-bold">{{ editingRequest.id }}</span>
            <span class="text-medium-emphasis">{{ editingRequest.locationLabel }}</span>
          </div>
          <div class="text-caption text-medium-emphasis mt-1">
            {{ editingRequest.category }} · {{ editingRequest.priority }} — {{ editingRequest.description }}
          </div>
        </div>

        <template v-if="!isReassignMode">
          <!-- Location Section -->
          <div class="mb-2">
            <span class="section-heading">Location</span>
          </div>

          <v-row dense class="mb-3">
            <v-col cols="12" sm="5">
              <label class="field-label">Location Type</label>
              <v-select
                v-model="form.locationType"
                :items="MAINTENANCE_LOCATION_TYPES"
                density="compact"
                variant="outlined"
                hide-details="auto"
              />
            </v-col>

            <v-col v-if="form.locationType === 'Guest Room'" cols="12" sm="7">
              <label class="field-label">Guest Room</label>
              <v-autocomplete
                v-model="form.roomId"
                :items="roomOptions"
                item-title="searchLabel"
                item-value="id"
                placeholder="Select room"
                no-data-text="No rooms available"
                density="compact"
                variant="outlined"
                hide-details="auto"
                clearable
                :rules="rules.roomId"
              >
                <template #item="{ props: itemProps, item }">
                  <v-list-item
                    v-bind="itemProps"
                    :title="`Room ${item.raw.room_number} — ${item.raw.roomTypeName}`"
                    :subtitle="`${item.raw.floor} • ${item.raw.status}`"
                  />
                </template>
              </v-autocomplete>
            </v-col>

            <v-col v-else cols="12" sm="7">
              <label class="field-label">Facility / Location</label>
              <v-text-field
                v-model="form.commonLocation"
                placeholder="e.g. Main Lobby, 3rd Floor Corridor"
                density="compact"
                variant="outlined"
                hide-details="auto"
                :rules="rules.commonLocation"
              />
            </v-col>

            <v-col
              v-if="form.locationType === 'Guest Room' && selectedRoom && !isCompletedEdit"
              cols="12"
              class="mt-1"
            >
              <v-checkbox
                v-model="form.markUnderMaintenance"
                density="compact"
                hide-details
                color="secondary"
                :disabled="selectedRoom.status === 'Occupied' || selectedRoom.status === 'Maintenance'"
                :label="underMaintenanceCheckboxLabel"
              />
            </v-col>
          </v-row>

          <v-divider class="mb-3" />

          <!-- Request Details Section -->
          <div class="mb-2">
            <span class="section-heading">Request Details</span>
          </div>
        </template>

        <v-row dense>
          <v-col v-if="!isReassignMode" cols="12" sm="6">
            <label class="field-label">Issue Category</label>
            <v-select
              v-model="form.category"
              :items="MAINTENANCE_CATEGORIES"
              placeholder="Select category"
              density="compact"
              variant="outlined"
              hide-details="auto"
              :rules="rules.category"
            />
          </v-col>

          <v-col v-if="!isReassignMode" cols="12" sm="6">
            <label class="field-label">Priority</label>
            <v-select
              v-model="form.priority"
              :items="MAINTENANCE_PRIORITIES"
              placeholder="Select priority"
              density="compact"
              variant="outlined"
              hide-details="auto"
              :rules="rules.priority"
            />
          </v-col>

          <v-col v-if="!isReassignMode" cols="12" class="mt-1">
            <label class="field-label">Issue Description</label>
            <v-text-field
              v-model="form.description"
              placeholder="Describe the repair or maintenance issue"
              density="compact"
              variant="outlined"
              hide-details="auto"
              :rules="rules.description"
            />
          </v-col>

          <v-col cols="12" :sm="isReassignMode ? 12 : 6" class="mt-1">
            <label class="field-label">Assigned Technician</label>
            <v-combobox
              v-model="form.assignedTechnician"
              :items="MAINTENANCE_TECHNICIANS"
              placeholder="Select or enter technician"
              density="compact"
              variant="outlined"
              hide-details="auto"
              :rules="rules.assignedTechnician"
            />
          </v-col>

          <v-col v-if="!isReassignMode" cols="12" sm="6" class="mt-1">
            <label class="field-label">Notes (Optional)</label>
            <v-text-field
              v-model="form.notes"
              placeholder="Optional"
              density="compact"
              variant="outlined"
              hide-details="auto"
            />
          </v-col>
        </v-row>

        <v-divider class="my-4" />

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
            :loading="isSubmitting"
            :disabled="isSubmitting"
          >
            {{ submitButtonLabel }}
          </v-btn>
        </div>
      </v-form>
    </v-card>
  </v-dialog>
</template>

<script setup>
import { ref, computed, watch, nextTick } from 'vue'
import {
  useMaintenanceManagement,
  MAINTENANCE_LOCATION_TYPES,
  MAINTENANCE_CATEGORIES,
  MAINTENANCE_PRIORITIES,
  MAINTENANCE_TECHNICIANS,
} from '@/composables/useMaintenanceManagement'

const props = defineProps({
  modelValue: {
    type: Boolean,
    default: false,
  },
  editingRequest: {
    type: Object,
    default: null,
  },
  mode: {
    type: String,
    default: 'create', // 'create' | 'edit' | 'reassign'
  },
})

const emit = defineEmits(['update:modelValue', 'saved'])

const {
  selectableRooms,
  logRequest,
  updateRequest,
  reassignTechnician,
} = useMaintenanceManagement()

const formRef = ref(null)
const isSubmitting = ref(false)
const submitError = ref('')

const form = ref({
  locationType: 'Guest Room',
  roomId: null,
  commonLocation: '',
  category: 'General',
  priority: 'Normal',
  description: '',
  assignedTechnician: '',
  notes: '',
  markUnderMaintenance: false,
})

const isEditMode = computed(() => props.mode === 'edit' && !!props.editingRequest)
const isReassignMode = computed(() => props.mode === 'reassign' && !!props.editingRequest)
const isCompletedEdit = computed(
  () => isEditMode.value && props.editingRequest?.status === 'Completed'
)

const dialogTitle = computed(() => {
  if (isReassignMode.value) return 'Reassign Technician'
  if (isEditMode.value) return `Edit Request ${props.editingRequest.id}`
  return 'Log Maintenance Request'
})

const submitButtonLabel = computed(() => {
  if (isReassignMode.value) return 'Save Assignment'
  if (isEditMode.value) return 'Save Changes'
  return 'Log Request'
})

const roomOptions = computed(() =>
  selectableRooms.value.map((rm) => ({
    ...rm,
    searchLabel: `Room ${rm.room_number} — ${rm.roomTypeName}`,
  }))
)

const selectedRoom = computed(() =>
  selectableRooms.value.find((rm) => rm.id === form.value.roomId) || null
)

const underMaintenanceCheckboxLabel = computed(() => {
  if (!selectedRoom.value) return 'Mark room Under Maintenance'
  if (selectedRoom.value.status === 'Occupied') {
    return `Room ${selectedRoom.value.room_number} is Occupied (guest occupancy preserved)`
  }
  if (selectedRoom.value.status === 'Maintenance') {
    return `Room ${selectedRoom.value.room_number} is already marked Under Maintenance`
  }
  return `Mark Room ${selectedRoom.value.room_number} Under Maintenance (blocks bookings & check-in)`
})

const rules = {
  roomId: [
    (v) =>
      form.value.locationType !== 'Guest Room' ||
      !!v ||
      'Please select a physical room',
  ],
  commonLocation: [
    (v) =>
      form.value.locationType !== 'Common Area' ||
      !!(v && String(v).trim()) ||
      'Facility / location is required',
  ],
  category: [(v) => !!v || 'Issue category is required'],
  priority: [(v) => !!v || 'Priority is required'],
  description: [
    (v) => !!(v && String(v).trim()) || 'Issue description is required',
  ],
  assignedTechnician: [
    (v) => !!(v && String(v).trim()) || 'Assigned technician is required',
  ],
}

watch(
  () => [props.modelValue, props.editingRequest?.id, props.mode],
  async ([isOpen]) => {
    if (!isOpen) return
    submitError.value = ''
    isSubmitting.value = false

    if (props.editingRequest && (props.mode === 'edit' || props.mode === 'reassign')) {
      const currentRoom = selectableRooms.value.find(
        (r) => r.id === props.editingRequest.roomId
      )
      form.value = {
        locationType: props.editingRequest.locationType,
        roomId: props.editingRequest.roomId || null,
        commonLocation: props.editingRequest.commonLocation || '',
        category: props.editingRequest.category,
        priority: props.editingRequest.priority,
        description: props.editingRequest.description,
        assignedTechnician: props.editingRequest.assignedTechnician,
        notes: props.editingRequest.notes || '',
        markUnderMaintenance: currentRoom?.status === 'Maintenance',
      }
    } else {
      form.value = {
        locationType: 'Guest Room',
        roomId: null,
        commonLocation: '',
        category: 'General',
        priority: 'Normal',
        description: '',
        assignedTechnician: '',
        notes: '',
        markUnderMaintenance: false,
      }
    }

    await nextTick()
    formRef.value?.resetValidation()
  }
)

watch(
  () => form.value.roomId,
  (newRoomId) => {
    const rm = selectableRooms.value.find((r) => r.id === newRoomId)
    if (rm?.status === 'Maintenance') {
      form.value.markUnderMaintenance = true
    } else if (rm?.status === 'Occupied') {
      form.value.markUnderMaintenance = false
    }
  }
)

function closeDialog() {
  if (isSubmitting.value) return
  emit('update:modelValue', false)
}

async function handleSubmit() {
  if (isSubmitting.value || !formRef.value) return
  submitError.value = ''

  const { valid } = await formRef.value.validate()
  if (!valid) return

  isSubmitting.value = true
  try {
    let saved = null
    if (isReassignMode.value) {
      saved = reassignTechnician(
        props.editingRequest.id,
        form.value.assignedTechnician
      )
    } else if (isEditMode.value) {
      saved = updateRequest(props.editingRequest.id, { ...form.value })
    } else {
      saved = logRequest({ ...form.value })
    }

    emit('saved', { mode: props.mode, request: saved })
    emit('update:modelValue', false)
  } catch (err) {
    submitError.value = err?.message || 'Unable to save maintenance request.'
  } finally {
    isSubmitting.value = false
  }
}
</script>

<style scoped>
.mnt-modal-card {
  overflow: hidden;
}

.section-heading {
  font-size: 0.875rem;
  font-weight: 600;
  letter-spacing: -0.005em;
}

.field-label {
  display: block;
  font-size: 0.78rem;
  font-weight: 500;
  opacity: 0.8;
  margin-bottom: 4px;
}

.context-box {
  background-color: rgba(20, 34, 71, 0.035);
  border: 1px solid rgba(148, 163, 184, 0.18);
}

.v-theme--resotelDark .context-box {
  background-color: rgba(255, 255, 255, 0.035);
  border-color: rgba(255, 255, 255, 0.08);
}
</style>
