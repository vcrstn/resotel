<template>
  <div>
    <!-- Page Header -->
    <PageHeader
      title="Maintenance"
      :info="MODULE_INFO.maintenance"
      :action-text="canCreate ? 'Log Request' : ''"
      action-icon="mdi-plus"
      @action="openCreateDialog"
    />

    <!-- Backend Summary KPI Cards (Strictly from API summary; '—' when unavailable) -->
    <v-row dense class="mb-4">
      <v-col
        v-for="card in summaryCards"
        :key="card.id"
        cols="12"
        sm="6"
        lg="3"
      >
        <v-card class="resotel-card pa-4 h-100 d-flex align-center justify-space-between">
          <div class="min-w-0 pr-2">
            <div class="text-caption text-medium-emphasis font-weight-medium text-uppercase mb-1">
              {{ card.title }}
            </div>
            <div
              class="text-h4 font-weight-bold kpi-value tabular-nums"
              style="letter-spacing: -0.02em; line-height: 1.15"
            >
              {{ card.value }}
            </div>
            <div class="text-caption text-medium-emphasis tabular-nums mt-1 text-truncate">
              {{ card.subtitle }}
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

    <!-- Main Maintenance Requests Workspace Card -->
    <v-card class="resotel-card pa-4 pa-sm-5">
      <!-- Status Filter Pills & Search / Filter Toggle -->
      <div class="d-flex flex-column flex-lg-row align-stretch align-lg-center justify-space-between ga-3 mb-3">
        <div class="d-flex flex-wrap align-center ga-1">
          <v-btn
            v-for="tab in MAINTENANCE_STATUS_OPTIONS"
            :key="tab.value"
            size="small"
            :variant="selectedStatus === tab.value ? 'flat' : 'tonal'"
            :class="['filter-pill', selectedStatus === tab.value ? 'btn-gold' : '']"
            class="text-none font-weight-semibold px-3"
            @click="selectStatus(tab.value)"
          >
            {{ tab.title }}
            <span
              v-if="getStatusCount(tab.value) !== null"
              class="ml-1 text-caption tabular-nums"
              :style="{ opacity: selectedStatus === tab.value ? 0.92 : 0.72 }"
            >
              ({{ getStatusCount(tab.value) }})
            </span>
          </v-btn>
        </div>

        <div class="d-flex flex-column flex-sm-row align-stretch align-sm-center ga-2">
          <v-text-field
            v-model="searchQuery"
            placeholder="Search code, room, tech..."
            prepend-inner-icon="mdi-magnify"
            density="compact"
            variant="outlined"
            hide-details
            clearable
            class="mnt-search-field"
          />

          <div class="d-flex align-center ga-1">
            <v-btn
              size="small"
              :variant="showAdvancedFilters || activeAdvancedFilterCount > 0 ? 'tonal' : 'outlined'"
              :color="showAdvancedFilters || activeAdvancedFilterCount > 0 ? 'secondary' : undefined"
              prepend-icon="mdi-filter-variant"
              class="text-none font-weight-semibold px-3"
              @click="showAdvancedFilters = !showAdvancedFilters"
            >
              Filters
              <span v-if="activeAdvancedFilterCount > 0" class="ml-1 tabular-nums">
                ({{ activeAdvancedFilterCount }})
              </span>
            </v-btn>

            <v-btn
              v-if="hasActiveFilters"
              variant="text"
              color="secondary"
              size="small"
              class="text-none font-weight-semibold"
              @click="handleResetFilters"
            >
              Reset
            </v-btn>
          </div>
        </div>
      </div>

      <!-- Collapsible Advanced Filters Bar (All Backend Filters Supported) -->
      <v-expand-transition>
        <div v-show="showAdvancedFilters" class="advanced-filters-bar pt-3 pb-3 mb-4">
          <v-row dense>
            <v-col cols="12" sm="6" md="3">
              <label class="mnt-filter-label" for="mnt-filter-priority">Priority</label>
              <v-select
                id="mnt-filter-priority"
                v-model="selectedPriority"
                :items="priorityFilterItems"
                item-title="title"
                item-value="value"
                density="compact"
                variant="outlined"
                hide-details
                @update:model-value="applyFilterAndReload"
              />
            </v-col>

            <v-col cols="12" sm="6" md="3">
              <label class="mnt-filter-label" for="mnt-filter-category">Category</label>
              <v-select
                id="mnt-filter-category"
                v-model="selectedCategory"
                :items="categoryFilterItems"
                item-title="title"
                item-value="value"
                density="compact"
                variant="outlined"
                hide-details
                @update:model-value="applyFilterAndReload"
              />
            </v-col>

            <v-col cols="12" sm="6" md="3">
              <label class="mnt-filter-label" for="mnt-filter-location-type">Location Type</label>
              <v-select
                id="mnt-filter-location-type"
                v-model="selectedLocationType"
                :items="locationTypeFilterItems"
                item-title="title"
                item-value="value"
                density="compact"
                variant="outlined"
                hide-details
                @update:model-value="applyFilterAndReload"
              />
            </v-col>

            <v-col cols="12" sm="6" md="3">
              <label class="mnt-filter-label" for="mnt-filter-room">Guest Room</label>
              <v-autocomplete
                id="mnt-filter-room"
                v-model="selectedRoomId"
                :items="roomFilterItems"
                item-title="title"
                item-value="value"
                placeholder="All Rooms"
                density="compact"
                variant="outlined"
                hide-details
                clearable
                @update:model-value="applyFilterAndReload"
              />
            </v-col>

            <v-col cols="12" sm="6" md="3">
              <label class="mnt-filter-label" for="mnt-filter-staff">Assigned Technician</label>
              <v-select
                id="mnt-filter-staff"
                v-model="selectedStaffFilter"
                :items="staffFilterItems"
                item-title="title"
                item-value="value"
                density="compact"
                variant="outlined"
                hide-details
                @update:model-value="applyFilterAndReload"
              />
            </v-col>

            <v-col cols="12" sm="6" md="3">
              <label class="mnt-filter-label" for="mnt-filter-oos">Out of Service</label>
              <v-select
                id="mnt-filter-oos"
                v-model="selectedOosFilter"
                :items="oosFilterItems"
                item-title="title"
                item-value="value"
                density="compact"
                variant="outlined"
                hide-details
                @update:model-value="applyFilterAndReload"
              />
            </v-col>

            <v-col cols="12" sm="6" md="3">
              <label class="mnt-filter-label" for="mnt-filter-from">Reported From</label>
              <v-text-field
                id="mnt-filter-from"
                v-model="reportedFromFilter"
                type="date"
                density="compact"
                variant="outlined"
                hide-details
                clearable
                class="tabular-nums mnt-date-field"
                @update:model-value="applyFilterAndReload"
              />
            </v-col>

            <v-col cols="12" sm="6" md="3">
              <label class="mnt-filter-label" for="mnt-filter-to">Reported To</label>
              <v-text-field
                id="mnt-filter-to"
                v-model="reportedToFilter"
                type="date"
                density="compact"
                variant="outlined"
                hide-details
                clearable
                class="tabular-nums mnt-date-field"
                @update:model-value="applyFilterAndReload"
              />
            </v-col>
          </v-row>
        </div>
      </v-expand-transition>

      <!-- Permission / Load / Action Error Alerts -->
      <v-alert
        v-if="!canView"
        type="warning"
        variant="tonal"
        density="compact"
        class="mb-4 text-body-2"
      >
        You do not have permission to view maintenance requests.
      </v-alert>

      <v-alert
        v-else-if="loadError"
        type="error"
        variant="tonal"
        density="compact"
        class="mb-4"
      >
        <div class="d-flex align-center justify-space-between ga-2">
          <span class="text-body-2">{{ loadError }}</span>
          <v-btn
            size="x-small"
            variant="text"
            color="error"
            class="text-none"
            @click="loadRequests"
          >
            Retry
          </v-btn>
        </div>
      </v-alert>

      <v-alert
        v-if="actionError"
        type="error"
        variant="tonal"
        density="compact"
        class="mb-4 text-body-2"
        closable
        @click:close="actionError = ''"
      >
        {{ actionError }}
      </v-alert>

      <!-- Loading Progress Bar -->
      <v-progress-linear
        v-if="isLoading"
        indeterminate
        color="secondary"
        height="2"
        class="mb-2 rounded"
      />

      <!-- Maintenance Requests Table -->
      <v-table class="resotel-table maintenance-table">
        <thead>
          <tr>
            <th>Request Code</th>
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
          <tr v-if="isLoading && requests.length === 0">
            <td colspan="9" class="text-center py-8 text-medium-emphasis">
              Loading maintenance requests...
            </td>
          </tr>

          <template v-else-if="requests.length > 0">
            <tr v-for="req in requests" :key="req.id">
              <td class="font-weight-semibold text-no-wrap tabular-nums">
                <button
                  type="button"
                  class="id-link font-weight-semibold tabular-nums text-no-wrap"
                  @click="openDetailsDialog(req)"
                >
                  {{ req.request_code }}
                </button>
                <div v-if="req.room_out_of_service" class="mt-0.5">
                  <v-chip
                    size="x-small"
                    color="error"
                    variant="tonal"
                    class="font-weight-semibold"
                  >
                    Out of Service
                  </v-chip>
                </div>
              </td>

              <td>
                <div class="font-weight-semibold text-no-wrap">
                  {{ formatMaintenanceLocation(req).label }}
                </div>
                <div class="text-caption text-medium-emphasis">
                  {{ formatMaintenanceLocation(req).sublabel }}
                </div>
              </td>

              <td>
                <div class="issue-text" :title="req.description">
                  {{ req.description }}
                </div>
              </td>

              <td class="text-no-wrap">
                {{ req.category_label || req.category }}
              </td>

              <td>
                <v-chip
                  :color="getMaintenancePriorityColor(req.priority)"
                  variant="tonal"
                  size="x-small"
                  class="font-weight-semibold px-2"
                >
                  {{ req.priority_label || req.priority }}
                </v-chip>
              </td>

              <td class="text-no-wrap">
                <template v-if="req.assigned_staff">
                  <div class="font-weight-medium text-no-wrap">
                    {{ req.assigned_staff.full_name }}
                  </div>
                  <div class="text-caption text-medium-emphasis tabular-nums text-no-wrap">
                    {{ req.assigned_staff.employee_number }}
                  </div>
                </template>
                <v-chip
                  v-else
                  size="x-small"
                  color="warning"
                  variant="tonal"
                  class="font-weight-semibold"
                >
                  Unassigned
                </v-chip>
              </td>

              <td class="text-no-wrap text-medium-emphasis tabular-nums py-2">
                <div>{{ formatReportedParts(req.reported_at).date }}</div>
                <div
                  v-if="formatReportedParts(req.reported_at).time"
                  class="text-caption text-medium-emphasis"
                >
                  {{ formatReportedParts(req.reported_at).time }}
                </div>
              </td>

              <td>
                <StatusChip
                  :status="req.status || 'pending'"
                  :label="req.status_label"
                />
              </td>

              <td class="text-right text-no-wrap">
                <div class="d-inline-flex align-center justify-end ga-1">
                  <!-- Pending & Unassigned: quick Assign for users with maintenance.assign -->
                  <v-btn
                    v-if="req.status === 'pending' && !req.assigned_staff_id && canAssign"
                    size="small"
                    variant="tonal"
                    color="secondary"
                    class="text-none font-weight-semibold px-3"
                    @click="openAssignDialog(req)"
                  >
                    Assign
                  </v-btn>

                  <!-- Pending: Start Work (disabled with tooltip when unassigned/ineligible) -->
                  <v-tooltip
                    v-else-if="req.status === 'pending' && canUpdateStatus"
                    :disabled="getMaintenanceStartEligibility(req).canStart"
                    location="top"
                  >
                    <template #activator="{ props: tooltipProps }">
                      <span v-bind="tooltipProps" class="d-inline-block">
                        <v-btn
                          size="small"
                          variant="tonal"
                          color="info"
                          class="text-none font-weight-semibold px-3 mnt-start-btn"
                          :loading="startingRequestId === req.id"
                          :disabled="!getMaintenanceStartEligibility(req).canStart || startingRequestId !== null"
                          @click="handleStartRequest(req)"
                        >
                          Start
                        </v-btn>
                      </span>
                    </template>
                    <span>{{ getMaintenanceStartEligibility(req).reason }}</span>
                  </v-tooltip>

                  <!-- In Progress: Report Completion -->
                  <v-btn
                    v-else-if="req.status === 'in_progress' && canUpdateStatus"
                    size="small"
                    class="btn-gold px-3"
                    @click="openWorkflowDialog('report_completion', req)"
                  >
                    Report Done
                  </v-btn>

                  <!-- Awaiting Verification: Manager/Admin Verify & Close -->
                  <v-btn
                    v-else-if="req.status === 'awaiting_verification' && canVerifyClose"
                    size="small"
                    class="btn-gold px-3"
                    @click="openWorkflowDialog('verify_close', req)"
                  >
                    Verify &amp; Close
                  </v-btn>

                  <!-- Overflow Actions Menu -->
                  <v-menu location="bottom end">
                    <template #activator="{ props: menuProps }">
                      <v-btn
                        v-bind="menuProps"
                        icon="mdi-dots-vertical"
                        variant="text"
                        size="small"
                        color="medium-emphasis"
                        aria-label="Request actions"
                      />
                    </template>
                    <v-card min-width="205" class="resotel-card pa-1">
                      <v-list density="compact">
                        <v-list-item
                          prepend-icon="mdi-eye-outline"
                          title="View Details"
                          @click="openDetailsDialog(req)"
                        />

                        <v-list-item
                          v-if="canAssign && canAssignMaintenanceRequest(req)"
                          prepend-icon="mdi-account-switch-outline"
                          :title="req.assigned_staff_id ? 'Reassign Technician' : 'Assign Technician'"
                          @click="openAssignDialog(req)"
                        />

                        <v-list-item
                          v-if="canUpdateStatus && canStartMaintenanceRequest(req)"
                          prepend-icon="mdi-play-circle-outline"
                          title="Start Work"
                          :disabled="startingRequestId !== null"
                          @click="handleStartRequest(req)"
                        />

                        <v-list-item
                          v-if="canUpdateStatus && canReportMaintenanceCompletion(req)"
                          prepend-icon="mdi-clipboard-check-outline"
                          title="Report Completion"
                          @click="openWorkflowDialog('report_completion', req)"
                        />

                        <v-list-item
                          v-if="canVerifyClose && canVerifyCloseMaintenanceRequest(req)"
                          prepend-icon="mdi-check-decagram-outline"
                          title="Verify & Close"
                          @click="openWorkflowDialog('verify_close', req)"
                        />

                        <template v-if="canCancel && canCancelMaintenanceRequest(req)">
                          <v-divider class="my-1" />
                          <v-list-item
                            prepend-icon="mdi-close-circle-outline"
                            title="Cancel Request"
                            base-color="error"
                            @click="openWorkflowDialog('cancel', req)"
                          />
                        </template>
                      </v-list>
                    </v-card>
                  </v-menu>
                </div>
              </td>
            </tr>
          </template>

          <tr v-else-if="loadError">
            <td colspan="9" class="text-center py-8 text-medium-emphasis">
              <v-icon
                icon="mdi-alert-circle-outline"
                color="error"
                size="28"
                class="mb-2 d-block mx-auto"
              />
              <div class="font-weight-semibold text-high-emphasis mb-1">
                Unable to load maintenance requests
              </div>
              <div class="text-caption mb-3">{{ loadError }}</div>
              <v-btn
                size="small"
                variant="tonal"
                color="error"
                class="text-none font-weight-semibold px-4"
                @click="loadRequests"
              >
                Retry
              </v-btn>
            </td>
          </tr>

          <tr v-else>
            <td colspan="9" class="text-center py-8 text-medium-emphasis">
              <v-icon icon="mdi-tools" size="28" class="mb-2 d-block mx-auto" />
              <div class="font-weight-semibold text-high-emphasis mb-1">
                {{ hasActiveFilters ? 'No maintenance requests match your filters.' : 'No maintenance requests logged yet.' }}
              </div>
              <div v-if="hasActiveFilters" class="mt-2">
                <v-btn
                  size="small"
                  variant="text"
                  color="secondary"
                  class="text-none"
                  @click="handleResetFilters"
                >
                  Reset Filters
                </v-btn>
              </div>
            </td>
          </tr>
        </tbody>
      </v-table>

      <!-- Server-Side Pagination Footer -->
      <v-divider class="mt-2 mb-3" />
      <div class="d-flex flex-column flex-sm-row align-center justify-space-between ga-3">
        <div class="text-caption text-medium-emphasis tabular-nums">
          Showing <span class="font-weight-semibold">{{ paginationRangeText }}</span> of
          <span class="font-weight-semibold">{{ meta.total }}</span>
          {{ meta.total === 1 ? 'request' : 'requests' }}
        </div>

        <div class="d-flex align-center ga-3">
          <div class="d-flex align-center ga-2">
            <span class="text-caption text-medium-emphasis">Rows:</span>
            <v-select
              :model-value="itemsPerPage"
              :items="[10, 15, 25, 50]"
              density="compact"
              variant="outlined"
              hide-details
              style="width: 96px; min-width: 96px"
              @update:model-value="handlePerPageChange"
            />
          </div>

          <v-pagination
            :model-value="currentPage"
            :length="meta.last_page"
            :total-visible="5"
            density="comfortable"
            active-color="secondary"
            size="small"
            @update:model-value="handlePageChange"
          />
        </div>
      </div>
    </v-card>

    <!-- Log Maintenance Request Dialog -->
    <MaintenanceRequestApiDialog
      v-if="canCreate"
      v-model="createDialogOpen"
      @created="handleRequestCreated"
    />

    <!-- Assign / Reassign Maintenance Staff Dialog -->
    <AssignMaintenanceStaffDialog
      v-if="canAssign"
      v-model="assignDialogOpen"
      :request="activeRequest"
      @assigned="handleStaffAssigned"
    />

    <!-- Report Completion / Verify & Close / Cancel Workflow Dialog -->
    <MaintenanceWorkflowDialog
      v-model="workflowDialogOpen"
      :mode="workflowDialogMode"
      :request="activeRequest"
      @completed="handleWorkflowCompleted"
    />

    <!-- Request Details & Linked Post-Repair Housekeeping Dialog -->
    <MaintenanceDetailsApiDialog
      v-model="detailsDialogOpen"
      :request="viewingRequest"
      @assign="switchFromDetailsToAssign"
      @report-completion="switchFromDetailsToWorkflow('report_completion', $event)"
      @verify-close="switchFromDetailsToWorkflow('verify_close', $event)"
    />

    <v-snackbar
      v-model="snackbar.visible"
      :timeout="5000"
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
import { ref, computed, watch, onMounted, onBeforeUnmount } from 'vue'
import PageHeader from '@/components/common/PageHeader.vue'
import { MODULE_INFO } from '@/constants/moduleInfo'
import StatusChip from '@/components/common/StatusChip.vue'
import MaintenanceRequestApiDialog from '@/components/maintenance/MaintenanceRequestApiDialog.vue'
import AssignMaintenanceStaffDialog from '@/components/maintenance/AssignMaintenanceStaffDialog.vue'
import MaintenanceWorkflowDialog from '@/components/maintenance/MaintenanceWorkflowDialog.vue'
import MaintenanceDetailsApiDialog from '@/components/maintenance/MaintenanceDetailsApiDialog.vue'
import { useAuth } from '@/composables/useAuth'
import { useAppTheme } from '@/composables/useAppTheme'
import {
  useMaintenanceApi,
  MAINTENANCE_STATUS_OPTIONS,
  MAINTENANCE_LOCATION_TYPE_OPTIONS,
  MAINTENANCE_CATEGORY_OPTIONS,
  MAINTENANCE_PRIORITY_OPTIONS,
  canAssignMaintenanceRequest,
  getMaintenanceStartEligibility,
  canStartMaintenanceRequest,
  canReportMaintenanceCompletion,
  canVerifyCloseMaintenanceRequest,
  canCancelMaintenanceRequest,
  getMaintenancePriorityColor,
  formatMaintenanceLocation,
} from '@/composables/useMaintenanceApi'
import { formatPaymentDate } from '@/composables/usePaymentsApi'
import { listRooms } from '@/services/roomsService'
import { listStaffProfiles } from '@/services/staffProfilesService'
import { parseApiError } from '@/services/errorUtils'

