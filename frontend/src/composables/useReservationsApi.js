import { ref, computed } from 'vue'
import {
  listReservations,
  getReservation as apiGetReservation,
  searchAvailability as apiSearchAvailability,
  createReservation as apiCreateReservation,
  updateReservation as apiUpdateReservation,
  cancelReservation as apiCancelReservation,
} from '@/services/reservationsService'
import { parseApiError } from '@/services/errorUtils'
import { getSessionGeneration, registerSessionCleanup } from '@/services/sessionState'

export const RESERVATION_STATUS_OPTIONS = [
  { title: 'Pending', value: 'pending' },
  { title: 'Confirmed', value: 'confirmed' },
  { title: 'Checked In', value: 'checked_in' },
  { title: 'Checked Out', value: 'checked_out' },
  { title: 'Cancelled', value: 'cancelled' },
  { title: 'No Show', value: 'no_show' },
]

/**
 * Only `pending` and `confirmed` are valid on POST/PATCH /api/reservations.
 * Check-in, Check-out, and Cancellation are governed by dedicated workflow endpoints.
 */
export const EDITABLE_RESERVATION_STATUS_OPTIONS = [
  { title: 'Confirmed', value: 'confirmed' },
  { title: 'Pending', value: 'pending' },
]

export const PAYMENT_STATUS_OPTIONS = [
  { title: 'Unpaid', value: 'unpaid' },
  { title: 'Partial', value: 'partial' },
  { title: 'Paid', value: 'paid' },
  { title: 'Refunded', value: 'refunded' },
]

export const PAYMENT_METHOD_OPTIONS = [
  { title: 'Cash', value: 'cash' },
  { title: 'Card', value: 'card' },
  { title: 'Online', value: 'online' },
]

/**
 * Return today's calendar date as YYYY-MM-DD in local time (no UTC day-shift).
 */
export function getTodayIsoDate() {
  const now = new Date()
  const y = now.getFullYear()
  const m = String(now.getMonth() + 1).padStart(2, '0')
  const d = String(now.getDate()).padStart(2, '0')
  return `${y}-${m}-${d}`
}

/**
 * Add whole days to a YYYY-MM-DD date string without timezone drift.
 */
export function addDaysToIsoDate(isoDate, days = 1) {
  const parts = String(isoDate || '').slice(0, 10).split('-')
  if (parts.length !== 3) return getTodayIsoDate()
  const dt = new Date(Number(parts[0]), Number(parts[1]) - 1, Number(parts[2]) + Number(days || 0))
  if (Number.isNaN(dt.getTime())) return getTodayIsoDate()
  const y = dt.getFullYear()
  const m = String(dt.getMonth() + 1).padStart(2, '0')
  const d = String(dt.getDate()).padStart(2, '0')
  return `${y}-${m}-${d}`
}

export function calculateStayNights(checkInIso, checkOutIso) {
  if (!checkInIso || !checkOutIso) return 0
  const inParts = String(checkInIso).slice(0, 10).split('-').map(Number)
  const outParts = String(checkOutIso).slice(0, 10).split('-').map(Number)
  if (inParts.length !== 3 || outParts.length !== 3) return 0

  const startUtc = Date.UTC(inParts[0], inParts[1] - 1, inParts[2])
  const endUtc = Date.UTC(outParts[0], outParts[1] - 1, outParts[2])
  if (Number.isNaN(startUtc) || Number.isNaN(endUtc)) return 0

  const diffDays = Math.round((endUtc - startUtc) / (1000 * 60 * 60 * 24))
  return diffDays > 0 ? diffDays : 0
}

export function formatStayDate(isoDate) {
  if (!isoDate) return '—'
  const parts = String(isoDate).slice(0, 10).split('-')
  if (parts.length !== 3) return String(isoDate)
  const dt = new Date(Number(parts[0]), Number(parts[1]) - 1, Number(parts[2]))
  if (Number.isNaN(dt.getTime())) return String(isoDate)
  return dt.toLocaleDateString('en-US', {
    month: 'short',
    day: 'numeric',
    year: 'numeric',
  })
}

