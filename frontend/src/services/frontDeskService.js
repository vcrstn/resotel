import api from '@/services/api'

function cleanParams(params = {}) {
  const cleaned = {}
  for (const [key, value] of Object.entries(params)) {
    if (value !== undefined && value !== null && value !== '') {
      cleaned[key] = value
    }
  }
  return cleaned
}

function normalizePositiveId(value) {
  if (value === null || value === undefined || value === '') return value
  const parsed = Number(value)
  return Number.isInteger(parsed) && parsed > 0 ? parsed : value
}

function normalizeAssignmentList(entries) {
  if (!Array.isArray(entries)) return []
  return entries.map((item) => ({
    reservation_room_id: normalizePositiveId(item?.reservation_room_id),
    room_id: normalizePositiveId(item?.room_id),
  }))
}

/**
 * Sanitize POST /api/reservations/{id}/assign-rooms payload.
 * Preserves all multi-room assignment entries without silently discarding items.
 *
 * @param {Record<string, unknown>|Array<Record<string, unknown>>} payload
 * @returns {{ assignments: Array<{ reservation_room_id: unknown, room_id: unknown }> }}
 */
export function sanitizeAssignRoomsPayload(payload = {}) {
  const rawList = Array.isArray(payload) ? payload : payload?.assignments
  return {
    assignments: normalizeAssignmentList(rawList),
  }
}

/**
 * Sanitize POST /api/reservations/{id}/check-in payload.
 * Treats `undefined` and `null` `room_assignments` as omitted (`{}`).
 * Preserves explicitly supplied arrays (including `[]`) and all multi-room entries.
 *
 * @param {Record<string, unknown>|Array<Record<string, unknown>>} payload
 * @returns {Record<string, unknown>}
 */
export function sanitizeCheckInPayload(payload = {}) {
  const rawList = Array.isArray(payload) ? payload : payload?.room_assignments
  if (rawList === undefined || rawList === null) {
    return {}
  }
  return {
    room_assignments: normalizeAssignmentList(rawList),
  }
}

/**
 * Sanitize POST /api/reservations/{id}/check-out payload.
 * Preserves `allow_unpaid_override` and `override_reason` when supplied.
 *
 * @param {Record<string, unknown>} payload
 * @returns {Record<string, unknown>}
 */
export function sanitizeCheckOutPayload(payload = {}) {
  const input = payload && typeof payload === 'object' ? payload : {}
  const sanitized = {}

  if (
    Object.prototype.hasOwnProperty.call(input, 'allow_unpaid_override') &&
    input.allow_unpaid_override !== undefined
  ) {
    sanitized.allow_unpaid_override = Boolean(input.allow_unpaid_override)
  }

  if (
    Object.prototype.hasOwnProperty.call(input, 'override_reason') &&
    input.override_reason !== undefined
  ) {
    if (input.override_reason === null) {
      sanitized.override_reason = null
    } else {
      const trimmed = String(input.override_reason).trim()
      sanitized.override_reason = trimmed === '' ? null : trimmed
    }
  }

  return sanitized
}

export async function listArrivals(params = {}) {
  const response = await api.get('/front-desk/arrivals', { params: cleanParams(params) })
  return response.data
}

export async function listInHouse(params = {}) {
  const response = await api.get('/front-desk/in-house', { params: cleanParams(params) })
  return response.data
}

export async function listDepartures(params = {}) {
  const response = await api.get('/front-desk/departures', { params: cleanParams(params) })
  return response.data
}

export async function assignRooms(reservationId, payload = {}) {
  const response = await api.post(
    `/reservations/${reservationId}/assign-rooms`,
    sanitizeAssignRoomsPayload(payload)
  )
  return response.data
}

export async function checkInReservation(reservationId, payload = {}) {
  const response = await api.post(
    `/reservations/${reservationId}/check-in`,
    sanitizeCheckInPayload(payload)
  )
  return response.data
}

export async function checkOutReservation(reservationId, payload = {}) {
  const response = await api.post(
    `/reservations/${reservationId}/check-out`,
    sanitizeCheckOutPayload(payload)
  )
  return response.data
}
