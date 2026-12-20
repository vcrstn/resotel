<template>
  <v-dialog
    :model-value="modelValue"
    max-width="520"
    persistent
    @update:model-value="handleDialogModelUpdate"
  >
    <v-card v-if="task" class="resotel-card assign-modal-card">
      <!-- Header -->
      <div class="d-flex align-center justify-space-between px-5 py-3 flex-shrink-0">
        <h3 class="text-subtitle-1 font-weight-bold mb-0">
          {{ task.assigned_staff_id ? 'Reassign Housekeeping Staff' : 'Assign Housekeeping Staff' }}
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

      <div class="px-5 py-4 assign-modal-body">
        <v-progress-linear
          v-if="isLoadingStaff"
          indeterminate
          color="secondary"
          height="2"
          class="mb-3 rounded"
        />

        <v-alert
          v-if="staffLoadError"
          type="warning"
          variant="tonal"
          density="compact"
          class="mb-3 text-caption"
        >
          <div class="d-flex align-center justify-space-between ga-2">
            <span>{{ staffLoadError }}</span>
            <v-btn
              size="x-small"
              variant="text"
              color="warning"
              class="text-none"
              @click="loadEligibleStaff"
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

        <!-- Task Context -->
        <div class="context-box px-4 py-3 rounded-lg mb-4 tabular-nums">
          <div class="d-flex align-center justify-space-between ga-2">
            <span class="font-weight-bold text-body-2">{{ task.task_code }}</span>
            <StatusChip :status="task.status || 'pending'" :label="task.status_label" />
          </div>
          <div class="text-body-2 mt-2">
            <strong>Room {{ task.room?.room_number || `#${task.room_id}` }}</strong>
            <span v-if="task.room?.room_type?.name" class="text-medium-emphasis">
              · {{ task.room.room_type.name }}
            </span>
          </div>
          <div class="text-caption text-medium-emphasis mt-1">
            {{ task.task_type_label || task.task_type }} · Priority:
            {{ task.priority_label || task.priority }}
          </div>
          <div v-if="task.assigned_staff" class="text-caption text-medium-emphasis mt-1">
            Currently assigned: <strong>{{ task.assigned_staff.full_name }}</strong>
            ({{ task.assigned_staff.employee_number }})
          </div>
        </div>

        <v-form ref="formRef" @submit.prevent="handleSubmit">
          <label class="field-label">
            Active Housekeeping Staff <span class="text-error">*</span>
          </label>
          <v-autocomplete
            v-model="selectedStaffId"
            :items="staffOptions"
            :loading="isLoadingStaff"
            item-title="displayLabel"
            item-value="id"
            placeholder="Select active housekeeping staff"
            no-data-text="No active housekeeping staff profiles available"
            density="compact"
            variant="outlined"
            hide-details="auto"
            clearable
            :disabled="isSubmitting"
            :rules="staffRules"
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

          <div class="text-caption text-medium-emphasis mt-2">
            Only active employees in the <strong>Housekeeping</strong> department are eligible for
            assignment.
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
          prepend-icon="mdi-account-check-outline"
          :loading="isSubmitting"
          :disabled="isSubmitDisabled"
          @click="handleSubmit"
        >
          {{ task.assigned_staff_id ? 'Save Reassignment' : 'Assign Staff' }}
        </v-btn>
      </div>
    </v-card>
  </v-dialog>
</template>

<script setup>
import { ref, computed, watch, nextTick } from 'vue'
import StatusChip from '@/components/common/StatusChip.vue'
import { useAuth } from '@/composables/useAuth'
import { useHousekeepingApi, canAssignHousekeepingTask } from '@/composables/useHousekeepingApi'
import { listStaffProfiles } from '@/services/staffProfilesService'
import { parseApiError } from '@/services/errorUtils'

const props = defineProps({
  modelValue: {
    type: Boolean,
    default: false,
  },
  task: {
    type: Object,
    default: null,
  },
})

const emit = defineEmits(['update:modelValue', 'assigned'])

