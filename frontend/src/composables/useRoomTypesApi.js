import { ref, computed } from 'vue'
import {
  listRoomTypes,
  createRoomType as apiCreateRoomType,
  updateRoomType as apiUpdateRoomType,
  deleteRoomType as apiDeleteRoomType,
} from '@/services/roomTypesService'
import { parseApiError } from '@/services/errorUtils'
import { getSessionGeneration, registerSessionCleanup } from '@/services/sessionState'

export const BED_TYPE_SUGGESTIONS = [
  '1 Single Bed',
  '2 Single Beds',
  '1 Queen Bed',
  '2 Queen Beds',
  '1 King Bed',
  '2 King Beds',
  '1 King Bed + Sofa Bed',
]

export const ROOM_TYPE_STATUS_OPTIONS = [
  { title: 'Active', value: 'active' },
  { title: 'Inactive', value: 'inactive' },
]

function createDefaultSummary() {
  return {
    total: 0,
    active: 0,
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

const roomTypes = ref([])
const roomTypeOptions = ref([])
const summary = ref(createDefaultSummary())
const meta = ref(createDefaultMeta())
const isLoading = ref(false)
const isSubmitting = ref(false)
const loadError = ref('')

let latestListRequestId = 0
let latestOptionsRequestId = 0

function resetRoomTypesSessionState() {
  latestListRequestId++
  latestOptionsRequestId++
  roomTypes.value = []
  roomTypeOptions.value = []
  summary.value = createDefaultSummary()
  meta.value = createDefaultMeta()
  isLoading.value = false
  isSubmitting.value = false
  loadError.value = ''
}

registerSessionCleanup('room-types', resetRoomTypesSessionState)

function applySummary(incoming) {
  if (!incoming || typeof incoming !== 'object') return
  summary.value = {
    total: Number(incoming.total) || 0,
    active: Number(incoming.active) || 0,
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

export function formatCurrency(amount) {
  const num = Number(amount) || 0
  return `₱${num.toLocaleString('en-PH', {
    minimumFractionDigits: Number.isInteger(num) ? 0 : 2,
    maximumFractionDigits: 2,
  })}`
}

export function useRoomTypesApi() {
  const activeRoomTypeOptions = computed(() =>
    roomTypeOptions.value.filter((rt) => rt.status === 'active')
  )

  async function fetchRoomTypes(params = {}) {
    const sessionGen = getSessionGeneration()
    const requestId = ++latestListRequestId
    isLoading.value = true
    loadError.value = ''

    try {
      const response = await listRoomTypes(params)
      if (requestId !== latestListRequestId || sessionGen !== getSessionGeneration()) return null

      roomTypes.value = Array.isArray(response?.data) ? response.data : []
      applyMeta(response?.meta)
      applySummary(response?.summary)
      return response
    } catch (error) {
      if (requestId !== latestListRequestId || sessionGen !== getSessionGeneration()) return null
      const parsed = parseApiError(error, 'Unable to load room types.')
      loadError.value = parsed.message
      return null
    } finally {
      if (requestId === latestListRequestId && sessionGen === getSessionGeneration()) {
        isLoading.value = false
      }
    }
  }

  /**
   * Fetch room types catalog (up to 100) for Physical Room filters and form selects.
   */
  async function fetchRoomTypeOptions() {
    const sessionGen = getSessionGeneration()
    const requestId = ++latestOptionsRequestId
    try {
      const response = await listRoomTypes({ per_page: 100, page: 1 })
      if (requestId !== latestOptionsRequestId || sessionGen !== getSessionGeneration()) {
        return roomTypeOptions.value
      }
      roomTypeOptions.value = Array.isArray(response?.data) ? response.data : []
      applySummary(response?.summary)
      return roomTypeOptions.value
    } catch {
      return roomTypeOptions.value
    }
  }

  async function createRoomType(payload) {
    const sessionGen = getSessionGeneration()
    isSubmitting.value = true
    try {
      return await apiCreateRoomType(payload)
    } finally {
      if (sessionGen === getSessionGeneration()) {
        isSubmitting.value = false
      }
    }
  }

  async function updateRoomType(id, payload) {
    const sessionGen = getSessionGeneration()
    isSubmitting.value = true
    try {
      return await apiUpdateRoomType(id, payload)
    } finally {
      if (sessionGen === getSessionGeneration()) {
        isSubmitting.value = false
      }
    }
  }

  async function deleteRoomType(id) {
    const sessionGen = getSessionGeneration()
    isSubmitting.value = true
    try {
      return await apiDeleteRoomType(id)
    } finally {
      if (sessionGen === getSessionGeneration()) {
        isSubmitting.value = false
      }
    }
  }

  return {
    roomTypes,
    roomTypeOptions,
    activeRoomTypeOptions,
    summary,
    meta,
    isLoading,
    isSubmitting,
    loadError,
    fetchRoomTypes,
    fetchRoomTypeOptions,
    createRoomType,
    updateRoomType,
    deleteRoomType,
    formatCurrency,
  }
}
