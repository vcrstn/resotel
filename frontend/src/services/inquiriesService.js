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
 * Submit a public guest reservation inquiry.
 * Persists an inquiry record on the backend without creating a Guest or Reservation.
 *
 * @param {Record<string, unknown>} payload
 */
export async function submitPublicInquiry(payload) {
  const response = await api.post('/public/inquiries', payload)
  return response.data
}

/**
 * Staff-only: list paginated reservation inquiries with optional status/search filters.
 */
export async function listInquiries(params = {}) {
  const response = await api.get('/inquiries', { params: cleanParams(params) })
  return response.data
}

/**
 * Staff-only: fetch full details for a single reservation inquiry.
 */
export async function getInquiry(id) {
  const response = await api.get(`/inquiries/${id}`)
  return response.data
}

/**
 * Staff-only: update inquiry follow-up status and/or internal staff notes.
 */
export async function updateInquiry(id, payload) {
  const response = await api.patch(`/inquiries/${id}`, payload)
  return response.data
}
