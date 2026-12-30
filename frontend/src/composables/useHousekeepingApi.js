import { ref } from 'vue'
import {
  listHousekeepingTasks as apiListHousekeepingTasks,
  getHousekeepingTask as apiGetHousekeepingTask,
  createHousekeepingTask as apiCreateHousekeepingTask,
  assignHousekeepingStaff as apiAssignHousekeepingStaff,
  startHousekeepingTask as apiStartHousekeepingTask,
  reportHousekeepingCompletion as apiReportHousekeepingCompletion,
  confirmHousekeepingReadiness as apiConfirmHousekeepingReadiness,
  updateHousekeepingTaskStatus as apiUpdateHousekeepingTaskStatus,
  cancelHousekeepingTask as apiCancelHousekeepingTask,
  deleteHousekeepingTask as apiDeleteHousekeepingTask,
} from '@/services/housekeepingService'
import { parseApiError } from '@/services/errorUtils'
import { getSessionGeneration, registerSessionCleanup } from '@/services/sessionState'

export const HOUSEKEEPING_STATUS_OPTIONS = [
  { title: 'All', value: 'all' },
  { title: 'Pending', value: 'pending' },
  { title: 'In Progress', value: 'in_progress' },
  { title: 'Awaiting Inspection', value: 'awaiting_inspection' },
  { title: 'Completed', value: 'completed' },
  { title: 'Cancelled', value: 'cancelled' },
]

export const HOUSEKEEPING_TASK_TYPE_OPTIONS = [
  { title: 'Cleaning', value: 'cleaning' },
  { title: 'Room Preparation', value: 'room_preparation' },
  { title: 'Inspection', value: 'inspection' },
]

export const HOUSEKEEPING_PRIORITY_OPTIONS = [
  { title: 'Low', value: 'low' },
  { title: 'Normal', value: 'normal' },
  { title: 'High', value: 'high' },
]

const OPEN_HOUSEKEEPING_STATUSES = ['pending', 'in_progress', 'awaiting_inspection']

export function isOpenHousekeepingStatus(status) {
  return OPEN_HOUSEKEEPING_STATUSES.includes(status)
}

/**
 * Advisory UI cues aligned with HousekeepingService transitions.
 * The Laravel backend remains the sole authoritative validator for staff eligibility,
 * room status locks, permissions, and state transitions.
 */
export function canAssignHousekeepingTask(task) {
  return Boolean(task && isOpenHousekeepingStatus(task.status))
}

export function getHousekeepingStartEligibility(task) {
  if (!task || typeof task !== 'object') {
    return { canStart: false, code: 'INVALID_TASK', reason: 'Housekeeping task is unavailable.' }
  }
  if (task.status !== 'pending') {
    return {
      canStart: false,
      code: 'NOT_PENDING',
      reason: 'Only pending housekeeping tasks can be started.',
    }
  }
  const staffId = Number(task.assigned_staff_id)
  if (!Number.isInteger(staffId) || staffId <= 0) {
    return {
      canStart: false,
      code: 'UNASSIGNED',
      reason: 'Assign an active housekeeping staff member before starting this task.',
    }
  }
  if (
    task.assigned_staff &&
    task.assigned_staff.department &&
    task.assigned_staff.department !== 'housekeeping'
  ) {
    return {
      canStart: false,
      code: 'STAFF_WRONG_DEPARTMENT',
      reason: 'Assigned staff member must belong to the Housekeeping department before starting this task.',
    }
  }
  if (
    task.assigned_staff &&
    task.assigned_staff.employment_status &&
    task.assigned_staff.employment_status !== 'active'
  ) {
    return {
      canStart: false,
      code: 'STAFF_NOT_ACTIVE',
      reason: 'Reassign an active housekeeping staff member before starting this task.',
    }
  }
  return { canStart: true, code: 'READY', reason: '' }
}

export function canStartHousekeepingTask(task) {
  return getHousekeepingStartEligibility(task).canStart
}

export function canReportHousekeepingCompletion(task) {
  return Boolean(task && task.status === 'in_progress')
}

export function canConfirmHousekeepingReadiness(task) {
  return Boolean(task && task.status === 'awaiting_inspection')
}

export function canCancelHousekeepingTask(task) {
  return Boolean(task && isOpenHousekeepingStatus(task.status))
}

export function canDeleteHousekeepingTask(task) {
  return Boolean(task && task.status === 'pending')
}

