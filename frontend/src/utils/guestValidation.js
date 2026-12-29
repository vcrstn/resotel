export const PH_COUNTRY_CODE = '+63'
export const PH_MOBILE_DIGIT_LENGTH = 10

export const GUEST_PREDEFINED_NATIONALITIES = [
  'Filipino',
  'American',
  'British',
  'Canadian',
  'Australian',
  'Japanese',
  'Korean',
  'Chinese',
  'Indian',
]

export const GUEST_NATIONALITY_OTHER = 'Others'

export const GUEST_NATIONALITY_OPTIONS = [
  ...GUEST_PREDEFINED_NATIONALITIES,
  GUEST_NATIONALITY_OTHER,
]

export const GUEST_ID_TYPE_MAX_LENGTHS = {
  Passport: 20,
  "Driver's License": 20,
  'National ID (PhilSys)': 20,
  'SSS / UMID': 16,
  'PRC ID': 15,
  'Voter ID': 25,
  Other: 30,
}

export const GUEST_DEFAULT_ID_NUMBER_MAX_LENGTH = 30
export const GUEST_ID_TYPES = Object.keys(GUEST_ID_TYPE_MAX_LENGTHS)
export const GUEST_ID_NUMBER_REGEX = /^[A-Za-z0-9\s\-/.]+$/

/**
 * Extract up to 10 local Philippine mobile digits from pasted or pre-filled input.
 *
 * Examples:
 * - "09171234567"      -> "9171234567"
 * - "+639171234567"    -> "9171234567"
 * - "+63 917 123 4567" -> "9171234567"
 * - "639171234567"     -> "9171234567"
 * - "9171234567"       -> "9171234567"
 */
export function extractPhilippineMobileDigits(rawValue) {
  if (rawValue === null || rawValue === undefined) return ''
  const raw = String(rawValue).trim()
  if (!raw) return ''

  let digits = raw.replace(/\D/g, '')
  if (!digits) return ''

  if (raw.startsWith('+63') && digits.startsWith('63')) {
    digits = digits.slice(2)
  } else if (digits.startsWith('63') && digits.length >= 11) {
    digits = digits.slice(2)
  }

  if (digits.startsWith('0') && digits.length >= 2) {
    digits = digits.slice(1)
  }

  return digits.slice(0, PH_MOBILE_DIGIT_LENGTH)
}

/**
 * Normalize a value into canonical backend format "+639XXXXXXXXX" (or "" when empty).
 */
export function normalizePhilippineMobile(value) {
  const digits = extractPhilippineMobileDigits(value)
  if (!digits) return ''
  return `${PH_COUNTRY_CODE}${digits}`
}

/**
 * Validate a Philippine mobile number (either "+639XXXXXXXXX", "+63 9XXXXXXXXX", or 10 digits).
 */
export function validatePhilippineMobile(value, { required = true } = {}) {
  const digits = extractPhilippineMobileDigits(value)

  if (!digits) {
    return required ? 'Contact number is required.' : true
  }

  if (!digits.startsWith('9')) {
    return 'Philippine mobile numbers must start with 9 (e.g., +63 9171234567).'
  }

  if (digits.length !== PH_MOBILE_DIGIT_LENGTH) {
    return 'Enter all 10 digits after +63 (e.g., +63 9171234567).'
  }

  return true
}

export function getIdNumberMaxLength(idType) {
  if (!idType) return GUEST_DEFAULT_ID_NUMBER_MAX_LENGTH
  return GUEST_ID_TYPE_MAX_LENGTHS[idType] ?? GUEST_DEFAULT_ID_NUMBER_MAX_LENGTH
}

export function validateIdNumber(value, idType) {
  const trimmed = String(value ?? '').trim()
  if (!trimmed) return true

  const maxLength = getIdNumberMaxLength(idType)
  if (trimmed.length > maxLength) {
    return `ID number cannot exceed ${maxLength} characters for ${idType || 'this ID type'}.`
  }

  if (!GUEST_ID_NUMBER_REGEX.test(trimmed)) {
    return 'Use letters, numbers, spaces, hyphens (-), slashes (/), or periods (.) only.'
  }

  return true
}
