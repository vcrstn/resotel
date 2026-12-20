<template>
  <v-dialog
    :model-value="modelValue"
    max-width="580"
    persistent
    @update:model-value="handleDialogModelUpdate"
  >
    <v-card class="resotel-card hk-modal-card">
      <!-- Header -->
      <div class="d-flex align-center justify-space-between px-5 py-3 flex-shrink-0">
        <h3 class="text-subtitle-1 font-weight-bold mb-0">
          Create Housekeeping Task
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

      <div class="px-5 py-4 hk-modal-body">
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
          <v-row dense>
            <v-col cols="12">
              <label class="field-label">
                Physical Room <span class="text-error">*</span>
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

            <v-col cols="12" sm="6" class="mt-2">
              <label class="field-label">
                Task Type <span class="text-error">*</span>
              </label>
              <v-select
                v-model="form.task_type"
                :items="HOUSEKEEPING_TASK_TYPE_OPTIONS"
                item-title="title"
                item-value="value"
                placeholder="Select task type"
                density="compact"
                variant="outlined"
                hide-details="auto"
                :disabled="isSubmitting"
                :rules="rules.task_type"
                :error-messages="fieldErrors.task_type"
                @update:model-value="clearFieldError('task_type')"
              />
            </v-col>

            <v-col cols="12" sm="6" class="mt-2">
              <label class="field-label">Priority</label>
              <v-select
                v-model="form.priority"
                :items="HOUSEKEEPING_PRIORITY_OPTIONS"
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

            <v-col cols="12" :sm="showStaffSelector ? 6 : 12" class="mt-2">
              <label class="field-label">Scheduled Date (Asia/Manila)</label>
              <v-text-field
                v-model="form.scheduled_for"
                type="date"
                density="compact"
                variant="outlined"
                hide-details="auto"
                class="tabular-nums"
                :disabled="isSubmitting"
                :error-messages="fieldErrors.scheduled_for"
                @update:model-value="clearFieldError('scheduled_for')"
              />
            </v-col>

            <!-- Optional staff assignment ONLY for users with housekeeping.assign permission -->
            <v-col v-if="showStaffSelector" cols="12" sm="6" class="mt-2">
              <label class="field-label">Assign Staff (Optional)</label>
              <v-autocomplete
                v-model="form.assigned_staff_id"
                :items="staffOptions"
                :loading="isLoadingStaff"
                item-title="displayLabel"
                item-value="id"
                placeholder="Leave unassigned or select staff"
                no-data-text="No active housekeeping staff found"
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

            <v-col cols="12" class="mt-2">
              <label class="field-label">Notes (Optional)</label>
              <v-textarea
                v-model="form.notes"
                rows="2"
                auto-grow
                placeholder="Special instructions or room turnover details..."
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
            v-if="showCleaningTransitionNote"
            class="info-note pa-3 rounded-lg text-caption text-medium-emphasis mt-3"
          >
            <v-icon icon="mdi-information-outline" size="15" class="mr-1" color="secondary" />
            Creating a <strong>Cleaning</strong> task for an available unoccupied room will
            automatically transition the room to <strong>Cleaning</strong> until readiness is verified.
          </div>

          <div
            v-else-if="!canAssign"
            class="info-note pa-3 rounded-lg text-caption text-medium-emphasis mt-3"
          >
            <v-icon icon="mdi-information-outline" size="15" class="mr-1" color="secondary" />
            New tasks are created as <strong>Pending (Unassigned)</strong>. A Manager or Administrator
            can assign an active housekeeping employee before work begins.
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
          Create Task
        </v-btn>
      </div>
    </v-card>
  </v-dialog>
</template>

<script setup>
import { ref, computed, watch, nextTick } from 'vue'
import { useAuth } from '@/composables/useAuth'
import { getTodayManilaIsoDate } from '@/composables/useFrontDeskApi'
import {
  useHousekeepingApi,
  HOUSEKEEPING_TASK_TYPE_OPTIONS,
  HOUSEKEEPING_PRIORITY_OPTIONS,
} from '@/composables/useHousekeepingApi'
import { listRooms } from '@/services/roomsService'
import { listStaffProfiles } from '@/services/staffProfilesService'
import { parseApiError } from '@/services/errorUtils'

