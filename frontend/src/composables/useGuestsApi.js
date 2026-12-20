import { ref, computed } from 'vue'
import {
  listGuests,
  getGuest as apiGetGuest,
  createGuest as apiCreateGuest,
  updateGuest as apiUpdateGuest,
  deleteGuest as apiDeleteGuest,
} from '@/services/guestsService'
import { parseApiError } from '@/services/errorUtils'
import { getSessionGeneration, registerSessionCleanup } from '@/services/sessionState'

export const GUEST_CATEGORY_OPTIONS = [
  { title: 'All', value: 'all' },
  { title: 'Currently Staying', value: 'staying' },
  { title: 'Returning Guests', value: 'returning' },
  { title: 'New This Month', value: 'new' },
]

export const GUEST_ID_TYPE_SUGGESTIONS = [
  'Passport',
  "Driver's License",
  'National ID (PhilSys)',
  'SSS / UMID',
  'PRC ID',
  'Voter ID',
  'Other',
]

/**
 * Format an ISO YYYY-MM-DD date string for display without UTC day-shift issues.
 */
export function formatGuestDisplayDate(isoDate) {
  if (!isoDate) return 'No stays yet'
  const parts = String(isoDate).slice(0, 10).split('-')
  if (parts.length !== 3) return String(isoDate)

  const year = Number(parts[0])
  const month = Number(parts[1])
  const day = Number(parts[2])
  if (!year || !month || !day) return String(isoDate)

  const dt = new Date(year, month - 1, day)
  if (Number.isNaN(dt.getTime())) return String(isoDate)

  return dt.toLocaleDateString('en-US', {
    month: 'short',
    day: 'numeric',
    year: 'numeric',
  })
}

