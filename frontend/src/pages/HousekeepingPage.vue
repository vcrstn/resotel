<template>
  <div>
    <!-- Page Header -->
    <PageHeader
      title="Housekeeping"
      subtitle="Track room cleaning schedules and housekeeping assignments."
      action-text="Assign Task"
      @action="openAssignDialog"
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

    <!-- Main Housekeeping Tasks Card -->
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

        <div class="hk-search-field">
          <v-text-field
            v-model="searchQuery"
            placeholder="Search ID, room, or staff..."
            prepend-inner-icon="mdi-magnify"
            density="compact"
            variant="outlined"
            hide-details
            clearable
          />
        </div>
      </div>

      <!-- Housekeeping Task Table (rows non-clickable per UX spec) -->
      <v-table class="resotel-table">
        <thead>
          <tr>
            <th>Task ID</th>
            <th>Room Number</th>
            <th>Room Type</th>
            <th>Task Type</th>
            <th>Assigned Staff</th>
            <th>Priority</th>
            <th>Status</th>
            <th class="text-right">Actions</th>
          </tr>
        </thead>

        <tbody>
          <template v-if="filteredTasks.length > 0">
            <tr v-for="task in filteredTasks" :key="task.id">
              <td class="font-weight-semibold text-no-wrap tabular-nums">
                {{ task.id }}
              </td>

              <td class="text-no-wrap tabular-nums">
                <div class="font-weight-semibold">Room {{ task.roomNumber }}</div>
                <div class="text-caption text-medium-emphasis">
                  {{ task.roomStatus }}
                </div>
              </td>

              <td>
                {{ task.roomTypeName }}
              </td>

              <td>
                <div>{{ task.taskType }}</div>
                <div
                  v-if="task.notes"
                  class="text-caption text-medium-emphasis text-truncate"
                  style="max-width: 220px"
                  :title="task.notes"
                >
                  {{ task.notes }}
                </div>
              </td>

              <td class="font-weight-medium">
                {{ task.assignedStaff }}
              </td>

              <td>
                <v-chip
                  :color="getPriorityColor(task.priority)"
                  variant="tonal"
                  size="x-small"
                  class="font-weight-semibold px-2"
                >
                  {{ task.priority }}
                </v-chip>
              </td>

              <td>
                <StatusChip :status="task.status" />
              </td>

              <td class="text-right text-no-wrap">
                <v-btn
                  v-if="task.status === 'Pending'"
                  size="small"
                  variant="tonal"
                  color="info"
                  class="text-none font-weight-semibold mr-1"
                  @click="handleStartTask(task)"
                >
                  Start
                </v-btn>

                <v-btn
                  v-else-if="task.status === 'In Progress'"
                  size="small"
                  class="btn-gold px-3 mr-1"
                  @click="openCompleteDialog(task)"
                >
                  Complete
                </v-btn>

                <span
                  v-else
                  class="text-caption text-medium-emphasis tabular-nums mr-1"
                >
                  {{ task.completedAt || 'Done' }}
                </span>

                <v-menu v-if="task.status !== 'Completed'" location="bottom end">
                  <template #activator="{ props }">
                    <v-btn
                      v-bind="props"
                      icon="mdi-dots-vertical"
                      variant="text"
                      size="small"
                      color="medium-emphasis"
                      aria-label="Task actions"
                    />
                  </template>
                  <v-card min-width="165" class="resotel-card pa-1">
                    <v-list density="compact">
                      <v-list-item
                        prepend-icon="mdi-pencil-outline"
                        title="Edit Task"
                        @click="openEditDialog(task)"
                      />
                      <v-list-item
                        prepend-icon="mdi-account-switch-outline"
                        title="Reassign Staff"
                        @click="openReassignDialog(task)"
                      />
                    </v-list>
                  </v-card>
                </v-menu>
              </td>
            </tr>
          </template>

          <tr v-else>
            <td colspan="8" class="text-center py-8 text-medium-emphasis">
              <v-icon icon="mdi-broom" size="26" class="mb-2 d-block mx-auto" />
              {{ searchQuery || selectedStatus !== 'All' ? 'No housekeeping tasks match your filter.' : 'No housekeeping tasks assigned yet.' }}
            </td>
          </tr>
        </tbody>
      </v-table>
    </v-card>

    <!-- Assign / Edit / Reassign Task Dialog -->
    <HousekeepingTaskDialog
      v-model="taskDialogOpen"
      :mode="taskDialogMode"
      :editing-task="activeTask"
      @saved="handleTaskSaved"
    />

    <!-- Confirm Completion Dialog -->
    <CompleteTaskConfirmDialog
      v-model="completeDialogOpen"
      :task="completingTask"
      @confirm="handleConfirmComplete"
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
import HousekeepingTaskDialog from '@/components/housekeeping/HousekeepingTaskDialog.vue'
import CompleteTaskConfirmDialog from '@/components/housekeeping/CompleteTaskConfirmDialog.vue'
import { useAppTheme } from '@/composables/useAppTheme'
import {
  useHousekeepingManagement,
  HOUSEKEEPING_STATUSES,
} from '@/composables/useHousekeepingManagement'

