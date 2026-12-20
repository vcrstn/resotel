<template>
  <v-dialog
    :model-value="modelValue"
    max-width="580"
    persistent
    @update:model-value="handleDialogModelUpdate"
  >
    <v-card v-if="request" class="resotel-card workflow-modal-card">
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

        <!-- Request Summary -->
        <div class="summary-box px-4 py-3 rounded-lg mb-3 tabular-nums text-body-2">
          <div class="d-flex align-center justify-space-between ga-2 mb-1">
            <span class="font-weight-bold">{{ request.request_code }}</span>
            <div class="d-flex align-center ga-1">
              <v-chip
                v-if="request.room_out_of_service"
                size="x-small"
                color="error"
                variant="tonal"
                class="font-weight-semibold"
              >
                Out of Service
              </v-chip>
              <StatusChip :status="request.status || 'pending'" :label="request.status_label" />
            </div>
          </div>

          <div class="d-flex justify-space-between mt-2 ga-2">
            <span class="text-medium-emphasis">Location</span>
            <span class="font-weight-semibold text-right">
              {{ locationInfo.label }}
              <span v-if="locationInfo.sublabel" class="text-caption text-medium-emphasis">
                ({{ locationInfo.sublabel }})
              </span>
            </span>
          </div>

          <div class="d-flex justify-space-between mt-1 ga-2">
            <span class="text-medium-emphasis">Category &amp; Technician</span>
            <span class="text-right">
              {{ request.category_label || request.category }} ·
              {{ request.assigned_staff?.full_name || 'Unassigned' }}
            </span>
          </div>

          <div v-if="request.description" class="mt-2 pt-2 notes-divider text-caption">
            <div class="text-medium-emphasis">Reported Issue</div>
            <div class="mt-0.5">{{ request.description }}</div>
          </div>
        </div>

        <v-form ref="formRef" @submit.prevent="handleSubmit">
          <!-- Mode 1: Report Repair Completion (in_progress -> awaiting_verification) -->
          <template v-if="mode === 'report_completion'">
            <div class="mb-3">
              <label class="field-label">
                Resolution Notes <span class="text-error">*</span>
              </label>
              <v-textarea
                v-model="resolutionNotes"
                rows="3"
                auto-grow
                placeholder="Describe the repair performed, parts replaced, and test outcome..."
                density="compact"
                variant="outlined"
                hide-details="auto"
                counter="2000"
                :disabled="isSubmitting"
                :rules="requiredResolutionRules"
                :error-messages="fieldErrors.resolution_notes"
                @update:model-value="clearFieldError('resolution_notes')"
              />
            </div>

            <div class="mb-3">
              <label class="field-label">Additional Notes (Optional)</label>
              <v-textarea
                v-model="notes"
                rows="2"
                auto-grow
                placeholder="Optional follow-up or technician remarks..."
                density="compact"
                variant="outlined"
                hide-details="auto"
                counter="2000"
                :disabled="isSubmitting"
                :rules="optionalNotesRules"
                :error-messages="fieldErrors.notes"
                @update:model-value="clearFieldError('notes')"
              />
            </div>

            <div class="handoff-note pa-3 rounded-lg text-caption text-medium-emphasis">
              <v-icon icon="mdi-clipboard-check-outline" size="15" class="mr-1" color="secondary" />
              Reporting completion transitions this request to <strong>Awaiting Verification</strong>.
              A Manager or Administrator must verify and close the repair before the room leaves
              Maintenance.
            </div>
          </template>

          <!-- Mode 2: Manager/Admin Verify & Close (awaiting_verification -> completed, Decision D10) -->
          <template v-else-if="mode === 'verify_close'">
            <div class="mb-3">
              <label class="field-label">
                Resolution Notes <span class="text-error">*</span>
              </label>
              <v-textarea
                v-model="resolutionNotes"
                rows="2"
                auto-grow
                placeholder="Confirmed repair resolution details..."
                density="compact"
                variant="outlined"
                hide-details="auto"
                counter="2000"
                :disabled="isSubmitting"
                :rules="requiredResolutionRules"
                :error-messages="fieldErrors.resolution_notes"
                @update:model-value="clearFieldError('resolution_notes')"
              />
            </div>

            <!-- Decision D10 Exception Toggle (Guest Room currently in Maintenance only) -->
            <div v-if="isGuestRoomInMaintenance" class="d10-box pa-3 rounded-lg mb-3">
              <div class="text-caption font-weight-semibold text-uppercase text-medium-emphasis mb-1">
                Post-Repair Room Readiness (Decision D10)
              </div>
              <div class="text-caption text-medium-emphasis mb-2">
                By default, verifying and closing moves
                <strong>Room {{ request.room?.room_number }}</strong> from
                <strong>Maintenance</strong> to <strong>Cleaning</strong> and automatically creates
                an unassigned post-repair Housekeeping cleaning task.
              </div>

              <v-checkbox
                v-model="markRoomAvailableDirectly"
                label="Mark room Available directly (no post-repair cleaning required)"
                color="warning"
                density="compact"
                hide-details="auto"
                :disabled="isSubmitting"
                :error-messages="fieldErrors.mark_room_available_directly"
                @update:model-value="handleDirectAvailableToggle"
              />
            </div>

            <div class="mb-3">
              <label class="field-label">
                Verification Notes
                <span v-if="isVerificationNotesRequired" class="text-error">*</span>
                <span v-else>(Optional)</span>
              </label>
              <v-textarea
                v-model="verificationNotes"
                rows="2"
                auto-grow
                :placeholder="
                  isVerificationNotesRequired
                    ? 'Required: confirm inspection passed and why no post-repair cleaning is needed...'
                    : 'Optional inspection and verification remarks...'
                "
                density="compact"
                variant="outlined"
                hide-details="auto"
                counter="2000"
                :disabled="isSubmitting"
                :rules="verificationNotesRules"
                :error-messages="fieldErrors.verification_notes"
                @update:model-value="clearFieldError('verification_notes')"
              />
            </div>

            <div class="handoff-note pa-3 rounded-lg text-caption text-medium-emphasis">
              <v-icon
                :icon="markRoomAvailableDirectly ? 'mdi-check-decagram-outline' : 'mdi-broom'"
                size="15"
                class="mr-1"
                :color="markRoomAvailableDirectly ? 'success' : 'secondary'"
              />
              <template v-if="isGuestRoomInMaintenance && markRoomAvailableDirectly">
                Closing with the direct-available exception transitions
                <strong>Room {{ request.room?.room_number }}</strong> to <strong>Available</strong>
                only if no other open maintenance requests, open housekeeping tasks, or active
                occupied stays exist.
              </template>
              <template v-else-if="isGuestRoomInMaintenance">
                Closing will mark this request <strong>Completed</strong>, move
                <strong>Room {{ request.room?.room_number }}</strong> to <strong>Cleaning</strong>,
                and automatically generate an unassigned post-repair Housekeeping cleaning task.
              </template>
              <template v-else>
                Closing will mark this maintenance request <strong>Completed</strong> and record
                your verification in the audit log.
              </template>
            </div>
          </template>

          <!-- Mode 3: Cancel Request (open -> cancelled) -->
          <template v-else-if="mode === 'cancel'">
            <label class="field-label">Cancellation Reason (Optional)</label>
            <v-textarea
              v-model="cancelReason"
              rows="2"
              auto-grow
              placeholder="Explain why this maintenance request is being cancelled..."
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
              <template v-if="request.room_out_of_service && request.location_type === 'guest_room'">
                Cancelling an out-of-service request restores the room to <strong>Available</strong>
                only if no repair work started and the room was originally Available with no other
                open blockers; otherwise the room transitions to <strong>Cleaning</strong>.
              </template>
              <template v-else>
                Cancelling this maintenance request permanently closes it and records the reason in
                the audit log.
              </template>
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
          :color="mode === 'cancel' ? 'error' : undefined"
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
  useMaintenanceApi,
  canReportMaintenanceCompletion,
  canVerifyCloseMaintenanceRequest,
  canCancelMaintenanceRequest,
  formatMaintenanceLocation,
} from '@/composables/useMaintenanceApi'
import { parseApiError } from '@/services/errorUtils'

