<template>
  <div>
    <!-- Page Header -->
    <PageHeader
      title="Maintenance"
      subtitle="Monitor facility maintenance requests and room repairs."
      action-text="Log Request"
      @action="openCreateDialog"
    />

    <!-- Four Compact Overview Cards -->
    <v-row dense class="mb-4">
      <v-col
        v-for="card in summaryStats"
        :key="card.id"
        cols="12"
        sm="6"
        lg="3"
      >
        <v-card class="resotel-card pa-4 h-100 d-flex align-center justify-space-between">
          <div>
            <div class="text-caption text-medium-emphasis font-weight-medium text-uppercase mb-1">
              {{ card.title }}
            </div>
            <div class="text-h4 font-weight-bold kpi-value" style="letter-spacing: -0.02em; line-height: 1.15">
              {{ card.value }}
            </div>
          </div>

          <div
            class="summary-icon-box d-flex align-center justify-center rounded-lg flex-shrink-0"
            :style="{
              backgroundColor: isDark && card.darkIconBg ? card.darkIconBg : card.iconBg,
            }"
          >
            <v-icon
              :icon="card.icon"
              :color="isDark && card.darkIconColor ? card.darkIconColor : card.iconColor"
              size="22"
            />
          </div>
        </v-card>
      </v-col>
    </v-row>

    <!-- Main Maintenance Requests Card -->
    <v-card class="resotel-card pa-4 pa-sm-5">
      <!-- Status Filter Pills & Search -->
      <div class="d-flex flex-column flex-md-row align-stretch align-md-center justify-space-between ga-3 mb-4">
        <div class="d-flex flex-wrap align-center ga-1">
          <v-btn
            v-for="filter in statusFilters"
            :key="filter"
            size="small"
            :variant="selectedStatus === filter ? 'flat' : 'tonal'"
            :class="selectedStatus === filter ? 'btn-gold' : ''"
            class="text-none font-weight-semibold px-3"
            @click="selectedStatus = filter"
          >
            {{ filter }}
            <span
              class="ml-1 text-caption tabular-nums"
              :style="{ opacity: selectedStatus === filter ? 0.92 : 0.72 }"
            >
              ({{ getStatusCount(filter) }})
            </span>
          </v-btn>
        </div>

        <div class="mnt-search-field">
          <v-text-field
            v-model="searchQuery"
            placeholder="Search ID, room, location, or tech..."
            prepend-inner-icon="mdi-magnify"
            density="compact"
            variant="outlined"
            hide-details
            clearable
          />
        </div>
      </div>

      <!-- Maintenance Requests Table (rows non-clickable; Request ID opens details) -->
      <v-table class="resotel-table maintenance-table">
        <thead>
          <tr>
            <th>Request ID</th>
            <th>Location</th>
            <th>Issue / Description</th>
            <th>Category</th>
            <th>Priority</th>
            <th>Assigned Technician</th>
            <th>Date Reported</th>
            <th>Status</th>
            <th class="text-right">Actions</th>
          </tr>
        </thead>

        <tbody>
          <template v-if="filteredRequests.length > 0">
            <tr v-for="req in filteredRequests" :key="req.id">
              <td class="font-weight-semibold text-no-wrap tabular-nums">
                <button
                  type="button"
                  class="id-link font-weight-semibold tabular-nums text-no-wrap"
                  @click="openDetailsDialog(req)"
                >
                  {{ req.id }}
                </button>
              </td>

              <td>
                <div class="font-weight-semibold text-no-wrap">{{ req.locationLabel }}</div>
                <div class="text-caption text-medium-emphasis">
                  {{ req.locationSublabel }}
                </div>
              </td>

              <td>
                <div class="issue-text" :title="req.description">
                  {{ req.description }}
                </div>
              </td>

              <td class="text-no-wrap">
                {{ req.category }}
              </td>

              <td>
                <v-chip
                  :color="getPriorityColor(req.priority)"
                  variant="tonal"
                  size="x-small"
                  class="font-weight-semibold px-2"
                >
                  {{ req.priority }}
                </v-chip>
              </td>

              <td class="font-weight-medium">
                {{ req.assignedTechnician }}
              </td>

              <td class="text-no-wrap text-medium-emphasis tabular-nums py-2">
                <div>{{ splitTimestampParts(req.dateReported).date }}</div>
                <div
                  v-if="splitTimestampParts(req.dateReported).time"
                  class="text-caption text-medium-emphasis"
                >
                  {{ splitTimestampParts(req.dateReported).time }}
                </div>
              </td>

              <td>
                <StatusChip :status="req.status" />
              </td>

              <td class="text-right text-no-wrap">
                <v-btn
                  v-if="req.status === 'Pending'"
                  size="small"
                  variant="tonal"
                  color="info"
                  class="text-none font-weight-semibold mr-1"
                  @click="handleStartRequest(req)"
                >
                  Start
                </v-btn>

                <v-btn
                  v-else-if="req.status === 'In Progress'"
                  size="small"
                  class="btn-gold px-3 mr-1"
                  @click="openCompleteDialog(req)"
                >
                  Complete
                </v-btn>

                <v-menu location="bottom end">
                  <template #activator="{ props }">
                    <v-btn
                      v-bind="props"
                      icon="mdi-dots-vertical"
                      variant="text"
                      size="small"
                      color="medium-emphasis"
                      aria-label="Request actions"
                    />
                  </template>
                  <v-card min-width="195" class="resotel-card pa-1">
                    <v-list density="compact">
                      <v-list-item
                        prepend-icon="mdi-eye-outline"
                        title="View Details"
                        @click="openDetailsDialog(req)"
                      />
                      <v-list-item
                        v-if="req.status !== 'Completed'"
                        prepend-icon="mdi-pencil-outline"
                        title="Edit Request"
                        @click="openEditDialog(req)"
                      />
                      <v-list-item
                        v-if="req.status !== 'Completed'"
                        prepend-icon="mdi-account-switch-outline"
                        title="Reassign Technician"
                        @click="openReassignDialog(req)"
                      />
                      <template
                        v-if="req.locationType === 'Guest Room' && req.status === 'Completed' && !req.hasActiveHousekeepingTask && req.roomStatus !== 'Inactive'"
                      >
                        <v-divider class="my-1" />
                        <v-list-item
                          prepend-icon="mdi-broom"
                          title="Schedule Housekeeping"
                          @click="handleCoordinateHousekeeping(req)"
                        />
                      </template>
                    </v-list>
                  </v-card>
                </v-menu>
              </td>
            </tr>
          </template>

          <tr v-else>
            <td colspan="9" class="text-center py-8 text-medium-emphasis">
              <v-icon icon="mdi-tools" size="26" class="mb-2 d-block mx-auto" />
              {{ searchQuery || selectedStatus !== 'All' ? 'No maintenance requests match your filter.' : 'No maintenance requests logged yet.' }}
            </td>
          </tr>
        </tbody>
      </v-table>
    </v-card>

    <!-- Log / Edit / Reassign Request Dialog -->
    <MaintenanceRequestDialog
      v-model="requestDialogOpen"
      :mode="requestDialogMode"
      :editing-request="activeRequest"
      @saved="handleRequestSaved"
    />

    <!-- Confirm Completion Dialog -->
    <CompleteMaintenanceDialog
      v-model="completeDialogOpen"
      :request="completingRequest"
      @confirm="handleConfirmComplete"
    />

    <!-- View Maintenance Details Dialog -->
    <MaintenanceDetailsDialog
      v-model="detailsDialogOpen"
      :request="viewingRequest"
      @edit="switchFromDetailsToEdit"
      @coordinate-housekeeping="handleCoordinateHousekeeping"
    />

    <!-- Shared Housekeeping Task Coordination Dialog -->
    <HousekeepingTaskDialog
      v-model="hkDialogOpen"
      mode="create"
      :preselected-room-id="hkPreselectedRoomId"
      preselected-task-type="Inspection"
      @saved="handleHousekeepingScheduled"
    />

    <v-snackbar
      v-model="snackbar.visible"
      :timeout="3500"
      color="primary"
      location="bottom right"
    >
      <div class="d-flex align-center ga-2 text-body-2">
        <v-icon icon="mdi-check-circle-outline" color="secondary" size="18" />
        <span>{{ snackbar.text }}</span>
      </div>
    </v-snackbar>
  </div>
