import { ref, computed } from 'vue'
import {
  listRooms,
  getRoom as apiGetRoom,
  createRoom as apiCreateRoom,
  updateRoom as apiUpdateRoom,
  updateRoomStatus as apiUpdateRoomStatus,
  listRoomStatusLogs as apiListRoomStatusLogs,
  deleteRoom as apiDeleteRoom,
} from '@/services/roomsService'
import { parseApiError } from '@/services/errorUtils'
import { getSessionGeneration, registerSessionCleanup } from '@/services/sessionState'

export const FLOOR_OPTIONS = [
  { title: '1st Floor', value: 1 },
  { title: '2nd Floor', value: 2 },
  { title: '3rd Floor', value: 3 },
  { title: '4th Floor', value: 4 },
  { title: '5th Floor', value: 5 },
]

export const ROOM_STATUS_OPTIONS = [
  { title: 'Available', value: 'available' },
  { title: 'Occupied', value: 'occupied' },
  { title: 'Cleaning', value: 'cleaning' },
  { title: 'Maintenance', value: 'maintenance' },
  { title: 'Inactive', value: 'inactive' },
]

/**
 * Physical rooms cannot be created directly in 'occupied' status (must go through Check-In).
 */
export const CREATE_ROOM_STATUS_OPTIONS = ROOM_STATUS_OPTIONS.filter(
  (opt) => opt.value !== 'occupied'
)

export function formatFloorLabel(floor) {
  const num = Number(floor)
  if (!Number.isInteger(num)) return String(floor ?? '—')
  if (num === 0) return 'Ground Floor'
  if (num < 0) return `Basement ${Math.abs(num)}`

  const mod100 = num % 100
  if (mod100 >= 11 && mod100 <= 13) return `${num}th Floor`
  switch (num % 10) {
    case 1:
      return `${num}st Floor`
    case 2:
      return `${num}nd Floor`
    case 3:
      return `${num}rd Floor`
    default:
      return `${num}th Floor`
  }
}

export function getRoomStatusLabel(status) {
  const match = ROOM_STATUS_OPTIONS.find((opt) => opt.value === status)
  return match ? match.title : String(status || '')
}

/**
 * Compute valid manual status transitions matching backend RoomStatusService rules (D4, D5-D6, D10).
 * Backend always enforces these rules authoritatively; this keeps the UI aligned and informative.
 */
export function getAllowedManualTargetStatuses(
  currentStatus,
  { canManageRooms = false, canConfirmReadiness = false, canVerifyMaintenance = false } = {}
) {
  // Occupied rooms can only change status through guest Check-Out
  if (currentStatus === 'occupied') {
    return []
  }

  // Reactivating an inactive room requires rooms.manage
  if (currentStatus === 'inactive' && !canManageRooms) {
    return []
  }

  const candidates = []

  for (const option of CREATE_ROOM_STATUS_OPTIONS) {
    const target = option.value
    if (target === currentStatus) continue

    // Deactivating requires rooms.manage
    if (target === 'inactive' && !canManageRooms) continue

    // D5-D6: cleaning -> available requires housekeeping.confirm_readiness and explicit reason
    if (currentStatus === 'cleaning' && target === 'available') {
      if (!canConfirmReadiness) continue
      candidates.push({
        ...option,
        requiresReason: true,
        reasonPlaceholder: 'Confirm cleaning inspection and room readiness...',
      })
      continue
    }

    // D10: maintenance -> available (minor repair) requires maintenance.verify_close and explicit reason
    if (currentStatus === 'maintenance' && target === 'available') {
      if (!canVerifyMaintenance) continue
      candidates.push({
        ...option,
        requiresReason: true,
        reasonPlaceholder: 'Confirm minor repair completed with no post-repair cleaning required...',
      })
      continue
    }

    candidates.push({
      ...option,
      requiresReason: false,
      reasonPlaceholder: 'Optional reason for status change (recorded in room status log)...',
    })
  }

  return candidates
}

function createDefaultSummary() {
  return {
    total: 0,
    available: 0,
    occupied: 0,
    cleaning: 0,
    maintenance: 0,
    inactive: 0,
  }
}

function createDefaultMeta() {
  return {
    current_page: 1,
    last_page: 1,
    per_page: 10,
    total: 0,
    from: 0,
    to: 0,
  }
}

const rooms = ref([])
const summary = ref(createDefaultSummary())
const meta = ref(createDefaultMeta())
const isLoading = ref(false)
const isSubmitting = ref(false)
const loadError = ref('')

let latestListRequestId = 0

function resetRoomsSessionState() {
  latestListRequestId++
  rooms.value = []
  summary.value = createDefaultSummary()
  meta.value = createDefaultMeta()
  isLoading.value = false
  isSubmitting.value = false
  loadError.value = ''
}

registerSessionCleanup('rooms', resetRoomsSessionState)

