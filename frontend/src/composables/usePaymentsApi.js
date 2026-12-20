import { ref } from 'vue'
import {
  listPayments as apiListPayments,
  getReservationPayments as apiGetReservationPayments,
  getPayment as apiGetPayment,
  recordPayment as apiRecordPayment,
  refundPayment as apiRefundPayment,
  voidPayment as apiVoidPayment,
} from '@/services/paymentsService'
import { parseApiError } from '@/services/errorUtils'
import { getSessionGeneration, registerSessionCleanup } from '@/services/sessionState'

export const PAYMENT_METHOD_OPTIONS = [
  { title: 'Cash', value: 'cash' },
  { title: 'Card', value: 'card' },
  { title: 'Online', value: 'online' },
]

export const PAYMENT_TRANSACTION_TYPE_OPTIONS = [
  { title: 'Payment', value: 'payment' },
  { title: 'Refund', value: 'refund' },
]

export const PAYMENT_RECORD_STATUS_OPTIONS = [
  { title: 'Completed', value: 'completed' },
  { title: 'Voided', value: 'voided' },
]

export const REFERENCE_REQUIRED_METHODS = ['card', 'online']

function toSafeNumber(value) {
  const num = Number(value)
  return Number.isFinite(num) ? num : 0
}

export function formatPaymentCurrency(amount) {
  const num = toSafeNumber(amount)
  const sign = num < 0 ? '-' : ''
  const abs = Math.abs(num)
  return `${sign}₱${abs.toLocaleString('en-PH', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  })}`
}

export function formatPaymentCurrencyCompact(amount) {
  const num = toSafeNumber(amount)
  const sign = num < 0 ? '-' : ''
  const abs = Math.abs(num)
  const hasCents = Math.abs(abs % 1) > 0.001
  return `${sign}₱${abs.toLocaleString('en-PH', {
    minimumFractionDigits: hasCents ? 2 : 0,
    maximumFractionDigits: 2,
  })}`
}

/**
 * Format an ISO date or timestamp string for display (e.g. "Dec 20, 2026")
 * without UTC day-shift issues on YYYY-MM-DD strings.
 */
export function formatPaymentDate(isoValue) {
  if (!isoValue) return '—'
  const str = String(isoValue).trim()
  if (/^\d{4}-\d{2}-\d{2}$/.test(str)) {
    const [year, month, day] = str.split('-').map(Number)
    const dt = new Date(year, month - 1, day)
    if (Number.isNaN(dt.getTime())) return str
    return dt.toLocaleDateString('en-US', {
      month: 'short',
      day: 'numeric',
      year: 'numeric',
    })
  }

  const dt = new Date(str)
  if (Number.isNaN(dt.getTime())) return str
  return dt.toLocaleDateString('en-US', {
    timeZone: 'Asia/Manila',
    month: 'short',
    day: 'numeric',
    year: 'numeric',
  })
}

export function formatPaymentDateTime(isoValue) {
  if (!isoValue) return '—'
  const str = String(isoValue).trim()
  const dt = new Date(str)
  if (Number.isNaN(dt.getTime())) return str
  return dt.toLocaleString('en-US', {
    timeZone: 'Asia/Manila',
    month: 'short',
    day: 'numeric',
    year: 'numeric',
    hour: 'numeric',
    minute: '2-digit',
  })
}

export function isReferenceRequiredForMethod(method) {
  const normalized = String(method ?? '').trim().toLowerCase()
  return REFERENCE_REQUIRED_METHODS.includes(normalized)
}

export function canRefundPayment(payment, remainingRefundableAmount = null) {
  if (!payment) return false
  if (payment.transaction_type !== 'payment' || payment.status !== 'completed') {
    return false
  }
  if (remainingRefundableAmount !== null && remainingRefundableAmount !== undefined) {
    return toSafeNumber(remainingRefundableAmount) > 0
  }
  return true
}

export function canVoidPayment(payment) {
  return Boolean(payment && payment.status === 'completed')
}

