import { ref } from 'vue'
import {
  listArrivals as apiListArrivals,
  listInHouse as apiListInHouse,
  listDepartures as apiListDepartures,
  assignRooms as apiAssignRooms,
  checkInReservation as apiCheckInReservation,
  checkOutReservation as apiCheckOutReservation,
} from '@/services/frontDeskService'
import { parseApiError } from '@/services/errorUtils'
import { getSessionGeneration, registerSessionCleanup } from '@/services/sessionState'

export const FRONT_DESK_TIMEZONE = 'Asia/Manila'

export const ARRIVAL_STATUS_OPTIONS = [
  { title: 'All Arrivals', value: 'all' },
  { title: 'Confirmed', value: 'confirmed' },
  { title: 'Pending', value: 'pending' },
]

export const DEPARTURE_STATUS_OPTIONS = [
  { title: 'All Departures', value: 'all' },
  { title: 'Checked In', value: 'checked_in' },
  { title: 'Checked Out', value: 'checked_out' },
]

function toSafeNumber(value) {
  const num = Number(value)
  return Number.isFinite(num) ? num : 0
}

/**
 * Return the calendar date (YYYY-MM-DD) in Asia/Manila timezone, matching
 * FrontDeskController and FrontDeskService date-window checks regardless of browser timezone.
 *
 * @param {Date|string|number} [date]
 * @returns {string}
 */
export function getTodayManilaIsoDate(date = new Date()) {
  const target = date instanceof Date ? date : new Date(date)
  if (Number.isNaN(target.getTime())) return ''

  const parts = new Intl.DateTimeFormat('en-US', {
    timeZone: FRONT_DESK_TIMEZONE,
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
  }).formatToParts(target)

  const year = parts.find((p) => p.type === 'year')?.value
  const month = parts.find((p) => p.type === 'month')?.value
  const day = parts.find((p) => p.type === 'day')?.value

  if (!year || !month || !day) return ''
  return `${year}-${month}-${day}`
}

/**
 * Evaluate advisory client-side check-in readiness cues aligned with FrontDeskService::checkIn().
 * This helper does NOT guarantee backend acceptance; the Laravel backend remains the sole
 * authoritative validator (including live room availability, housekeeping/maintenance blocks,
 * physical-room overlaps, permissions, and server Asia/Manila clock).
 *
 * Rules mirrored:
 * - Only `confirmed` reservations can be checked in (never `pending`, even if rooms are assigned).
 * - Must satisfy `check_in_date <= todayManila < check_out_date` in Asia/Manila.
 * - Must have at least one active (non-cancelled) reservation room line, all with `status === 'reserved'`.
 * - All active room lines must have valid, unique physical `room_id` assignments whose loaded
 *   room status (when present) is `'available'` to check in without inline reassignment.
 *
 * @param {Record<string, any>|null|undefined} reservation
 * @param {string} [todayManila]
 */
