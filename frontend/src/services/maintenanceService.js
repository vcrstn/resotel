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

function isEmptyIdValue(value) {
  return (
    value === undefined ||
    value === null ||
    value === '' ||
    (typeof value === 'string' && value.trim() === '')
  )
}

function normalizePositiveId(value) {
  if (isEmptyIdValue(value)) return value
  const parsed = Number(typeof value === 'string' ? value.trim() : value)
  return Number.isInteger(parsed) && parsed > 0 ? parsed : value
}

function sanitizeNullableString(value) {
  if (value === null) return null
  const trimmed = String(value).trim()
  return trimmed === '' ? null : trimmed
}

function sanitizeOptionalEnum(value) {
  if (value === null || value === undefined) return undefined
  const trimmed = String(value).trim().toLowerCase()
  return trimmed === '' ? undefined : trimmed
}

/**
 * Sanitize outgoing POST /api/maintenance-requests payloads to match StoreMaintenanceRequest.
 * Enforces mutual exclusion between `room_id` (`guest_room`) and `common_location` (`common_area`)
 * so Laravel's `Rule::prohibitedIf` never fails on an unused field, and omits `assigned_staff_id`
 * when unset so users without `maintenance.assign` (e.g. Front Desk) can log unassigned requests.
 *
 * @param {Record<string, unknown>} payload
 * @returns {Record<string, unknown>}
 */
export function sanitizeCreateMaintenanceRequestPayload(payload = {}) {
  const input = payload && typeof payload === 'object' ? payload : {}
  const sanitized = {}

  const locationType = sanitizeOptionalEnum(input.location_type)
  if (locationType !== undefined) {
    sanitized.location_type = locationType
  }

  if (locationType === 'guest_room') {
    if (Object.prototype.hasOwnProperty.call(input, 'room_id') && !isEmptyIdValue(input.room_id)) {
      sanitized.room_id = normalizePositiveId(input.room_id)
    }

    if (
      Object.prototype.hasOwnProperty.call(input, 'room_out_of_service') &&
      input.room_out_of_service !== undefined
    ) {
      sanitized.room_out_of_service = Boolean(input.room_out_of_service)
    }
  } else if (locationType === 'common_area') {
    if (
      Object.prototype.hasOwnProperty.call(input, 'common_location') &&
      input.common_location !== undefined
    ) {
      sanitized.common_location = sanitizeNullableString(input.common_location)
    }
  } else {
    if (Object.prototype.hasOwnProperty.call(input, 'room_id') && !isEmptyIdValue(input.room_id)) {
      sanitized.room_id = normalizePositiveId(input.room_id)
    }
    if (
      Object.prototype.hasOwnProperty.call(input, 'common_location') &&
      input.common_location !== undefined
    ) {
      sanitized.common_location = sanitizeNullableString(input.common_location)
    }
    if (
      Object.prototype.hasOwnProperty.call(input, 'room_out_of_service') &&
      input.room_out_of_service !== undefined
    ) {
      sanitized.room_out_of_service = Boolean(input.room_out_of_service)
    }
  }

  if (Object.prototype.hasOwnProperty.call(input, 'category') && input.category !== undefined) {
    const category = sanitizeOptionalEnum(input.category)
    if (category !== undefined) {
      sanitized.category = category
    }
  }

  if (
    Object.prototype.hasOwnProperty.call(input, 'description') &&
    input.description !== undefined
  ) {
    sanitized.description = sanitizeNullableString(input.description)
  }

  if (Object.prototype.hasOwnProperty.call(input, 'priority') && input.priority !== undefined) {
    const priority = sanitizeOptionalEnum(input.priority)
    if (priority !== undefined) {
      sanitized.priority = priority
    }
  }

  if (
    Object.prototype.hasOwnProperty.call(input, 'assigned_staff_id') &&
    !isEmptyIdValue(input.assigned_staff_id)
  ) {
    sanitized.assigned_staff_id = normalizePositiveId(input.assigned_staff_id)
  }

  if (Object.prototype.hasOwnProperty.call(input, 'notes') && input.notes !== undefined) {
    sanitized.notes = sanitizeNullableString(input.notes)
  }

  return sanitized
}