const { can } = useAuth()
const { isDark } = useAppTheme()

const {
  requests,
  meta,
  summary,
  isLoading,
  loadError,
  fetchRequests,
  refreshRequests,
  startRequest,
} = useMaintenanceApi()

// Database-driven RBAC permissions
const canView = computed(() => can('maintenance.view'))
const canCreate = computed(() => can('maintenance.create'))
const canAssign = computed(() => can('maintenance.assign'))
const canUpdateStatus = computed(() => can('maintenance.update_status'))
const canVerifyClose = computed(() => can('maintenance.verify_close'))
const canCancel = computed(() => can('maintenance.cancel'))
const canViewRooms = computed(() => can('rooms.view'))
const canViewStaff = computed(() => can('staff_profiles.view'))

// Filter & pagination state
const selectedStatus = ref('all')
const searchQuery = ref('')
const selectedPriority = ref('all')
const selectedCategory = ref('all')
const selectedLocationType = ref('all')
const selectedRoomId = ref(null)
const selectedStaffFilter = ref('all')
const selectedOosFilter = ref('all') // 'all' | true | false
const reportedFromFilter = ref('')
const reportedToFilter = ref('')
const showAdvancedFilters = ref(false)

const currentPage = ref(1)
const itemsPerPage = ref(15)

