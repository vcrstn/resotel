import { ref } from 'vue'

export const SETTINGS_STORAGE_KEY = 'resotel_settings_v1'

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

export const DEFAULT_SETTINGS = {
  hotelProfile: {
    hotelName: 'Resotel',
    logoDataUrl: '',
    address: 'Makati Avenue, Makati City, Metro Manila',
    contactNumber: '+63 2 8888 4500',
    email: 'frontdesk@resotel.hotel',
    website: 'https://resotel.hotel',
  },
  general: {
    currency: 'PHP',
    dateFormat: 'MMM D, YYYY',
    timezone: 'Asia/Manila',
    language: 'English',
  },
  reservation: {
    defaultCheckInTime: '14:00',
    defaultCheckOutTime: '12:00',
    defaultStatus: 'Confirmed',
    defaultPaymentMethod: 'Card',
  },
  notifications: {
    newReservations: true,
    reservationUpdates: true,
    paymentNotifications: true,
    checkInNotifications: true,
    checkOutNotifications: true,
    housekeepingUpdates: true,
    maintenanceRequests: true,
  },
  account: {
    name: 'Admin User',
    email: 'admin@resotel.hotel',
    role: 'Front Desk Manager',
  },
}

function cloneSection(section) {
  return JSON.parse(JSON.stringify(section))
}

function loadPersistedSettings() {
  const base = cloneSection(DEFAULT_SETTINGS)
  if (typeof window === 'undefined' || !window.localStorage) {
    return base
  }
  try {
    const raw = window.localStorage.getItem(SETTINGS_STORAGE_KEY)
    if (!raw) return base
    const parsed = JSON.parse(raw)
    if (!parsed || typeof parsed !== 'object') return base
    return {
      hotelProfile: { ...base.hotelProfile, ...(parsed.hotelProfile || {}) },
      general: { ...base.general, ...(parsed.general || {}) },
      reservation: { ...base.reservation, ...(parsed.reservation || {}) },
      notifications: { ...base.notifications, ...(parsed.notifications || {}) },
      account: { ...base.account, ...(parsed.account || {}) },
    }
  } catch {
    return base
  }
}

function persistSettings(state) {
  if (typeof window === 'undefined' || !window.localStorage) return
  try {
    window.localStorage.setItem(SETTINGS_STORAGE_KEY, JSON.stringify(state))
  } catch {
    // Ignore storage quota / restricted storage errors cleanly
  }
}

const settingsState = ref(loadPersistedSettings())

export function useSettingsManagement() {
  function getSectionSnapshot(sectionKey) {
    return cloneSection(settingsState.value[sectionKey] || {})
  }

  function saveSection(sectionKey, payload) {
    if (!Object.prototype.hasOwnProperty.call(settingsState.value, sectionKey)) {
      throw new Error(`Unknown settings section: ${sectionKey}`)
    }

    const sanitized = cloneSection(payload)

    if (sectionKey === 'hotelProfile') {
      sanitized.hotelName = String(sanitized.hotelName || '').trim()
      sanitized.address = String(sanitized.address || '').trim()
      sanitized.contactNumber = String(sanitized.contactNumber || '').trim()
      sanitized.email = String(sanitized.email || '').trim()
      sanitized.website = String(sanitized.website || '').trim()

      if (!sanitized.hotelName) throw new Error('Hotel name is required.')
      if (!sanitized.address) throw new Error('Address is required.')
      if (!sanitized.contactNumber) throw new Error('Contact number is required.')
      if (!sanitized.email || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(sanitized.email)) {
        throw new Error('Please enter a valid hotel email address.')
      }
    }

    if (sectionKey === 'reservation') {
      if (!sanitized.defaultCheckInTime || !sanitized.defaultCheckOutTime) {
        throw new Error('Default check-in and check-out times are required.')
      }
    }

    if (sectionKey === 'account') {
      sanitized.name = String(sanitized.name || '').trim()
      sanitized.email = String(sanitized.email || '').trim()
      if (!sanitized.name) throw new Error('Account name is required.')
      if (!sanitized.email || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(sanitized.email)) {
        throw new Error('Please enter a valid account email address.')
      }
      sanitized.role = settingsState.value.account.role
    }

    settingsState.value = {
      ...settingsState.value,
      [sectionKey]: {
        ...settingsState.value[sectionKey],
        ...sanitized,
      },
    }

    persistSettings(settingsState.value)
    return cloneSection(settingsState.value[sectionKey])
  }

  function resetAllSettingsToDefaults() {
    settingsState.value = cloneSection(DEFAULT_SETTINGS)
    persistSettings(settingsState.value)
    return cloneSection(settingsState.value)
  }

  return {
    settingsState,
    getSectionSnapshot,
    saveSection,
    resetAllSettingsToDefaults,
  }
}
