import api from '@/services/api'

/**
 * Admin-only: create a system login account (Hotel Manager or Front Desk Staff)
 * with optional linking to an eligible unlinked staff profile.
 *
 * @param {Record<string, unknown>} payload
 */
export async function createUserAccount(payload) {
  const response = await api.post('/users', payload)
  return response.data
}
