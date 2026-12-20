<template>
  <v-dialog
    :model-value="modelValue"
    max-width="640"
    persistent
    @update:model-value="handleDialogModelUpdate"
  >
    <v-card class="resotel-card mnt-modal-card">
      <!-- Header -->
      <div class="d-flex align-center justify-space-between px-5 py-3 flex-shrink-0">
        <h3 class="text-subtitle-1 font-weight-bold mb-0">
          Log Maintenance Request
        </h3>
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

      <div class="px-5 py-4 mnt-modal-body">
        <v-progress-linear
          v-if="isLoadingLookups"
          indeterminate
          color="secondary"
          height="2"
          class="mb-3 rounded"
        />

        <v-alert
          v-if="lookupError"
          type="warning"
          variant="tonal"
          density="compact"
          class="mb-3 text-caption"
        >
          <div class="d-flex align-center justify-space-between ga-2">
            <span>{{ lookupError }}</span>
            <v-btn
              size="x-small"
              variant="text"
              color="warning"
              class="text-none"
              @click="loadLookups"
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

        <v-form ref="formRef" @submit.prevent="handleSubmit">
          <!-- Location Section -->
          <div class="mb-2">
            <span class="section-heading">Location</span>
          </div>

          <v-row dense class="mb-3">
            <v-col cols="12" sm="5">
              <label class="field-label">
                Location Type <span class="text-error">*</span>
              </label>
              <v-select
                v-model="form.location_type"
                :items="MAINTENANCE_LOCATION_TYPE_OPTIONS"
                item-title="title"
                item-value="value"
                density="compact"
                variant="outlined"
                hide-details="auto"
                :disabled="isSubmitting"
                :error-messages="fieldErrors.location_type"
                @update:model-value="handleLocationTypeChange"
              />
            </v-col>

            <v-col v-if="form.location_type === 'guest_room'" cols="12" sm="7">
              <label class="field-label">
                Guest Room <span class="text-error">*</span>
              </label>
              <v-autocomplete
                v-model="form.room_id"
                :items="roomOptions"
                :loading="isLoadingRooms"
                item-title="searchLabel"
                item-value="id"
                placeholder="Select physical room"
                no-data-text="No active rooms found"
                density="compact"
                variant="outlined"
                hide-details="auto"
                clearable
                :disabled="isSubmitting"
                :rules="rules.room_id"
                :error-messages="fieldErrors.room_id"
                @update:model-value="clearFieldError('room_id')"
              >
                <template #item="{ props: itemProps, item }">
                  <v-list-item
                    v-bind="itemProps"
                    :title="`Room ${item.raw.room_number}${item.raw.room_type?.name ? ` — ${item.raw.room_type.name}` : ''}`"
                    :subtitle="`Floor ${item.raw.floor ?? '—'} · ${formatRoomStatusLabel(item.raw.status)}`"
                  />
                </template>
              </v-autocomplete>
            </v-col>

            <v-col v-else cols="12" sm="7">
              <label class="field-label">
                Facility / Common Location <span class="text-error">*</span>
              </label>
              <v-text-field
                v-model="form.common_location"
                placeholder="e.g. Main Lobby, 3rd Floor Corridor, Pool Deck"
                density="compact"
                variant="outlined"
                hide-details="auto"
                counter="150"
                :disabled="isSubmitting"
                :rules="rules.common_location"
                :error-messages="fieldErrors.common_location"
                @update:model-value="clearFieldError('common_location')"
              />
            </v-col>

            <!-- Out-of-Service Toggle (Guest Room only; disabled on occupied rooms per backend rules) -->
            <v-col
              v-if="form.location_type === 'guest_room' && selectedRoom"
              cols="12"
              class="mt-1"
            >
              <v-checkbox
                v-model="form.room_out_of_service"
                density="compact"
                hide-details="auto"
                color="error"
                :disabled="isSubmitting || selectedRoom.status === 'occupied'"
                :label="oosCheckboxLabel"
                :error-messages="fieldErrors.room_out_of_service"
                @update:model-value="clearFieldError('room_out_of_service')"
              />
            </v-col>
          </v-row>

          <v-divider class="mb-3" />

          <!-- Request Details Section -->
          <div class="mb-2">
            <span class="section-heading">Request Details</span>
          </div>

          <v-row dense>
            <v-col cols="12" sm="6">
              <label class="field-label">
                Issue Category <span class="text-error">*</span>
              </label>
              <v-select
                v-model="form.category"
                :items="MAINTENANCE_CATEGORY_OPTIONS"
                item-title="title"
                item-value="value"
                placeholder="Select category"
                density="compact"
                variant="outlined"
                hide-details="auto"
                :disabled="isSubmitting"
                :rules="rules.category"
                :error-messages="fieldErrors.category"
                @update:model-value="clearFieldError('category')"
              />
            </v-col>

            <v-col cols="12" sm="6">
              <label class="field-label">Priority</label>
              <v-select
                v-model="form.priority"
                :items="MAINTENANCE_PRIORITY_OPTIONS"
                item-title="title"
                item-value="value"
                placeholder="Select priority"
                density="compact"
                variant="outlined"
                hide-details="auto"
                :disabled="isSubmitting"
                :error-messages="fieldErrors.priority"
                @update:model-value="clearFieldError('priority')"
              />
            </v-col>

            <v-col cols="12" class="mt-2">
              <label class="field-label">
                Issue Description <span class="text-error">*</span>
              </label>
              <v-textarea
                v-model="form.description"
                rows="2"
                auto-grow
                placeholder="Describe the repair or maintenance issue clearly..."
                density="compact"
                variant="outlined"
                hide-details="auto"
                counter="2000"
                :disabled="isSubmitting"
                :rules="rules.description"
                :error-messages="fieldErrors.description"
                @update:model-value="clearFieldError('description')"
              />
            </v-col>

            <!-- Optional technician assignment ONLY when user holds maintenance.assign AND staff_profiles.view -->
            <v-col v-if="showStaffSelector" cols="12" sm="6" class="mt-2">
              <label class="field-label">Assign Technician (Optional)</label>
              <v-autocomplete
                v-model="form.assigned_staff_id"
                :items="staffOptions"
                :loading="isLoadingStaff"
                item-title="displayLabel"
                item-value="id"
                placeholder="Leave unassigned or select technician"
                no-data-text="No active maintenance staff found"
                density="compact"
                variant="outlined"
                hide-details="auto"
                clearable
                :disabled="isSubmitting"
                :error-messages="fieldErrors.assigned_staff_id"
                @update:model-value="clearFieldError('assigned_staff_id')"
              >
                <template #item="{ props: itemProps, item }">
                  <v-list-item
                    v-bind="itemProps"
                    :title="item.raw.full_name"
                    :subtitle="`${item.raw.employee_number}${item.raw.position ? ` · ${item.raw.position}` : ''}`"
                  />
                </template>
              </v-autocomplete>
            </v-col>

            <v-col cols="12" :sm="showStaffSelector ? 6 : 12" class="mt-2">
              <label class="field-label">Notes (Optional)</label>
              <v-textarea
                v-model="form.notes"
                rows="2"
                auto-grow
                placeholder="Additional context or access notes..."
                density="compact"
                variant="outlined"
                hide-details="auto"
                counter="2000"
                :disabled="isSubmitting"
                :rules="rules.notes"
                :error-messages="fieldErrors.notes"
                @update:model-value="clearFieldError('notes')"
              />
            </v-col>
          </v-row>

          <div
            v-if="form.location_type === 'guest_room' && form.room_out_of_service && selectedRoom && selectedRoom.status !== 'occupied'"
            class="info-note pa-3 rounded-lg text-caption text-medium-emphasis mt-3"
          >
            <v-icon icon="mdi-alert-outline" size="15" class="mr-1" color="warning" />
            Marking <strong>Room {{ selectedRoom.room_number }}</strong> out of service will place
            the room under <strong>Maintenance</strong> (blocking new check-ins) until repair
            verification and post-repair readiness are completed.
          </div>

          <div
            v-else-if="!canAssign"
            class="info-note pa-3 rounded-lg text-caption text-medium-emphasis mt-3"
          >
            <v-icon icon="mdi-information-outline" size="15" class="mr-1" color="secondary" />
            New requests are logged as <strong>Pending (Unassigned)</strong>. A Manager or
            Administrator can assign an active maintenance technician before work starts.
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
          class="btn-gold px-5"
          height="38"
          prepend-icon="mdi-plus"
          :loading="isSubmitting"
          :disabled="isSubmitting || !canCreate"
          @click="handleSubmit"
        >
          Log Request
        </v-btn>
      </div>
    </v-card>
  </v-dialog>
