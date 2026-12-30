<template>
  <div>
    <!-- Page Header -->
    <PageHeader
      title="Housekeeping"
      :info="MODULE_INFO.housekeeping"
      :action-text="canCreate ? 'Create Task' : ''"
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

    <!-- Main Housekeeping Tasks Workspace Card -->
    <v-card class="resotel-card pa-4 pa-sm-5">
      <!-- Status Filter Pills & Search / Filter Toggle -->
      <div class="d-flex flex-column flex-lg-row align-stretch align-lg-center justify-space-between ga-3 mb-3">
        <div class="d-flex flex-wrap align-center ga-1">
          <v-btn
            v-for="tab in HOUSEKEEPING_STATUS_OPTIONS"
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
            placeholder="Search code, room, staff..."
            prepend-inner-icon="mdi-magnify"
            density="compact"
            variant="outlined"
            hide-details
            clearable
            class="hk-search-field"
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
        <div v-show="showAdvancedFilters" class="advanced-filters-bar pt-3 mb-4">
          <v-row dense>
            <v-col cols="12" sm="6" md="3">
              <label class="hk-filter-label" for="hk-filter-type">Task Type</label>
              <v-select
                id="hk-filter-type"
                v-model="selectedTaskType"
                :items="taskTypeFilterItems"
                item-title="title"
                item-value="value"
                density="compact"
                variant="outlined"
                hide-details
                @update:model-value="applyFilterAndReload"
              />
            </v-col>

            <v-col cols="12" sm="6" md="3">
              <label class="hk-filter-label" for="hk-filter-priority">Priority</label>
              <v-select
                id="hk-filter-priority"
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
              <label class="hk-filter-label" for="hk-filter-room">Room</label>
              <v-autocomplete
                id="hk-filter-room"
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
              <label class="hk-filter-label" for="hk-filter-staff">Assigned Staff</label>
              <v-select
                id="hk-filter-staff"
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

            <v-col cols="12" sm="4" md="4">
              <label class="hk-filter-label" for="hk-filter-scheduled-for">Scheduled Date</label>
              <v-text-field
                id="hk-filter-scheduled-for"
                v-model="scheduledForFilter"
                type="date"
                density="compact"
                variant="outlined"
                hide-details
                clearable
                class="tabular-nums"
                @update:model-value="handleScheduledForChange"
              />
            </v-col>

            <v-col cols="12" sm="4" md="4">
              <label class="hk-filter-label" for="hk-filter-date-from">Scheduled From</label>
              <v-text-field
                id="hk-filter-date-from"
                v-model="dateFromFilter"
                type="date"
                density="compact"
                variant="outlined"
                hide-details
                clearable
                class="tabular-nums"
                @update:model-value="handleDateRangeChange"
              />
            </v-col>

            <v-col cols="12" sm="4" md="4">
              <label class="hk-filter-label" for="hk-filter-date-to">Scheduled To</label>
              <v-text-field
                id="hk-filter-date-to"
                v-model="dateToFilter"
                type="date"
                density="compact"
                variant="outlined"
                hide-details
                clearable
                class="tabular-nums"
                @update:model-value="handleDateRangeChange"
              />
            </v-col>
          </v-row>
        </div>
      </v-expand-transition>

      <!-- Permission / Load Error Alert -->
      <v-alert
        v-if="!canView"
        type="warning"
        variant="tonal"
        density="compact"
        class="mb-4 text-body-2"
      >
        You do not have permission to view housekeeping tasks.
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
            @click="loadTasks"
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

      <!-- Housekeeping Tasks Table -->
      <v-table class="resotel-table hk-table">
        <thead>
          <tr>
            <th>Task Code</th>
            <th>Room</th>
            <th>Room Type</th>
            <th>Task &amp; Schedule</th>
            <th>Assigned Staff</th>
            <th>Priority</th>
            <th>Status</th>
            <th class="text-right">Actions</th>
          </tr>
        </thead>

        <tbody>
          <tr v-if="isLoading && tasks.length === 0">
            <td colspan="8" class="text-center py-8 text-medium-emphasis">
              Loading housekeeping tasks...
            </td>
          </tr>

          <template v-else-if="tasks.length > 0">
            <tr
              v-for="task in tasks"
              :key="task.id"
              :class="{ 'hk-row--completed': task.status === 'completed' }"
            >
              <td class="font-weight-semibold text-no-wrap tabular-nums">
                <button
                  type="button"
                  class="id-link font-weight-semibold tabular-nums text-no-wrap"
                  @click="openDetailsDialog(task)"
                >
                  {{ task.task_code }}
                </button>
                <div v-if="getHousekeepingOriginLabel(task) !== 'Manual'" class="mt-0.5">
                  <v-chip
                    size="x-small"
                    color="secondary"
                    variant="tonal"
                    class="font-weight-medium"
                  >
                    {{ getHousekeepingOriginLabel(task) }}
                  </v-chip>
                </div>
              </td>

              <td class="text-no-wrap tabular-nums">
                <div class="font-weight-semibold">
                  Room {{ task.room?.room_number || `#${task.room_id}` }}
                </div>
                <div class="text-caption text-medium-emphasis">
                  {{ formatRoomStatus(task.room?.status) }}
                </div>
              </td>

              <td class="text-no-wrap hk-secondary-cell">
                {{ task.room?.room_type?.name || '—' }}
              </td>

              <td class="text-no-wrap">
                <v-tooltip v-if="task.notes" location="top" max-width="320" :text="task.notes">
                  <template #activator="{ props: noteTipProps }">
                    <div v-bind="noteTipProps" class="font-weight-medium hk-secondary-cell hk-task-type-label">
                      {{ task.task_type_label || task.task_type }}
                    </div>
                  </template>
                </v-tooltip>
                <div v-else class="font-weight-medium hk-secondary-cell">
                  {{ task.task_type_label || task.task_type }}
                </div>
                <div class="text-caption text-medium-emphasis tabular-nums">
                  {{ formatPaymentDate(task.scheduled_for) }}
                </div>
              </td>

              <td class="text-no-wrap">
                <template v-if="task.assigned_staff">
                  <div class="font-weight-medium hk-secondary-cell">
                    {{ task.assigned_staff.full_name }}
                  </div>
                  <div class="text-caption text-medium-emphasis tabular-nums">
                    {{ task.assigned_staff.employee_number }}
                  </div>
                </template>
                <v-chip
                  v-else
                  size="x-small"
                  variant="outlined"
                  class="hk-unassigned-chip font-weight-medium px-2"
                >
                  Unassigned
                </v-chip>
              </td>

              <td>
                <v-chip
                  :color="getHousekeepingPriorityColor(task.priority)"
                  variant="tonal"
                  size="x-small"
                  class="font-weight-semibold px-2"
                >
                  {{ task.priority_label || task.priority }}
                </v-chip>
              </td>

              <td>
                <StatusChip
                  :status="task.status || 'pending'"
                  :label="task.status_label"
                />
              </td>

              <td class="text-right text-no-wrap">
                <div class="d-inline-flex align-center justify-end ga-1">
                  <!-- Pending & Unassigned: quick Assign for users with housekeeping.assign -->
                  <v-btn
                    v-if="task.status === 'pending' && !task.assigned_staff_id && canAssign"
                    size="small"
                    variant="tonal"
                    color="secondary"
                    class="text-none font-weight-semibold px-3"
                    @click="openAssignDialog(task)"
                  >
                    Assign
                  </v-btn>

                  <!-- Pending: Start action (disabled with tooltip when unassigned/ineligible) -->
                  <v-tooltip
                    v-else-if="task.status === 'pending' && canUpdateStatus"
                    :disabled="getHousekeepingStartEligibility(task).canStart"
                    location="top"
                  >
                    <template #activator="{ props: tooltipProps }">
                      <span v-bind="tooltipProps" class="d-inline-block">
                        <v-btn
                          size="small"
                          variant="tonal"
                          color="info"
                          class="text-none font-weight-semibold px-3"
                          :loading="startingTaskId === task.id"
                          :disabled="!getHousekeepingStartEligibility(task).canStart || startingTaskId !== null"
                          @click="handleStartTask(task)"
                        >
                          Start
                        </v-btn>
                      </span>
                    </template>
                    <span>{{ getHousekeepingStartEligibility(task).reason }}</span>
                  </v-tooltip>

                  <!-- In Progress: Report Completion -->
                  <v-btn
                    v-else-if="task.status === 'in_progress' && canUpdateStatus"
                    size="small"
                    class="btn-gold px-3"
                    @click="openWorkflowDialog('report_completion', task)"
                  >
                    Report Done
                  </v-btn>

                  <!-- Awaiting Inspection: Confirm Room Readiness -->
                  <v-btn
                    v-else-if="task.status === 'awaiting_inspection' && canConfirmReadiness"
                    size="small"
                    class="btn-gold px-3"
                    @click="openWorkflowDialog('confirm_readiness', task)"
                  >
                    Confirm Ready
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
                        aria-label="Task actions"
                      />
                    </template>
                    <v-card min-width="195" class="resotel-card pa-1">
                      <v-list density="compact">
                        <v-list-item
                          prepend-icon="mdi-eye-outline"
                          title="View Details"
                          @click="openDetailsDialog(task)"
                        />

                        <v-list-item
                          v-if="canAssign && canAssignHousekeepingTask(task)"
                          prepend-icon="mdi-account-switch-outline"
                          :title="task.assigned_staff_id ? 'Reassign Staff' : 'Assign Staff'"
                          @click="openAssignDialog(task)"
                        />

                        <v-list-item
                          v-if="canUpdateStatus && canStartHousekeepingTask(task)"
                          prepend-icon="mdi-play-circle-outline"
                          title="Start Task"
                          :disabled="startingTaskId !== null"
                          @click="handleStartTask(task)"
                        />

                        <v-list-item
                          v-if="canUpdateStatus && canReportHousekeepingCompletion(task)"
                          prepend-icon="mdi-clipboard-check-outline"
                          title="Report Completion"
                          @click="openWorkflowDialog('report_completion', task)"
                        />

                        <v-list-item
                          v-if="canConfirmReadiness && canConfirmHousekeepingReadiness(task)"
                          prepend-icon="mdi-check-decagram-outline"
                          title="Confirm Readiness"
                          @click="openWorkflowDialog('confirm_readiness', task)"
                        />

                        <template v-if="(canCancel && canCancelHousekeepingTask(task)) || (canDelete && canDeleteHousekeepingTask(task))">
                          <v-divider class="my-1" />
                          <v-list-item
                            v-if="canCancel && canCancelHousekeepingTask(task)"
                            prepend-icon="mdi-close-circle-outline"
                            title="Cancel Task"
                            base-color="warning"
                            @click="openWorkflowDialog('cancel', task)"
                          />
                          <v-list-item
                            v-if="canDelete && canDeleteHousekeepingTask(task)"
                            prepend-icon="mdi-trash-can-outline"
                            title="Delete Task"
                            base-color="error"
                            @click="promptDeleteTask(task)"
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
            <td colspan="8" class="text-center py-8 text-medium-emphasis">
              <v-icon
                icon="mdi-alert-circle-outline"
                color="error"
                size="28"
                class="mb-2 d-block mx-auto"
              />
              <div class="font-weight-semibold text-high-emphasis mb-1">
                Unable to load housekeeping tasks
              </div>
              <div class="text-caption mb-3">{{ loadError }}</div>
              <v-btn
                size="small"
                variant="tonal"
                color="error"
                class="text-none font-weight-semibold px-4"
                @click="loadTasks"
              >
                Retry
              </v-btn>
            </td>
          </tr>

          <tr v-else>
            <td colspan="8" class="text-center py-8 text-medium-emphasis">
              <v-icon icon="mdi-broom" size="28" class="mb-2 d-block mx-auto" />
              <div class="font-weight-semibold text-high-emphasis mb-1">
                {{ hasActiveFilters ? 'No housekeeping tasks match your filters.' : 'No housekeeping tasks logged yet.' }}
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
          {{ meta.total === 1 ? 'task' : 'tasks' }}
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
              style="width: 96px"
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

    <!-- Create Housekeeping Task Dialog -->
    <HousekeepingTaskApiDialog
      v-if="canCreate"
      v-model="createDialogOpen"
      @created="handleTaskCreated"
    />

    <!-- Assign / Reassign Housekeeping Staff Dialog -->
    <AssignHousekeepingStaffDialog
      v-if="canAssign"
      v-model="assignDialogOpen"
      :task="activeTask"
      @assigned="handleStaffAssigned"
    />

    <!-- Report Completion / Confirm Readiness / Cancel Workflow Dialog -->
    <HousekeepingWorkflowDialog
      v-model="workflowDialogOpen"
      :mode="workflowDialogMode"
      :task="activeTask"
      @completed="handleWorkflowCompleted"
    />

    <!-- Task Details & Audit Trail Dialog -->
    <HousekeepingDetailsApiDialog
      v-model="detailsDialogOpen"
      :task="viewingTask"
      @assign="switchFromDetailsToAssign"
      @report-completion="switchFromDetailsToWorkflow('report_completion', $event)"
      @confirm-readiness="switchFromDetailsToWorkflow('confirm_readiness', $event)"
    />

    <!-- Delete Pending Task Confirmation Dialog (Admin only) -->
    <v-dialog v-model="confirmDeleteDialog" max-width="460" persistent>
      <v-card v-if="pendingDeleteTarget" class="resotel-card pa-5">
        <div class="d-flex align-center justify-space-between mb-3">
          <h3 class="text-subtitle-1 font-weight-bold mb-0">
            Delete {{ pendingDeleteTarget.task_code }}?
          </h3>
          <v-btn
            icon="mdi-close"
            variant="text"
            size="small"
            density="comfortable"
            aria-label="Close"
            :disabled="isDeleting"
            @click="cancelDeleteTask"
          />
        </div>

        <v-divider class="mb-4" />

        <v-alert
          v-if="deleteDialogError"
          type="error"
          variant="tonal"
          density="compact"
          class="mb-3 text-body-2"
        >
          {{ deleteDialogError }}
        </v-alert>

        <p class="text-body-2 mb-3">
          You are about to delete pending housekeeping task
          <strong class="tabular-nums">{{ pendingDeleteTarget.task_code }}</strong>
          for
          <strong>Room {{ pendingDeleteTarget.room?.room_number || `#${pendingDeleteTarget.room_id}` }}</strong>.
        </p>

        <v-alert
          type="warning"
          variant="tonal"
          density="compact"
          class="text-caption mb-0"
        >
          This removes the task from the active management list and KPI counts. Historical audit
          records are preserved via soft deletion.
        </v-alert>

        <v-divider class="my-4" />

        <div class="d-flex align-center justify-end ga-2">
          <v-btn
            variant="text"
            class="text-none font-weight-semibold"
            :disabled="isDeleting"
            @click="cancelDeleteTask"
          >
            Back
          </v-btn>
          <v-btn
            color="error"
            variant="flat"
            prepend-icon="mdi-trash-can-outline"
            class="text-none font-weight-semibold px-4"
            :loading="isDeleting"
            @click="confirmDeleteTask"
          >
            Delete Task
          </v-btn>
        </div>
      </v-card>
    </v-dialog>

    <v-snackbar
      v-model="snackbar.visible"
      :timeout="4500"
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
import HousekeepingTaskApiDialog from '@/components/housekeeping/HousekeepingTaskApiDialog.vue'
import AssignHousekeepingStaffDialog from '@/components/housekeeping/AssignHousekeepingStaffDialog.vue'
import HousekeepingWorkflowDialog from '@/components/housekeeping/HousekeepingWorkflowDialog.vue'
import HousekeepingDetailsApiDialog from '@/components/housekeeping/HousekeepingDetailsApiDialog.vue'
import { useAuth } from '@/composables/useAuth'
import { useAppTheme } from '@/composables/useAppTheme'
import {
  useHousekeepingApi,
  HOUSEKEEPING_STATUS_OPTIONS,
  HOUSEKEEPING_TASK_TYPE_OPTIONS,
  HOUSEKEEPING_PRIORITY_OPTIONS,
  canAssignHousekeepingTask,
  getHousekeepingStartEligibility,
  canStartHousekeepingTask,
  canReportHousekeepingCompletion,
  canConfirmHousekeepingReadiness,
  canCancelHousekeepingTask,
  canDeleteHousekeepingTask,
  getHousekeepingPriorityColor,
  getHousekeepingOriginLabel,
} from '@/composables/useHousekeepingApi'
import { formatPaymentDate } from '@/composables/usePaymentsApi'
import { listRooms } from '@/services/roomsService'
import { listStaffProfiles } from '@/services/staffProfilesService'
import { parseApiError } from '@/services/errorUtils'

