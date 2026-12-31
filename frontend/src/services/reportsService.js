import api from '@/services/api'

export const REPORT_CATEGORIES = ['reservations', 'revenue', 'occupancy', 'guests']

export const REPORT_CATEGORY_OPTIONS = [
  { value: 'reservations', title: 'Reservations' },
  { value: 'revenue', title: 'Revenue' },
  { value: 'occupancy', title: 'Occupancy' },
  { value: 'guests', title: 'Guests' },
]

export const REPORT_DATE_RANGE_PRESETS = [
  { key: 'today', label: 'Today' },
  { key: 'last_7_days', label: 'Last 7 Days' },
  { key: 'last_30_days', label: 'Last 30 Days' },
  { key: 'this_month', label: 'This Month' },
  { key: 'last_month', label: 'Last Month' },
  { key: 'this_year', label: 'This Year' },
  { key: 'custom', label: 'Custom Date Range' },
]

export function normalizeReportCategory(category) {
  if (typeof category !== 'string') return ''
  return category.trim().toLowerCase()
}

export function isValidReportCategory(category) {
  return REPORT_CATEGORIES.includes(normalizeReportCategory(category))
}

export function assertValidReportCategory(category) {
  const normalized = normalizeReportCategory(category)
  if (!REPORT_CATEGORIES.includes(normalized)) {
    throw new Error(
      `Unsupported report category: "${String(category ?? '')}". Expected one of: ${REPORT_CATEGORIES.join(', ')}.`
    )
  }
  return normalized
}

function normalizePositiveInt(value) {
  if (value === undefined || value === null || value === '') return undefined
  if (typeof value === 'string' && value.trim() === '') return undefined
  const parsed = Number(typeof value === 'string' ? value.trim() : value)
  return Number.isInteger(parsed) && parsed > 0 ? parsed : undefined
}

function normalizeDateParam(value) {
  if (value === undefined || value === null) return undefined
  const trimmed = String(value).trim()
  return trimmed === '' ? undefined : trimmed
}

/**
 * Sanitize and serialize query parameters for paginated report endpoints:
 * `date_from`, `date_to`, `search`, `page`, `per_page`.
 *
 * @param {Record<string, unknown>} [params]
 * @returns {Record<string, string|number>}
 */
export function sanitizeReportQueryParams(params = {}) {
  const input = params && typeof params === 'object' ? params : {}
  const cleaned = {}

  const dateFrom = normalizeDateParam(input.date_from)
  if (dateFrom !== undefined) cleaned.date_from = dateFrom

  const dateTo = normalizeDateParam(input.date_to)
  if (dateTo !== undefined) cleaned.date_to = dateTo

  if (input.search !== undefined && input.search !== null) {
    const trimmedSearch = String(input.search).trim()
    if (trimmedSearch !== '') {
      cleaned.search = trimmedSearch
    }
  }

  const page = normalizePositiveInt(input.page)
  if (page !== undefined) cleaned.page = page

  const perPage = normalizePositiveInt(input.per_page)
  if (perPage !== undefined) cleaned.per_page = perPage

  return cleaned
}

/**
 * Sanitize query parameters for GET /api/reports/{category}/export.
 * Intentionally omits pagination (`page`, `per_page`) so the backend returns
 * the full filtered export dataset rather than a single table page.
 *
 * @param {Record<string, unknown>} [params]
 * @returns {Record<string, string>}
 */
export function sanitizeReportExportParams(params = {}) {
  const input = params && typeof params === 'object' ? params : {}
  const cleaned = {}

  const dateFrom = normalizeDateParam(input.date_from)
  if (dateFrom !== undefined) cleaned.date_from = dateFrom

  const dateTo = normalizeDateParam(input.date_to)
  if (dateTo !== undefined) cleaned.date_to = dateTo

  if (input.search !== undefined && input.search !== null) {
    const trimmedSearch = String(input.search).trim()
    if (trimmedSearch !== '') {
      cleaned.search = trimmedSearch
    }
  }

  return cleaned
}

export async function getReportByCategory(category, params = {}, config = {}) {
  const normalizedCategory = assertValidReportCategory(category)
  const response = await api.get(`/reports/${normalizedCategory}`, {
    ...config,
    params: sanitizeReportQueryParams(params),
  })
  return response.data
}

export async function getReservationsReport(params = {}, config = {}) {
  return getReportByCategory('reservations', params, config)
}

export async function getRevenueReport(params = {}, config = {}) {
  return getReportByCategory('revenue', params, config)
}

export async function getOccupancyReport(params = {}, config = {}) {
  return getReportByCategory('occupancy', params, config)
}

export async function getGuestsReport(params = {}, config = {}) {
  return getReportByCategory('guests', params, config)
}

/**
 * Retrieve the full filtered backend export response for a validated report category.
 * Does not generate CSV or PDF files; preserves backend summary, rows, and export_meta.
 *
 * @param {string} category
 * @param {Record<string, unknown>} [params]
 * @param {import('axios').AxiosRequestConfig} [config]
 * @returns {Promise<Record<string, any>>}
 */
export async function exportReport(category, params = {}, config = {}) {
  const normalizedCategory = assertValidReportCategory(category)
  const response = await api.get(`/reports/${normalizedCategory}/export`, {
    ...config,
    params: sanitizeReportExportParams(params),
  })
  return response.data
}

/**
 * Download a server-generated binary PDF report for a validated report category.
 * Preserves backend RBAC, rate limiting, filtering, and audit logging.
 *
 * @param {string} category
 * @param {Record<string, unknown>} [params]
 * @param {import('axios').AxiosRequestConfig} [config]
 * @returns {Promise<{ blob: Blob, headers: Record<string, any>, truncated: boolean }>}
 */
export async function exportReportPdf(category, params = {}, config = {}) {
  const normalizedCategory = assertValidReportCategory(category)
  const response = await api.get(`/reports/${normalizedCategory}/export`, {
    ...config,
    params: {
      ...sanitizeReportExportParams(params),
      format: 'pdf',
    },
    responseType: 'blob',
  })

  const truncatedHeader = String(
    response.headers?.['x-report-truncated'] ?? response.headers?.['X-Report-Truncated'] ?? ''
  ).toLowerCase()

  return {
    blob: response.data,
    headers: response.headers || {},
    truncated: truncatedHeader === 'true',
  }
}
