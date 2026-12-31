import { ref, computed } from 'vue'
import {
  getReportByCategory as apiGetReportByCategory,
  exportReport as apiExportReport,
  exportReportPdf as apiExportReportPdf,
  REPORT_CATEGORIES,
  REPORT_CATEGORY_OPTIONS,
  REPORT_DATE_RANGE_PRESETS,
  normalizeReportCategory,
  isValidReportCategory,
  assertValidReportCategory,
} from '@/services/reportsService'
import { parseApiError } from '@/services/errorUtils'
import { getSessionGeneration, registerSessionCleanup } from '@/services/sessionState'

export {
  REPORT_CATEGORIES,
  REPORT_CATEGORY_OPTIONS,
  REPORT_DATE_RANGE_PRESETS,
  normalizeReportCategory,
  isValidReportCategory,
}

function isCanceledRequest(error) {
  return (
    error?.code === 'ERR_CANCELED' ||
    error?.name === 'CanceledError' ||
    error?.name === 'AbortError'
  )
}

function createDefaultMeta() {
  return {
    current_page: 1,
    last_page: 1,
    per_page: 15,
    total: 0,
    from: 0,
    to: 0,
  }
}

function createDefaultLinks() {
  return {
    first: null,
    last: null,
    prev: null,
    next: null,
  }
}

function normalizeMeta(incoming) {
  if (!incoming || typeof incoming !== 'object') {
    return createDefaultMeta()
  }

  return {
    current_page: Number(incoming.current_page) || 1,
    last_page: Math.max(1, Number(incoming.last_page) || 1),
    per_page: Number(incoming.per_page) || 15,
    total: Number(incoming.total) || 0,
    from: Number(incoming.from) || 0,
    to: Number(incoming.to) || 0,
  }
}

function normalizeLinks(incoming) {
  if (!incoming || typeof incoming !== 'object') {
    return createDefaultLinks()
  }

  return {
    first: incoming.first ?? null,
    last: incoming.last ?? null,
    prev: incoming.prev ?? null,
    next: incoming.next ?? null,
  }
}

function normalizeMetaPeriod(incoming) {
  if (!incoming || typeof incoming !== 'object') {
    return null
  }

  return {
    date_from: incoming.date_from || null,
    date_to: incoming.date_to || null,
    timezone: incoming.timezone || 'Asia/Manila',
    days: incoming.days !== undefined && incoming.days !== null ? Number(incoming.days) : null,
  }
}

function normalizeExportMeta(incoming) {
  if (!incoming || typeof incoming !== 'object') {
    return null
  }

  return {
    total_matching: Number(incoming.total_matching) || 0,
    exported_count: Number(incoming.exported_count) || 0,
    truncated: Boolean(incoming.truncated),
    max_rows: Number(incoming.max_rows) || 0,
  }
}

function createCategoryState() {
  return {
    data: [],
    metaPeriod: null,
    summary: null,
    series: [],
    breakdown: [],
    links: createDefaultLinks(),
    meta: createDefaultMeta(),
    isLoading: false,
    loadError: '',
    parsedError: null,
    lastParams: {},
  }
}

// Independent reactive state per report category
const reportsByCategory = {
  reservations: ref(createCategoryState()),
  revenue: ref(createCategoryState()),
  occupancy: ref(createCategoryState()),
  guests: ref(createCategoryState()),
}

const activeCategory = ref('reservations')
const isExporting = ref(false)
const exportError = ref('')
const parsedExportError = ref(null)
const lastExportMeta = ref(null)

const latestCategoryRequestIds = {
  reservations: 0,
  revenue: 0,
  occupancy: 0,
  guests: 0,
}

const activeCategoryAbortControllers = {
  reservations: null,
  revenue: null,
  occupancy: null,
  guests: null,
}

let latestExportRequestId = 0

function resetReportsSessionState() {
  for (const cat of REPORT_CATEGORIES) {
    latestCategoryRequestIds[cat]++
    if (activeCategoryAbortControllers[cat]) {
      activeCategoryAbortControllers[cat].abort()
      activeCategoryAbortControllers[cat] = null
    }
    reportsByCategory[cat].value = createCategoryState()
  }

  latestExportRequestId++
  activeCategory.value = 'reservations'
  isExporting.value = false
  exportError.value = ''
  parsedExportError.value = null
  lastExportMeta.value = null
}

