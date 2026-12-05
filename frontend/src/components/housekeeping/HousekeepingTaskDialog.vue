<template>
  <v-dialog
    :model-value="modelValue"
    max-width="580"
    persistent
    @update:model-value="$emit('update:modelValue', $event)"
  >
    <v-card class="resotel-card hk-modal-card">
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

        <!-- Reassign Context Strip -->
        <div
          v-if="isReassignMode && editingTask"
          class="context-box px-4 py-3 rounded-lg mb-3 tabular-nums"
        >
          <div class="d-flex align-center justify-space-between text-body-2">
            <span class="font-weight-bold">{{ editingTask.id }}</span>
            <span class="text-medium-emphasis">
              Room {{ editingTask.roomNumber }} · {{ editingTask.roomTypeName }}
            </span>
          </div>
          <div class="text-caption text-medium-emphasis mt-1">
            {{ editingTask.taskType }} · Priority: {{ editingTask.priority }}
          </div>
        </div>

        <v-row dense>
          <v-col v-if="!isReassignMode" cols="12">
            <label class="field-label">Physical Room</label>
            <v-autocomplete
              v-model="form.roomId"
              :items="roomOptions"
              item-title="searchLabel"
              item-value="id"
              placeholder="Select room"
              no-data-text="No eligible rooms available"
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

          <v-col v-if="!isReassignMode" cols="12" sm="6" class="mt-1">
            <label class="field-label">Task Type</label>
            <v-select
              v-model="form.taskType"
              :items="HOUSEKEEPING_TASK_TYPES"
              placeholder="Select task type"
              density="compact"
              variant="outlined"
              hide-details="auto"
              :rules="rules.taskType"
            />
          </v-col>

          <v-col v-if="!isReassignMode" cols="12" sm="6" class="mt-1">
            <label class="field-label">Priority</label>
            <v-select
              v-model="form.priority"
              :items="HOUSEKEEPING_PRIORITIES"
              placeholder="Select priority"
              density="compact"
              variant="outlined"
              hide-details="auto"
              :rules="rules.priority"
            />
          </v-col>

          <v-col cols="12" class="mt-1">
            <label class="field-label">Assigned Staff</label>
            <v-combobox
              v-model="form.assignedStaff"
              :items="HOUSEKEEPING_STAFF"
              placeholder="Select or enter staff name"
              density="compact"
              variant="outlined"
              hide-details="auto"
              :rules="rules.assignedStaff"
            />
          </v-col>

          <v-col v-if="!isReassignMode" cols="12" class="mt-1">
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
  useHousekeepingManagement,
  HOUSEKEEPING_TASK_TYPES,
  HOUSEKEEPING_PRIORITIES,
  HOUSEKEEPING_STAFF,
} from '@/composables/useHousekeepingManagement'

const props = defineProps({
  modelValue: {
    type: Boolean,
    default: false,
  },
  editingTask: {
    type: Object,
    default: null,
  },
  mode: {
    type: String,
    default: 'create', // 'create' | 'edit' | 'reassign'
  },
  preselectedRoomId: {
    type: String,
    default: '',
  },
  preselectedTaskType: {
    type: String,
    default: 'Cleaning',
  },
})

const emit = defineEmits(['update:modelValue', 'saved'])

const { eligibleRooms, assignTask, updateTask, reassignTask } = useHousekeepingManagement()

const formRef = ref(null)
const isSubmitting = ref(false)
const submitError = ref('')

const form = ref({
  roomId: null,
  taskType: 'Cleaning',
  assignedStaff: '',
  priority: 'Normal',
  notes: '',
})

const isEditMode = computed(() => props.mode === 'edit' && !!props.editingTask)
const isReassignMode = computed(() => props.mode === 'reassign' && !!props.editingTask)

const dialogTitle = computed(() => {
  if (isReassignMode.value) return 'Reassign Task'
  if (isEditMode.value) return `Edit Task ${props.editingTask.id}`
  return 'Assign Housekeeping Task'
})

const submitButtonLabel = computed(() => {
  if (isReassignMode.value) return 'Save Assignment'
  if (isEditMode.value) return 'Save Changes'
  return 'Assign Task'
})

const roomOptions = computed(() =>
  eligibleRooms.value.map((rm) => ({
    ...rm,
    searchLabel: `Room ${rm.room_number} — ${rm.roomTypeName}`,
  }))
)

const rules = {
  roomId: [(v) => !!v || 'Please select a physical room'],
  taskType: [(v) => !!v || 'Task type is required'],
  priority: [(v) => !!v || 'Priority is required'],
  assignedStaff: [
    (v) => !!(v && String(v).trim()) || 'Assigned staff is required',
  ],
}

watch(
  () => [props.modelValue, props.editingTask?.id, props.mode],
  async ([isOpen]) => {
    if (!isOpen) return
    submitError.value = ''
    isSubmitting.value = false

    if (props.editingTask && (props.mode === 'edit' || props.mode === 'reassign')) {
      form.value = {
        roomId: props.editingTask.roomId,
        taskType: props.editingTask.taskType,
        assignedStaff: props.editingTask.assignedStaff,
        priority: props.editingTask.priority,
        notes: props.editingTask.notes || '',
      }
    } else {
      form.value = {
        roomId: props.preselectedRoomId || null,
        taskType: HOUSEKEEPING_TASK_TYPES.includes(props.preselectedTaskType)
          ? props.preselectedTaskType
          : 'Cleaning',
        assignedStaff: '',
        priority: 'Normal',
        notes: '',
      }
    }

    await nextTick()
    formRef.value?.resetValidation()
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
    let savedTask = null
    if (isReassignMode.value) {
      savedTask = reassignTask(props.editingTask.id, form.value.assignedStaff)
    } else if (isEditMode.value) {
      savedTask = updateTask(props.editingTask.id, { ...form.value })
    } else {
      savedTask = assignTask({ ...form.value })
    }
    emit('saved', { mode: props.mode, task: savedTask })
    emit('update:modelValue', false)
  } catch (err) {
    submitError.value = err?.message || 'Unable to save housekeeping task.'
  } finally {
    isSubmitting.value = false
  }
}
</script>

<style scoped>
.hk-modal-card {
  overflow: hidden;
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