function createDefaultFilters() {
  return {
    search: '',
    method: 'all',
    transaction_type: 'all',
    status: 'all',
    reservation_id: null,
    guest_id: null,
    paid_from: '',
    paid_to: '',
  }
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

/**
 * Normalize backend-provided payment summary strictly from API response.
 * Returns null if the backend omitted summary so KPI values are never fabricated.
 */
function normalizePaymentSummary(incoming) {
  if (!incoming || typeof incoming !== 'object') {
    return null
  }

  return {
    total_transactions: Number(incoming.total_transactions) || 0,
    total_collected: toSafeNumber(incoming.total_collected),
    total_refunded: toSafeNumber(incoming.total_refunded),
    net_collected: toSafeNumber(incoming.net_collected),
    total_outstanding_balance: toSafeNumber(incoming.total_outstanding_balance),
    by_method: {
      cash: Number(incoming.by_method?.cash) || 0,
      card: Number(incoming.by_method?.card) || 0,
      online: Number(incoming.by_method?.online) || 0,
    },
    by_transaction_type: {
      payment: Number(incoming.by_transaction_type?.payment) || 0,
      refund: Number(incoming.by_transaction_type?.refund) || 0,
    },
    by_status: {
      completed: Number(incoming.by_status?.completed) || 0,
      voided: Number(incoming.by_status?.voided) || 0,
    },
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

// Shared reactive ledger state
const payments = ref([])
const meta = ref(createDefaultMeta())
const summary = ref(null)
const filters = ref(createDefaultFilters())
const isLoading = ref(false)
const isLoadingDetails = ref(false)
const isLoadingReservationPayments = ref(false)
const isSubmitting = ref(false)
const loadError = ref('')

let latestListRequestId = 0
let latestDetailRequestId = 0
let latestReservationPaymentsRequestId = 0
let lastListParams = {}

function resetPaymentsSessionState() {
  latestListRequestId++
  latestDetailRequestId++
  latestReservationPaymentsRequestId++
  lastListParams = {}
  payments.value = []
  meta.value = createDefaultMeta()
  summary.value = null
  filters.value = createDefaultFilters()
  isLoading.value = false
  isLoadingDetails.value = false
  isLoadingReservationPayments.value = false
  isSubmitting.value = false
  loadError.value = ''
}

registerSessionCleanup('payments', resetPaymentsSessionState)

function buildParamsFromFilters(overrides = {}) {
  const f = filters.value
  const params = {}

  const trimmedSearch = String(f.search || '').trim()
  if (trimmedSearch) params.search = trimmedSearch
  if (f.method && f.method !== 'all') params.method = f.method
  if (f.transaction_type && f.transaction_type !== 'all') params.transaction_type = f.transaction_type
  if (f.status && f.status !== 'all') params.status = f.status
  if (f.reservation_id) params.reservation_id = Number(f.reservation_id)
  if (f.guest_id) params.guest_id = Number(f.guest_id)
  if (f.paid_from) params.paid_from = f.paid_from
  if (f.paid_to) params.paid_to = f.paid_to

  return { ...params, ...overrides }
}

export function usePaymentsApi() {
  async function fetchPayments(params) {
    const resolvedParams = params !== undefined ? { ...params } : buildParamsFromFilters()
    const sessionGen = getSessionGeneration()
    const requestId = ++latestListRequestId
    lastListParams = { ...resolvedParams }
    isLoading.value = true
    loadError.value = ''

    try {
      const response = await apiListPayments(resolvedParams)
      if (requestId !== latestListRequestId || sessionGen !== getSessionGeneration()) return null

      payments.value = Array.isArray(response?.data) ? response.data : []
      meta.value = normalizeMeta(response?.meta)
      summary.value = normalizePaymentSummary(response?.summary)
      return response
    } catch (error) {
      if (requestId !== latestListRequestId || sessionGen !== getSessionGeneration()) return null
      const parsed = parseApiError(error, 'Unable to load payment records.')
      loadError.value = parsed.message
      return null
    } finally {
      if (requestId === latestListRequestId && sessionGen === getSessionGeneration()) {
        isLoading.value = false
      }
    }
  }

  async function refreshPayments() {
    return fetchPayments(lastListParams)
  }

  function resetFilters() {
    filters.value = createDefaultFilters()
  }

  /**
   * Fetch payments and authoritative financial summary for a single reservation
   * without mutating the main paginated payments ledger state.
   */
  async function fetchReservationPayments(reservationId) {
    const sessionGen = getSessionGeneration()
    const requestId = ++latestReservationPaymentsRequestId
    isLoadingReservationPayments.value = true

    try {
      const response = await apiGetReservationPayments(reservationId)
      if (
        requestId !== latestReservationPaymentsRequestId ||
        sessionGen !== getSessionGeneration()
      ) {
        return null
      }

      return {
        payments: Array.isArray(response?.data) ? response.data : [],
        summary: response?.summary && typeof response.summary === 'object' ? response.summary : null,
      }
    } catch (error) {
      if (
        requestId !== latestReservationPaymentsRequestId ||
        sessionGen !== getSessionGeneration()
      ) {
        return null
      }
      throw error
    } finally {
      if (
        requestId === latestReservationPaymentsRequestId &&
        sessionGen === getSessionGeneration()
      ) {
        isLoadingReservationPayments.value = false
      }
    }
  }

  /**
   * Fetch a single payment record along with its backend-calculated remaining_refundable_amount.
   */
  async function fetchPaymentDetails(paymentId) {
    const sessionGen = getSessionGeneration()
    const requestId = ++latestDetailRequestId
    isLoadingDetails.value = true

    try {
      const response = await apiGetPayment(paymentId)
      if (requestId !== latestDetailRequestId || sessionGen !== getSessionGeneration()) return null

      return {
        payment: response?.data || null,
        remaining_refundable_amount:
          response?.remaining_refundable_amount !== undefined &&
          response?.remaining_refundable_amount !== null
            ? toSafeNumber(response.remaining_refundable_amount)
            : null,
      }
    } catch (error) {
      if (requestId !== latestDetailRequestId || sessionGen !== getSessionGeneration()) return null
      throw error
    } finally {
      if (requestId === latestDetailRequestId && sessionGen === getSessionGeneration()) {
        isLoadingDetails.value = false
      }
    }
  }

  async function recordPayment(reservationId, payload) {
    const sessionGen = getSessionGeneration()
    isSubmitting.value = true
    try {
      return await apiRecordPayment(reservationId, payload)
    } finally {
      if (sessionGen === getSessionGeneration()) {
        isSubmitting.value = false
      }
    }
  }

  async function refundPayment(paymentId, payload) {
    const sessionGen = getSessionGeneration()
    isSubmitting.value = true
    try {
      return await apiRefundPayment(paymentId, payload)
    } finally {
      if (sessionGen === getSessionGeneration()) {
        isSubmitting.value = false
      }
    }
  }

  async function voidPayment(paymentId, payload) {
    const sessionGen = getSessionGeneration()
    isSubmitting.value = true
    try {
      return await apiVoidPayment(paymentId, payload)
    } finally {
      if (sessionGen === getSessionGeneration()) {
        isSubmitting.value = false
      }
    }
  }

  return {
    payments,
    meta,
    summary,
    filters,
    isLoading,
    isLoadingDetails,
    isLoadingReservationPayments,
    isSubmitting,
    loadError,
    fetchPayments,
    refreshPayments,
    resetFilters,
    buildParamsFromFilters,
    fetchReservationPayments,
    fetchPaymentDetails,
    recordPayment,
    refundPayment,
    voidPayment,
    formatPaymentCurrency,
    formatPaymentCurrencyCompact,
    formatPaymentDate,
    formatPaymentDateTime,
    isReferenceRequiredForMethod,
    canRefundPayment,
    canVoidPayment,
  }
}
