<template>
  <v-dialog
    :model-value="modelValue"
    max-width="640"
    @update:model-value="$emit('update:modelValue', $event)"
  >
    <v-card v-if="activeTask" class="resotel-card details-modal-card">
      <!-- Header -->
      <div class="d-flex align-start justify-space-between px-5 pt-4 pb-3 flex-shrink-0">
        <div>
          <div class="text-caption text-medium-emphasis tabular-nums">
            Housekeeping Task #{{ activeTask.id }}
          </div>
          <div class="d-flex align-center flex-wrap ga-2 mt-1">
            <h3 class="text-h6 font-weight-bold tabular-nums mb-0">
              {{ activeTask.task_code }}
            </h3>
            <StatusChip
              :status="activeTask.status || 'pending'"
              :label="activeTask.status_label"
            />
            <v-chip
              :color="getHousekeepingPriorityColor(activeTask.priority)"
              variant="tonal"
              size="x-small"
              class="font-weight-semibold px-2"
            >
              {{ activeTask.priority_label || activeTask.priority }}
            </v-chip>
            <v-chip
              v-if="originLabel !== 'Manual'"
              color="secondary"
              variant="tonal"
              size="x-small"
              class="font-weight-semibold px-2"
            >
              {{ originLabel }}
            </v-chip>
          </div>
        </div>

        <v-btn
          icon="mdi-close"
          variant="text"
          size="small"
          aria-label="Close"
          @click="$emit('update:modelValue', false)"
        />
      </div>

      <v-divider class="flex-shrink-0" />

      <div class="px-5 py-4 details-modal-body">
        <v-progress-linear
          v-if="isLoading"
          indeterminate
          color="secondary"
          height="2"
          class="mb-3 rounded"
        />

        <v-alert
          v-if="detailError"
          type="warning"
          variant="tonal"
          density="compact"
          class="mb-3 text-caption"
        >
          <div class="d-flex align-center justify-space-between ga-2">
            <span>{{ detailError }}</span>
            <v-btn
              size="x-small"
              variant="text"
              color="warning"
              class="text-none"
              @click="loadDetails"
            >
              Retry
            </v-btn>
          </div>
        </v-alert>

        <!-- Room & Assignment Details -->
        <div class="detail-section pa-4 rounded-lg text-body-2 mb-3 tabular-nums">
          <v-row dense>
            <v-col cols="12" sm="6">
              <div class="text-caption text-medium-emphasis">Room</div>
              <div class="font-weight-semibold">
                Room {{ activeTask.room?.room_number || `#${activeTask.room_id}` }}
                <span v-if="activeTask.room?.floor !== undefined && activeTask.room?.floor !== null" class="text-caption text-medium-emphasis">
                  (Floor {{ activeTask.room.floor }})
                </span>
              </div>
              <div class="text-caption text-medium-emphasis">
                {{ activeTask.room?.room_type?.name || '—' }} ·
                {{ formatRoomStatus(activeTask.room?.status) }}
              </div>
            </v-col>

            <v-col cols="12" sm="6">
              <div class="text-caption text-medium-emphasis">Task Type &amp; Schedule</div>
              <div class="font-weight-semibold">
                {{ activeTask.task_type_label || activeTask.task_type }}
              </div>
              <div class="text-caption text-medium-emphasis">
                Scheduled: {{ formatPaymentDate(activeTask.scheduled_for) }}
              </div>
            </v-col>

            <v-col cols="12" sm="6" class="mt-2">
              <div class="text-caption text-medium-emphasis">Assigned Housekeeping Staff</div>
              <div class="font-weight-semibold">
                {{ activeTask.assigned_staff?.full_name || 'Unassigned' }}
              </div>
              <div v-if="activeTask.assigned_staff" class="text-caption text-medium-emphasis">
                {{ activeTask.assigned_staff.employee_number }} ·
                {{ formatRoomStatus(activeTask.assigned_staff.employment_status) }}
              </div>
            </v-col>

            <v-col cols="12" sm="6" class="mt-2">
              <div class="text-caption text-medium-emphasis">Origin</div>
              <div class="font-weight-medium">{{ originLabel }}</div>
              <div v-if="activeTask.created_by_user" class="text-caption text-medium-emphasis">
                Logged by {{ activeTask.created_by_user.name }}
              </div>
            </v-col>
          </v-row>
        </div>

        <!-- Workflow Audit Timeline -->
        <div class="detail-section pa-4 rounded-lg text-body-2 mb-3 tabular-nums">
          <div class="text-caption font-weight-semibold text-uppercase text-medium-emphasis mb-2">
            Workflow Audit Trail
          </div>

          <div class="d-flex justify-space-between py-1 ga-2">
            <span class="text-medium-emphasis">Created</span>
            <span class="text-right">
              {{ formatPaymentDateTime(activeTask.created_at) }}
              <span v-if="activeTask.created_by_user" class="text-caption text-medium-emphasis">
                · {{ activeTask.created_by_user.name }}
              </span>
            </span>
          </div>

          <div v-if="activeTask.assigned_at" class="d-flex justify-space-between py-1 ga-2">
            <span class="text-medium-emphasis">Assigned</span>
            <span class="text-right">
              {{ formatPaymentDateTime(activeTask.assigned_at) }}
              <span v-if="activeTask.assigned_by_user" class="text-caption text-medium-emphasis">
                · {{ activeTask.assigned_by_user.name }}
              </span>
            </span>
          </div>

          <div v-if="activeTask.started_at" class="d-flex justify-space-between py-1 ga-2">
            <span class="text-medium-emphasis">Started</span>
            <span>{{ formatPaymentDateTime(activeTask.started_at) }}</span>
          </div>

          <div v-if="activeTask.completed_at" class="d-flex justify-space-between py-1 ga-2">
            <span class="text-medium-emphasis">Completion Reported</span>
            <span class="text-right">
              {{ formatPaymentDateTime(activeTask.completed_at) }}
              <span v-if="activeTask.completed_by_user" class="text-caption text-medium-emphasis">
                · {{ activeTask.completed_by_user.name }}
              </span>
            </span>
          </div>

          <div v-if="activeTask.verified_at" class="d-flex justify-space-between py-1 ga-2">
            <span class="text-medium-emphasis">Readiness Verified</span>
            <span class="text-right">
              {{ formatPaymentDateTime(activeTask.verified_at) }}
              <span v-if="activeTask.verified_by_user" class="text-caption text-medium-emphasis">
                · {{ activeTask.verified_by_user.name }}
              </span>
            </span>
          </div>
        </div>

        <!-- Notes Sections -->
        <div v-if="activeTask.notes" class="detail-section pa-4 rounded-lg text-body-2 mb-3">
          <div class="text-caption font-weight-semibold text-uppercase text-medium-emphasis mb-1">
            Task Notes
          </div>
          <div style="white-space: pre-line">{{ activeTask.notes }}</div>
        </div>

        <div
          v-if="activeTask.completion_notes"
          class="detail-section pa-4 rounded-lg text-body-2 mb-3"
        >
          <div class="text-caption font-weight-semibold text-uppercase text-medium-emphasis mb-1">
            Completion Notes
          </div>
          <div style="white-space: pre-line">{{ activeTask.completion_notes }}</div>
        </div>

        <div
          v-if="activeTask.verification_notes"
          class="detail-section pa-4 rounded-lg text-body-2"
        >
          <div class="text-caption font-weight-semibold text-uppercase text-medium-emphasis mb-1">
            Verification Notes
          </div>
          <div style="white-space: pre-line">{{ activeTask.verification_notes }}</div>
        </div>
      </div>

      <v-divider class="flex-shrink-0" />

      <div class="d-flex flex-wrap align-center justify-end ga-2 px-5 py-3 flex-shrink-0">
        <v-btn
          variant="text"
          class="text-none font-weight-semibold"
          @click="$emit('update:modelValue', false)"
        >
          Close
        </v-btn>

        <v-btn
          v-if="canAssign && canAssignHousekeepingTask(activeTask)"
          variant="tonal"
          color="secondary"
          size="small"
          prepend-icon="mdi-account-switch-outline"
          class="text-none font-weight-semibold"
          @click="$emit('assign', activeTask)"
        >
          {{ activeTask.assigned_staff_id ? 'Reassign Staff' : 'Assign Staff' }}
        </v-btn>

        <v-btn
          v-if="canUpdateStatus && canReportHousekeepingCompletion(activeTask)"
          size="small"
          class="btn-gold px-4"
          prepend-icon="mdi-clipboard-check-outline"
          @click="$emit('report-completion', activeTask)"
        >
          Report Completion
        </v-btn>

        <v-btn
          v-if="canConfirmReadiness && canConfirmHousekeepingReadiness(activeTask)"
          size="small"
          class="btn-gold px-4"
          prepend-icon="mdi-check-decagram-outline"
          @click="$emit('confirm-readiness', activeTask)"
        >
          Confirm Readiness
        </v-btn>
      </div>
    </v-card>
  </v-dialog>