/**
 * Sanitize outgoing POST /api/maintenance-requests/{id}/assign payloads to match AssignMaintenanceRequest.
 * Accepts `{ assigned_staff_id }`, `{ staff_profile_id }`, or a raw numeric ID.
 *
 * @param {Record<string, unknown>|number|string} payload
 * @returns {Record<string, unknown>}
 */
export function sanitizeAssignMaintenancePayload(payload = {}) {
  if (typeof payload === 'number' || typeof payload === 'string') {
    if (isEmptyIdValue(payload)) return {}
    return { assigned_staff_id: normalizePositiveId(payload) }
  }

  const input = payload && typeof payload === 'object' ? payload : {}
  const rawStaffId =
    input.assigned_staff_id !== undefined ? input.assigned_staff_id : input.staff_profile_id

  if (isEmptyIdValue(rawStaffId)) {
    return {}
  }

  return {
    assigned_staff_id: normalizePositiveId(rawStaffId),
  }
}

/**
 * Sanitize outgoing POST /api/maintenance-requests/{id}/start payloads.
 *
 * @param {Record<string, unknown>|string} [payload]
 * @returns {Record<string, unknown>}
 */
export function sanitizeStartMaintenancePayload(payload = {}) {
  if (typeof payload === 'string') {
    const notes = sanitizeNullableString(payload)
    return notes !== null ? { notes } : {}
  }

  const input = payload && typeof payload === 'object' ? payload : {}
  const sanitized = {}

  if (Object.prototype.hasOwnProperty.call(input, 'notes') && input.notes !== undefined) {
    sanitized.notes = sanitizeNullableString(input.notes)
  }

  return sanitized
}

/**
 * Sanitize outgoing POST /api/maintenance-requests/{id}/report-completion payloads to match
 * ReportMaintenanceCompletionRequest (`resolution_notes` required, optional `notes`).
 *
 * @param {Record<string, unknown>|string} payload
 * @returns {Record<string, unknown>}
 */
export function sanitizeReportMaintenanceCompletionPayload(payload = {}) {
  if (typeof payload === 'string') {
    return {
      resolution_notes: sanitizeNullableString(payload),
    }
  }

  const input = payload && typeof payload === 'object' ? payload : {}
  const sanitized = {}

  if (
    Object.prototype.hasOwnProperty.call(input, 'resolution_notes') &&
    input.resolution_notes !== undefined
  ) {
    sanitized.resolution_notes = sanitizeNullableString(input.resolution_notes)
  }

  if (Object.prototype.hasOwnProperty.call(input, 'notes') && input.notes !== undefined) {
    sanitized.notes = sanitizeNullableString(input.notes)
  }

  return sanitized
}

/**
 * Sanitize outgoing POST /api/maintenance-requests/{id}/verify-close payloads to match
 * VerifyCloseMaintenanceRequest (Decision D10: default moves room to cleaning + auto-creates
 * post-repair cleaning task; `mark_room_available_directly: true` requires `verification_notes`).
 *
 * @param {Record<string, unknown>} [payload]
 * @returns {Record<string, unknown>}
 */
export function sanitizeVerifyCloseMaintenancePayload(payload = {}) {
  const input = payload && typeof payload === 'object' ? payload : {}
  const sanitized = {}

  if (
    Object.prototype.hasOwnProperty.call(input, 'resolution_notes') &&
    input.resolution_notes !== undefined
  ) {
    sanitized.resolution_notes = sanitizeNullableString(input.resolution_notes)
  }

  if (
    Object.prototype.hasOwnProperty.call(input, 'verification_notes') &&
    input.verification_notes !== undefined
  ) {
    sanitized.verification_notes = sanitizeNullableString(input.verification_notes)
  }

  if (
    Object.prototype.hasOwnProperty.call(input, 'mark_room_available_directly') &&
    input.mark_room_available_directly !== undefined
  ) {
    sanitized.mark_room_available_directly = Boolean(input.mark_room_available_directly)
  }

  return sanitized
}