export function formatReservationCurrency(amount) {
  const num = Number(amount) || 0
  return `₱${num.toLocaleString('en-PH', {
    minimumFractionDigits: Number.isInteger(num) ? 0 : 2,
    maximumFractionDigits: 2,
  })}`
}

export function canEditReservation(reservation) {
  if (!reservation?.status) return false
  return !['cancelled', 'checked_out', 'no_show'].includes(reservation.status)
}

export function canCancelReservation(reservation) {
  if (!reservation?.status) return false
  return !['checked_in', 'checked_out', 'cancelled'].includes(reservation.status)
}

export function canConfirmReservation(reservation) {
  return reservation?.status === 'pending'
}

function createDefaultSummary() {
  return {
    total: 0,
    pending: 0,
    confirmed: 0,
    checked_in: 0,
    checked_out: 0,
    cancelled: 0,
    no_show: 0,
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

const reservations = ref([])
const summary = ref(createDefaultSummary())
const meta = ref(createDefaultMeta())
const availability = ref(null)
const isLoading = ref(false)
const isLoadingAvailability = ref(false)
const isSubmitting = ref(false)
const loadError = ref('')
const availabilityError = ref('')

let latestListRequestId = 0
let latestAvailabilityRequestId = 0
let lastListParams = {}

function resetReservationsSessionState() {
  latestListRequestId++
  latestAvailabilityRequestId++
  lastListParams = {}
  reservations.value = []
  summary.value = createDefaultSummary()
  meta.value = createDefaultMeta()
  availability.value = null
  isLoading.value = false
  isLoadingAvailability.value = false
  isSubmitting.value = false
  loadError.value = ''
  availabilityError.value = ''
}

registerSessionCleanup('reservations', resetReservationsSessionState)

function applySummary(incoming) {
  if (!incoming || typeof incoming !== 'object') return
  summary.value = {
    total: Number(incoming.total) || 0,
    pending: Number(incoming.pending) || 0,
    confirmed: Number(incoming.confirmed) || 0,
    checked_in: Number(incoming.checked_in) || 0,
    checked_out: Number(incoming.checked_out) || 0,
    cancelled: Number(incoming.cancelled) || 0,
    no_show: Number(incoming.no_show) || 0,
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

export function useReservationsApi() {
  // Global KPI cards derived strictly from backend Phase 3C.1 summary metadata
  const reservationSummaryStats = computed(() => [
    {
      id: 'summary-total-reservations',
      title: 'Total Reservations',
      value: String(summary.value.total),
      icon: 'mdi-calendar-multiple',
      iconBg: 'rgba(20, 34, 71, 0.1)',
      iconColor: '#142247',
      darkIconBg: 'rgba(239, 191, 4, 0.14)',
      darkIconColor: '#EFBF04',
    },
    {
      id: 'summary-confirmed',
      title: 'Confirmed',
      value: String(summary.value.confirmed),
      icon: 'mdi-calendar-check-outline',
      iconBg: 'rgba(46, 125, 50, 0.12)',
      iconColor: '#2E7D32',
      darkIconBg: 'rgba(72, 187, 120, 0.15)',
      darkIconColor: '#48BB78',
    },
    {
      id: 'summary-checked-in',
      title: 'Checked In',
      value: String(summary.value.checked_in),
      icon: 'mdi-key-variant',
      iconBg: 'rgba(43, 108, 176, 0.12)',
      iconColor: '#2B6CB0',
      darkIconBg: 'rgba(99, 179, 237, 0.15)',
      darkIconColor: '#63B3ED',
    },
    {
      id: 'summary-checked-out',
      title: 'Checked Out',
      value: String(summary.value.checked_out),
      icon: 'mdi-logout-variant',
      iconBg: 'rgba(239, 191, 4, 0.15)',
      iconColor: '#D9AD04',
      darkIconBg: 'rgba(239, 191, 4, 0.16)',
      darkIconColor: '#EFBF04',
    },
  ])

  async function fetchReservations(params = {}) {
    const sessionGen = getSessionGeneration()
    const requestId = ++latestListRequestId
    lastListParams = { ...params }
    isLoading.value = true
    loadError.value = ''

    try {
      const response = await listReservations(params)
      if (requestId !== latestListRequestId || sessionGen !== getSessionGeneration()) return null

      reservations.value = Array.isArray(response?.data) ? response.data : []
      applyMeta(response?.meta)
      applySummary(response?.summary)
      return response
    } catch (error) {
      if (requestId !== latestListRequestId || sessionGen !== getSessionGeneration()) return null
      const parsed = parseApiError(error, 'Unable to load reservations.')
      loadError.value = parsed.message
      return null
    } finally {
      if (requestId === latestListRequestId && sessionGen === getSessionGeneration()) {
        isLoading.value = false
      }
    }
  }

  async function refreshReservations() {
    return fetchReservations(lastListParams)
  }

  /**
   * Fetch reservations belonging to a specific guest without overwriting
   * the main ReservationsPage list, meta, or summary state.
   */
  async function fetchGuestReservations(primaryGuestId, params = {}) {
    const response = await listReservations({
      primary_guest_id: Number(primaryGuestId),
      per_page: 50,
      page: 1,
      ...params,
    })
    return Array.isArray(response?.data) ? response.data : []
  }

  async function fetchReservationDetails(id) {
    const response = await apiGetReservation(id)
    return response?.data || null
  }

  async function fetchAvailability(params = {}) {
    const sessionGen = getSessionGeneration()
    const requestId = ++latestAvailabilityRequestId
    isLoadingAvailability.value = true
    availabilityError.value = ''

    try {
      const response = await apiSearchAvailability(params)
      if (requestId !== latestAvailabilityRequestId || sessionGen !== getSessionGeneration()) {
        return null
      }

      availability.value = response?.data || null
      return availability.value
    } catch (error) {
      if (requestId !== latestAvailabilityRequestId || sessionGen !== getSessionGeneration()) {
        return null
      }
      const parsed = parseApiError(error, 'Unable to check room availability.')
      availabilityError.value = parsed.message
      availability.value = null
      return null
    } finally {
      if (requestId === latestAvailabilityRequestId && sessionGen === getSessionGeneration()) {
        isLoadingAvailability.value = false
      }
    }
  }

  function resetAvailability() {
    latestAvailabilityRequestId++
    availability.value = null
    availabilityError.value = ''
    isLoadingAvailability.value = false
  }

  async function createReservation(payload) {
    const sessionGen = getSessionGeneration()
    isSubmitting.value = true
    try {
      return await apiCreateReservation(payload)
    } finally {
      if (sessionGen === getSessionGeneration()) {
        isSubmitting.value = false
      }
    }
  }

  async function updateReservation(id, payload) {
    const sessionGen = getSessionGeneration()
    isSubmitting.value = true
    try {
      return await apiUpdateReservation(id, payload)
    } finally {
      if (sessionGen === getSessionGeneration()) {
        isSubmitting.value = false
      }
    }
  }

  async function cancelReservation(id, cancellationReason = null) {
    const sessionGen = getSessionGeneration()
    isSubmitting.value = true
    try {
      return await apiCancelReservation(id, cancellationReason)
    } finally {
      if (sessionGen === getSessionGeneration()) {
        isSubmitting.value = false
      }
    }
  }

  return {
    reservations,
    summary,
    meta,
    availability,
    reservationSummaryStats,
    isLoading,
    isLoadingAvailability,
    isSubmitting,
    loadError,
    availabilityError,
    fetchReservations,
    refreshReservations,
    fetchGuestReservations,
    fetchReservationDetails,
    fetchAvailability,
    resetAvailability,
    createReservation,
    updateReservation,
    cancelReservation,
    getTodayIsoDate,
    addDaysToIsoDate,
    calculateStayNights,
    formatStayDate,
    formatReservationCurrency,
    canEditReservation,
    canCancelReservation,
    canConfirmReservation,
  }
}