const { can } = useAuth()
const { assignStaff } = useHousekeepingApi()

const canAssign = computed(() => can('housekeeping.assign'))
const canViewStaff = computed(() => can('staff_profiles.view'))

const formRef = ref(null)
const selectedStaffId = ref(null)
const activeStaff = ref([])
const isLoadingStaff = ref(false)
const staffLoadError = ref('')
const isSubmitting = ref(false)
const submitError = ref('')
const fieldErrors = ref({})

let latestStaffRequestId = 0

const staffOptions = computed(() =>
  activeStaff.value.map((st) => ({
    ...st,
    id: Number(st.id),
    displayLabel: `${st.full_name} (${st.employee_number})`,
  }))
)

const staffRules = [
  (v) => (Number.isInteger(Number(v)) && Number(v) > 0) || 'Please select an active housekeeping employee',
]

const isSubmitDisabled = computed(() => {
  if (isSubmitting.value || isLoadingStaff.value) return true
  if (!canAssign.value || !canAssignHousekeepingTask(props.task)) return true
  return !(Number.isInteger(Number(selectedStaffId.value)) && Number(selectedStaffId.value) > 0)
})

function clearFieldError(field) {
  if (fieldErrors.value[field]) {
    const next = { ...fieldErrors.value }
    delete next[field]
    fieldErrors.value = next
  }
}

async function loadEligibleStaff() {
  if (!canViewStaff.value) {
    staffLoadError.value = 'You do not have permission to view staff profiles.'
    isLoadingStaff.value = false
    return
  }

  const requestId = ++latestStaffRequestId
  isLoadingStaff.value = true
  staffLoadError.value = ''

  try {
    const res = await listStaffProfiles({
      department: 'housekeeping',
      employment_status: 'active',
      per_page: 100,
      page: 1,
    })
    if (requestId !== latestStaffRequestId) return
    activeStaff.value = Array.isArray(res?.data) ? res.data : []

    // Clear preselected staff if they are no longer in the active housekeeping list
    if (
      selectedStaffId.value &&
      !activeStaff.value.some((st) => Number(st.id) === Number(selectedStaffId.value))
    ) {
      selectedStaffId.value = null
    }
  } catch (error) {
    if (requestId !== latestStaffRequestId) return
    staffLoadError.value = parseApiError(error, 'Unable to load active housekeeping staff.').message
  } finally {
    if (requestId === latestStaffRequestId) {
      isLoadingStaff.value = false
    }
  }
}

watch(
  [() => props.modelValue, () => props.task?.id],
  async ([isOpen]) => {
    if (!isOpen) {
      latestStaffRequestId++
      isLoadingStaff.value = false
      return
    }

    submitError.value = ''
    fieldErrors.value = {}
    staffLoadError.value = ''
    isSubmitting.value = false
    selectedStaffId.value = props.task?.assigned_staff_id
      ? Number(props.task.assigned_staff_id)
      : null

    await nextTick()
    formRef.value?.resetValidation()
    await loadEligibleStaff()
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
  if (isSubmitting.value || isSubmitDisabled.value || !props.task || !formRef.value) return
  submitError.value = ''
  fieldErrors.value = {}

  const { valid } = await formRef.value.validate()
  if (!valid) return

  isSubmitting.value = true
  try {
    const response = await assignStaff(props.task.id, {
      assigned_staff_id: selectedStaffId.value,
    })
    emit('assigned', response)
    emit('update:modelValue', false)
  } catch (error) {
    const parsed = parseApiError(error, 'Unable to assign housekeeping staff.')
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
  max-height: 92vh;
  overflow: hidden !important;
}

.assign-modal-body {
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

.context-box {
  background-color: rgba(20, 34, 71, 0.035);
  border: 1px solid rgba(148, 163, 184, 0.18);
}

.v-theme--resotelDark .context-box {
  background-color: rgba(255, 255, 255, 0.035);
  border-color: rgba(255, 255, 255, 0.08);
}
</style>
