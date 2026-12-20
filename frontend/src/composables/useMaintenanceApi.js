import { ref } from 'vue'
import {
  listMaintenanceRequests as apiListMaintenanceRequests,
  getMaintenanceRequest as apiGetMaintenanceRequest,
  createMaintenanceRequest as apiCreateMaintenanceRequest,
  assignMaintenanceStaff as apiAssignMaintenanceStaff,
  startMaintenanceRequest as apiStartMaintenanceRequest,
  reportMaintenanceCompletion as apiReportMaintenanceCompletion,
  verifyCloseMaintenanceRequest as apiVerifyCloseMaintenanceRequest,
  updateMaintenanceRequestStatus as apiUpdateMaintenanceRequestStatus,
  cancelMaintenanceRequest as apiCancelMaintenanceRequest,
} from '@/services/maintenanceService'
import { parseApiError } from '@/services/errorUtils'
import { getSessionGeneration, registerSessionCleanup } from '@/services/sessionState'

export const MAINTENANCE_STATUS_OPTIONS = [
  { title: 'All', value: 'all' },
  { title: 'Pending', value: 'pending' },
  { title: 'In Progress', value: 'in_progress' },
  { title: 'Awaiting Verification', value: 'awaiting_verification' },
  { title: 'Completed', value: 'completed' },
  { title: 'Cancelled', value: 'cancelled' },
]

export const MAINTENANCE_LOCATION_TYPE_OPTIONS = [
  { title: 'Guest Room', value: 'guest_room' },
  { title: 'Common Area', value: 'common_area' },
]

export const MAINTENANCE_CATEGORY_OPTIONS = [
  { title: 'Electrical', value: 'electrical' },
  { title: 'Plumbing', value: 'plumbing' },
  { title: 'Air Conditioning', value: 'air_conditioning' },
  { title: 'Furniture', value: 'furniture' },
  { title: 'General', value: 'general' },
  { title: 'Other', value: 'other' },
]

export const MAINTENANCE_PRIORITY_OPTIONS = [
  { title: 'Low', value: 'low' },
  { title: 'Normal', value: 'normal' },
  { title: 'High', value: 'high' },
  { title: 'Urgent', value: 'urgent' },
]

const OPEN_MAINTENANCE_STATUSES = ['pending', 'in_progress', 'awaiting_verification']

export function isOpenMaintenanceStatus(status) {
  return OPEN_MAINTENANCE_STATUSES.includes(status)
}

/**
 * Advisory UI cues aligned with MaintenanceService transitions and Decision D10.
 * The Laravel backend remains the sole authoritative validator for staff eligibility,
 * room out-of-service safeguards, permissions, and state transitions.
 */
export function canAssignMaintenanceRequest(request) {
  return Boolean(request && isOpenMaintenanceStatus(request.status))
}

export function getMaintenanceStartEligibility(request) {
  if (!request || typeof request !== 'object') {
    return { canStart: false, code: 'INVALID_REQUEST', reason: 'Maintenance request is unavailable.' }
  }
  if (request.status !== 'pending') {
    return {
      canStart: false,
      code: 'NOT_PENDING',
      reason: 'Only pending maintenance requests can be started.',
    }
  }
  const staffId = Number(request.assigned_staff_id)
  if (!Number.isInteger(staffId) || staffId <= 0) {
    return {
      canStart: false,
      code: 'UNASSIGNED',
      reason: 'Assign an active maintenance technician before starting work.',
    }
  }
  if (
    request.assigned_staff &&
    request.assigned_staff.department &&
    request.assigned_staff.department !== 'maintenance'
  ) {
    return {
      canStart: false,
      code: 'STAFF_WRONG_DEPARTMENT',
      reason: 'Assigned technician must belong to the Maintenance department before starting work.',
    }
  }
  if (
    request.assigned_staff &&
    request.assigned_staff.employment_status &&
    request.assigned_staff.employment_status !== 'active'
  ) {
    return {
      canStart: false,
      code: 'STAFF_NOT_ACTIVE',
      reason: 'Reassign an active maintenance technician before starting work.',
    }
  }
  return { canStart: true, code: 'READY', reason: '' }
}

export function canStartMaintenanceRequest(request) {
  return getMaintenanceStartEligibility(request).canStart
}

export function canReportMaintenanceCompletion(request) {
  return Boolean(request && request.status === 'in_progress')
}