</template>

<script setup>
import { ref, computed, watch, nextTick } from 'vue'
import { useAuth } from '@/composables/useAuth'
import {
  useMaintenanceApi,
  MAINTENANCE_LOCATION_TYPE_OPTIONS,
  MAINTENANCE_CATEGORY_OPTIONS,
  MAINTENANCE_PRIORITY_OPTIONS,
} from '@/composables/useMaintenanceApi'
import { listRooms } from '@/services/roomsService'
import { listStaffProfiles } from '@/services/staffProfilesService'
import { parseApiError } from '@/services/errorUtils'

const props = defineProps({
  modelValue: {
    type: Boolean,
    default: false,
  },
})

const emit = defineEmits(['update:modelValue', 'created'])

const { can } = useAuth()
const { createRequest } = useMaintenanceApi()

const canCreate = computed(() => can('maintenance.create'))
const canAssign = computed(() => can('maintenance.assign'))
const canViewRooms = computed(() => can('rooms.view'))
const canViewStaff = computed(() => can('staff_profiles.view'))
const showStaffSelector = computed(() => canAssign.value && canViewStaff.value)

const formRef = ref(null)
const isSubmitting = ref(false)
const submitError = ref('')
const fieldErrors = ref({})

const isLoadingRooms = ref(false)
const isLoadingStaff = ref(false)
const lookupError = ref('')
const rooms = ref([])
const activeMaintenanceStaff = ref([])