</template>

<script setup>
import { ref, computed, watch } from 'vue'
import StatusChip from '@/components/common/StatusChip.vue'
import { useAuth } from '@/composables/useAuth'
import {
  useHousekeepingApi,
  canAssignHousekeepingTask,
  canReportHousekeepingCompletion,
  canConfirmHousekeepingReadiness,
  getHousekeepingPriorityColor,
  getHousekeepingOriginLabel,
} from '@/composables/useHousekeepingApi'
import { formatPaymentDate, formatPaymentDateTime } from '@/composables/usePaymentsApi'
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

defineEmits(['update:modelValue', 'assign', 'report-completion', 'confirm-readiness'])

const { can } = useAuth()
const { fetchTaskDetails } = useHousekeepingApi()

const canAssign = computed(() => can('housekeeping.assign'))
const canUpdateStatus = computed(() => can('housekeeping.update_status'))
const canConfirmReadiness = computed(() => can('housekeeping.confirm_readiness'))

const detailedTask = ref(null)
const isLoading = ref(false)
const detailError = ref('')

let latestLoadId = 0

const activeTask = computed(() => detailedTask.value || props.task)
const originLabel = computed(() => getHousekeepingOriginLabel(activeTask.value))

function formatRoomStatus(status) {
  if (!status) return '—'
  return String(status)
    .replace(/_/g, ' ')
    .replace(/\b\w/g, (c) => c.toUpperCase())
}

