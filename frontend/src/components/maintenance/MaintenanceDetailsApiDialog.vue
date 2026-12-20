<template>
  <v-dialog
    :model-value="modelValue"
    max-width="660"
    @update:model-value="$emit('update:modelValue', $event)"
  >
    <v-card v-if="activeRequest" class="resotel-card details-modal-card">
      <!-- Header -->
      <div class="d-flex align-start justify-space-between px-5 pt-4 pb-3 flex-shrink-0">
        <div>
          <div class="text-caption text-medium-emphasis tabular-nums">
            Maintenance Request #{{ activeRequest.id }}
          </div>
          <div class="d-flex align-center flex-wrap ga-2 mt-1">
            <h3 class="text-h6 font-weight-bold tabular-nums mb-0">
              {{ activeRequest.request_code }}
            </h3>
            <StatusChip
              :status="activeRequest.status || 'pending'"
              :label="activeRequest.status_label"
            />
            <v-chip
              :color="getMaintenancePriorityColor(activeRequest.priority)"
              variant="tonal"
              size="x-small"
              class="font-weight-semibold px-2"
            >
              {{ activeRequest.priority_label || activeRequest.priority }}
            </v-chip>
            <v-chip
              v-if="activeRequest.room_out_of_service"
              color="error"
              variant="tonal"
              size="x-small"
              class="font-weight-semibold px-2"
            >
              Out of Service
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

        <!-- Location, Category & Assignment -->
        <div class="detail-section pa-4 rounded-lg text-body-2 mb-3 tabular-nums">
          <v-row dense>
            <v-col cols="12" sm="6">
              <div class="text-caption text-medium-emphasis">Location</div>
              <div class="font-weight-semibold">
                {{ locationInfo.label }}
                <span
                  v-if="
                    activeRequest.location_type === 'guest_room' &&
                    activeRequest.room?.floor !== undefined &&
                    activeRequest.room?.floor !== null
                  "
                  class="text-caption text-medium-emphasis"
                >
                  (Floor {{ activeRequest.room.floor }})
                </span>
              </div>
              <div class="text-caption text-medium-emphasis">
                {{ locationInfo.sublabel }}
              </div>
            </v-col>

            <v-col cols="12" sm="6">
              <div class="text-caption text-medium-emphasis">Issue Category</div>
              <div class="font-weight-semibold">
                {{ activeRequest.category_label || activeRequest.category }}
              </div>
              <div class="text-caption text-medium-emphasis">
                {{ activeRequest.location_type_label || activeRequest.location_type }}
              </div>
            </v-col>

            <v-col cols="12" sm="6" class="mt-2">
              <div class="text-caption text-medium-emphasis">Assigned Maintenance Technician</div>
              <div class="font-weight-semibold">
                {{ activeRequest.assigned_staff?.full_name || 'Unassigned' }}
              </div>
              <div v-if="activeRequest.assigned_staff" class="text-caption text-medium-emphasis">
                {{ activeRequest.assigned_staff.employee_number }} ·
                {{ formatStatusWord(activeRequest.assigned_staff.employment_status) }}
              </div>
            </v-col>

            <v-col cols="12" sm="6" class="mt-2">
              <div class="text-caption text-medium-emphasis">Date Reported</div>
              <div>{{ formatPaymentDateTime(activeRequest.reported_at) }}</div>
              <div v-if="activeRequest.reported_by_user" class="text-caption text-medium-emphasis">
                Reported by {{ activeRequest.reported_by_user.name }}
              </div>
            </v-col>

            <v-col cols="12" class="mt-3">
              <div class="text-caption text-medium-emphasis">Issue Description</div>
              <div class="font-weight-medium" style="white-space: pre-line">
                {{ activeRequest.description }}
              </div>
            </v-col>
          </v-row>
        </div>

        <!-- Workflow Audit Trail -->
        <div class="detail-section pa-4 rounded-lg text-body-2 mb-3 tabular-nums">
          <div class="text-caption font-weight-semibold text-uppercase text-medium-emphasis mb-2">
            Workflow Audit Trail
          </div>

          <div class="d-flex justify-space-between py-1 ga-2">
            <span class="text-medium-emphasis">Reported</span>
            <span class="text-right">
              {{ formatPaymentDateTime(activeRequest.reported_at) }}
              <span v-if="activeRequest.reported_by_user" class="text-caption text-medium-emphasis">
                · {{ activeRequest.reported_by_user.name }}
              </span>
            </span>
          </div>

          <div v-if="activeRequest.assigned_at" class="d-flex justify-space-between py-1 ga-2">
            <span class="text-medium-emphasis">Assigned</span>
            <span class="text-right">
              {{ formatPaymentDateTime(activeRequest.assigned_at) }}
              <span v-if="activeRequest.assigned_by_user" class="text-caption text-medium-emphasis">
                · {{ activeRequest.assigned_by_user.name }}
              </span>
            </span>
          </div>

          <div v-if="activeRequest.started_at" class="d-flex justify-space-between py-1 ga-2">
            <span class="text-medium-emphasis">Work Started</span>
            <span>{{ formatPaymentDateTime(activeRequest.started_at) }}</span>
          </div>

          <div v-if="activeRequest.completed_at" class="d-flex justify-space-between py-1 ga-2">
            <span class="text-medium-emphasis">Completion Reported</span>
            <span class="text-right">
              {{ formatPaymentDateTime(activeRequest.completed_at) }}
              <span v-if="activeRequest.completed_by_user" class="text-caption text-medium-emphasis">
                · {{ activeRequest.completed_by_user.name }}
              </span>
            </span>
          </div>

          <div v-if="activeRequest.verified_at" class="d-flex justify-space-between py-1 ga-2">
            <span class="text-medium-emphasis">Verified &amp; Closed</span>
            <span class="text-right">
              {{ formatPaymentDateTime(activeRequest.verified_at) }}
              <span v-if="activeRequest.verified_by_user" class="text-caption text-medium-emphasis">
                · {{ activeRequest.verified_by_user.name }}
              </span>
            </span>
          </div>
        </div>

        <!-- Linked Post-Repair Housekeeping Tasks (Decision D10) -->
        <div
          v-if="linkedHousekeepingTasks.length > 0"
          class="detail-section pa-4 rounded-lg text-body-2 mb-3 tabular-nums"
        >
          <div class="text-caption font-weight-semibold text-uppercase text-medium-emphasis mb-2">
            Post-Repair Housekeeping Task(s)
          </div>
          <div
            v-for="hk in linkedHousekeepingTasks"
            :key="hk.id"
            class="d-flex align-center justify-space-between py-1.5 ga-2 linked-hk-row"
          >
            <div>
              <span class="font-weight-semibold">{{ hk.task_code }}</span>
              <span class="text-caption text-medium-emphasis ml-2">
                {{ hk.task_type_label || hk.task_type }}
                <template v-if="hk.room?.room_number"> · Room {{ hk.room.room_number }}</template>
                <template v-if="hk.scheduled_for"> · {{ formatPaymentDate(hk.scheduled_for) }}</template>
              </span>
            </div>
            <StatusChip :status="hk.status || 'pending'" :label="hk.status_label" />
          </div>
        </div>

        <!-- Notes Sections -->
        <div
          v-if="activeRequest.resolution_notes"
          class="detail-section pa-4 rounded-lg text-body-2 mb-3"
        >
          <div class="text-caption font-weight-semibold text-uppercase text-medium-emphasis mb-1">
            Resolution Notes
          </div>
          <div style="white-space: pre-line">{{ activeRequest.resolution_notes }}</div>
        </div>

        <div
          v-if="activeRequest.verification_notes"
          class="detail-section pa-4 rounded-lg text-body-2 mb-3"
        >
          <div class="text-caption font-weight-semibold text-uppercase text-medium-emphasis mb-1">
            Verification Notes
          </div>
          <div style="white-space: pre-line">{{ activeRequest.verification_notes }}</div>
        </div>

        <div v-if="activeRequest.notes" class="detail-section pa-4 rounded-lg text-body-2">
          <div class="text-caption font-weight-semibold text-uppercase text-medium-emphasis mb-1">
            Notes
          </div>
          <div style="white-space: pre-line">{{ activeRequest.notes }}</div>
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
          v-if="canAssign && canAssignMaintenanceRequest(activeRequest)"
          variant="tonal"
          color="secondary"
          size="small"
          prepend-icon="mdi-account-switch-outline"
          class="text-none font-weight-semibold"
          @click="$emit('assign', activeRequest)"
        >
          {{ activeRequest.assigned_staff_id ? 'Reassign Technician' : 'Assign Technician' }}
        </v-btn>

        <v-btn
          v-if="canUpdateStatus && canReportMaintenanceCompletion(activeRequest)"
          size="small"
          class="btn-gold px-4"
          prepend-icon="mdi-clipboard-check-outline"
          @click="$emit('report-completion', activeRequest)"
        >
          Report Completion
        </v-btn>

        <v-btn
          v-if="canVerifyClose && canVerifyCloseMaintenanceRequest(activeRequest)"
          size="small"
          class="btn-gold px-4"
          prepend-icon="mdi-check-decagram-outline"
          @click="$emit('verify-close', activeRequest)"
        >
          Verify &amp; Close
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
  useMaintenanceApi,
  canAssignMaintenanceRequest,
  canReportMaintenanceCompletion,
  canVerifyCloseMaintenanceRequest,
  getMaintenancePriorityColor,
  formatMaintenanceLocation,
} from '@/composables/useMaintenanceApi'
import { formatPaymentDate, formatPaymentDateTime } from '@/composables/usePaymentsApi'
import { parseApiError } from '@/services/errorUtils'

