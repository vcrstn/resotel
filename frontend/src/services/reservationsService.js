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

/**
 * Sanitize Reservation create/update payloads to match backend rules:
 * - Preserves integer IDs and snake_case keys.
 * - Never sends prohibited fields (`payment_status`, `rooms.*.rate_per_night`).
 * - Preserves `rooms.*.id` on updates so backend retains agreed nightly rate snapshots.
 * - Preserves partial-update semantics (only includes keys present in `payload`).
 *
 * @param {Record<string, unknown>} payload
 * @param {{ isUpdate?: boolean }} [options]
 * @returns {Record<string, unknown>}
 */
export function sanitizeReservationPayload(payload = {}, { isUpdate = false } = {}) {
  const sanitized = {}

  if (Object.prototype.hasOwnProperty.call(payload, 'primary_guest_id')) {
    const parsed = Number(payload.primary_guest_id)
    if (Number.isInteger(parsed) && parsed > 0) {
      sanitized.primary_guest_id = parsed
    }
  }

  if (Object.prototype.hasOwnProperty.call(payload, 'guest_ids') && Array.isArray(payload.guest_ids)) {
    sanitized.guest_ids = payload.guest_ids
      .map((id) => Number(id))
      .filter((id) => Number.isInteger(id) && id > 0)
  }

  if (Object.prototype.hasOwnProperty.call(payload, 'check_in_date')) {
    sanitized.check_in_date = String(payload.check_in_date ?? '').trim()
  }

  if (Object.prototype.hasOwnProperty.call(payload, 'check_out_date')) {
    sanitized.check_out_date = String(payload.check_out_date ?? '').trim()
  }

  if (Object.prototype.hasOwnProperty.call(payload, 'guests_count')) {
    const parsed = Number(payload.guests_count)
    if (Number.isInteger(parsed)) {
      sanitized.guests_count = parsed
    }
  }

  if (Object.prototype.hasOwnProperty.call(payload, 'status')) {
    const trimmed = String(payload.status ?? '').trim().toLowerCase()
    if (trimmed !== '') {
      sanitized.status = trimmed
    }
  }

  if (Object.prototype.hasOwnProperty.call(payload, 'preferred_payment_method')) {
    const trimmed = String(payload.preferred_payment_method ?? '').trim().toLowerCase()
    sanitized.preferred_payment_method = trimmed === '' ? null : trimmed
  }

  if (Object.prototype.hasOwnProperty.call(payload, 'special_requests')) {
    const trimmed = String(payload.special_requests ?? '').trim()
    sanitized.special_requests = trimmed === '' ? null : trimmed
  }

  if (Object.prototype.hasOwnProperty.call(payload, 'rooms') && Array.isArray(payload.rooms)) {
    sanitized.rooms = payload.rooms.map((line) => {
      const cleanedLine = {
        room_type_id: Number(line.room_type_id),
      }

      // Preserve existing reservation_room ID on update to keep saved rate_per_night snapshots
      if (isUpdate && line.id !== undefined && line.id !== null && line.id !== '') {
        const parsedLineId = Number(line.id)
        if (Number.isInteger(parsedLineId) && parsedLineId > 0) {
          cleanedLine.id = parsedLineId
        }
      }

      if (Object.prototype.hasOwnProperty.call(line, 'room_id')) {
        if (line.room_id === null || line.room_id === '') {
          cleanedLine.room_id = null
        } else {
          const parsedRoomId = Number(line.room_id)
          if (Number.isInteger(parsedRoomId) && parsedRoomId > 0) {
            cleanedLine.room_id = parsedRoomId
          }
        }
      }

      if (line.quantity !== undefined && line.quantity !== null && line.quantity !== '') {
        const parsedQty = Number(line.quantity)
        if (Number.isInteger(parsedQty) && parsedQty >= 1) {
          cleanedLine.quantity = parsedQty
        }
      }

      return cleanedLine
    })
  }

  return sanitized
}

export async function listReservations(params = {}) {
  const response = await api.get('/reservations', { params: cleanParams(params) })
  return response.data
}

export async function getReservation(id) {
  const response = await api.get(`/reservations/${id}`)
  return response.data
}

export async function searchAvailability(params = {}) {
  const response = await api.get('/reservations/availability', { params: cleanParams(params) })
  return response.data
}

export async function createReservation(payload) {
  const response = await api.post(
    '/reservations',
    sanitizeReservationPayload(payload, { isUpdate: false })
  )
  return response.data
}

export async function updateReservation(id, payload) {
  const response = await api.patch(
    `/reservations/${id}`,
    sanitizeReservationPayload(payload, { isUpdate: true })
  )
  return response.data
}

export async function cancelReservation(id, cancellationReason = null) {
  const trimmed = String(cancellationReason ?? '').trim()
  const response = await api.post(`/reservations/${id}/cancel`, {
    cancellation_reason: trimmed === '' ? null : trimmed,
  })
  return response.data
}
