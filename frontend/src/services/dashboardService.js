import api from '@/services/api'

export const DASHBOARD_PERIODS = ['week', 'month', 'year']

export const DASHBOARD_PERIOD_OPTIONS = [
  { key: 'week', label: 'This Week' },
  { key: 'month', label: 'This Month' },
  { key: 'year', label: 'This Year' },
]

export function isValidDashboardPeriod(period) {
  if (typeof period !== 'string') return false
  return DASHBOARD_PERIODS.includes(period.trim().toLowerCase())
}

/**
 * Normalize query parameters for GET /api/dashboard.
 * Accepts either a period string or a params object `{ period }`.
 *
 * @param {string|Record<string, unknown>} [params]
 * @returns {Record<string, string>}
 */
export function sanitizeDashboardParams(params = {}) {
  const rawPeriod = typeof params === 'string' ? params : params?.period
  if (rawPeriod === undefined || rawPeriod === null) {
    return {}
  }

  const trimmed = String(rawPeriod).trim().toLowerCase()
  if (trimmed === '') {
    return {}
  }

  return { period: trimmed }
}

/**
 * Fetch authoritative dashboard KPIs, period-over-period reservation overview,
 * operational room availability, and the five most recent reservations.
 *
 * @param {string|Record<string, unknown>} [params]
 * @param {import('axios').AxiosRequestConfig} [config]
 * @returns {Promise<Record<string, any>>}
 */
export async function getDashboard(params = {}, config = {}) {
  const cleanedParams = sanitizeDashboardParams(params)
  const requestConfig = {
    ...config,
    params: cleanedParams,
  }

  const response = await api.get('/dashboard', requestConfig)
  return response.data
}