export function getCheckInEligibility(reservation, todayManila = getTodayManilaIsoDate()) {
  if (!reservation || typeof reservation !== 'object') {
    return {
      isConfirmed: false,
      isWithinDateWindow: false,
      hasActiveRooms: false,
      allActiveLinesReserved: false,
      allRoomsAssigned: false,
      hasDuplicateAssignedRooms: false,
      hasUnavailableAssignedRoom: false,
      canStartCheckInFlow: false,
      canCheckInNow: false,
      code: 'INVALID_RESERVATION',
      reason: 'Reservation record is unavailable.',
    }
  }

  const isConfirmed = reservation.status === 'confirmed'
  const checkInDate = String(reservation.check_in_date || '').slice(0, 10)
  const checkOutDate = String(reservation.check_out_date || '').slice(0, 10)
  const isBeforeCheckIn = Boolean(checkInDate && todayManila && todayManila < checkInDate)
  const isOnOrAfterCheckOut = Boolean(checkOutDate && todayManila && todayManila >= checkOutDate)
  const isWithinDateWindow = Boolean(
    checkInDate && checkOutDate && todayManila && !isBeforeCheckIn && !isOnOrAfterCheckOut
  )

  const activeLines = Array.isArray(reservation.reservation_rooms)
    ? reservation.reservation_rooms.filter((rr) => rr && rr.status !== 'cancelled')
    : []
  const hasActiveRooms = activeLines.length > 0
  const allActiveLinesReserved =
    hasActiveRooms && activeLines.every((rr) => rr.status === 'reserved')

  const assignedRoomIds = []
  let allRoomsAssigned = hasActiveRooms
  let hasUnavailableAssignedRoom = false
  for (const line of activeLines) {
    const roomId = Number(line.room_id)
    if (Number.isInteger(roomId) && roomId > 0) {
      assignedRoomIds.push(roomId)
      const loadedRoomStatus = line.room?.status
      if (loadedRoomStatus && loadedRoomStatus !== 'available') {
        hasUnavailableAssignedRoom = true
      }
    } else {
      allRoomsAssigned = false
    }
  }

  const hasDuplicateAssignedRooms = new Set(assignedRoomIds).size !== assignedRoomIds.length
  const canStartCheckInFlow =
    isConfirmed && isWithinDateWindow && hasActiveRooms && allActiveLinesReserved
  const canCheckInNow =
    canStartCheckInFlow &&
    allRoomsAssigned &&
    !hasDuplicateAssignedRooms &&
    !hasUnavailableAssignedRoom

  let code = 'READY'
  let reason = ''

  if (!isConfirmed) {
    code = reservation.status === 'checked_in' ? 'ALREADY_CHECKED_IN' : 'NOT_CONFIRMED'
    reason =
      reservation.status === 'checked_in'
        ? 'This reservation is already checked in.'
        : 'Only confirmed reservations can be checked in.'
  } else if (isBeforeCheckIn) {
    code = 'EARLY_CHECK_IN'
    reason = `Early check-in is not allowed before ${checkInDate}.`
  } else if (isOnOrAfterCheckOut) {
    code = 'PAST_CHECK_OUT'
    reason = `Cannot check in on or after check-out date (${checkOutDate}).`
  } else if (!hasActiveRooms) {
    code = 'NO_ACTIVE_ROOMS'
    reason = 'Reservation has no active room bookings.'
  } else if (!allActiveLinesReserved) {
    code = 'ROOM_LINE_NOT_RESERVED'
    reason = 'One or more rooms in this reservation are already checked in or checked out.'
  } else if (hasDuplicateAssignedRooms) {
    code = 'DUPLICATE_ROOM_ASSIGNMENT'
    reason = 'Each room line must be assigned a unique physical room.'
  } else if (!allRoomsAssigned) {
    code = 'ROOMS_UNASSIGNED'
    reason = 'Assign a physical room to every room line before completing check-in.'
  } else if (hasUnavailableAssignedRoom) {
    code = 'ASSIGNED_ROOM_NOT_AVAILABLE'
    reason = 'One or more assigned physical rooms are not currently available; reassign rooms before check-in.'
  }

  return {
    isConfirmed,
    isWithinDateWindow,
    hasActiveRooms,
    allActiveLinesReserved,
    allRoomsAssigned,
    hasDuplicateAssignedRooms,
    hasUnavailableAssignedRoom,
    canStartCheckInFlow,
    canCheckInNow,
    code,
    reason,
  }
}

export function isEligibleForCheckIn(reservation, todayManila = getTodayManilaIsoDate()) {
  return getCheckInEligibility(reservation, todayManila).canCheckInNow
}