function applySummary(incoming) {
  if (!incoming || typeof incoming !== 'object') return
  summary.value = {
    total: Number(incoming.total) || 0,
    available: Number(incoming.available) || 0,
    occupied: Number(incoming.occupied) || 0,
    cleaning: Number(incoming.cleaning) || 0,
    maintenance: Number(incoming.maintenance) || 0,
    inactive: Number(incoming.inactive) || 0,
  }
}

function applyMeta(incoming) {
  if (!incoming || typeof incoming !== 'object') return
  meta.value = {
    current_page: Number(incoming.current_page) || 1,
    last_page: Math.max(1, Number(incoming.last_page) || 1),
    per_page: Number(incoming.per_page) || 10,
    total: Number(incoming.total) || 0,
    from: Number(incoming.from) || 0,
    to: Number(incoming.to) || 0,
  }
}

export function useRoomsApi() {
  // Global summary KPI cards derived strictly from backend summary counts (never current page length)
  const roomsSummaryStats = computed(() => [
    {
      id: 'summary-total-rooms',
      title: 'Total Rooms',
      value: String(summary.value.total),
      icon: 'mdi-door-closed',
      iconBg: 'rgba(20, 34, 71, 0.1)',
      iconColor: '#142247',
      darkIconBg: 'rgba(229, 180, 92, 0.12)',
      darkIconColor: '#E5B45C',
    },
    {
      id: 'summary-available-rooms',
      title: 'Available Rooms',
      value: String(summary.value.available),
      icon: 'mdi-bed-outline',
      iconBg: 'rgba(46, 125, 50, 0.12)',
      iconColor: '#2E7D32',
      darkIconBg: 'rgba(92, 193, 138, 0.12)',
      darkIconColor: '#5CC18A',
    },
    {
      id: 'summary-occupied-rooms',
      title: 'Occupied Rooms',
      value: String(summary.value.occupied),
      icon: 'mdi-account-key-outline',
      iconBg: 'rgba(43, 108, 176, 0.12)',
      iconColor: '#2B6CB0',
      darkIconBg: 'rgba(108, 166, 223, 0.12)',
      darkIconColor: '#6CA6DF',
    },
    {
      id: 'summary-maintenance-rooms',
      title: 'Maintenance',
      value: String(summary.value.maintenance),
      icon: 'mdi-tools',
      iconBg: 'rgba(217, 119, 6, 0.13)',
      iconColor: '#D97706',
      darkIconBg: 'rgba(229, 168, 84, 0.12)',
      darkIconColor: '#E5A854',
    },
  ])

  async function fetchRooms(params = {}) {
    const sessionGen = getSessionGeneration()
    const requestId = ++latestListRequestId
    isLoading.value = true
    loadError.value = ''

    try {
      const response = await listRooms(params)
      if (requestId !== latestListRequestId || sessionGen !== getSessionGeneration()) return null

      rooms.value = Array.isArray(response?.data) ? response.data : []
      applyMeta(response?.meta)
      applySummary(response?.summary)
      return response
    } catch (error) {
      if (requestId !== latestListRequestId || sessionGen !== getSessionGeneration()) return null
      const parsed = parseApiError(error, 'Unable to load physical rooms.')
      loadError.value = parsed.message
      return null
    } finally {
      if (requestId === latestListRequestId && sessionGen === getSessionGeneration()) {
        isLoading.value = false
      }
    }
  }

  async function fetchRoomDetails(id) {
    const response = await apiGetRoom(id)
    return response?.data || null
  }

  async function fetchRoomStatusLogs(id, params = {}) {
    return apiListRoomStatusLogs(id, params)
  }

  async function createRoom(payload) {
    const sessionGen = getSessionGeneration()
    isSubmitting.value = true
    try {
      return await apiCreateRoom(payload)
    } finally {
      if (sessionGen === getSessionGeneration()) {
        isSubmitting.value = false
      }
    }
  }

  async function updateRoom(id, payload) {
    const sessionGen = getSessionGeneration()
    isSubmitting.value = true
    try {
      return await apiUpdateRoom(id, payload)
    } finally {
      if (sessionGen === getSessionGeneration()) {
        isSubmitting.value = false
      }
    }
  }

  async function updateRoomStatus(id, payload) {
    const sessionGen = getSessionGeneration()
    isSubmitting.value = true
    try {
      return await apiUpdateRoomStatus(id, payload)
    } finally {
      if (sessionGen === getSessionGeneration()) {
        isSubmitting.value = false
      }
    }
  }

  async function deleteRoom(id) {
    const sessionGen = getSessionGeneration()
    isSubmitting.value = true
    try {
      return await apiDeleteRoom(id)
    } finally {
      if (sessionGen === getSessionGeneration()) {
        isSubmitting.value = false
      }
    }
  }

  return {
    rooms,
    summary,
    meta,
    roomsSummaryStats,
    isLoading,
    isSubmitting,
    loadError,
    fetchRooms,
    fetchRoomDetails,
    fetchRoomStatusLogs,
    createRoom,
    updateRoom,
    updateRoomStatus,
    deleteRoom,
  }
}