export function getHousekeepingPriorityColor(priority) {
  switch (String(priority || '').toLowerCase()) {
    case 'high':
      return 'error'
    case 'normal':
      return 'info'
    default:
      return 'secondary'
  }
}

export function getHousekeepingOriginLabel(task) {
  if (!task) return 'Manual'
  if (task.reservation_room_id) return 'Post-Checkout'
  if (task.maintenance_request_id) return 'Post-Repair'
  return 'Manual'
}

function createDefaultFilters() {
  return {
    search: '',
    status: 'all',
    task_type: 'all',
    priority: 'all',
    room_id: null,
    assigned_staff_id: 'all', // 'all' | 'unassigned' | positive staff ID
    scheduled_for: '',
    date_from: '',
    date_to: '',
  }
}

function createDefaultMeta() {
  return {
    current_page: 1,
    last_page: 1,
    per_page: 15,
    total: 0,
    from: 0,
    to: 0,
  }
}

function normalizeMeta(incoming) {
  if (!incoming || typeof incoming !== 'object') {
    return createDefaultMeta()
  }

  return {
    current_page: Number(incoming.current_page) || 1,
    last_page: Math.max(1, Number(incoming.last_page) || 1),
    per_page: Number(incoming.per_page) || 15,
    total: Number(incoming.total) || 0,
    from: Number(incoming.from) || 0,
    to: Number(incoming.to) || 0,
  }
}

/**
 * Normalize backend-provided housekeeping summary strictly from API response.
 * Returns null if the backend omitted summary so KPI values are never fabricated.
 */
function normalizeHousekeepingSummary(incoming) {
  if (!incoming || typeof incoming !== 'object') {
    return null
  }

  return {
    total: Number(incoming.total) || 0,
    pending: Number(incoming.pending) || 0,
    in_progress: Number(incoming.in_progress) || 0,
    awaiting_inspection: Number(incoming.awaiting_inspection) || 0,
    completed: Number(incoming.completed) || 0,
    cancelled: Number(incoming.cancelled) || 0,
    unassigned_open: Number(incoming.unassigned_open) || 0,
    high_priority_open: Number(incoming.high_priority_open) || 0,
  }
}

// Shared reactive housekeeping queue state
const tasks = ref([])
const meta = ref(createDefaultMeta())
const summary = ref(null)
const filters = ref(createDefaultFilters())
const isLoading = ref(false)
const isLoadingDetails = ref(false)
const isSubmitting = ref(false)
const loadError = ref('')

let latestListRequestId = 0
let latestDetailRequestId = 0
let lastListParams = {}

function resetHousekeepingSessionState() {
  latestListRequestId++
  latestDetailRequestId++
  lastListParams = {}
  tasks.value = []
  meta.value = createDefaultMeta()
  summary.value = null
  filters.value = createDefaultFilters()
  isLoading.value = false
  isLoadingDetails.value = false
  isSubmitting.value = false
  loadError.value = ''
}

registerSessionCleanup('housekeeping', resetHousekeepingSessionState)

function buildParamsFromFilters(overrides = {}) {
  const f = filters.value
  const params = {}

  const trimmedSearch = String(f.search || '').trim()
  if (trimmedSearch) params.search = trimmedSearch
  if (f.status && f.status !== 'all') params.status = f.status
  if (f.task_type && f.task_type !== 'all') params.task_type = f.task_type
  if (f.priority && f.priority !== 'all') params.priority = f.priority
  if (f.room_id) params.room_id = Number(f.room_id)
  if (f.assigned_staff_id === 'unassigned') {
    params.assigned_staff_id = 'unassigned'
  } else if (f.assigned_staff_id && f.assigned_staff_id !== 'all') {
    params.assigned_staff_id = Number(f.assigned_staff_id)
  }
  if (f.scheduled_for) params.scheduled_for = f.scheduled_for
  if (f.date_from) params.date_from = f.date_from
  if (f.date_to) params.date_to = f.date_to

  return { ...params, ...overrides }
}