// Lookup options for room & staff filters
const roomLookupOptions = ref([])
const staffLookupOptions = ref([])

// Dialog & action state
const createDialogOpen = ref(false)
const assignDialogOpen = ref(false)
const workflowDialogOpen = ref(false)
const workflowDialogMode = ref('report_completion')
const activeRequest = ref(null)

const detailsDialogOpen = ref(false)
const viewingRequest = ref(null)

const startingRequestId = ref(null)
const actionError = ref('')

const snackbar = ref({
  visible: false,
  text: '',
})

let searchDebounceTimer = null
let isResettingFilters = false

function clearSearchTimer() {
  if (searchDebounceTimer !== null) {
    clearTimeout(searchDebounceTimer)
    searchDebounceTimer = null
  }
}

const priorityFilterItems = [
  { title: 'All Priorities', value: 'all' },
  ...MAINTENANCE_PRIORITY_OPTIONS,
]

const categoryFilterItems = [
  { title: 'All Categories', value: 'all' },
  ...MAINTENANCE_CATEGORY_OPTIONS,
]

const locationTypeFilterItems = [
  { title: 'All Locations', value: 'all' },
  ...MAINTENANCE_LOCATION_TYPE_OPTIONS,
]

const oosFilterItems = [
  { title: 'All Requests', value: 'all' },
  { title: 'Out of Service Only', value: true },
  { title: 'Not Out of Service', value: false },
]