function createDefaultSummary() {
  return {
    total: 0,
    new_this_month: 0,
    currently_staying: 0,
    returning: 0,
    with_email: 0,
    without_email: 0,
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

const guests = ref([])
const guestOptions = ref([])
const summary = ref(createDefaultSummary())
const meta = ref(createDefaultMeta())
const isLoading = ref(false)
const isLoadingOptions = ref(false)
const isSubmitting = ref(false)
const loadError = ref('')

let latestListRequestId = 0
let latestOptionsRequestId = 0
let lastListParams = {}

function resetGuestsSessionState() {
  latestListRequestId++
  latestOptionsRequestId++
  lastListParams = {}
  guests.value = []
  guestOptions.value = []
  summary.value = createDefaultSummary()
  meta.value = createDefaultMeta()
  isLoading.value = false
  isLoadingOptions.value = false
  isSubmitting.value = false
  loadError.value = ''
}

registerSessionCleanup('guests', resetGuestsSessionState)

function applySummary(incoming) {
  if (!incoming || typeof incoming !== 'object') return
  summary.value = {
    total: Number(incoming.total) || 0,
    new_this_month: Number(incoming.new_this_month) || 0,
    currently_staying: Number(incoming.currently_staying) || 0,
    returning: Number(incoming.returning) || 0,
    with_email: Number(incoming.with_email) || 0,
    without_email: Number(incoming.without_email) || 0,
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

export function useGuestsApi() {
  // Global summary cards derived strictly from backend Phase 3C.1 summary metadata
  const guestSummaryStats = computed(() => [
    {
      id: 'summary-total-guests',
      title: 'Total Guests',
      value: String(summary.value.total),
      icon: 'mdi-account-group-outline',
      iconBg: 'rgba(20, 34, 71, 0.1)',
      iconColor: '#142247',
      darkIconBg: 'rgba(239, 191, 4, 0.14)',
      darkIconColor: '#EFBF04',
    },
    {
      id: 'summary-new-guests',
      title: 'New Guests This Month',
      value: String(summary.value.new_this_month),
      icon: 'mdi-account-plus-outline',
      iconBg: 'rgba(46, 125, 50, 0.12)',
      iconColor: '#2E7D32',
      darkIconBg: 'rgba(72, 187, 120, 0.15)',
      darkIconColor: '#48BB78',
    },
    {
      id: 'summary-currently-staying',
      title: 'Currently Staying',
      value: String(summary.value.currently_staying),
      icon: 'mdi-bed-outline',
      iconBg: 'rgba(43, 108, 176, 0.12)',
      iconColor: '#2B6CB0',
      darkIconBg: 'rgba(99, 179, 237, 0.15)',
      darkIconColor: '#63B3ED',
    },
    {
      id: 'summary-returning-guests',
      title: 'Returning Guests',
      value: String(summary.value.returning),
      icon: 'mdi-account-star-outline',
      iconBg: 'rgba(239, 191, 4, 0.15)',
      iconColor: '#D9AD04',
      darkIconBg: 'rgba(239, 191, 4, 0.16)',
      darkIconColor: '#EFBF04',
    },
  ])

  async function fetchGuests(params = {}) {
    const sessionGen = getSessionGeneration()
    const requestId = ++latestListRequestId
    lastListParams = { ...params }
    isLoading.value = true
    loadError.value = ''

    try {
      const response = await listGuests(params)
      if (requestId !== latestListRequestId || sessionGen !== getSessionGeneration()) return null

      guests.value = Array.isArray(response?.data) ? response.data : []
      applyMeta(response?.meta)
      applySummary(response?.summary)
      return response
    } catch (error) {
      if (requestId !== latestListRequestId || sessionGen !== getSessionGeneration()) return null
      const parsed = parseApiError(error, 'Unable to load guest directory.')
      loadError.value = parsed.message
      return null
    } finally {
      if (requestId === latestListRequestId && sessionGen === getSessionGeneration()) {
        isLoading.value = false
      }
    }
  }

  async function refreshGuests() {
    return fetchGuests(lastListParams)
  }

  /**
   * Fetch guest options (up to 100) for Reservation guest autocomplete without
   * mutating the paginated GuestsPage table state.
   */
  async function fetchGuestOptions(search = '') {
    const sessionGen = getSessionGeneration()
    const requestId = ++latestOptionsRequestId
    isLoadingOptions.value = true

    try {
      const trimmed = String(search ?? '').trim()
      const response = await listGuests({
        per_page: 100,
        page: 1,
        ...(trimmed ? { search: trimmed } : {}),
      })
      if (requestId !== latestOptionsRequestId || sessionGen !== getSessionGeneration()) {
        return guestOptions.value
      }

      guestOptions.value = Array.isArray(response?.data) ? response.data : []
      return guestOptions.value
    } catch {
      return guestOptions.value
    } finally {
      if (requestId === latestOptionsRequestId && sessionGen === getSessionGeneration()) {
        isLoadingOptions.value = false
      }
    }
  }

  async function fetchGuestDetails(id) {
    const response = await apiGetGuest(id)
    return response?.data || null
  }

  async function createGuest(payload) {
    const sessionGen = getSessionGeneration()
    isSubmitting.value = true
    try {
      return await apiCreateGuest(payload)
    } finally {
      if (sessionGen === getSessionGeneration()) {
        isSubmitting.value = false
      }
    }
  }

  async function updateGuest(id, payload) {
    const sessionGen = getSessionGeneration()
    isSubmitting.value = true
    try {
      return await apiUpdateGuest(id, payload)
    } finally {
      if (sessionGen === getSessionGeneration()) {
        isSubmitting.value = false
      }
    }
  }

  async function deleteGuest(id) {
    const sessionGen = getSessionGeneration()
    isSubmitting.value = true
    try {
      return await apiDeleteGuest(id)
    } finally {
      if (sessionGen === getSessionGeneration()) {
        isSubmitting.value = false
      }
    }
  }

  return {
    guests,
    guestOptions,
    summary,
    meta,
    guestSummaryStats,
    isLoading,
    isLoadingOptions,
    isSubmitting,
    loadError,
    fetchGuests,
    refreshGuests,
    fetchGuestOptions,
    fetchGuestDetails,
    createGuest,
    updateGuest,
    deleteGuest,
    formatGuestDisplayDate,
  }
}