registerSessionCleanup('reports', resetReportsSessionState)

export function useReportsApi() {
  const activeReport = computed(() => reportsByCategory[activeCategory.value].value)

  function getCategoryState(category) {
    const normalized = assertValidReportCategory(category)
    return reportsByCategory[normalized]
  }

  function setActiveCategory(category) {
    const normalized = assertValidReportCategory(category)
    activeCategory.value = normalized
    return normalized
  }

  function cancelPendingReportRequest(category) {
    const targets = category ? [assertValidReportCategory(category)] : REPORT_CATEGORIES
    for (const cat of targets) {
      latestCategoryRequestIds[cat]++
      if (activeCategoryAbortControllers[cat]) {
        activeCategoryAbortControllers[cat].abort()
        activeCategoryAbortControllers[cat] = null
      }
      reportsByCategory[cat].value = {
        ...reportsByCategory[cat].value,
        isLoading: false,
      }
    }
  }

  async function fetchReport(category, params = {}) {
    const normalizedCategory = assertValidReportCategory(category)
    const stateRef = reportsByCategory[normalizedCategory]

    if (activeCategoryAbortControllers[normalizedCategory]) {
      activeCategoryAbortControllers[normalizedCategory].abort()
      activeCategoryAbortControllers[normalizedCategory] = null
    }

    const controller = typeof AbortController !== 'undefined' ? new AbortController() : null
    activeCategoryAbortControllers[normalizedCategory] = controller

    const sessionGen = getSessionGeneration()
    const requestId = ++latestCategoryRequestIds[normalizedCategory]
    const resolvedParams = params && typeof params === 'object' ? { ...params } : {}

    stateRef.value = {
      ...stateRef.value,
      isLoading: true,
      loadError: '',
      parsedError: null,
      lastParams: resolvedParams,
    }

    try {
      const config = controller ? { signal: controller.signal } : {}
      const response = await apiGetReportByCategory(normalizedCategory, resolvedParams, config)
      if (
        requestId !== latestCategoryRequestIds[normalizedCategory] ||
        sessionGen !== getSessionGeneration()
      ) {
        return null
      }

      stateRef.value = {
        ...stateRef.value,
        data: Array.isArray(response?.data) ? response.data : [],
        metaPeriod: normalizeMetaPeriod(response?.meta_period),
        summary:
          response?.summary && typeof response.summary === 'object' ? response.summary : null,
        series: Array.isArray(response?.series) ? response.series : [],
        breakdown: Array.isArray(response?.breakdown) ? response.breakdown : [],
        links: normalizeLinks(response?.links),
        meta: normalizeMeta(response?.meta),
        isLoading: false,
        loadError: '',
        parsedError: null,
      }

      return response
    } catch (error) {
      if (
        requestId !== latestCategoryRequestIds[normalizedCategory] ||
        sessionGen !== getSessionGeneration() ||
        isCanceledRequest(error)
      ) {
        return null
      }

      const parsed = parseApiError(error, `Unable to load ${normalizedCategory} report.`)
      stateRef.value = {
        ...stateRef.value,
        isLoading: false,
        loadError: parsed.message,
        parsedError: parsed,
      }
      return null
    } finally {
      if (
        requestId === latestCategoryRequestIds[normalizedCategory] &&
        sessionGen === getSessionGeneration()
      ) {
        activeCategoryAbortControllers[normalizedCategory] = null
      }
    }
  }

  async function fetchReservationsReport(params = {}) {
    return fetchReport('reservations', params)
  }

  async function fetchRevenueReport(params = {}) {
    return fetchReport('revenue', params)
  }

  async function fetchOccupancyReport(params = {}) {
    return fetchReport('occupancy', params)
  }

  async function fetchGuestsReport(params = {}) {
    return fetchReport('guests', params)
  }

  async function refreshReport(category = activeCategory.value) {
    const normalizedCategory = assertValidReportCategory(category)
    const savedParams = reportsByCategory[normalizedCategory].value.lastParams || {}
    return fetchReport(normalizedCategory, savedParams)
  }

  /**
   * Retrieve the backend's complete filtered export payload for a validated report category.
   * Preserves summary, series, breakdown, export_meta (including truncation info), and rows.
   * Throws normalized API errors so calling UIs can surface 403 / 422 feedback cleanly.
   */
  async function exportCategoryReport(category, params = {}) {
    const normalizedCategory = assertValidReportCategory(category)
    const sessionGen = getSessionGeneration()
    const exportRequestId = ++latestExportRequestId
    isExporting.value = true
    exportError.value = ''
    parsedExportError.value = null

    try {
      const response = await apiExportReport(normalizedCategory, params)
      if (exportRequestId !== latestExportRequestId || sessionGen !== getSessionGeneration()) {
        return null
      }

      const normalizedResponse = {
        category: response?.category || normalizedCategory,
        meta_period: normalizeMetaPeriod(response?.meta_period),
        summary:
          response?.summary && typeof response.summary === 'object' ? response.summary : null,
        series: Array.isArray(response?.series) ? response.series : [],
        breakdown: Array.isArray(response?.breakdown) ? response.breakdown : [],
        export_meta: normalizeExportMeta(response?.export_meta),
        data: Array.isArray(response?.data) ? response.data : [],
      }

      lastExportMeta.value = normalizedResponse.export_meta
      return normalizedResponse
    } catch (error) {
      if (exportRequestId !== latestExportRequestId || sessionGen !== getSessionGeneration()) {
        return null
      }
      const parsed = parseApiError(error, `Unable to export ${normalizedCategory} report.`)
      exportError.value = parsed.message
      parsedExportError.value = parsed
      throw error
    } finally {
      if (exportRequestId === latestExportRequestId && sessionGen === getSessionGeneration()) {
        isExporting.value = false
      }
    }
  }

  async function exportCategoryReportPdf(category, params = {}) {
    const normalizedCategory = assertValidReportCategory(category)
    const sessionGen = getSessionGeneration()
    const exportRequestId = ++latestExportRequestId
    isExporting.value = true
    exportError.value = ''
    parsedExportError.value = null

    try {
      const result = await apiExportReportPdf(normalizedCategory, params)
      if (exportRequestId !== latestExportRequestId || sessionGen !== getSessionGeneration()) {
        return null
      }

      const blob = result?.blob
      if (!(blob instanceof Blob) || blob.size === 0) {
        throw new Error('The server returned an empty PDF response.')
      }

      // Verify genuine PDF header bytes before triggering download
      const headerText = await blob.slice(0, 5).text()
      if (!headerText.startsWith('%PDF-')) {
        throw new Error('The server did not return a valid PDF document.')
      }

      return {
        category: normalizedCategory,
        blob,
        headers: result.headers || {},
        truncated: Boolean(result.truncated),
      }
    } catch (error) {
      if (exportRequestId !== latestExportRequestId || sessionGen !== getSessionGeneration()) {
        return null
      }

      // When responseType: 'blob', Laravel JSON error bodies arrive wrapped in a Blob.
      let normalizedError = error
      if (error?.response?.data instanceof Blob) {
        try {
          const text = await error.response.data.text()
          const json = JSON.parse(text)
          normalizedError = {
            ...error,
            response: {
              ...error.response,
              data: json,
            },
          }
        } catch {
          // Leave original error if blob is not JSON
        }
      }

      const parsed = parseApiError(
        normalizedError,
        `Unable to generate ${normalizedCategory} PDF report.`
      )
      exportError.value = parsed.message
      parsedExportError.value = parsed
      throw normalizedError
    } finally {
      if (exportRequestId === latestExportRequestId && sessionGen === getSessionGeneration()) {
        isExporting.value = false
      }
    }
  }

  return {
    activeCategory,
    activeReport,
    reservationsReport: reportsByCategory.reservations,
    revenueReport: reportsByCategory.revenue,
    occupancyReport: reportsByCategory.occupancy,
    guestsReport: reportsByCategory.guests,
    isExporting,
    exportError,
    parsedExportError,
    lastExportMeta,
    getCategoryState,
    setActiveCategory,
    fetchReport,
    fetchReservationsReport,
    fetchRevenueReport,
    fetchOccupancyReport,
    fetchGuestsReport,
    refreshReport,
    exportCategoryReport,
    exportCategoryReportPdf,
    cancelPendingReportRequest,
  }
}
