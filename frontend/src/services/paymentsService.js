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

function sanitizeAmountValue(value) {
  if (typeof value === 'number') {
    return value
  }
  if (typeof value === 'string') {
    const trimmed = value.trim()
    if (trimmed === '') return undefined
    const parsed = Number(trimmed)
    return Number.isFinite(parsed) ? parsed : trimmed
  }
  return value
}

function sanitizeNullableString(value) {
  if (value === null) return null
  const trimmed = String(value).trim()
  return trimmed === '' ? null : trimmed
}

/**
 * Sanitize outgoing POST /api/reservations/{id}/payments payloads:
 * - Whitelists only StorePaymentRequest fields.
 * - Never submits prohibited `payment_status` or frontend-calculated balances.
 * - Preserves valid zero/decimal numeric values.
 * - Omits undefined optional fields while retaining intentional nulls.
 *
 * @param {Record<string, unknown>} payload
 * @returns {Record<string, unknown>}
 */
export function sanitizeRecordPaymentPayload(payload = {}) {
  const input = payload && typeof payload === 'object' ? payload : {}
  const sanitized = {}

  if (Object.prototype.hasOwnProperty.call(input, 'amount') && input.amount !== undefined) {
    const normalizedAmount = sanitizeAmountValue(input.amount)
    if (normalizedAmount !== undefined) {
      sanitized.amount = normalizedAmount
    }
  }

  if (Object.prototype.hasOwnProperty.call(input, 'method') && input.method !== undefined) {
    const trimmed = String(input.method ?? '').trim().toLowerCase()
    if (trimmed !== '') {
      sanitized.method = trimmed
    }
  }

  if (
    Object.prototype.hasOwnProperty.call(input, 'reference_number') &&
    input.reference_number !== undefined
  ) {
    sanitized.reference_number = sanitizeNullableString(input.reference_number)
  }

  if (Object.prototype.hasOwnProperty.call(input, 'guest_id') && input.guest_id !== undefined) {
    if (input.guest_id === null || input.guest_id === '') {
      sanitized.guest_id = null
    } else {
      const parsed = Number(input.guest_id)
      sanitized.guest_id = Number.isInteger(parsed) && parsed > 0 ? parsed : input.guest_id
    }
  }

  if (Object.prototype.hasOwnProperty.call(input, 'paid_at') && input.paid_at !== undefined) {
    sanitized.paid_at = sanitizeNullableString(input.paid_at)
  }

  if (Object.prototype.hasOwnProperty.call(input, 'notes') && input.notes !== undefined) {
    sanitized.notes = sanitizeNullableString(input.notes)
  }

  return sanitized
}

/**
 * Sanitize outgoing POST /api/payments/{id}/refund payloads:
 * - Whitelists only RefundPaymentRequest fields.
 * - Never submits `payment_status` or frontend-calculated balances.
 * - Preserves valid zero/decimal numeric values and intentional nulls.
 *
 * @param {Record<string, unknown>} payload
 * @returns {Record<string, unknown>}
 */
export function sanitizeRefundPaymentPayload(payload = {}) {
  const input = payload && typeof payload === 'object' ? payload : {}
  const sanitized = {}

  if (Object.prototype.hasOwnProperty.call(input, 'amount') && input.amount !== undefined) {
    const normalizedAmount = sanitizeAmountValue(input.amount)
    if (normalizedAmount !== undefined) {
      sanitized.amount = normalizedAmount
    }
  }

  if (Object.prototype.hasOwnProperty.call(input, 'reason') && input.reason !== undefined) {
    sanitized.reason = sanitizeNullableString(input.reason)
  }

  if (Object.prototype.hasOwnProperty.call(input, 'method') && input.method !== undefined) {
    if (input.method === null) {
      sanitized.method = null
    } else {
      const trimmed = String(input.method).trim().toLowerCase()
      sanitized.method = trimmed === '' ? null : trimmed
    }
  }

  if (
    Object.prototype.hasOwnProperty.call(input, 'reference_number') &&
    input.reference_number !== undefined
  ) {
    sanitized.reference_number = sanitizeNullableString(input.reference_number)
  }

  if (Object.prototype.hasOwnProperty.call(input, 'paid_at') && input.paid_at !== undefined) {
    sanitized.paid_at = sanitizeNullableString(input.paid_at)
  }

  return sanitized
}

/**
 * Sanitize outgoing POST /api/payments/{id}/void payloads to match VoidPaymentRequest.
 * Accepts either `{ void_reason }` / `{ reason }` or a raw string.
 *
 * @param {Record<string, unknown>|string} payload
 * @returns {Record<string, unknown>}
 */
export function sanitizeVoidPaymentPayload(payload = {}) {
  const input = payload && typeof payload === 'object' ? payload : {}
  const rawReason =
    typeof payload === 'string'
      ? payload
      : input.void_reason !== undefined
        ? input.void_reason
        : input.reason

  const sanitized = {}
  if (rawReason !== undefined) {
    sanitized.void_reason = sanitizeNullableString(rawReason)
  }
  return sanitized
}

export async function listPayments(params = {}) {
  const response = await api.get('/payments', { params: cleanParams(params) })
  return response.data
}

export async function getReservationPayments(reservationId) {
  const response = await api.get(`/reservations/${reservationId}/payments`)
  return response.data
}

export async function getPayment(paymentId) {
  const response = await api.get(`/payments/${paymentId}`)
  return response.data
}

export async function recordPayment(reservationId, payload = {}) {
  const response = await api.post(
    `/reservations/${reservationId}/payments`,
    sanitizeRecordPaymentPayload(payload)
  )
  return response.data
}

export async function refundPayment(paymentId, payload = {}) {
  const response = await api.post(
    `/payments/${paymentId}/refund`,
    sanitizeRefundPaymentPayload(payload)
  )
  return response.data
}

export async function voidPayment(paymentId, payload = {}) {
  const response = await api.post(
    `/payments/${paymentId}/void`,
    sanitizeVoidPaymentPayload(payload)
  )
  return response.data
}