async function loadDetails() {
  const targetId = props.task?.id
  if (!targetId) return

  const loadId = ++latestLoadId
  detailedTask.value = props.task
  detailError.value = ''
  isLoading.value = true

  try {
    const fresh = await fetchTaskDetails(targetId)
    if (loadId === latestLoadId && fresh) {
      detailedTask.value = fresh
    }
  } catch (error) {
    if (loadId === latestLoadId) {
      detailError.value = parseApiError(error, 'Unable to refresh latest task details.').message
    }
  } finally {
    if (loadId === latestLoadId) {
      isLoading.value = false
    }
  }
}

watch(
  [() => props.modelValue, () => props.task?.id],
  ([open, taskId]) => {
    if (open && taskId) {
      loadDetails()
    } else if (!open) {
      latestLoadId++
      detailedTask.value = null
      detailError.value = ''
      isLoading.value = false
    }
  },
  { immediate: true }
)
</script>

<style scoped>
.details-modal-card {
  display: flex;
  flex-direction: column;
  max-height: 92vh;
  overflow: hidden !important;
}

.details-modal-body {
  flex: 1 1 auto;
  min-height: 0;
  overflow-y: auto;
}

.detail-section {
  background-color: rgba(20, 34, 71, 0.03);
  border: 1px solid rgba(148, 163, 184, 0.16);
}

.v-theme--resotelDark .detail-section {
  background-color: rgba(255, 255, 255, 0.03);
  border-color: rgba(255, 255, 255, 0.08);
}
</style>