const roomFilterItems = computed(() =>
  roomLookupOptions.value
    .slice()
    .sort((a, b) =>
      String(a.room_number || '').localeCompare(String(b.room_number || ''), undefined, {
        numeric: true,
      })
    )
    .map((rm) => ({
      title: `Room ${rm.room_number}${rm.room_type?.name ? ` (${rm.room_type.name})` : ''}`,
      value: Number(rm.id),
    }))
)

const staffFilterItems = computed(() => [
  { title: 'All Technicians', value: 'all' },
  { title: 'Unassigned Only', value: 'unassigned' },
  ...staffLookupOptions.value.map((st) => ({
    title: `${st.full_name} (${st.employee_number})`,
    value: Number(st.id),
  })),
])

// Backend-only KPI summary cards ('—' when summary is null; never computed from page rows)
const summaryCards = computed(() => {
  const s = summary.value
  return [
    {
      id: 'mnt-total',
      title: 'Total Requests',
      value: s ? String(s.total) : '—',
      subtitle: s ? `${s.unassigned_open} unassigned open` : '—',
      icon: 'mdi-wrench-outline',
      iconBg: 'rgba(20, 34, 71, 0.1)',
      iconColor: '#142247',
      darkIconBg: 'rgba(229, 180, 92, 0.12)',
      darkIconColor: '#E5B45C',
    },
    {
      id: 'mnt-active',
      title: 'Pending & Active',
      value: s ? String(s.pending + s.in_progress) : '—',
      subtitle: s ? `${s.pending} pending · ${s.in_progress} in progress` : '—',
      icon: 'mdi-tools',
      iconBg: 'rgba(43, 108, 176, 0.12)',
      iconColor: '#2B6CB0',
      darkIconBg: 'rgba(99, 179, 237, 0.15)',
      darkIconColor: '#63B3ED',
    },
    {
      id: 'mnt-verification',
      title: 'Awaiting Verification',
      value: s ? String(s.awaiting_verification) : '—',
      subtitle: s ? `${s.urgent_open} urgent · ${s.out_of_service_open} OOS open` : '—',
      icon: 'mdi-shield-check-outline',
      iconBg: 'rgba(217, 119, 6, 0.13)',
      iconColor: '#D97706',
      darkIconBg: 'rgba(246, 173, 85, 0.15)',
      darkIconColor: '#F6AD55',
    },
    {
      id: 'mnt-completed',
      title: 'Completed',
      value: s ? String(s.completed) : '—',
      subtitle: s ? `${s.cancelled} cancelled` : '—',
      icon: 'mdi-check-circle-outline',
      iconBg: 'rgba(46, 125, 50, 0.12)',
      iconColor: '#2E7D32',
      darkIconBg: 'rgba(72, 187, 120, 0.15)',
      darkIconColor: '#48BB78',
    },
  ]
})