const { isDark } = useAppTheme()
const {
  enrichedTasks,
  summaryStats,
  startTask,
  completeTask,
} = useHousekeepingManagement()

const statusFilters = ['All', ...HOUSEKEEPING_STATUSES]
const selectedStatus = ref('All')
const searchQuery = ref('')

const taskDialogOpen = ref(false)
const taskDialogMode = ref('create')
const activeTask = ref(null)

const completeDialogOpen = ref(false)
const completingTask = ref(null)

const snackbar = ref({
  visible: false,
  text: '',
})

const filteredTasks = computed(() => {
  const q = (searchQuery.value || '').trim().toLowerCase()
  return enrichedTasks.value.filter((task) => {
    const matchesStatus =
      selectedStatus.value === 'All' || task.status === selectedStatus.value
    const matchesQuery =
      !q ||
      String(task.id).toLowerCase().includes(q) ||
      String(task.roomNumber).toLowerCase().includes(q) ||
      String(task.assignedStaff || '').toLowerCase().includes(q)
    return matchesStatus && matchesQuery
  })
})

function getStatusCount(status) {
  if (status === 'All') return enrichedTasks.value.length
  return enrichedTasks.value.filter((t) => t.status === status).length
}

function getPriorityColor(priority) {
  switch (priority) {
    case 'High':
      return 'error'
    case 'Normal':
      return 'info'
    default:
      return 'secondary'
  }
}

function showFeedback(text) {
  snackbar.value = { visible: true, text }
}

function openAssignDialog() {
  taskDialogMode.value = 'create'
  activeTask.value = null
  taskDialogOpen.value = true
}

function openEditDialog(task) {
  taskDialogMode.value = 'edit'
  activeTask.value = task
  taskDialogOpen.value = true
}

function openReassignDialog(task) {
  taskDialogMode.value = 'reassign'
  activeTask.value = task
  taskDialogOpen.value = true
}

function handleTaskSaved({ mode, task }) {
  if (!task) return
  if (mode === 'create') {
    showFeedback(`Task ${task.id} assigned to ${task.assignedStaff}.`)
  } else if (mode === 'reassign') {
    showFeedback(`Task ${task.id} reassigned to ${task.assignedStaff}.`)
  } else {
    showFeedback(`Task ${task.id} updated.`)
  }
}

function handleStartTask(task) {
  try {
    const updated = startTask(task.id)
    showFeedback(`Task ${updated.id} is now In Progress.`)
  } catch (err) {
    showFeedback(err?.message || 'Unable to start task.')
  }
}

function openCompleteDialog(task) {
  completingTask.value = task
  completeDialogOpen.value = true
}

function handleConfirmComplete(task) {
  try {
    const { task: completed } = completeTask(task.id)
    completeDialogOpen.value = false
    completingTask.value = null
    showFeedback(`Task ${completed.id} completed at ${completed.completedAt}.`)
  } catch (err) {
    showFeedback(err?.message || 'Unable to complete task.')
  }
}
</script>

<style scoped>
.summary-icon-box {
  width: 42px;
  height: 42px;
}

.hk-search-field {
  width: 100%;
  max-width: 320px;
}

@media (min-width: 600px) {
  .hk-search-field {
    min-width: 270px;
  }
}
</style>
