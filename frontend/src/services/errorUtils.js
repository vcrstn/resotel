/**
 * Centralized API error normalization utilities for Resotel frontend modules.
 * Keeps Axios decoupled from UI notification libraries while providing a
 * consistent error shape for composables, forms, and pages.
 */

/**
 * Extract normalized Laravel 422 field-level validation errors as `{ field: string[] }`.
 *
 * @param {unknown} error
 * @returns {Record<string, string[]>}
 */
export function extractFieldErrors(error) {
  const rawErrors = error?.response?.data?.errors
  if (!rawErrors || typeof rawErrors !== 'object') {
    return {}
  }

  const normalized = {}
  for (const [field, messages] of Object.entries(rawErrors)) {
    if (Array.isArray(messages)) {
      const cleaned = messages
        .map((msg) => String(msg ?? '').trim())
        .filter(Boolean)
      if (cleaned.length > 0) {
        normalized[field] = cleaned
      }
    } else if (typeof messages === 'string' && messages.trim() !== '') {
      normalized[field] = [messages.trim()]
    }
  }

  return normalized
}

/**
 * Extract the first error message per field as `{ field: string }` for Vuetify inputs.
 *
 * @param {unknown} error
 * @returns {Record<string, string>}
 */
export function extractFirstFieldErrors(error) {
  const fieldErrors = extractFieldErrors(error)
  const firstErrors = {}

  for (const [field, messages] of Object.entries(fieldErrors)) {
    if (messages.length > 0) {
      firstErrors[field] = messages[0]
    }
  }

  return firstErrors
}

/**
 * Normalize an Axios/API error into a consistent structured object.
 *
 * @param {unknown} error
 * @param {string} [fallback]
 * @returns {{
 *   status: number | null,
 *   code: string,
 *   message: string,
 *   fieldErrors: Record<string, string[]>,
 *   firstFieldErrors: Record<string, string>,
 *   isUnauthorized: boolean,
 *   isForbidden: boolean,
 *   isValidationError: boolean,
 *   isServerError: boolean,
 *   isNetworkError: boolean,
 *   isTimeout: boolean,
 * }}
 */