function getStatusCount(statusValue) {
  const s = summary.value
  if (!s) return null
  if (statusValue === 'all') return s.total
  return s[statusValue] ?? null
}

const activeAdvancedFilterCount = computed(() => {
  let count = 0
  if (selectedPriority.value !== 'all') count++
  if (selectedCategory.value !== 'all') count++
  if (selectedLocationType.value !== 'all') count++
  if (selectedRoomId.value) count++
  if (selectedStaffFilter.value !== 'all') count++
  if (typeof selectedOosFilter.value === 'boolean') count++
  if (reportedFromFilter.value) count++
  if (reportedToFilter.value) count++
  return count
})

const hasActiveFilters = computed(
  () =>
    selectedStatus.value !== 'all' ||
    Boolean(String(searchQuery.value || '').trim()) ||
    activeAdvancedFilterCount.value > 0
)

const paginationRangeText = computed(() => {
  if (meta.value.total === 0) return '0'
  const from = meta.value.from || (currentPage.value - 1) * itemsPerPage.value + 1
  const to = meta.value.to || Math.min(currentPage.value * itemsPerPage.value, meta.value.total)
  return `${from}–${to}`
})

function formatReportedParts(isoValue) {
  if (!isoValue) return { date: '—', time: '' }
  const dt = new Date(String(isoValue).trim())
  if (Number.isNaN(dt.getTime())) {
    return { date: formatPaymentDate(isoValue), time: '' }
  }
  return {
    date: formatPaymentDate(isoValue),
    time: dt.toLocaleTimeString('en-US', {
      timeZone: 'Asia/Manila',
      hour: 'numeric',
      minute: '2-digit',
    }),
  }
}