export function canAssignRoomsBeforeCheckIn(reservation) {
  if (!reservation) return false
  if (reservation.status !== 'pending' && reservation.status !== 'confirmed') return false
  const activeLines = Array.isArray(reservation.reservation_rooms)
    ? reservation.reservation_rooms.filter((rr) => rr && rr.status !== 'cancelled')
    : []
  return activeLines.length > 0 && activeLines.every((rr) => rr.status === 'reserved')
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

function normalizeArrivalsSummary(incoming) {
  if (!incoming || typeof incoming !== 'object') return null
  return {
    date: String(incoming.date || ''),
    total: Number(incoming.total) || 0,
    confirmed: Number(incoming.confirmed) || 0,
    pending: Number(incoming.pending) || 0,
    ready_with_rooms: Number(incoming.ready_with_rooms) || 0,
  }
}

function normalizeInHouseSummary(incoming) {
  if (!incoming || typeof incoming !== 'object') return null
  return {
    total: Number(incoming.total) || 0,
    due_out_today: Number(incoming.due_out_today) || 0,
    overdue: Number(incoming.overdue) || 0,
    with_balance: Number(incoming.with_balance) || 0,
    settled: Number(incoming.settled) || 0,
    total_outstanding_balance: toSafeNumber(incoming.total_outstanding_balance),
  }
}

function normalizeDeparturesSummary(incoming) {
  if (!incoming || typeof incoming !== 'object') return null
  return {
    date: String(incoming.date || ''),
    total: Number(incoming.total) || 0,
    checked_in: Number(incoming.checked_in) || 0,
    checked_out: Number(incoming.checked_out) || 0,
    with_balance: Number(incoming.with_balance) || 0,
    settled: Number(incoming.settled) || 0,
    total_outstanding_balance: toSafeNumber(incoming.total_outstanding_balance),
  }
}

// Arrivals state
const arrivals = ref([])
const arrivalsMeta = ref(createDefaultMeta())
const arrivalsSummary = ref(null)
const arrivalsFilters = ref({
  date: getTodayManilaIsoDate(),
  status: 'all',
  search: '',
})
const isLoadingArrivals = ref(false)
const arrivalsError = ref('')

// In-house state
const inHouse = ref([])
const inHouseMeta = ref(createDefaultMeta())
const inHouseSummary = ref(null)
const inHouseFilters = ref({
  search: '',
})
const isLoadingInHouse = ref(false)
const inHouseError = ref('')

// Departures state
const departures = ref([])
const departuresMeta = ref(createDefaultMeta())
const departuresSummary = ref(null)
const departuresFilters = ref({
  date: getTodayManilaIsoDate(),
  status: 'all',
  search: '',
})
const isLoadingDepartures = ref(false)
const departuresError = ref('')

// Shared submission state for front-desk workflow actions
const isSubmitting = ref(false)

let latestArrivalsRequestId = 0
let latestInHouseRequestId = 0
let latestDeparturesRequestId = 0

let lastArrivalsParams = {}
let lastInHouseParams = {}
let lastDeparturesParams = {}

function resetFrontDeskSessionState() {
  latestArrivalsRequestId++
  latestInHouseRequestId++
  latestDeparturesRequestId++
  lastArrivalsParams = {}
  lastInHouseParams = {}
  lastDeparturesParams = {}

  arrivals.value = []
  arrivalsMeta.value = createDefaultMeta()
  arrivalsSummary.value = null
  arrivalsFilters.value = {
    date: getTodayManilaIsoDate(),
    status: 'all',
    search: '',
  }
  isLoadingArrivals.value = false
  arrivalsError.value = ''

  inHouse.value = []
  inHouseMeta.value = createDefaultMeta()
  inHouseSummary.value = null
  inHouseFilters.value = { search: '' }
  isLoadingInHouse.value = false
  inHouseError.value = ''

  departures.value = []
  departuresMeta.value = createDefaultMeta()
  departuresSummary.value = null
  departuresFilters.value = {
    date: getTodayManilaIsoDate(),
    status: 'all',
    search: '',
  }
  isLoadingDepartures.value = false
  departuresError.value = ''

  isSubmitting.value = false
}

registerSessionCleanup('front-desk', resetFrontDeskSessionState)

function buildArrivalsParamsFromFilters(overrides = {}) {
  const f = arrivalsFilters.value
  const params = {}
  if (f.date) params.date = f.date
  if (f.status && f.status !== 'all') params.status = f.status
  const trimmedSearch = String(f.search || '').trim()
  if (trimmedSearch) params.search = trimmedSearch
  return { ...params, ...overrides }
}

function buildInHouseParamsFromFilters(overrides = {}) {
  const params = {}
  const trimmedSearch = String(inHouseFilters.value.search || '').trim()
  if (trimmedSearch) params.search = trimmedSearch
  return { ...params, ...overrides }
}

function buildDeparturesParamsFromFilters(overrides = {}) {
  const f = departuresFilters.value
  const params = {}
  if (f.date) params.date = f.date
  if (f.status && f.status !== 'all') params.status = f.status
  const trimmedSearch = String(f.search || '').trim()
  if (trimmedSearch) params.search = trimmedSearch
  return { ...params, ...overrides }
}

export function useFrontDeskApi() {
  async function fetchArrivals(params) {
    const resolvedParams = params !== undefined ? { ...params } : buildArrivalsParamsFromFilters()
    const sessionGen = getSessionGeneration()
    const requestId = ++latestArrivalsRequestId
    lastArrivalsParams = { ...resolvedParams }
    isLoadingArrivals.value = true
    arrivalsError.value = ''

    try {
      const response = await apiListArrivals(resolvedParams)
      if (requestId !== latestArrivalsRequestId || sessionGen !== getSessionGeneration()) {
        return null
      }

      arrivals.value = Array.isArray(response?.data) ? response.data : []
      arrivalsMeta.value = normalizeMeta(response?.meta)
      arrivalsSummary.value = normalizeArrivalsSummary(response?.summary)
      return response
    } catch (error) {
      if (requestId !== latestArrivalsRequestId || sessionGen !== getSessionGeneration()) {
        return null
      }
      const parsed = parseApiError(error, 'Unable to load arrivals queue.')
      arrivalsError.value = parsed.message
      return null
    } finally {
      if (requestId === latestArrivalsRequestId && sessionGen === getSessionGeneration()) {
        isLoadingArrivals.value = false
      }
    }
  }

  async function refreshArrivals() {
    return fetchArrivals(lastArrivalsParams)
  }

  function resetArrivalsFilters() {
    arrivalsFilters.value = {
      date: getTodayManilaIsoDate(),
      status: 'all',
      search: '',
    }
  }

  async function fetchInHouse(params) {
    const resolvedParams = params !== undefined ? { ...params } : buildInHouseParamsFromFilters()
    const sessionGen = getSessionGeneration()
    const requestId = ++latestInHouseRequestId
    lastInHouseParams = { ...resolvedParams }
    isLoadingInHouse.value = true
    inHouseError.value = ''

    try {
      const response = await apiListInHouse(resolvedParams)
      if (requestId !== latestInHouseRequestId || sessionGen !== getSessionGeneration()) {
        return null
      }

      inHouse.value = Array.isArray(response?.data) ? response.data : []
      inHouseMeta.value = normalizeMeta(response?.meta)
      inHouseSummary.value = normalizeInHouseSummary(response?.summary)
      return response
    } catch (error) {
      if (requestId !== latestInHouseRequestId || sessionGen !== getSessionGeneration()) {
        return null
      }
      const parsed = parseApiError(error, 'Unable to load in-house guests.')
      inHouseError.value = parsed.message
      return null
    } finally {
      if (requestId === latestInHouseRequestId && sessionGen === getSessionGeneration()) {
        isLoadingInHouse.value = false
      }
    }
  }

  async function refreshInHouse() {
    return fetchInHouse(lastInHouseParams)
  }

  function resetInHouseFilters() {
    inHouseFilters.value = { search: '' }
  }

  async function fetchDepartures(params) {
    const resolvedParams = params !== undefined ? { ...params } : buildDeparturesParamsFromFilters()
    const sessionGen = getSessionGeneration()
    const requestId = ++latestDeparturesRequestId
    lastDeparturesParams = { ...resolvedParams }
    isLoadingDepartures.value = true
    departuresError.value = ''

    try {
      const response = await apiListDepartures(resolvedParams)
      if (requestId !== latestDeparturesRequestId || sessionGen !== getSessionGeneration()) {
        return null
      }

      departures.value = Array.isArray(response?.data) ? response.data : []
      departuresMeta.value = normalizeMeta(response?.meta)
      departuresSummary.value = normalizeDeparturesSummary(response?.summary)
      return response
    } catch (error) {
      if (requestId !== latestDeparturesRequestId || sessionGen !== getSessionGeneration()) {
        return null
      }
      const parsed = parseApiError(error, 'Unable to load departures queue.')
      departuresError.value = parsed.message
      return null
    } finally {
      if (requestId === latestDeparturesRequestId && sessionGen === getSessionGeneration()) {
        isLoadingDepartures.value = false
      }
    }
  }

  async function refreshDepartures() {
    return fetchDepartures(lastDeparturesParams)
  }

  function resetDeparturesFilters() {
    departuresFilters.value = {
      date: getTodayManilaIsoDate(),
      status: 'all',
      search: '',
    }
  }

  async function assignRooms(reservationId, payload) {
    const sessionGen = getSessionGeneration()
    isSubmitting.value = true
    try {
      return await apiAssignRooms(reservationId, payload)
    } finally {
      if (sessionGen === getSessionGeneration()) {
        isSubmitting.value = false
      }
    }
  }

  async function checkInReservation(reservationId, payload = {}) {
    const sessionGen = getSessionGeneration()
    isSubmitting.value = true
    try {
      return await apiCheckInReservation(reservationId, payload)
    } finally {
      if (sessionGen === getSessionGeneration()) {
        isSubmitting.value = false
      }
    }
  }

  async function checkOutReservation(reservationId, payload = {}) {
    const sessionGen = getSessionGeneration()
    isSubmitting.value = true
    try {
      return await apiCheckOutReservation(reservationId, payload)
    } finally {
      if (sessionGen === getSessionGeneration()) {
        isSubmitting.value = false
      }
    }
  }

  return {
    arrivals,
    arrivalsMeta,
    arrivalsSummary,
    arrivalsFilters,
    isLoadingArrivals,
    arrivalsError,
    fetchArrivals,
    refreshArrivals,
    resetArrivalsFilters,
    buildArrivalsParamsFromFilters,
    inHouse,
    inHouseMeta,
    inHouseSummary,
    inHouseFilters,
    isLoadingInHouse,
    inHouseError,
    fetchInHouse,
    refreshInHouse,
    resetInHouseFilters,
    buildInHouseParamsFromFilters,
    departures,
    departuresMeta,
    departuresSummary,
    departuresFilters,
    isLoadingDepartures,
    departuresError,
    fetchDepartures,
    refreshDepartures,
    resetDeparturesFilters,
    buildDeparturesParamsFromFilters,
    isSubmitting,
    assignRooms,
    checkInReservation,
    checkOutReservation,
    getTodayManilaIsoDate,
    getCheckInEligibility,
    isEligibleForCheckIn,
    canAssignRoomsBeforeCheckIn,
  }
}