const { can } = useAuth()
const { isDark } = useAppTheme()

const {
  tasks,
  meta,
  summary,
  isLoading,
  loadError,
  fetchTasks,
  refreshTasks,
  startTask,
  deleteTask,
} = useHousekeepingApi()

// Database-driven RBAC permissions
const canView = computed(() => can('housekeeping.view'))
const canCreate = computed(() => can('housekeeping.create'))
const canAssign = computed(() => can('housekeeping.assign'))
const canUpdateStatus = computed(() => can('housekeeping.update_status'))
const canConfirmReadiness = computed(() => can('housekeeping.confirm_readiness'))
const canCancel = computed(() => can('housekeeping.cancel'))
const canDelete = computed(() => can('housekeeping.delete'))
const canViewRooms = computed(() => can('rooms.view'))
const canViewStaff = computed(() => can('staff_profiles.view'))

// Filter & pagination state
const selectedStatus = ref('all')
const searchQuery = ref('')
const selectedTaskType = ref('all')
const selectedPriority = ref('all')
const selectedRoomId = ref(null)
const selectedStaffFilter = ref('all')
const scheduledForFilter = ref('')
const dateFromFilter = ref('')
const dateToFilter = ref('')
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
const activeTask = ref(null)

const detailsDialogOpen = ref(false)
const viewingTask = ref(null)