const props = defineProps({
  modelValue: {
    type: Boolean,
    default: false,
  },
  mode: {
    type: String,
    default: 'report_completion', // 'report_completion' | 'verify_close' | 'cancel'
  },
  request: {
    type: Object,
    default: null,
  },
})

const emit = defineEmits(['update:modelValue', 'completed'])

const { can } = useAuth()
const { reportCompletion, verifyCloseRequest, cancelRequest } = useMaintenanceApi()

const canUpdateStatus = computed(() => can('maintenance.update_status'))
const canVerifyClose = computed(() => can('maintenance.verify_close'))
const canCancel = computed(() => can('maintenance.cancel'))

const formRef = ref(null)
const resolutionNotes = ref('')
const notes = ref('')
const verificationNotes = ref('')
const markRoomAvailableDirectly = ref(false)
const cancelReason = ref('')
const isSubmitting = ref(false)
const submitError = ref('')
const fieldErrors = ref({})

const locationInfo = computed(() => formatMaintenanceLocation(props.request))

const isGuestRoomInMaintenance = computed(
  () =>
    props.request?.location_type === 'guest_room' &&
    props.request?.room?.status === 'maintenance'
)

const isVerificationNotesRequired = computed(
  () =>
    props.mode === 'verify_close' &&
    isGuestRoomInMaintenance.value &&
    markRoomAvailableDirectly.value
)

const requiredResolutionRules = [
  (v) => !!(v && String(v).trim()) || 'Resolution notes are required',
  (v) => String(v || '').trim().length <= 2000 || 'Resolution notes must be at most 2000 characters',
]