export function canVerifyCloseMaintenanceRequest(request) {
  return Boolean(request && request.status === 'awaiting_verification')
}

export function canCancelMaintenanceRequest(request) {
  return Boolean(request && isOpenMaintenanceStatus(request.status))
}

export function getMaintenancePriorityColor(priority) {
  switch (String(priority || '').toLowerCase()) {
    case 'urgent':
      return 'error'
    case 'high':
      return 'warning'
    case 'normal':
      return 'info'
    default:
      return 'secondary'
  }
}

export function formatMaintenanceLocation(request) {
  if (!request || typeof request !== 'object') {
    return { label: '—', sublabel: '' }
  }

  if (request.location_type === 'guest_room') {
    const label = request.room?.room_number
      ? `Room ${request.room.room_number}`
      : request.room_id
        ? `Room #${request.room_id}`
        : 'Guest Room'
    const parts = []
    if (request.room?.room_type?.name) parts.push(request.room.room_type.name)
    if (request.room?.status) {
      parts.push(
        String(request.room.status)
          .replace(/_/g, ' ')
          .replace(/\b\w/g, (c) => c.toUpperCase())
      )
    }
    return {
      label,
      sublabel: parts.length > 0 ? parts.join(' · ') : 'Guest Room',
    }
  }

  return {
    label: request.common_location || 'Common Area',
    sublabel: request.location_type_label || 'Common Area',
  }
}

