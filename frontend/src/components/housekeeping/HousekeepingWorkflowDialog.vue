<template>
  <v-dialog
    :model-value="modelValue"
    max-width="540"
    persistent
    @update:model-value="handleDialogModelUpdate"
  >
    <v-card v-if="task" class="resotel-card workflow-modal-card">
      <!-- Header -->
      <div class="d-flex align-center justify-space-between px-5 py-3 flex-shrink-0">
        <h3 class="text-subtitle-1 font-weight-bold mb-0">
          {{ dialogTitle }}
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

      <div class="px-5 py-4 workflow-modal-body">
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

        <!-- Task Summary -->
        <div class="summary-box px-4 py-3 rounded-lg mb-3 tabular-nums text-body-2">
          <div class="d-flex align-center justify-space-between ga-2 mb-1">
            <span class="font-weight-bold">{{ task.task_code }}</span>
            <StatusChip :status="task.status || 'pending'" :label="task.status_label" />
          </div>
          <div class="d-flex justify-space-between mt-2 ga-2">
            <span class="text-medium-emphasis">Room</span>
            <span class="font-weight-semibold text-right">
              Room {{ task.room?.room_number || `#${task.room_id}` }}
              <span v-if="task.room?.room_type?.name" class="text-caption text-medium-emphasis">
                ({{ task.room.room_type.name }})
              </span>
            </span>
          </div>
          <div class="d-flex justify-space-between mt-1 ga-2">
            <span class="text-medium-emphasis">Current Room Status</span>
            <span class="font-weight-semibold">{{ formatRoomStatus(task.room?.status) }}</span>
          </div>
          <div class="d-flex justify-space-between mt-1 ga-2">
            <span class="text-medium-emphasis">Task &amp; Staff</span>
            <span class="text-right">
              {{ task.task_type_label || task.task_type }} ·
              {{ task.assigned_staff?.full_name || 'Unassigned' }}
            </span>
          </div>
          <div
            v-if="mode === 'confirm_readiness' && task.completion_notes"
            class="mt-2 pt-2 notes-divider text-caption"
          >
            <div class="text-medium-emphasis">Reported Completion Notes</div>
            <div class="mt-0.5">{{ task.completion_notes }}</div>
          </div>
        </div>

        <v-form ref="formRef" @submit.prevent="handleSubmit">
          <!-- Report Completion -->
          <template v-if="mode === 'report_completion'">
            <label class="field-label">Completion Notes (Optional)</label>
            <v-textarea
              v-model="completionNotes"
              rows="2"
              auto-grow
              placeholder="Summarize cleaning or preparation work completed..."
              density="compact"
              variant="outlined"
              hide-details="auto"
              counter="2000"
              :disabled="isSubmitting"
              :rules="notesMaxRule"
              :error-messages="fieldErrors.completion_notes"
              @update:model-value="clearFieldError('completion_notes')"
            />

            <div class="handoff-note pa-3 rounded-lg text-caption text-medium-emphasis mt-3">
              <v-icon icon="mdi-clipboard-check-outline" size="15" class="mr-1" color="secondary" />
              Reporting completion transitions this task to <strong>Awaiting Inspection</strong>.
              The room will remain unavailable until readiness is confirmed.
            </div>
          </template>

          <!-- Confirm Room Readiness -->
          <template v-else-if="mode === 'confirm_readiness'">
            <div class="mb-3">
              <label class="field-label">Inspection / Verification Notes (Optional)</label>
              <v-textarea
                v-model="verificationNotes"
                rows="2"
                auto-grow
                placeholder="Inspection remarks confirming room readiness..."
                density="compact"
                variant="outlined"
                hide-details="auto"
                counter="2000"
                :disabled="isSubmitting"
                :rules="notesMaxRule"
                :error-messages="fieldErrors.verification_notes"
                @update:model-value="clearFieldError('verification_notes')"
              />
            </div>

            <div class="handoff-note pa-3 rounded-lg text-caption text-medium-emphasis">
              <v-icon icon="mdi-check-decagram-outline" size="15" class="mr-1" color="success" />
              Confirming readiness marks this task <strong>Completed</strong> and transitions a
              <strong>Cleaning</strong> room to <strong>Available</strong> only when no other open
              housekeeping tasks, open maintenance requests, or active occupied stays remain.
            </div>
          </template>

          <!-- Cancel Task -->
          <template v-else-if="mode === 'cancel'">
            <label class="field-label">Cancellation Reason *</label>
            <v-textarea
              v-model="cancelReason"
              rows="2"
              auto-grow
              placeholder="Explain why this housekeeping task is being cancelled..."
              density="compact"
              variant="outlined"
              hide-details="auto"
              counter="500"
              :disabled="isSubmitting"
              :rules="cancelReasonRules"
              :error-messages="fieldErrors.reason"
              @update:model-value="clearFieldError('reason')"
            />

            <v-alert
              type="warning"
              variant="tonal"
              density="compact"
              class="mt-3 text-caption"
            >
              Cancelling this task will <strong>not</strong> automatically mark a Cleaning room as
              Available. Room readiness still requires verified completion or approved room status
              handling.
            </v-alert>
          </template>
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
          Back
        </v-btn>
        <v-btn
          :class="mode === 'cancel' ? '' : 'btn-gold'"
          :color="mode === 'cancel' ? 'warning' : undefined"
          variant="flat"
          height="38"
          class="text-none font-weight-semibold px-5"
          :prepend-icon="submitIcon"
          :loading="isSubmitting"
          :disabled="isSubmitDisabled"
          @click="handleSubmit"
        >
          {{ submitLabel }}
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
  useHousekeepingApi,
  canReportHousekeepingCompletion,
  canConfirmHousekeepingReadiness,
  canCancelHousekeepingTask,
} from '@/composables/useHousekeepingApi'
import { parseApiError } from '@/services/errorUtils'

