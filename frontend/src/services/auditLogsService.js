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

export const AUDIT_LOG_CATEGORY_OPTIONS = [
  { title: 'All Categories', value: 'all' },
  { title: 'Hotel Profile', value: 'hotel_profile' },
  { title: 'My Account', value: 'account' },
  { title: 'Security', value: 'security' },
  { title: 'Operations', value: 'operations' },
]

export async function listAuditLogs(params = {}) {
  const response = await api.get('/audit-logs', { params: cleanParams(params) })
  return response.data
}

export async function getAuditLog(id) {
  const response = await api.get(`/audit-logs/${id}`)
  return response.data
}