function showFeedback(text) {
  snackbar.value = { visible: true, text }
}

function buildQueryParams() {
  const params = {
    page: currentPage.value,
    per_page: itemsPerPage.value,
  }
  const trimmedSearch = String(searchQuery.value || '').trim()
  if (trimmedSearch) params.search = trimmedSearch
  if (selectedStatus.value !== 'all') params.status = selectedStatus.value
  if (selectedPriority.value !== 'all') params.priority = selectedPriority.value
  if (selectedCategory.value !== 'all') params.category = selectedCategory.value
  if (selectedLocationType.value !== 'all') params.location_type = selectedLocationType.value
  if (selectedRoomId.value) params.room_id = Number(selectedRoomId.value)
  if (selectedStaffFilter.value === 'unassigned') {
    params.assigned_staff_id = 'unassigned'
  } else if (selectedStaffFilter.value && selectedStaffFilter.value !== 'all') {
    params.assigned_staff_id = Number(selectedStaffFilter.value)
  }
  if (typeof selectedOosFilter.value === 'boolean') {
    params.room_out_of_service = selectedOosFilter.value
  }
  if (reportedFromFilter.value) params.reported_from = reportedFromFilter.value
  if (reportedToFilter.value) params.reported_to = reportedToFilter.value
  return params
}