function createDefaultFilters() {
  return {
    search: '',
    status: 'all',
    priority: 'all',
    category: 'all',
    location_type: 'all',
    room_id: null,
    assigned_staff_id: 'all', // 'all' | 'unassigned' | positive staff ID
    room_out_of_service: 'all', // 'all' | true | false
    reported_from: '',
    reported_to: '',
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
 * Normalize backend-provided maintenance summary strictly from API response.
 * Returns null if the backend omitted summary so KPI values are never fabricated.
 */
function normalizeMaintenanceSummary(incoming) {
  if (!incoming || typeof incoming !== 'object') {
    return null
  }

  return {
    total: Number(incoming.total) || 0,
    pending: Number(incoming.pending) || 0,
    in_progress: Number(incoming.in_progress) || 0,
    awaiting_verification: Number(incoming.awaiting_verification) || 0,
    completed: Number(incoming.completed) || 0,
    cancelled: Number(incoming.cancelled) || 0,
    unassigned_open: Number(incoming.unassigned_open) || 0,
    urgent_open: Number(incoming.urgent_open) || 0,
    out_of_service_open: Number(incoming.out_of_service_open) || 0,
  }
}

// Shared reactive maintenance queue state
const requests = ref([])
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

function resetMaintenanceSessionState() {
  latestListRequestId++
  latestDetailRequestId++
  lastListParams = {}
  requests.value = []
  meta.value = createDefaultMeta()
  summary.value = null
  filters.value = createDefaultFilters()
  isLoading.value = false
  isLoadingDetails.value = false
  isSubmitting.value = false
  loadError.value = ''
}

registerSessionCleanup('maintenance', resetMaintenanceSessionState)

function buildParamsFromFilters(overrides = {}) {
  const f = filters.value
  const params = {}

  const trimmedSearch = String(f.search || '').trim()
  if (trimmedSearch) params.search = trimmedSearch
  if (f.status && f.status !== 'all') params.status = f.status
  if (f.priority && f.priority !== 'all') params.priority = f.priority
  if (f.category && f.category !== 'all') params.category = f.category
  if (f.location_type && f.location_type !== 'all') params.location_type = f.location_type
  if (f.room_id) params.room_id = Number(f.room_id)
  if (f.assigned_staff_id === 'unassigned') {
    params.assigned_staff_id = 'unassigned'
  } else if (f.assigned_staff_id && f.assigned_staff_id !== 'all') {
    params.assigned_staff_id = Number(f.assigned_staff_id)
  }
  if (typeof f.room_out_of_service === 'boolean') {
    params.room_out_of_service = f.room_out_of_service
  }
  if (f.reported_from) params.reported_from = f.reported_from
  if (f.reported_to) params.reported_to = f.reported_to

  return { ...params, ...overrides }
}

export function useMaintenanceApi() {
  async function fetchRequests(params) {
    const resolvedParams = params !== undefined ? { ...params } : buildParamsFromFilters()
    const sessionGen = getSessionGeneration()
    const requestId = ++latestListRequestId
    lastListParams = { ...resolvedParams }
    isLoading.value = true
    loadError.value = ''

    try {
      const response = await apiListMaintenanceRequests(resolvedParams)
      if (requestId !== latestListRequestId || sessionGen !== getSessionGeneration()) return null

      requests.value = Array.isArray(response?.data) ? response.data : []
      meta.value = normalizeMeta(response?.meta)
      summary.value = normalizeMaintenanceSummary(response?.summary)
      return response
    } catch (error) {
      if (requestId !== latestListRequestId || sessionGen !== getSessionGeneration()) return null
      const parsed = parseApiError(error, 'Unable to load maintenance requests.')
      loadError.value = parsed.message
      return null
    } finally {
      if (requestId === latestListRequestId && sessionGen === getSessionGeneration()) {
        isLoading.value = false
      }
    }
  }

  async function refreshRequests() {
    return fetchRequests(lastListParams)
  }

  function resetFilters() {
    filters.value = createDefaultFilters()
  }

  /**
   * Fetch a single maintenance request (including linked post-repair housekeeping tasks)
   * without mutating the main paginated queue state.
   */
  async function fetchRequestDetails(requestId) {
    const sessionGen = getSessionGeneration()
    const token = ++latestDetailRequestId
    isLoadingDetails.value = true

    try {
      const response = await apiGetMaintenanceRequest(requestId)
      if (token !== latestDetailRequestId || sessionGen !== getSessionGeneration()) return null
      return response?.data || null
    } catch (error) {
      if (token !== latestDetailRequestId || sessionGen !== getSessionGeneration()) return null
      throw error
    } finally {
      if (token === latestDetailRequestId && sessionGen === getSessionGeneration()) {
        isLoadingDetails.value = false
      }
    }
  }

  async function createRequest(payload) {
    const sessionGen = getSessionGeneration()
    isSubmitting.value = true
    try {
      return await apiCreateMaintenanceRequest(payload)
    } finally {
      if (sessionGen === getSessionGeneration()) {
        isSubmitting.value = false
      }
    }
  }

  async function assignStaff(requestId, payload) {
    const sessionGen = getSessionGeneration()
    isSubmitting.value = true
    try {
      return await apiAssignMaintenanceStaff(requestId, payload)
    } finally {
      if (sessionGen === getSessionGeneration()) {
        isSubmitting.value = false
      }
    }
  }

  async function startRequest(requestId, payload = {}) {
    const sessionGen = getSessionGeneration()
    isSubmitting.value = true
    try {
      return await apiStartMaintenanceRequest(requestId, payload)
    } finally {
      if (sessionGen === getSessionGeneration()) {
        isSubmitting.value = false
      }
    }
  }

  async function reportCompletion(requestId, payload) {
    const sessionGen = getSessionGeneration()
    isSubmitting.value = true
    try {
      return await apiReportMaintenanceCompletion(requestId, payload)
    } finally {
      if (sessionGen === getSessionGeneration()) {
        isSubmitting.value = false
      }
    }
  }

  async function verifyCloseRequest(requestId, payload = {}) {
    const sessionGen = getSessionGeneration()
    isSubmitting.value = true
    try {
      return await apiVerifyCloseMaintenanceRequest(requestId, payload)
    } finally {
      if (sessionGen === getSessionGeneration()) {
        isSubmitting.value = false
      }
    }
  }

  async function updateRequestStatus(requestId, payload) {
    const sessionGen = getSessionGeneration()
    isSubmitting.value = true
    try {
      return await apiUpdateMaintenanceRequestStatus(requestId, payload)
    } finally {
      if (sessionGen === getSessionGeneration()) {
        isSubmitting.value = false
      }
    }
  }

  async function cancelRequest(requestId, payload = {}) {
    const sessionGen = getSessionGeneration()
    isSubmitting.value = true
    try {
      return await apiCancelMaintenanceRequest(requestId, payload)
    } finally {
      if (sessionGen === getSessionGeneration()) {
        isSubmitting.value = false
      }
    }
  }

  return {
    requests,
    meta,
    summary,
    filters,
    isLoading,
    isLoadingDetails,
    isSubmitting,
    loadError,
    fetchRequests,
    refreshRequests,
    resetFilters,
    buildParamsFromFilters,
    fetchRequestDetails,
    createRequest,
    assignStaff,
    startRequest,
    reportCompletion,
    verifyCloseRequest,
    updateRequestStatus,
    cancelRequest,
  }
}
