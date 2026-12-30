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
 * Sanitize outgoing POST /api/housekeeping-tasks payloads to match StoreHousekeepingTaskRequest.
 * Omits `assigned_staff_id` when unset so users without `housekeeping.assign` (e.g. Front Desk)
 * never trigger unnecessary 403 assignment checks on create.
 *
 * @param {Record<string, unknown>} payload
 * @returns {Record<string, unknown>}
 */
export function sanitizeCreateHousekeepingTaskPayload(payload = {}) {
  const input = payload && typeof payload === 'object' ? payload : {}
  const sanitized = {}

  if (Object.prototype.hasOwnProperty.call(input, 'room_id') && !isEmptyIdValue(input.room_id)) {
    sanitized.room_id = normalizePositiveId(input.room_id)
  }

  if (Object.prototype.hasOwnProperty.call(input, 'task_type') && input.task_type !== undefined) {
    const taskType = sanitizeOptionalEnum(input.task_type)
    if (taskType !== undefined) {
      sanitized.task_type = taskType
    }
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

  if (
    Object.prototype.hasOwnProperty.call(input, 'scheduled_for') &&
    input.scheduled_for !== undefined &&
    input.scheduled_for !== null
  ) {
    const trimmed = String(input.scheduled_for).trim()
    if (trimmed !== '') {
      sanitized.scheduled_for = trimmed
    }
  }

  if (Object.prototype.hasOwnProperty.call(input, 'notes') && input.notes !== undefined) {
    sanitized.notes = sanitizeNullableString(input.notes)
  }

  return sanitized
}

/**
 * Sanitize outgoing POST /api/housekeeping-tasks/{id}/assign payloads to match AssignHousekeepingTaskRequest.
 * Accepts `{ assigned_staff_id }`, `{ staff_profile_id }`, or a raw numeric ID.
 *
 * @param {Record<string, unknown>|number|string} payload
 * @returns {Record<string, unknown>}
 */
export function sanitizeAssignHousekeepingPayload(payload = {}) {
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
 * Sanitize outgoing POST /api/housekeeping-tasks/{id}/start payloads.
 *
 * @param {Record<string, unknown>|string} [payload]
 * @returns {Record<string, unknown>}
 */
export function sanitizeStartHousekeepingPayload(payload = {}) {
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
 * Sanitize outgoing POST /api/housekeeping-tasks/{id}/report-completion payloads.
 *
 * @param {Record<string, unknown>|string} [payload]
 * @returns {Record<string, unknown>}
 */
export function sanitizeReportHousekeepingCompletionPayload(payload = {}) {
  if (typeof payload === 'string') {
    const completionNotes = sanitizeNullableString(payload)
    return completionNotes !== null ? { completion_notes: completionNotes } : {}
  }

  const input = payload && typeof payload === 'object' ? payload : {}
  const sanitized = {}

  if (
    Object.prototype.hasOwnProperty.call(input, 'completion_notes') &&
    input.completion_notes !== undefined
  ) {
    sanitized.completion_notes = sanitizeNullableString(input.completion_notes)
  }

  return sanitized
}

/**
 * Sanitize outgoing POST /api/housekeeping-tasks/{id}/confirm-readiness payloads.
 *
 * @param {Record<string, unknown>} [payload]
 * @returns {Record<string, unknown>}
 */
export function sanitizeConfirmHousekeepingReadinessPayload(payload = {}) {
  const input = payload && typeof payload === 'object' ? payload : {}
  const sanitized = {}

  if (
    Object.prototype.hasOwnProperty.call(input, 'verification_notes') &&
    input.verification_notes !== undefined
  ) {
    sanitized.verification_notes = sanitizeNullableString(input.verification_notes)
  }

  if (
    Object.prototype.hasOwnProperty.call(input, 'completion_notes') &&
    input.completion_notes !== undefined
  ) {
    sanitized.completion_notes = sanitizeNullableString(input.completion_notes)
  }

  return sanitized
}

/**
 * Sanitize outgoing PATCH /api/housekeeping-tasks/{id}/status payloads to match UpdateHousekeepingStatusRequest.
 *
 * @param {Record<string, unknown>} payload
 * @returns {Record<string, unknown>}
 */
export function sanitizeUpdateHousekeepingStatusPayload(payload = {}) {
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
    Object.prototype.hasOwnProperty.call(input, 'completion_notes') &&
    input.completion_notes !== undefined
  ) {
    sanitized.completion_notes = sanitizeNullableString(input.completion_notes)
  }

  if (
    Object.prototype.hasOwnProperty.call(input, 'verification_notes') &&
    input.verification_notes !== undefined
  ) {
    sanitized.verification_notes = sanitizeNullableString(input.verification_notes)
  }

  return sanitized
}

/**
 * Sanitize outgoing POST /api/housekeeping-tasks/{id}/cancel payloads to match CancelHousekeepingTaskRequest.
 * Accepts `{ reason }`, `{ notes }`, or a raw string.
 *
 * @param {Record<string, unknown>|string} [payload]
 * @returns {Record<string, unknown>}
 */
export function sanitizeCancelHousekeepingPayload(payload = {}) {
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

export async function listHousekeepingTasks(params = {}) {
  const response = await api.get('/housekeeping-tasks', { params: cleanParams(params) })
  return response.data
}

export async function getHousekeepingTask(id) {
  const response = await api.get(`/housekeeping-tasks/${id}`)
  return response.data
}

export async function createHousekeepingTask(payload = {}) {
  const response = await api.post(
    '/housekeeping-tasks',
    sanitizeCreateHousekeepingTaskPayload(payload)
  )
  return response.data
}

export async function assignHousekeepingStaff(id, payload = {}) {
  const response = await api.post(
    `/housekeeping-tasks/${id}/assign`,
    sanitizeAssignHousekeepingPayload(payload)
  )
  return response.data
}

export async function startHousekeepingTask(id, payload = {}) {
  const response = await api.post(
    `/housekeeping-tasks/${id}/start`,
    sanitizeStartHousekeepingPayload(payload)
  )
  return response.data
}

export async function reportHousekeepingCompletion(id, payload = {}) {
  const response = await api.post(
    `/housekeeping-tasks/${id}/report-completion`,
    sanitizeReportHousekeepingCompletionPayload(payload)
  )
  return response.data
}

export async function confirmHousekeepingReadiness(id, payload = {}) {
  const response = await api.post(
    `/housekeeping-tasks/${id}/confirm-readiness`,
    sanitizeConfirmHousekeepingReadinessPayload(payload)
  )
  return response.data
}

export async function updateHousekeepingTaskStatus(id, payload = {}) {
  const response = await api.patch(
    `/housekeeping-tasks/${id}/status`,
    sanitizeUpdateHousekeepingStatusPayload(payload)
  )
  return response.data
}

export async function cancelHousekeepingTask(id, payload = {}) {
  const response = await api.post(
    `/housekeeping-tasks/${id}/cancel`,
    sanitizeCancelHousekeepingPayload(payload)
  )
  return response.data
}

export async function deleteHousekeepingTask(id) {
  const response = await api.delete(`/housekeeping-tasks/${id}`)
  return response.data
}
