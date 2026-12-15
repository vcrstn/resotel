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

export async function listRooms(params = {}) {
  const response = await api.get('/rooms', { params: cleanParams(params) })
  return response.data
}

export async function getRoom(id) {
  const response = await api.get(`/rooms/${id}`)
  return response.data
}

export async function createRoom(payload) {
  const response = await api.post('/rooms', payload)
  return response.data
}

export async function updateRoom(id, payload) {
  const response = await api.patch(`/rooms/${id}`, payload)
  return response.data
}

export async function updateRoomStatus(id, payload) {
  const response = await api.patch(`/rooms/${id}/status`, payload)
  return response.data
}

export async function listRoomStatusLogs(id, params = {}) {
  const response = await api.get(`/rooms/${id}/status-logs`, { params: cleanParams(params) })
  return response.data
}

export async function deleteRoom(id) {
  const response = await api.delete(`/rooms/${id}`)
  return response.data
}