const props = defineProps({
  modelValue: {
    type: Boolean,
    default: false,
  },
  request: {
    type: Object,
    default: null,
  },
})

defineEmits(['update:modelValue', 'assign', 'report-completion', 'verify-close'])

const { can } = useAuth()
const { fetchRequestDetails } = useMaintenanceApi()

const canAssign = computed(() => can('maintenance.assign'))
const canUpdateStatus = computed(() => can('maintenance.update_status'))
const canVerifyClose = computed(() => can('maintenance.verify_close'))

const detailedRequest = ref(null)
const isLoading = ref(false)
const detailError = ref('')

let latestLoadId = 0

const activeRequest = computed(() => detailedRequest.value || props.request)
const locationInfo = computed(() => formatMaintenanceLocation(activeRequest.value))
const linkedHousekeepingTasks = computed(() =>
  Array.isArray(activeRequest.value?.housekeeping_tasks)
    ? activeRequest.value.housekeeping_tasks
    : []
)

function formatStatusWord(status) {
  if (!status) return '—'
  return String(status)
    .replace(/_/g, ' ')
    .replace(/\b\w/g, (c) => c.toUpperCase())
}

async function loadDetails() {
  const targetId = props.request?.id
  if (!targetId) return

  const loadId = ++latestLoadId
  detailedRequest.value = props.request
  detailError.value = ''
  isLoading.value = true

  try {
    const fresh = await fetchRequestDetails(targetId)
    if (loadId === latestLoadId && fresh) {
      detailedRequest.value = fresh
    }
  } catch (error) {
    if (loadId === latestLoadId) {
      detailError.value = parseApiError(
        error,
        'Unable to refresh latest maintenance request details.'
      ).message
    }
  } finally {
    if (loadId === latestLoadId) {
      isLoading.value = false
    }
  }
}

watch(
  [() => props.modelValue, () => props.request?.id],
  ([open, requestId]) => {
    if (open && requestId) {
      loadDetails()
    } else if (!open) {
      latestLoadId++
      detailedRequest.value = null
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

.linked-hk-row + .linked-hk-row {
  border-top: 1px dashed rgba(148, 163, 184, 0.18);
}
</style>
