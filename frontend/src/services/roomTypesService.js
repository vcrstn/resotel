import api from '@/services/api'

/**
 * Clean query params by removing empty strings, null, and undefined values.
 */
function cleanParams(params = {}) {
  const cleaned = {}
  for (const [key, value] of Object.entries(params)) {
    if (value !== undefined && value !== null && value !== '') {
      cleaned[key] = value
    }
  }
  return cleaned
}

export async function listRoomTypes(params = {}) {
  const response = await api.get('/room-types', { params: cleanParams(params) })
  return response.data
}

export async function getRoomType(id) {
  const response = await api.get(`/room-types/${id}`)
  return response.data
}

export async function createRoomType(payload) {
  const response = await api.post('/room-types', payload)
  return response.data
}

export async function updateRoomType(id, payload) {
  const response = await api.patch(`/room-types/${id}`, payload)
  return response.data
}

export async function deleteRoomType(id) {
  const response = await api.delete(`/room-types/${id}`)
  return response.data
}
