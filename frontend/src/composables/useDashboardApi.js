import { ref } from 'vue'
import {
  getDashboard as apiGetDashboard,
  DASHBOARD_PERIODS,
  DASHBOARD_PERIOD_OPTIONS,
  isValidDashboardPeriod,
} from '@/services/dashboardService'
import { parseApiError } from '@/services/errorUtils'
import { getSessionGeneration, registerSessionCleanup } from '@/services/sessionState'

export { DASHBOARD_PERIODS, DASHBOARD_PERIOD_OPTIONS, isValidDashboardPeriod }

function isCanceledRequest(error) {
  return (
    error?.code === 'ERR_CANCELED' ||
    error?.name === 'CanceledError' ||
    error?.name === 'AbortError'
  )
}

function toNullableNumber(value) {
  if (value === null || value === undefined || value === '') return null
  const num = Number(value)
  return Number.isFinite(num) ? num : null
}

/**
 * Normalize backend KPI payload strictly without inventing values when missing.
 */
function normalizeDashboardKpis(incoming) {
  if (!incoming || typeof incoming !== 'object') {
    return null
  }

  const rawDeltas = incoming.deltas && typeof incoming.deltas === 'object' ? incoming.deltas : {}

  return {
    total_rooms: toNullableNumber(incoming.total_rooms),
    operational_rooms: toNullableNumber(incoming.operational_rooms),
    total_reservations: toNullableNumber(incoming.total_reservations),
    total_guests: toNullableNumber(incoming.total_guests),
    total_revenue: toNullableNumber(incoming.total_revenue),
    deltas: {
      rooms: toNullableNumber(rawDeltas.rooms),
      reservations: toNullableNumber(rawDeltas.reservations),
      guests: toNullableNumber(rawDeltas.guests),
      revenue: toNullableNumber(rawDeltas.revenue),
    },
  }
}

/**
 * Normalize backend reservation overview series while preserving server-supplied buckets and ranges.
 */
function normalizeReservationOverview(incoming) {
  if (!incoming || typeof incoming !== 'object') {
    return null
  }

  return {
    period: incoming.period || null,
    timezone: incoming.timezone || 'Asia/Manila',
    current_legend: incoming.current_legend || '',
    previous_legend: incoming.previous_legend || '',
    labels: Array.isArray(incoming.labels) ? incoming.labels : [],
    current: Array.isArray(incoming.current)
      ? incoming.current.map((v) => Number(v) || 0)
      : [],
    previous: Array.isArray(incoming.previous)
      ? incoming.previous.map((v) => Number(v) || 0)
      : [],
    current_total: toNullableNumber(incoming.current_total),
    previous_total: toNullableNumber(incoming.previous_total),
    delta_percent: toNullableNumber(incoming.delta_percent),
    current_range:
      incoming.current_range && typeof incoming.current_range === 'object'
        ? {
            start: incoming.current_range.start || null,
            end: incoming.current_range.end || null,
          }
        : null,
    previous_range:
      incoming.previous_range && typeof incoming.previous_range === 'object'
        ? {
            start: incoming.previous_range.start || null,
            end: incoming.previous_range.end || null,
          }
        : null,
  }
}

/**
 * Normalize operational room availability counts without fabricating values when omitted.
 */
function normalizeRoomAvailability(incoming) {
  if (!incoming || typeof incoming !== 'object') {
    return null
  }

  return {
    available: toNullableNumber(incoming.available),
    occupied: toNullableNumber(incoming.occupied),
    cleaning: toNullableNumber(incoming.cleaning),
    maintenance: toNullableNumber(incoming.maintenance),
    inactive: toNullableNumber(incoming.inactive),
    total: toNullableNumber(incoming.total),
    operational_total: toNullableNumber(incoming.operational_total),
    available_percentage: toNullableNumber(incoming.available_percentage),
  }
}

// Shared reactive dashboard state
const period = ref('week')
const kpis = ref(null)
const reservationOverview = ref(null)
const roomAvailability = ref(null)
const recentReservations = ref([])
const isLoading = ref(false)
const loadError = ref('')
const parsedError = ref(null)

let latestRequestId = 0
let activeAbortController = null

function resetDashboardSessionState() {
  latestRequestId++
  if (activeAbortController) {
    activeAbortController.abort()
    activeAbortController = null
  }
  period.value = 'week'
  kpis.value = null
  reservationOverview.value = null
  roomAvailability.value = null
  recentReservations.value = []
  isLoading.value = false
  loadError.value = ''
  parsedError.value = null
}

registerSessionCleanup('dashboard', resetDashboardSessionState)

export function useDashboardApi() {
  function cancelPendingRequest() {
    latestRequestId++
    if (activeAbortController) {
      activeAbortController.abort()
      activeAbortController = null
    }
    isLoading.value = false
  }

  async function fetchDashboard(nextPeriod) {
    const requestedPeriod =
      nextPeriod !== undefined && nextPeriod !== null && String(nextPeriod).trim() !== ''
        ? String(nextPeriod).trim().toLowerCase()
        : period.value

    if (isValidDashboardPeriod(requestedPeriod)) {
      period.value = requestedPeriod
    }

    if (activeAbortController) {
      activeAbortController.abort()
      activeAbortController = null
    }

    const controller = typeof AbortController !== 'undefined' ? new AbortController() : null
    activeAbortController = controller

    const sessionGen = getSessionGeneration()
    const requestId = ++latestRequestId
    isLoading.value = true
    loadError.value = ''
    parsedError.value = null

    try {
      const config = controller ? { signal: controller.signal } : {}
      const response = await apiGetDashboard({ period: requestedPeriod }, config)
      if (requestId !== latestRequestId || sessionGen !== getSessionGeneration()) return null

      kpis.value = normalizeDashboardKpis(response?.kpis)
      reservationOverview.value = normalizeReservationOverview(response?.reservation_overview)
      roomAvailability.value = normalizeRoomAvailability(response?.room_availability)
      recentReservations.value = Array.isArray(response?.recent_reservations)
        ? response.recent_reservations
        : []

      return response
    } catch (error) {
      if (
        requestId !== latestRequestId ||
        sessionGen !== getSessionGeneration() ||
        isCanceledRequest(error)
      ) {
        return null
      }
      const parsed = parseApiError(error, 'Unable to load dashboard overview.')
      loadError.value = parsed.message
      parsedError.value = parsed
      return null
    } finally {
      if (requestId === latestRequestId && sessionGen === getSessionGeneration()) {
        isLoading.value = false
        activeAbortController = null
      }
    }
  }

  async function setPeriod(nextPeriod) {
    if (!isValidDashboardPeriod(nextPeriod)) {
      throw new Error(
        `Unsupported dashboard period: "${String(nextPeriod ?? '')}". Expected one of: ${DASHBOARD_PERIODS.join(', ')}.`
      )
    }
    period.value = nextPeriod.trim().toLowerCase()
    return fetchDashboard(period.value)
  }

  async function refreshDashboard() {
    return fetchDashboard(period.value)
  }

  return {
    period,
    kpis,
    reservationOverview,
    roomAvailability,
    recentReservations,
    isLoading,
    loadError,
    parsedError,
    fetchDashboard,
    setPeriod,
    refreshDashboard,
    cancelPendingRequest,
  }
}