async function loadRequests() {
  if (!canView.value) return
  clearSearchTimer()
  await fetchRequests(buildQueryParams())
}

async function loadFilterLookups() {
  const jobs = []
  if (canViewRooms.value) {
    jobs.push(
      listRooms({ per_page: 100, page: 1 })
        .then((res) => {
          roomLookupOptions.value = Array.isArray(res?.data) ? res.data : []
        })
        .catch(() => {})
    )
  }
  if (canViewStaff.value) {
    jobs.push(
      listStaffProfiles({ department: 'maintenance', per_page: 100, page: 1 })
        .then((res) => {
          staffLookupOptions.value = Array.isArray(res?.data) ? res.data : []
        })
        .catch(() => {})
    )
  }
  await Promise.all(jobs)
}

function selectStatus(statusValue) {
  if (selectedStatus.value === statusValue) return
  clearSearchTimer()
  selectedStatus.value = statusValue
  currentPage.value = 1
  loadRequests()
}

function applyFilterAndReload() {
  clearSearchTimer()
  currentPage.value = 1
  loadRequests()
}

function handlePerPageChange(nextPerPage) {
  clearSearchTimer()
  itemsPerPage.value = nextPerPage
  currentPage.value = 1
  loadRequests()
}

function handlePageChange(nextPage) {
  clearSearchTimer()
  currentPage.value = nextPage
  loadRequests()
}

function handleResetFilters() {
  clearSearchTimer()
  isResettingFilters = true
  selectedStatus.value = 'all'
  searchQuery.value = ''
  selectedPriority.value = 'all'
  selectedCategory.value = 'all'
  selectedLocationType.value = 'all'
  selectedRoomId.value = null
  selectedStaffFilter.value = 'all'
  selectedOosFilter.value = 'all'
  reportedFromFilter.value = ''
  reportedToFilter.value = ''
  currentPage.value = 1
  isResettingFilters = false
  loadRequests()
}

watch(
  searchQuery,
  () => {
    if (isResettingFilters) return
    clearSearchTimer()
    searchDebounceTimer = setTimeout(() => {
      searchDebounceTimer = null
      currentPage.value = 1
      loadRequests()
    }, 300)
  },
  { flush: 'sync' }
)

onMounted(async () => {
  await Promise.all([loadRequests(), loadFilterLookups()])
})

onBeforeUnmount(() => {
  clearSearchTimer()
})

async function refreshWithPageRecovery() {
  await refreshRequests()
  if (
    requests.value.length === 0 &&
    currentPage.value > 1 &&
    meta.value.last_page < currentPage.value
  ) {
    currentPage.value = Math.max(1, meta.value.last_page)
    await loadRequests()
  }
}

// Dialog & action handlers
function openCreateDialog() {
  if (!canCreate.value) return
  actionError.value = ''
  createDialogOpen.value = true
}