let latestLookupRequestId = 0

const form = ref({
  location_type: 'guest_room',
  room_id: null,
  common_location: '',
  category: 'general',
  priority: 'normal',
  description: '',
  room_out_of_service: false,
  assigned_staff_id: null,
  notes: '',
})

const isLoadingLookups = computed(() => isLoadingRooms.value || isLoadingStaff.value)

const roomOptions = computed(() =>
  rooms.value
    .filter((rm) => rm && rm.status !== 'inactive')
    .slice()
    .sort((a, b) =>
      String(a.room_number || '').localeCompare(String(b.room_number || ''), undefined, {
        numeric: true,
      })
    )
    .map((rm) => ({
      ...rm,
      id: Number(rm.id),
      searchLabel: `Room ${rm.room_number}${rm.room_type?.name ? ` — ${rm.room_type.name}` : ''}`,
    }))
)

const staffOptions = computed(() =>
  activeMaintenanceStaff.value.map((st) => ({
    ...st,
    id: Number(st.id),
    displayLabel: `${st.full_name} (${st.employee_number})`,
  }))
)

const selectedRoom = computed(() =>
  roomOptions.value.find((rm) => rm.id === Number(form.value.room_id)) || null
)

const oosCheckboxLabel = computed(() => {
  if (!selectedRoom.value) return 'Place room out of service (Maintenance)'
  if (selectedRoom.value.status === 'occupied') {
    return `Room ${selectedRoom.value.room_number} is currently Occupied (cannot place out of service until check-out)`
  }
  if (selectedRoom.value.status === 'maintenance') {
    return `Room ${selectedRoom.value.room_number} is already in Maintenance — link as out-of-service request`
  }
  return `Place Room ${selectedRoom.value.room_number} out of service (moves room to Maintenance)`
})

const rules = {
  room_id: [
    (v) =>
      form.value.location_type !== 'guest_room' ||
      (Number.isInteger(Number(v)) && Number(v) > 0) ||
      'Please select a physical room',
  ],
  common_location: [
    (v) =>
      form.value.location_type !== 'common_area' ||
      !!(v && String(v).trim()) ||
      'Facility / common location is required',
    (v) =>
      form.value.location_type !== 'common_area' ||
      String(v || '').trim().length <= 150 ||
      'Location must be at most 150 characters',
  ],
  category: [(v) => !!v || 'Issue category is required'],
  description: [
    (v) => !!(v && String(v).trim()) || 'Issue description is required',
    (v) => String(v || '').trim().length <= 2000 || 'Description must be at most 2000 characters',
  ],
  notes: [(v) => String(v || '').trim().length <= 2000 || 'Notes must be at most 2000 characters'],
}

function formatRoomStatusLabel(status) {
  if (!status) return 'Unknown'
  return String(status)
    .replace(/_/g, ' ')
    .replace(/\b\w/g, (c) => c.toUpperCase())
}

function clearFieldError(field) {
  if (fieldErrors.value[field]) {
    const next = { ...fieldErrors.value }
    delete next[field]
    fieldErrors.value = next
  }
}

