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

export async function listStaffProfiles(params = {}) {
  const response = await api.get('/staff-profiles', { params: cleanParams(params) })
  return response.data
}

export async function getStaffProfile(id) {
  const response = await api.get(`/staff-profiles/${id}`)
  return response.data
}

export async function createStaffProfile(payload) {
  const response = await api.post('/staff-profiles', payload)
  return response.data
}

export async function updateStaffProfile(id, payload) {
  const response = await api.patch(`/staff-profiles/${id}`, payload)
  return response.data
}

export async function deleteStaffProfile(id) {
  const response = await api.delete(`/staff-profiles/${id}`)
  return response.data
}