</template>

<script setup>
import { ref, computed } from 'vue'
import PageHeader from '@/components/common/PageHeader.vue'
import StatusChip from '@/components/common/StatusChip.vue'
import MaintenanceRequestDialog from '@/components/maintenance/MaintenanceRequestDialog.vue'
import CompleteMaintenanceDialog from '@/components/maintenance/CompleteMaintenanceDialog.vue'
import MaintenanceDetailsDialog from '@/components/maintenance/MaintenanceDetailsDialog.vue'
import HousekeepingTaskDialog from '@/components/housekeeping/HousekeepingTaskDialog.vue'
import { useAppTheme } from '@/composables/useAppTheme'
import {
  useMaintenanceManagement,
  MAINTENANCE_STATUSES,
} from '@/composables/useMaintenanceManagement'

const { isDark } = useAppTheme()
const {
  enrichedRequests,
  summaryStats,
  startRequest,
  completeRequest,
  prepareRepairedRoomForHousekeeping,
} = useMaintenanceManagement()

const statusFilters = ['All', ...MAINTENANCE_STATUSES]
const selectedStatus = ref('All')
const searchQuery = ref('')

const requestDialogOpen = ref(false)
const requestDialogMode = ref('create')
const activeRequest = ref(null)

const completeDialogOpen = ref(false)
const completingRequest = ref(null)

const detailsDialogOpen = ref(false)
const viewingRequestId = ref(null)

const hkDialogOpen = ref(false)
const hkPreselectedRoomId = ref('')