export function parseApiError(error, fallback = 'An unexpected error occurred. Please try again.') {
  const fieldErrors = extractFieldErrors(error)
  const firstFieldErrors = extractFirstFieldErrors(error)

  if (error?.isResotelConfigError) {
    return {
      status: null,
      code: 'CONFIG_ERROR',
      message: String(error.message || fallback),
      fieldErrors: {},
      firstFieldErrors: {},
      isUnauthorized: false,
      isForbidden: false,
      isValidationError: false,
      isServerError: false,
      isNetworkError: false,
      isTimeout: false,
    }
  }

  const response = error?.response
  const status = typeof response?.status === 'number' ? response.status : null
  const rawMessage = typeof response?.data?.message === 'string' ? response.data.message.trim() : ''

  if (error?.code === 'ECONNABORTED') {
    return {
      status: null,
      code: 'TIMEOUT',
      message: 'The server took too long to respond. Please try again.',
      fieldErrors: {},
      firstFieldErrors: {},
      isUnauthorized: false,
      isForbidden: false,
      isValidationError: false,
      isServerError: false,
      isNetworkError: true,
      isTimeout: true,
    }
  }

  if (!response) {
    return {
      status: null,
      code: 'NETWORK_ERROR',
      message: 'Unable to reach the Resotel API server. Please ensure the backend is running.',
      fieldErrors: {},
      firstFieldErrors: {},
      isUnauthorized: false,
      isForbidden: false,
      isValidationError: false,
      isServerError: false,
      isNetworkError: true,
      isTimeout: false,
    }
  }

  const firstFieldKey = Object.keys(firstFieldErrors)[0]
  const firstValidationMessage = firstFieldKey ? firstFieldErrors[firstFieldKey] : ''

  if (status === 422) {
    return {
      status,
      code: 'VALIDATION_ERROR',
      message: firstValidationMessage || rawMessage || 'Please review the highlighted fields and try again.',
      fieldErrors,
      firstFieldErrors,
      isUnauthorized: false,
      isForbidden: false,
      isValidationError: true,
      isServerError: false,
      isNetworkError: false,
      isTimeout: false,
    }
  }

  if (status === 401) {
    return {
      status,
      code: 'UNAUTHORIZED',
      message: rawMessage || 'Your session has expired. Please sign in again.',
      fieldErrors: {},
      firstFieldErrors: {},
      isUnauthorized: true,
      isForbidden: false,
      isValidationError: false,
      isServerError: false,
      isNetworkError: false,
      isTimeout: false,
    }
  }

  if (status === 403) {
    return {
      status,
      code: 'FORBIDDEN',
      message: rawMessage || 'You do not have permission to perform this action.',
      fieldErrors: {},
      firstFieldErrors: {},
      isUnauthorized: false,
      isForbidden: true,
      isValidationError: false,
      isServerError: false,
      isNetworkError: false,
      isTimeout: false,
    }
  }

  if (status === 404) {
    return {
      status,
      code: 'NOT_FOUND',
      message: rawMessage || 'The requested resource could not be found.',
      fieldErrors: {},
      firstFieldErrors: {},
      isUnauthorized: false,
      isForbidden: false,
      isValidationError: false,
      isServerError: false,
      isNetworkError: false,
      isTimeout: false,
    }
  }

  if (status === 409) {
    return {
      status,
      code: 'CONFLICT',
      message: rawMessage || 'This action conflicts with the current record state. Please refresh and try again.',
      fieldErrors: {},
      firstFieldErrors: {},
      isUnauthorized: false,
      isForbidden: false,
      isValidationError: false,
      isServerError: false,
      isNetworkError: false,
      isTimeout: false,
    }
  }

  if (status === 429) {
    const rawRetryAfter =
      response?.data?.retry_after ??
      response?.headers?.['retry-after'] ??
      response?.headers?.['Retry-After']
    const parsedRetry = Number.parseInt(String(rawRetryAfter ?? ''), 10)
    const retryAfter = Number.isFinite(parsedRetry) && parsedRetry > 0 ? parsedRetry : null
    const friendlyMessage = retryAfter
      ? `Too many attempts. Please wait ${retryAfter} seconds and try again.`
      : rawMessage || 'Too many requests. Please wait a moment and try again.'

    return {
      status,
      code: 'TOO_MANY_REQUESTS',
      message: friendlyMessage,
      fieldErrors: {},
      firstFieldErrors: {},
      isUnauthorized: false,
      isForbidden: false,
      isValidationError: false,
      isRateLimited: true,
      retryAfter,
      isServerError: false,
      isNetworkError: false,
      isTimeout: false,
    }
  }

  if (status !== null && status >= 500) {
    return {
      status,
      code: 'SERVER_ERROR',
      message: 'An unexpected server error occurred. Please try again later.',
      fieldErrors: {},
      firstFieldErrors: {},
      isUnauthorized: false,
      isForbidden: false,
      isValidationError: false,
      isServerError: true,
      isNetworkError: false,
      isTimeout: false,
    }
  }

  return {
    status,
    code: 'API_ERROR',
    message: rawMessage || fallback,
    fieldErrors,
    firstFieldErrors,
    isUnauthorized: false,
    isForbidden: false,
    isValidationError: false,
    isServerError: false,
    isNetworkError: false,
    isTimeout: false,
  }
}

/**
 * Extract a user-facing error message from an API error.
 *
 * @param {unknown} error
 * @param {string} [fallback]
 * @returns {string}
 */
export function extractApiErrorMessage(error, fallback = 'An unexpected error occurred. Please try again.') {
  return parseApiError(error, fallback).message
}

/**
 * Helper predicates for common API error categories.
 */
export function isPermissionDeniedError(error) {
  return error?.response?.status === 403
}

export function isValidationError(error) {
  return error?.response?.status === 422
}