const startingTaskId = ref(null)
const actionError = ref('')

// Delete confirmation dialog state (Admin only, pending tasks only)
const confirmDeleteDialog = ref(false)
const pendingDeleteTarget = ref(null)
const deleteDialogError = ref('')
const isDeleting = ref(false)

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

const taskTypeFilterItems = [
  { title: 'All Task Types', value: 'all' },
  ...HOUSEKEEPING_TASK_TYPE_OPTIONS,
]

const priorityFilterItems = [
  { title: 'All Priorities', value: 'all' },
  ...HOUSEKEEPING_PRIORITY_OPTIONS,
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
  { title: 'All Staff', value: 'all' },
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
      id: 'hk-total',
      title: 'Total Tasks',
      value: s ? String(s.total) : '—',
      subtitle: s ? `${s.unassigned_open} unassigned open` : '—',
      icon: 'mdi-clipboard-list-outline',
      iconBg: 'rgba(20, 34, 71, 0.1)',
      iconColor: '#142247',
      darkIconBg: 'rgba(229, 180, 92, 0.12)',
      darkIconColor: '#E5B45C',
    },
    {
      id: 'hk-active',
      title: 'Pending & Active',
      value: s ? String(s.pending + s.in_progress) : '—',
      subtitle: s ? `${s.pending} pending · ${s.in_progress} in progress` : '—',
      icon: 'mdi-broom',
      iconBg: 'rgba(43, 108, 176, 0.12)',
      iconColor: '#2B6CB0',
      darkIconBg: 'rgba(99, 179, 237, 0.15)',
      darkIconColor: '#63B3ED',
    },
    {
      id: 'hk-inspection',
      title: 'Awaiting Inspection',
      value: s ? String(s.awaiting_inspection) : '—',
      subtitle: s ? `${s.high_priority_open} high priority open` : '—',
      icon: 'mdi-clipboard-check-outline',
      iconBg: 'rgba(217, 119, 6, 0.13)',
      iconColor: '#D97706',
      darkIconBg: 'rgba(246, 173, 85, 0.15)',
      darkIconColor: '#F6AD55',
    },
    {
      id: 'hk-completed',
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
  if (selectedTaskType.value !== 'all') count++
  if (selectedPriority.value !== 'all') count++
  if (selectedRoomId.value) count++
  if (selectedStaffFilter.value !== 'all') count++
  if (scheduledForFilter.value) count++
  if (dateFromFilter.value) count++
  if (dateToFilter.value) count++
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

function formatRoomStatus(status) {
  if (!status) return '—'
  return String(status)
    .replace(/_/g, ' ')
    .replace(/\b\w/g, (c) => c.toUpperCase())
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
  if (selectedTaskType.value !== 'all') params.task_type = selectedTaskType.value
  if (selectedPriority.value !== 'all') params.priority = selectedPriority.value
  if (selectedRoomId.value) params.room_id = Number(selectedRoomId.value)
  if (selectedStaffFilter.value === 'unassigned') {
    params.assigned_staff_id = 'unassigned'
  } else if (selectedStaffFilter.value && selectedStaffFilter.value !== 'all') {
    params.assigned_staff_id = Number(selectedStaffFilter.value)
  }
  if (scheduledForFilter.value) params.scheduled_for = scheduledForFilter.value
  if (dateFromFilter.value) params.date_from = dateFromFilter.value
  if (dateToFilter.value) params.date_to = dateToFilter.value
  return params
}

async function loadTasks() {
  if (!canView.value) return
  clearSearchTimer()
  await fetchTasks(buildQueryParams())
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
      listStaffProfiles({ department: 'housekeeping', per_page: 100, page: 1 })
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
  loadTasks()
}

function applyFilterAndReload() {
  clearSearchTimer()
  currentPage.value = 1
  loadTasks()
}

function handleScheduledForChange(val) {
  if (val) {
    dateFromFilter.value = ''
    dateToFilter.value = ''
  }
  applyFilterAndReload()
}

function handleDateRangeChange() {
  if (dateFromFilter.value || dateToFilter.value) {
    scheduledForFilter.value = ''
  }
  applyFilterAndReload()
}

function handlePerPageChange(nextPerPage) {
  clearSearchTimer()
  itemsPerPage.value = nextPerPage
  currentPage.value = 1
  loadTasks()
}

function handlePageChange(nextPage) {
  clearSearchTimer()
  currentPage.value = nextPage
  loadTasks()
}

function handleResetFilters() {
  clearSearchTimer()
  isResettingFilters = true
  selectedStatus.value = 'all'
  searchQuery.value = ''
  selectedTaskType.value = 'all'
  selectedPriority.value = 'all'
  selectedRoomId.value = null
  selectedStaffFilter.value = 'all'
  scheduledForFilter.value = ''
  dateFromFilter.value = ''
  dateToFilter.value = ''
  currentPage.value = 1
  isResettingFilters = false
  loadTasks()
}

watch(
  searchQuery,
  () => {
    if (isResettingFilters) return
    clearSearchTimer()
    searchDebounceTimer = setTimeout(() => {
      searchDebounceTimer = null
      currentPage.value = 1
      loadTasks()
    }, 300)
  },
  { flush: 'sync' }
)

onMounted(async () => {
  await Promise.all([loadTasks(), loadFilterLookups()])
})

onBeforeUnmount(() => {
  clearSearchTimer()
})

async function refreshWithPageRecovery() {
  await refreshTasks()
  if (
    tasks.value.length === 0 &&
    currentPage.value > 1 &&
    meta.value.last_page < currentPage.value
  ) {
    currentPage.value = Math.max(1, meta.value.last_page)
    await loadTasks()
  }
}

// Dialog & action handlers
function openCreateDialog() {
  if (!canCreate.value) return
  actionError.value = ''
  createDialogOpen.value = true
}

function openAssignDialog(task) {
  if (!canAssign.value) return
  actionError.value = ''
  activeTask.value = task
  assignDialogOpen.value = true
}

function openWorkflowDialog(mode, task) {
  const hasPermissionForMode =
    (mode === 'report_completion' && canUpdateStatus.value) ||
    (mode === 'confirm_readiness' && canConfirmReadiness.value) ||
    (mode === 'cancel' && canCancel.value)

  if (!hasPermissionForMode) return
  actionError.value = ''
  workflowDialogMode.value = mode
  activeTask.value = task
  workflowDialogOpen.value = true
}

function openDetailsDialog(task) {
  viewingTask.value = task
  detailsDialogOpen.value = true
}

function switchFromDetailsToAssign(task) {
  detailsDialogOpen.value = false
  openAssignDialog(task)
}

function switchFromDetailsToWorkflow(mode, task) {
  detailsDialogOpen.value = false
  openWorkflowDialog(mode, task)
}

async function handleTaskCreated(response) {
  await refreshWithPageRecovery()
  const created = response?.data
  const code = created?.task_code || 'Housekeeping task'
  const roomText = created?.room?.room_number ? ` for Room ${created.room.room_number}` : ''
  showFeedback(`${code} created${roomText}.`)
}

async function handleStaffAssigned(response) {
  await refreshWithPageRecovery()
  const updated = response?.data
  const code = updated?.task_code || 'Task'
  const staffName = updated?.assigned_staff?.full_name || 'staff'
  showFeedback(`${code} assigned to ${staffName}.`)
}

async function handleStartTask(task) {
  if (!canUpdateStatus.value || startingTaskId.value !== null) return
  actionError.value = ''
  startingTaskId.value = task.id

  try {
    const response = await startTask(task.id)
    await refreshWithPageRecovery()
    const code = response?.data?.task_code || task.task_code
    showFeedback(`${code} is now In Progress.`)
  } catch (error) {
    actionError.value = parseApiError(error, 'Unable to start housekeeping task.').message
  } finally {
    startingTaskId.value = null
  }
}

async function handleWorkflowCompleted({ mode, response }) {
  await refreshWithPageRecovery()
  const updated = response?.data
  const code = updated?.task_code || activeTask.value?.task_code || 'Task'

  if (mode === 'report_completion') {
    showFeedback(`${code} reported completed and is now Awaiting Inspection.`)
  } else if (mode === 'confirm_readiness') {
    const roomNum = updated?.room?.room_number ? `Room ${updated.room.room_number}` : 'Room'
    const availabilityText = response?.room_marked_available
      ? ` ${roomNum} is now Available.`
      : ` ${roomNum} remains unavailable due to other active constraints.`
    showFeedback(`${code} verified completed.${availabilityText}`)
  } else if (mode === 'cancel') {
    showFeedback(`${code} cancelled.`)
  }
}

function promptDeleteTask(task) {
  if (!canDelete.value || !canDeleteHousekeepingTask(task)) return
  pendingDeleteTarget.value = task
  deleteDialogError.value = ''
  confirmDeleteDialog.value = true
}

function cancelDeleteTask() {
  if (isDeleting.value) return
  confirmDeleteDialog.value = false
  pendingDeleteTarget.value = null
  deleteDialogError.value = ''
}

async function confirmDeleteTask() {
  if (!pendingDeleteTarget.value || isDeleting.value) return
  deleteDialogError.value = ''
  isDeleting.value = true

  try {
    const task = pendingDeleteTarget.value
    await deleteTask(task.id)
    confirmDeleteDialog.value = false
    pendingDeleteTarget.value = null
    await refreshWithPageRecovery()
    showFeedback(`${task.task_code} deleted from active housekeeping queue.`)
  } catch (error) {
    deleteDialogError.value = parseApiError(error, 'Unable to delete housekeeping task.').message
  } finally {
    isDeleting.value = false
  }
}
</script>

<style scoped>
.summary-icon-box {
  width: 42px;
  height: 42px;
}

.hk-search-field {
  min-width: 280px;
}

.hk-filter-label {
  display: block;
  font-size: 0.72rem;
  font-weight: 600;
  letter-spacing: 0.02em;
  color: rgba(20, 34, 71, 0.72);
  margin-bottom: 4px;
  line-height: 1.2;
}

.v-theme--resotelDark .hk-filter-label {
  color: rgba(244, 245, 248, 0.72);
}

.hk-task-type-label {
  display: inline-block;
  cursor: default;
}

.hk-unassigned-chip {
  color: #475569 !important;
  border-color: #cbd5e1 !important;
  background-color: #f8fafc !important;
}

.v-theme--resotelDark .hk-unassigned-chip {
  color: #aab5cc !important;
  border-color: #3a4b68 !important;
  background-color: rgba(255, 255, 255, 0.04) !important;
}

.hk-row--completed {
  background-color: rgba(248, 250, 252, 0.72);
}

.v-theme--resotelDark .hk-row--completed {
  background-color: rgba(11, 19, 43, 0.22);
}

.hk-row--completed .hk-secondary-cell {
  color: rgba(20, 34, 71, 0.64);
}

.v-theme--resotelDark .hk-row--completed .hk-secondary-cell {
  color: rgba(244, 245, 248, 0.64);
}

/* Keep active pagination page numeral crisp in both themes, including single-page disabled state */
:deep(.v-pagination__item--is-active .v-btn__overlay) {
  opacity: 0 !important;
}

:deep(.v-pagination__item--is-active .v-btn--disabled),
:deep(.v-pagination__item--is-active .v-btn--disabled .v-btn__content) {
  opacity: 1 !important;
}

.advanced-filters-bar {
  border-top: 1px solid rgba(148, 163, 184, 0.16);
}

.v-theme--resotelDark .advanced-filters-bar {
  border-top-color: rgba(255, 255, 255, 0.08);
}

.hk-table :deep(th) {
  padding-left: 10px !important;
  padding-right: 10px !important;
  white-space: normal !important;
  line-height: 1.25;
}

.hk-table :deep(td) {
  padding-left: 10px !important;
  padding-right: 10px !important;
}

@media (max-width: 600px) {
  .hk-search-field {
    min-width: 100%;
    width: 100%;
  }
}
</style>