/**
 * Sanitize outgoing PATCH /api/maintenance-requests/{id}/status payloads to match UpdateMaintenanceStatusRequest.
 *
 * @param {Record<string, unknown>} payload
 * @returns {Record<string, unknown>}
 */
export function sanitizeUpdateMaintenanceStatusPayload(payload = {}) {
  const input = payload && typeof payload === 'object' ? payload : {}
  const sanitized = {}

  if (Object.prototype.hasOwnProperty.call(input, 'status') && input.status !== undefined) {
    const status = sanitizeOptionalEnum(input.status)
    if (status !== undefined) {
      sanitized.status = status
    }
  }

  if (Object.prototype.hasOwnProperty.call(input, 'notes') && input.notes !== undefined) {
    sanitized.notes = sanitizeNullableString(input.notes)
  }

  if (
    Object.prototype.hasOwnProperty.call(input, 'resolution_notes') &&
    input.resolution_notes !== undefined
  ) {
    sanitized.resolution_notes = sanitizeNullableString(input.resolution_notes)
  }

  if (
    Object.prototype.hasOwnProperty.call(input, 'verification_notes') &&
    input.verification_notes !== undefined
  ) {
    sanitized.verification_notes = sanitizeNullableString(input.verification_notes)
  }

  if (
    Object.prototype.hasOwnProperty.call(input, 'mark_room_available_directly') &&
    input.mark_room_available_directly !== undefined
  ) {
    sanitized.mark_room_available_directly = Boolean(input.mark_room_available_directly)
  }

  return sanitized
}

/**
 * Sanitize outgoing POST /api/maintenance-requests/{id}/cancel payloads to match CancelMaintenanceRequest.
 * Accepts `{ reason }`, `{ notes }`, or a raw string.
 *
 * @param {Record<string, unknown>|string} [payload]
 * @returns {Record<string, unknown>}
 */
export function sanitizeCancelMaintenancePayload(payload = {}) {
  if (typeof payload === 'string') {
    const reason = sanitizeNullableString(payload)
    return reason !== null ? { reason } : {}
  }

  const input = payload && typeof payload === 'object' ? payload : {}
  const rawReason = input.reason !== undefined ? input.reason : input.notes

  if (rawReason === undefined) {
    return {}
  }

  return {
    reason: sanitizeNullableString(rawReason),
  }
}

export async function listMaintenanceRequests(params = {}) {
  const response = await api.get('/maintenance-requests', { params: cleanParams(params) })
  return response.data
}

export async function getMaintenanceRequest(id) {
  const response = await api.get(`/maintenance-requests/${id}`)
  return response.data
}

export async function createMaintenanceRequest(payload = {}) {
  const response = await api.post(
    '/maintenance-requests',
    sanitizeCreateMaintenanceRequestPayload(payload)
  )
  return response.data
}

export async function assignMaintenanceStaff(id, payload = {}) {
  const response = await api.post(
    `/maintenance-requests/${id}/assign`,
    sanitizeAssignMaintenancePayload(payload)
  )
  return response.data
}

export async function startMaintenanceRequest(id, payload = {}) {
  const response = await api.post(
    `/maintenance-requests/${id}/start`,
    sanitizeStartMaintenancePayload(payload)
  )
  return response.data
}

export async function reportMaintenanceCompletion(id, payload = {}) {
  const response = await api.post(
    `/maintenance-requests/${id}/report-completion`,
    sanitizeReportMaintenanceCompletionPayload(payload)
  )
  return response.data
}

export async function verifyCloseMaintenanceRequest(id, payload = {}) {
  const response = await api.post(
    `/maintenance-requests/${id}/verify-close`,
    sanitizeVerifyCloseMaintenancePayload(payload)
  )
  return response.data
}

export async function updateMaintenanceRequestStatus(id, payload = {}) {
  const response = await api.patch(
    `/maintenance-requests/${id}/status`,
    sanitizeUpdateMaintenanceStatusPayload(payload)
  )
  return response.data
}

export async function cancelMaintenanceRequest(id, payload = {}) {
  const response = await api.post(
    `/maintenance-requests/${id}/cancel`,
    sanitizeCancelMaintenancePayload(payload)
  )
  return response.data
}