const snackbar = ref({
  visible: false,
  text: '',
})

const viewingRequest = computed(
  () => enrichedRequests.value.find((r) => r.id === viewingRequestId.value) || null
)

const filteredRequests = computed(() => {
  const q = (searchQuery.value || '').trim().toLowerCase()
  return enrichedRequests.value.filter((req) => {
    const matchesStatus =
      selectedStatus.value === 'All' || req.status === selectedStatus.value
    const matchesQuery =
      !q ||
      String(req.id).toLowerCase().includes(q) ||
      String(req.roomNumber || '').toLowerCase().includes(q) ||
      String(req.locationLabel || '').toLowerCase().includes(q) ||
      String(req.commonLocation || '').toLowerCase().includes(q) ||
      String(req.assignedTechnician || '').toLowerCase().includes(q)
    return matchesStatus && matchesQuery
  })
})

function getStatusCount(status) {
  if (status === 'All') return enrichedRequests.value.length
  return enrichedRequests.value.filter((r) => r.status === status).length
}

function getPriorityColor(priority) {
  switch (priority) {
    case 'Urgent':
      return 'error'
    case 'High':
      return 'warning'
    case 'Normal':
      return 'info'
    default:
      return 'secondary'
  }
}

function splitTimestampParts(label) {
  if (!label) return { date: '—', time: '' }
  const parts = String(label).split('•')
  return {
    date: (parts[0] || '').trim() || '—',
    time: (parts[1] || '').trim(),
  }
}

function showFeedback(text) {
  snackbar.value = { visible: true, text }
}

function openCreateDialog() {
  requestDialogMode.value = 'create'
  activeRequest.value = null
  requestDialogOpen.value = true
}

function openEditDialog(req) {
  requestDialogMode.value = 'edit'
  activeRequest.value = req
  requestDialogOpen.value = true
}

function openReassignDialog(req) {
  requestDialogMode.value = 'reassign'
  activeRequest.value = req
  requestDialogOpen.value = true
}

function openDetailsDialog(req) {
  viewingRequestId.value = req.id
  detailsDialogOpen.value = true
}

function switchFromDetailsToEdit(req) {
  detailsDialogOpen.value = false
  openEditDialog(req)
}

function handleRequestSaved({ mode, request }) {
  if (!request) return
  if (mode === 'create') {
    showFeedback(`Request ${request.id} logged and assigned to ${request.assignedTechnician}.`)
  } else if (mode === 'reassign') {
    showFeedback(`Request ${request.id} reassigned to ${request.assignedTechnician}.`)
  } else {
    showFeedback(`Request ${request.id} updated.`)
  }
}

function handleStartRequest(req) {
  try {
    const updated = startRequest(req.id)
    showFeedback(`Request ${updated.id} is now In Progress.`)
  } catch (err) {
    showFeedback(err?.message || 'Unable to start request.')
  }
}

function openCompleteDialog(req) {
  completingRequest.value = req
  completeDialogOpen.value = true
}

function handleConfirmComplete({ request, resolutionNotes, scheduleHousekeeping }) {
  try {
    const result = completeRequest(request.id, {
      resolutionNotes,
      scheduleHousekeeping,
    })
    completeDialogOpen.value = false
    completingRequest.value = null

    if (result.housekeepingTaskCreated) {
      showFeedback(
        `Request ${result.request.id} completed and Housekeeping task ${result.housekeepingTaskCreated.id} scheduled.`
      )
    } else {
      showFeedback(`Request ${result.request.id} marked Completed.`)
    }
  } catch (err) {
    showFeedback(err?.message || 'Unable to complete request.')
  }
}

function handleCoordinateHousekeeping(req) {
  if (!req?.roomId || req.hasActiveHousekeepingTask) {
    showFeedback('An active housekeeping task already exists for this room.')
    return
  }
  detailsDialogOpen.value = false
  prepareRepairedRoomForHousekeeping(req.roomId)
  hkPreselectedRoomId.value = req.roomId
  hkDialogOpen.value = true
}

function handleHousekeepingScheduled({ task }) {
  if (!task) return
  showFeedback(`Housekeeping task ${task.id} scheduled for inspection.`)
}
</script>

<style scoped>
.summary-icon-box {
  width: 42px;
  height: 42px;
}

.mnt-search-field {
  width: 100%;
  max-width: 340px;
}

@media (min-width: 600px) {
  .mnt-search-field {
    min-width: 280px;
  }
}

.maintenance-table :deep(th) {
  padding-left: 10px !important;
  padding-right: 10px !important;
  white-space: normal !important;
  line-height: 1.25;
}

.maintenance-table :deep(td) {
  padding-left: 10px !important;
  padding-right: 10px !important;
}

.issue-text {
  max-width: 220px;
  display: -webkit-box;
  -webkit-line-clamp: 2;
  -webkit-box-orient: vertical;
  overflow: hidden;
  line-height: 1.35;
}
</style>