export function useHousekeepingApi() {
  async function fetchTasks(params) {
    const resolvedParams = params !== undefined ? { ...params } : buildParamsFromFilters()
    const sessionGen = getSessionGeneration()
    const requestId = ++latestListRequestId
    lastListParams = { ...resolvedParams }
    isLoading.value = true
    loadError.value = ''

    try {
      const response = await apiListHousekeepingTasks(resolvedParams)
      if (requestId !== latestListRequestId || sessionGen !== getSessionGeneration()) return null

      tasks.value = Array.isArray(response?.data) ? response.data : []
      meta.value = normalizeMeta(response?.meta)
      summary.value = normalizeHousekeepingSummary(response?.summary)
      return response
    } catch (error) {
      if (requestId !== latestListRequestId || sessionGen !== getSessionGeneration()) return null
      const parsed = parseApiError(error, 'Unable to load housekeeping tasks.')
      loadError.value = parsed.message
      return null
    } finally {
      if (requestId === latestListRequestId && sessionGen === getSessionGeneration()) {
        isLoading.value = false
      }
    }
  }

  async function refreshTasks() {
    return fetchTasks(lastListParams)
  }

  function resetFilters() {
    filters.value = createDefaultFilters()
  }

  /**
   * Fetch a single housekeeping task without mutating the main paginated queue state.
   */
  async function fetchTaskDetails(taskId) {
    const sessionGen = getSessionGeneration()
    const requestId = ++latestDetailRequestId
    isLoadingDetails.value = true

    try {
      const response = await apiGetHousekeepingTask(taskId)
      if (requestId !== latestDetailRequestId || sessionGen !== getSessionGeneration()) return null
      return response?.data || null
    } catch (error) {
      if (requestId !== latestDetailRequestId || sessionGen !== getSessionGeneration()) return null
      throw error
    } finally {
      if (requestId === latestDetailRequestId && sessionGen === getSessionGeneration()) {
        isLoadingDetails.value = false
      }
    }
  }

  async function createTask(payload) {
    const sessionGen = getSessionGeneration()
    isSubmitting.value = true
    try {
      return await apiCreateHousekeepingTask(payload)
    } finally {
      if (sessionGen === getSessionGeneration()) {
        isSubmitting.value = false
      }
    }
  }

  async function assignStaff(taskId, payload) {
    const sessionGen = getSessionGeneration()
    isSubmitting.value = true
    try {
      return await apiAssignHousekeepingStaff(taskId, payload)
    } finally {
      if (sessionGen === getSessionGeneration()) {
        isSubmitting.value = false
      }
    }
  }

  async function startTask(taskId, payload = {}) {
    const sessionGen = getSessionGeneration()
    isSubmitting.value = true
    try {
      return await apiStartHousekeepingTask(taskId, payload)
    } finally {
      if (sessionGen === getSessionGeneration()) {
        isSubmitting.value = false
      }
    }
  }

  async function reportCompletion(taskId, payload = {}) {
    const sessionGen = getSessionGeneration()
    isSubmitting.value = true
    try {
      return await apiReportHousekeepingCompletion(taskId, payload)
    } finally {
      if (sessionGen === getSessionGeneration()) {
        isSubmitting.value = false
      }
    }
  }

  async function confirmReadiness(taskId, payload = {}) {
    const sessionGen = getSessionGeneration()
    isSubmitting.value = true
    try {
      return await apiConfirmHousekeepingReadiness(taskId, payload)
    } finally {
      if (sessionGen === getSessionGeneration()) {
        isSubmitting.value = false
      }
    }
  }

  async function updateTaskStatus(taskId, payload) {
    const sessionGen = getSessionGeneration()
    isSubmitting.value = true
    try {
      return await apiUpdateHousekeepingTaskStatus(taskId, payload)
    } finally {
      if (sessionGen === getSessionGeneration()) {
        isSubmitting.value = false
      }
    }
  }

  async function cancelTask(taskId, payload = {}) {
    const sessionGen = getSessionGeneration()
    isSubmitting.value = true
    try {
      return await apiCancelHousekeepingTask(taskId, payload)
    } finally {
      if (sessionGen === getSessionGeneration()) {
        isSubmitting.value = false
      }
    }
  }

  async function deleteTask(taskId) {
    const sessionGen = getSessionGeneration()
    isSubmitting.value = true
    try {
      return await apiDeleteHousekeepingTask(taskId)
    } finally {
      if (sessionGen === getSessionGeneration()) {
        isSubmitting.value = false
      }
    }
  }

  return {
    tasks,
    meta,
    summary,
    filters,
    isLoading,
    isLoadingDetails,
    isSubmitting,
    loadError,
    fetchTasks,
    refreshTasks,
    resetFilters,
    buildParamsFromFilters,
    fetchTaskDetails,
    createTask,
    assignStaff,
    startTask,
    reportCompletion,
    confirmReadiness,
    updateTaskStatus,
    cancelTask,
    deleteTask,
  }
}
