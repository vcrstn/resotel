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

const OPTIONAL_STRING_FIELDS = [
  'middle_name',
  'address',
  'id_type',
  'id_number',
  'nationality',
  'custom_nationality',
  'notes',
]

const REQUIRED_STRING_FIELDS = ['first_name', 'last_name', 'phone']

/**
 * Normalize Guest create/update payloads to match Laravel FormRequest contracts:
 * - Preserves partial-update semantics (only includes keys present in `payload`).
 * - Trims strings and converts blank optional fields (including nullable `email`) to `null`.
 * - Lowercases non-empty email addresses.
 *
 * @param {Record<string, unknown>} payload
 * @returns {Record<string, unknown>}
 */
export function normalizeGuestPayload(payload = {}) {
  const normalized = {}

  for (const field of REQUIRED_STRING_FIELDS) {
    if (Object.prototype.hasOwnProperty.call(payload, field)) {
      normalized[field] = String(payload[field] ?? '').trim()
    }
  }

  for (const field of OPTIONAL_STRING_FIELDS) {
    if (Object.prototype.hasOwnProperty.call(payload, field)) {
      const trimmed = String(payload[field] ?? '').trim()
      normalized[field] = trimmed === '' ? null : trimmed
    }
  }

  if (Object.prototype.hasOwnProperty.call(payload, 'email')) {
    const trimmed = String(payload.email ?? '').trim().toLowerCase()
    normalized.email = trimmed === '' ? null : trimmed
  }

  return normalized
}

export async function listGuests(params = {}) {
  const response = await api.get('/guests', { params: cleanParams(params) })
  return response.data
}

export async function getGuest(id) {
  const response = await api.get(`/guests/${id}`)
  return response.data
}

export async function createGuest(payload) {
  const response = await api.post('/guests', normalizeGuestPayload(payload))
  return response.data
}

export async function updateGuest(id, payload) {
  const response = await api.patch(`/guests/${id}`, normalizeGuestPayload(payload))
  return response.data
}

export async function deleteGuest(id) {
  const response = await api.delete(`/guests/${id}`)
  return response.data
}
