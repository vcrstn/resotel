import api from '@/services/api'

export const SETTINGS_GROUPS = [
  'hotel_profile',
  'general',
  'reservation',
  'notifications',
]

export const CURRENCY_OPTIONS = [
  { title: 'Philippine Peso (PHP / ₱)', value: 'PHP' },
  { title: 'US Dollar (USD / $)', value: 'USD' },
  { title: 'Euro (EUR / €)', value: 'EUR' },
]

export const DATE_FORMAT_OPTIONS = [
  { title: 'MMM D, YYYY (Dec 5, 2026)', value: 'MMM D, YYYY' },
  { title: 'MM/DD/YYYY (12/05/2026)', value: 'MM/DD/YYYY' },
  { title: 'DD/MM/YYYY (05/12/2026)', value: 'DD/MM/YYYY' },
  { title: 'YYYY-MM-DD (2026-12-05)', value: 'YYYY-MM-DD' },
]

export const TIMEZONE_OPTIONS = [
  { title: 'Asia/Manila (GMT+8)', value: 'Asia/Manila' },
  { title: 'Asia/Singapore (GMT+8)', value: 'Asia/Singapore' },
  { title: 'Asia/Tokyo (GMT+9)', value: 'Asia/Tokyo' },
  { title: 'UTC (GMT+0)', value: 'UTC' },
]

export const LANGUAGE_OPTIONS = [
  { title: 'English', value: 'English' },
  { title: 'Filipino', value: 'Filipino' },
]

export const RESERVATION_DEFAULT_STATUS_OPTIONS = [
  { title: 'Confirmed', value: 'confirmed' },
  { title: 'Pending', value: 'pending' },
]

export const RESERVATION_DEFAULT_PAYMENT_METHOD_OPTIONS = [
  { title: 'Cash', value: 'cash' },
  { title: 'Card', value: 'card' },
  { title: 'Online', value: 'online' },
]

const GROUP_ALLOWED_KEYS = {
  hotel_profile: ['hotel_name', 'logo_url', 'address', 'contact_number', 'email', 'website'],
  general: ['currency', 'date_format', 'timezone', 'language'],
  reservation: [
    'default_check_in_time',
    'default_check_out_time',
    'default_status',
    'default_payment_method',
  ],
  notifications: [
    'new_reservations',
    'reservation_updates',
    'payment_notifications',
    'check_in_notifications',
    'check_out_notifications',
    'housekeeping_updates',
    'maintenance_requests',
  ],
}

export function normalizeSettingsGroup(group) {
  if (typeof group !== 'string') return ''
  return group.trim().toLowerCase()
}

export function isValidSettingsGroup(group) {
  return SETTINGS_GROUPS.includes(normalizeSettingsGroup(group))
}

export function assertValidSettingsGroup(group) {
  const normalized = normalizeSettingsGroup(group)
  if (!SETTINGS_GROUPS.includes(normalized)) {
    throw new Error(
      `Unsupported settings group: "${String(group ?? '')}". Expected one of: ${SETTINGS_GROUPS.join(', ')}.`
    )
  }
  return normalized
}

function sanitizeNullableTrimmedString(value) {
  if (value === null) return null
  const trimmed = String(value).trim()
  return trimmed === '' ? null : trimmed
}

/**
 * Sanitize outgoing PATCH /api/settings/{group} payloads strictly to the keys
 * accepted by UpdateSettingsRequest for that group.
 *
 * @param {string} group
 * @param {Record<string, unknown>} [payload]
 * @returns {Record<string, unknown>}
 */
export function sanitizeSettingsGroupPayload(group, payload = {}) {
  const normalizedGroup = assertValidSettingsGroup(group)
  const input = payload && typeof payload === 'object' ? payload : {}
  const allowedKeys = GROUP_ALLOWED_KEYS[normalizedGroup]
  const sanitized = {}

  for (const key of allowedKeys) {
    if (!Object.prototype.hasOwnProperty.call(input, key) || input[key] === undefined) {
      continue
    }

    const raw = input[key]

    if (normalizedGroup === 'notifications') {
      sanitized[key] = raw
      continue
    }

    if (normalizedGroup === 'general' && key === 'currency') {
      sanitized[key] = raw === null ? null : String(raw).trim().toUpperCase() || null
      continue
    }

    if (
      normalizedGroup === 'reservation' &&
      (key === 'default_status' || key === 'default_payment_method')
    ) {
      sanitized[key] = raw === null ? null : String(raw).trim().toLowerCase() || null
      continue
    }

    sanitized[key] = sanitizeNullableTrimmedString(raw)
  }

  return sanitized
}

/**
 * Fetch all database-backed settings groups and per-group update metadata.
 *
 * @param {import('axios').AxiosRequestConfig} [config]
 * @returns {Promise<{ data: Record<string, any>, meta: Record<string, any> }>}
 */
export async function getSettings(config = {}) {
  const response = await api.get('/settings', config)
  return response.data
}

/**
 * Update a single validated settings group via PATCH /api/settings/{group}.
 *
 * @param {string} group
 * @param {Record<string, unknown>} [payload]
 * @param {import('axios').AxiosRequestConfig} [config]
 * @returns {Promise<{ message: string, group: string, data: Record<string, any>, meta: Record<string, any> }>}
 */
export async function updateSettingsGroup(group, payload = {}, config = {}) {
  const normalizedGroup = assertValidSettingsGroup(group)
  const response = await api.patch(
    `/settings/${normalizedGroup}`,
    sanitizeSettingsGroupPayload(normalizedGroup, payload),
    config
  )
  return response.data
}

/**
 * Fetch safe public branding (hotel name and resolved logo URL).
 */
export async function getPublicBranding(config = {}) {
  const response = await api.get('/public/branding', config)
  return response.data
}

/**
 * Fetch the Hotel Profile visible to all authenticated staff roles.
 */
export async function getHotelProfile(config = {}) {
  const response = await api.get('/hotel-profile', config)
  return response.data
}

/**
 * Update Hotel Profile text fields (Admin-only on backend).
 */
export async function updateHotelProfile(payload = {}, config = {}) {
  const sanitized = {
    hotel_name: sanitizeNullableTrimmedString(payload.hotel_name ?? '') ?? '',
    address: sanitizeNullableTrimmedString(payload.address ?? '') ?? '',
    contact_number: sanitizeNullableTrimmedString(payload.contact_number ?? '') ?? '',
    email: sanitizeNullableTrimmedString(payload.email ?? '') ?? '',
    website: sanitizeNullableTrimmedString(payload.website ?? null),
  }
  const response = await api.patch('/hotel-profile', sanitized, config)
  return response.data
}

/**
 * Upload or replace the persistent Hotel Logo image (Admin-only on backend).
 */
export async function uploadHotelLogo(file, config = {}) {
  const formData = new FormData()
  formData.append('logo', file)

  const response = await api.post('/hotel-profile/logo', formData, {
    timeout: 30000,
    ...config,
  })
  return response.data
}

/**
 * Remove the custom Hotel Logo and restore the default Resotel crest (Admin-only on backend).
 */
export async function removeHotelLogo(config = {}) {
  const response = await api.delete('/hotel-profile/logo', config)
  return response.data
}