function openAssignDialog(req) {
  if (!canAssign.value) return
  actionError.value = ''
  activeRequest.value = req
  assignDialogOpen.value = true
}

function openWorkflowDialog(mode, req) {
  const hasPermissionForMode =
    (mode === 'report_completion' && canUpdateStatus.value) ||
    (mode === 'verify_close' && canVerifyClose.value) ||
    (mode === 'cancel' && canCancel.value)

  if (!hasPermissionForMode) return
  actionError.value = ''
  workflowDialogMode.value = mode
  activeRequest.value = req
  workflowDialogOpen.value = true
}

function openDetailsDialog(req) {
  viewingRequest.value = req
  detailsDialogOpen.value = true
}

function switchFromDetailsToAssign(req) {
  detailsDialogOpen.value = false
  openAssignDialog(req)
}

function switchFromDetailsToWorkflow(mode, req) {
  detailsDialogOpen.value = false
  openWorkflowDialog(mode, req)
}

async function handleRequestCreated(response) {
  await refreshWithPageRecovery()
  const created = response?.data
  const code = created?.request_code || 'Maintenance request'
  const loc = created ? formatMaintenanceLocation(created).label : ''
  showFeedback(`${code} logged${loc ? ` for ${loc}` : ''}.`)
}

async function handleStaffAssigned(response) {
  await refreshWithPageRecovery()
  const updated = response?.data
  const code = updated?.request_code || 'Request'
  const staffName = updated?.assigned_staff?.full_name || 'technician'
  showFeedback(`${code} assigned to ${staffName}.`)
}

async function handleStartRequest(req) {
  if (!canUpdateStatus.value || startingRequestId.value !== null) return
  actionError.value = ''
  startingRequestId.value = req.id

  try {
    const response = await startRequest(req.id)
    await refreshWithPageRecovery()
    const code = response?.data?.request_code || req.request_code
    showFeedback(`${code} is now In Progress.`)
  } catch (error) {
    actionError.value = parseApiError(error, 'Unable to start maintenance request.').message
  } finally {
    startingRequestId.value = null
  }
}

async function handleWorkflowCompleted({ mode, response }) {
  const previousRoomStatus = activeRequest.value?.room?.status || null
  await refreshWithPageRecovery()
  const updated = response?.data
  const code = updated?.request_code || activeRequest.value?.request_code || 'Request'

  if (mode === 'report_completion') {
    showFeedback(`${code} reported completed and is now Awaiting Verification.`)
  } else if (mode === 'verify_close') {
    const postRepairTask = response?.post_repair_task
    const roomNum = updated?.room?.room_number ? `Room ${updated.room.room_number}` : ''
    if (postRepairTask?.task_code) {
      showFeedback(
        `${code} verified and closed. ${roomNum ? `${roomNum} moved to Cleaning · ` : ''}Housekeeping task ${postRepairTask.task_code} created.`
      )
    } else if (
      previousRoomStatus === 'maintenance' &&
      updated?.room?.status === 'available' &&
      roomNum
    ) {
      showFeedback(`${code} verified and closed. ${roomNum} is now Available.`)
    } else {
      showFeedback(`${code} verified and closed.`)
    }
  } else if (mode === 'cancel') {
    showFeedback(`${code} cancelled.`)
  }
}
</script>

<style scoped>
.summary-icon-box {
  width: 42px;
  height: 42px;
}

.mnt-search-field {
  min-width: 280px;
}

.mnt-filter-label {
  display: block;
  font-size: 0.72rem;
  font-weight: 600;
  letter-spacing: 0.02em;
  color: rgba(20, 34, 71, 0.72);
  margin-bottom: 4px;
  line-height: 1.2;
}

.v-theme--resotelDark .mnt-filter-label {
  color: rgba(244, 245, 248, 0.78);
}

.v-theme--resotelDark .mnt-date-field :deep(input[type='date']) {
  color-scheme: dark;
}

.v-theme--resotelDark .mnt-start-btn:disabled {
  color: rgba(170, 181, 204, 0.72) !important;
  opacity: 0.75 !important;
}

.advanced-filters-bar {
  border-top: 1px solid rgba(148, 163, 184, 0.16);
  border-bottom: 1px solid rgba(148, 163, 184, 0.16);
}

.v-theme--resotelDark .advanced-filters-bar {
  border-top-color: rgba(255, 255, 255, 0.08);
  border-bottom-color: rgba(255, 255, 255, 0.08);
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

@media (max-width: 600px) {
  .mnt-search-field {
    min-width: 100%;
    width: 100%;
  }
}
</style>