const props = defineProps({
  modelValue: {
    type: Boolean,
    default: false,
  },
  preselectedRoomId: {
    type: [Number, String],
    default: null,
  },
  preselectedTaskType: {
    type: String,
    default: 'cleaning',
  },
})

const emit = defineEmits(['update:modelValue', 'created'])

const { can } = useAuth()
const { createTask } = useHousekeepingApi()

const canCreate = computed(() => can('housekeeping.create'))
const canAssign = computed(() => can('housekeeping.assign'))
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
const activeHousekeepingStaff = ref([])

let latestLookupRequestId = 0

const validTaskTypes = HOUSEKEEPING_TASK_TYPE_OPTIONS.map((opt) => opt.value)

const form = ref({
  room_id: null,
  task_type: 'cleaning',
  priority: 'normal',
  scheduled_for: getTodayManilaIsoDate(),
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
  activeHousekeepingStaff.value.map((st) => ({
    ...st,
    id: Number(st.id),
    displayLabel: `${st.full_name} (${st.employee_number})`,
  }))
)

const selectedRoom = computed(() =>
  roomOptions.value.find((rm) => rm.id === Number(form.value.room_id)) || null
)

const showCleaningTransitionNote = computed(
  () => form.value.task_type === 'cleaning' && selectedRoom.value?.status === 'available'
)

const rules = {
  room_id: [(v) => (Number.isInteger(Number(v)) && Number(v) > 0) || 'Please select a physical room'],
  task_type: [(v) => !!v || 'Task type is required'],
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
        department: 'housekeeping',
        employment_status: 'active',
        per_page: 100,
        page: 1,
      })
        .then((res) => {
          if (requestId !== latestLookupRequestId) return
          activeHousekeepingStaff.value = Array.isArray(res?.data) ? res.data : []
        })
        .catch((err) => {
          if (requestId !== latestLookupRequestId) return
          if (!lookupError.value) {
            lookupError.value = parseApiError(err, 'Unable to load housekeeping staff.').message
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

    const parsedRoomId =
      props.preselectedRoomId !== null &&
      props.preselectedRoomId !== undefined &&
      props.preselectedRoomId !== ''
        ? Number(props.preselectedRoomId)
        : null

    const normalizedType = String(props.preselectedTaskType || 'cleaning').trim().toLowerCase()

    form.value = {
      room_id: Number.isInteger(parsedRoomId) && parsedRoomId > 0 ? parsedRoomId : null,
      task_type: validTaskTypes.includes(normalizedType) ? normalizedType : 'cleaning',
      priority: 'normal',
      scheduled_for: getTodayManilaIsoDate(),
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
    room_id: form.value.room_id,
    task_type: form.value.task_type,
    priority: form.value.priority,
    scheduled_for: form.value.scheduled_for || undefined,
    notes: form.value.notes,
  }

  // Only include assigned_staff_id when the user holds housekeeping.assign and picked a staff member
  if (canAssign.value && form.value.assigned_staff_id) {
    payload.assigned_staff_id = form.value.assigned_staff_id
  }

  isSubmitting.value = true
  try {
    const response = await createTask(payload)
    emit('created', response)
    emit('update:modelValue', false)
  } catch (error) {
    const parsed = parseApiError(error, 'Unable to create housekeeping task.')
    submitError.value = parsed.message
    fieldErrors.value = parsed.firstFieldErrors
  } finally {
    isSubmitting.value = false
  }
}
</script>

<style scoped>
.hk-modal-card {
  display: flex;
  flex-direction: column;
  max-height: 92vh;
  overflow: hidden !important;
}

.hk-modal-body {
  flex: 1 1 auto;
  min-height: 0;
  overflow-y: auto;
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