async function handleLocationTypeChange(nextType) {
  clearFieldError('location_type')
  clearFieldError('room_id')
  clearFieldError('common_location')
  clearFieldError('room_out_of_service')
  if (nextType === 'common_area') {
    form.value.room_id = null
    form.value.room_out_of_service = false
  } else {
    form.value.common_location = ''
  }
  await nextTick()
  formRef.value?.resetValidation()
}

watch(
  () => form.value.room_id,
  () => {
    if (selectedRoom.value?.status === 'occupied') {
      form.value.room_out_of_service = false
    }
  }
)

async function loadLookups() {
  const requestId = ++latestLookupRequestId
  lookupError.value = ''

  const tasks = []

  if (canViewRooms.value) {
    isLoadingRooms.value = true
    tasks.push(
      listRooms({ per_page: 100, page: 1 })
        .then((res) => {
          if (requestId !== latestLookupRequestId) return
          rooms.value = Array.isArray(res?.data) ? res.data : []
        })
        .catch((err) => {
          if (requestId !== latestLookupRequestId) return
          lookupError.value = parseApiError(err, 'Unable to load physical rooms.').message
        })
        .finally(() => {
          if (requestId === latestLookupRequestId) {
            isLoadingRooms.value = false
          }
        })
    )
  }

  if (showStaffSelector.value) {
    isLoadingStaff.value = true
    tasks.push(
      listStaffProfiles({
        department: 'maintenance',
        employment_status: 'active',
        per_page: 100,
        page: 1,
      })
        .then((res) => {
          if (requestId !== latestLookupRequestId) return
          activeMaintenanceStaff.value = Array.isArray(res?.data) ? res.data : []
        })
        .catch((err) => {
          if (requestId !== latestLookupRequestId) return
          if (!lookupError.value) {
            lookupError.value = parseApiError(err, 'Unable to load maintenance staff.').message
          }
        })
        .finally(() => {
          if (requestId === latestLookupRequestId) {
            isLoadingStaff.value = false
          }
        })
    )
  }

  await Promise.all(tasks)
}

watch(
  () => props.modelValue,
  async (isOpen) => {
    if (!isOpen) {
      latestLookupRequestId++
      isLoadingRooms.value = false
      isLoadingStaff.value = false
      return
    }

    submitError.value = ''
    fieldErrors.value = {}
    lookupError.value = ''
    isSubmitting.value = false

    form.value = {
      location_type: 'guest_room',
      room_id: null,
      common_location: '',
      category: 'general',
      priority: 'normal',
      description: '',
      room_out_of_service: false,
      assigned_staff_id: null,
      notes: '',
    }

    await nextTick()
    formRef.value?.resetValidation()
    await loadLookups()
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
  if (isSubmitting.value || !canCreate.value || !formRef.value) return
  submitError.value = ''
  fieldErrors.value = {}

  const { valid } = await formRef.value.validate()
  if (!valid) return

  const payload = {
    location_type: form.value.location_type,
    category: form.value.category,
    priority: form.value.priority,
    description: form.value.description,
    notes: form.value.notes,
  }

  // Strictly enforce backend StoreMaintenanceRequest guest_room / common_area mutual exclusion
  if (form.value.location_type === 'guest_room') {
    payload.room_id = form.value.room_id
    payload.room_out_of_service = Boolean(form.value.room_out_of_service)
  } else {
    payload.common_location = form.value.common_location
  }

  // Only include assigned_staff_id when the user holds maintenance.assign and selected a technician
  if (canAssign.value && form.value.assigned_staff_id) {
    payload.assigned_staff_id = form.value.assigned_staff_id
  }

  isSubmitting.value = true
  try {
    const response = await createRequest(payload)
    emit('created', response)
    emit('update:modelValue', false)
  } catch (error) {
    const parsed = parseApiError(error, 'Unable to log maintenance request.')
    submitError.value = parsed.message
    fieldErrors.value = parsed.firstFieldErrors
  } finally {
    isSubmitting.value = false
  }
}
</script>

<style scoped>
.mnt-modal-card {
  display: flex;
  flex-direction: column;
  max-height: 92vh;
  overflow: hidden !important;
}

.mnt-modal-body {
  flex: 1 1 auto;
  min-height: 0;
  overflow-y: auto;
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
  opacity: 0.85;
  margin-bottom: 4px;
}

.info-note {
  background-color: rgba(20, 34, 71, 0.035);
  border: 1px solid rgba(148, 163, 184, 0.18);
}

.v-theme--resotelDark .info-note {
  background-color: rgba(255, 255, 255, 0.035);
  border-color: rgba(255, 255, 255, 0.08);
}
</style>