const props = defineProps({
  modelValue: {
    type: Boolean,
    default: false,
  },
  mode: {
    type: String,
    default: 'report_completion', // 'report_completion' | 'confirm_readiness' | 'cancel'
  },
  task: {
    type: Object,
    default: null,
  },
})

const emit = defineEmits(['update:modelValue', 'completed'])

const { can } = useAuth()
const { reportCompletion, confirmReadiness, cancelTask } = useHousekeepingApi()

const canUpdateStatus = computed(() => can('housekeeping.update_status'))
const canConfirmReadiness = computed(() => can('housekeeping.confirm_readiness'))
const canCancel = computed(() => can('housekeeping.cancel'))

const formRef = ref(null)
const completionNotes = ref('')
const verificationNotes = ref('')
const cancelReason = ref('')
const isSubmitting = ref(false)
const submitError = ref('')
const fieldErrors = ref({})

const notesMaxRule = [
  (v) => String(v || '').trim().length <= 2000 || 'Notes must be at most 2000 characters',
]

const cancelReasonRules = [
  (v) => Boolean(v && String(v).trim()) || 'A cancellation reason is required.',
  (v) => String(v || '').trim().length <= 500 || 'Reason must be at most 500 characters',
]

const dialogTitle = computed(() => {
  if (props.mode === 'confirm_readiness') return 'Confirm Room Readiness'
  if (props.mode === 'cancel') return 'Cancel Housekeeping Task'
  return 'Report Task Completion'
})

const submitLabel = computed(() => {
  if (props.mode === 'confirm_readiness') return 'Confirm Readiness'
  if (props.mode === 'cancel') return 'Cancel Task'
  return 'Report Completed'
})

const submitIcon = computed(() => {
  if (props.mode === 'confirm_readiness') return 'mdi-check-decagram-outline'
  if (props.mode === 'cancel') return 'mdi-close-circle-outline'
  return 'mdi-clipboard-check-outline'
})

const hasModePermissionAndState = computed(() => {
  if (!props.task) return false
  if (props.mode === 'report_completion') {
    return canUpdateStatus.value && canReportHousekeepingCompletion(props.task)
  }
  if (props.mode === 'confirm_readiness') {
    return canConfirmReadiness.value && canConfirmHousekeepingReadiness(props.task)
  }
  if (props.mode === 'cancel') {
    return canCancel.value && canCancelHousekeepingTask(props.task)
  }
  return false
})

const isSubmitDisabled = computed(() => isSubmitting.value || !hasModePermissionAndState.value)

function formatRoomStatus(status) {
  if (!status) return '—'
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

watch(
  [() => props.modelValue, () => props.task?.id, () => props.mode],
  async ([isOpen]) => {
    if (!isOpen) return
    completionNotes.value = ''
    verificationNotes.value = ''
    cancelReason.value = ''
    submitError.value = ''
    fieldErrors.value = {}
    isSubmitting.value = false
    await nextTick()
    formRef.value?.resetValidation()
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
    let response = null
    if (props.mode === 'report_completion') {
      const payload = completionNotes.value.trim()
        ? { completion_notes: completionNotes.value }
        : {}
      response = await reportCompletion(props.task.id, payload)
    } else if (props.mode === 'confirm_readiness') {
      const payload = verificationNotes.value.trim()
        ? { verification_notes: verificationNotes.value }
        : {}
      response = await confirmReadiness(props.task.id, payload)
    } else if (props.mode === 'cancel') {
      response = await cancelTask(props.task.id, { reason: cancelReason.value.trim() })
    }

    emit('completed', { mode: props.mode, response })
    emit('update:modelValue', false)
  } catch (error) {
    const parsed = parseApiError(error, 'Unable to update housekeeping task.')
    submitError.value = parsed.message
    fieldErrors.value = parsed.firstFieldErrors
  } finally {
    isSubmitting.value = false
  }
}
</script>

<style scoped>
.workflow-modal-card {
  display: flex;
  flex-direction: column;
  max-height: 92vh;
  overflow: hidden !important;
}

.workflow-modal-body {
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

.summary-box,
.handoff-note {
  background-color: rgba(20, 34, 71, 0.035);
  border: 1px solid rgba(148, 163, 184, 0.18);
}

.v-theme--resotelDark .summary-box,
.v-theme--resotelDark .handoff-note {
  background-color: rgba(255, 255, 255, 0.035);
  border-color: rgba(255, 255, 255, 0.08);
}

.notes-divider {
  border-top: 1px dashed rgba(148, 163, 184, 0.22);
}
</style>