const optionalNotesRules = [
  (v) => String(v || '').trim().length <= 2000 || 'Notes must be at most 2000 characters',
]

const verificationNotesRules = computed(() => {
  const list = [
    (v) =>
      String(v || '').trim().length <= 2000 ||
      'Verification notes must be at most 2000 characters',
  ]
  if (isVerificationNotesRequired.value) {
    list.unshift(
      (v) =>
        !!(v && String(v).trim()) ||
        'Verification notes are required when marking a room directly available'
    )
  }
  return list
})

const cancelReasonRules = [
  (v) => String(v || '').trim().length <= 500 || 'Reason must be at most 500 characters',
]

const dialogTitle = computed(() => {
  if (props.mode === 'verify_close') return 'Verify & Close Maintenance Request'
  if (props.mode === 'cancel') return 'Cancel Maintenance Request'
  return 'Report Repair Completion'
})

const submitLabel = computed(() => {
  if (props.mode === 'verify_close') return 'Verify & Close'
  if (props.mode === 'cancel') return 'Cancel Request'
  return 'Report Completed'
})

const submitIcon = computed(() => {
  if (props.mode === 'verify_close') return 'mdi-check-decagram-outline'
  if (props.mode === 'cancel') return 'mdi-close-circle-outline'
  return 'mdi-clipboard-check-outline'
})

const hasModePermissionAndState = computed(() => {
  if (!props.request) return false
  if (props.mode === 'report_completion') {
    return canUpdateStatus.value && canReportMaintenanceCompletion(props.request)
  }
  if (props.mode === 'verify_close') {
    return canVerifyClose.value && canVerifyCloseMaintenanceRequest(props.request)
  }
  if (props.mode === 'cancel') {
    return canCancel.value && canCancelMaintenanceRequest(props.request)
  }
  return false
})

const isSubmitDisabled = computed(() => {
  if (isSubmitting.value || !hasModePermissionAndState.value) return true
  if (props.mode === 'report_completion' && !String(resolutionNotes.value || '').trim()) {
    return true
  }
  if (props.mode === 'verify_close') {
    if (!String(resolutionNotes.value || '').trim()) return true
    if (isVerificationNotesRequired.value && !String(verificationNotes.value || '').trim()) {
      return true
    }
  }
  return false
})

function clearFieldError(field) {
  if (fieldErrors.value[field]) {
    const next = { ...fieldErrors.value }
    delete next[field]
    fieldErrors.value = next
  }
}

async function handleDirectAvailableToggle() {
  clearFieldError('mark_room_available_directly')
  clearFieldError('verification_notes')
  await nextTick()
  if (!markRoomAvailableDirectly.value) {
    formRef.value?.resetValidation()
  }
}

watch(
  [() => props.modelValue, () => props.request?.id, () => props.mode],
  async ([isOpen]) => {
    if (!isOpen) return
    resolutionNotes.value =
      props.mode === 'verify_close' ? String(props.request?.resolution_notes || '') : ''
    notes.value = ''
    verificationNotes.value = ''
    markRoomAvailableDirectly.value = false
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
  if (isSubmitting.value || isSubmitDisabled.value || !props.request || !formRef.value) return
  submitError.value = ''
  fieldErrors.value = {}

  const { valid } = await formRef.value.validate()
  if (!valid) return

  isSubmitting.value = true
  try {
    let response = null
    if (props.mode === 'report_completion') {
      const payload = {
        resolution_notes: resolutionNotes.value,
      }
      if (String(notes.value || '').trim()) {
        payload.notes = notes.value
      }
      response = await reportCompletion(props.request.id, payload)
    } else if (props.mode === 'verify_close') {
      const payload = {
        resolution_notes: resolutionNotes.value,
        mark_room_available_directly: Boolean(
          isGuestRoomInMaintenance.value && markRoomAvailableDirectly.value
        ),
      }
      if (String(verificationNotes.value || '').trim()) {
        payload.verification_notes = verificationNotes.value
      }
      response = await verifyCloseRequest(props.request.id, payload)
    } else if (props.mode === 'cancel') {
      const payload = String(cancelReason.value || '').trim()
        ? { reason: cancelReason.value }
        : {}
      response = await cancelRequest(props.request.id, payload)
    }

    emit('completed', { mode: props.mode, response })
    emit('update:modelValue', false)
  } catch (error) {
    const parsed = parseApiError(error, 'Unable to update maintenance request.')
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

.d10-box {
  background-color: rgba(239, 191, 4, 0.06);
  border: 1px solid rgba(239, 191, 4, 0.28);
}

.v-theme--resotelDark .d10-box {
  background-color: rgba(239, 191, 4, 0.08);
  border-color: rgba(239, 191, 4, 0.32);
}

.notes-divider {
  border-top: 1px dashed rgba(148, 163, 184, 0.22);
}
</style>
