import { ref, computed } from 'vue'
import {
  getSettings as apiGetSettings,
  updateSettingsGroup as apiUpdateSettingsGroup,
  SETTINGS_GROUPS,
  CURRENCY_OPTIONS,
  DATE_FORMAT_OPTIONS,
  TIMEZONE_OPTIONS,
  LANGUAGE_OPTIONS,
  RESERVATION_DEFAULT_STATUS_OPTIONS,
  RESERVATION_DEFAULT_PAYMENT_METHOD_OPTIONS,
  normalizeSettingsGroup,
  isValidSettingsGroup,
  assertValidSettingsGroup,
} from '@/services/settingsService'
import { parseApiError } from '@/services/errorUtils'
import { getSessionGeneration, registerSessionCleanup } from '@/services/sessionState'

export {
  SETTINGS_GROUPS,
  CURRENCY_OPTIONS,
  DATE_FORMAT_OPTIONS,
  TIMEZONE_OPTIONS,
  LANGUAGE_OPTIONS,
  RESERVATION_DEFAULT_STATUS_OPTIONS,
  RESERVATION_DEFAULT_PAYMENT_METHOD_OPTIONS,
  normalizeSettingsGroup,
  isValidSettingsGroup,
}

function isCanceledRequest(error) {
  return (
    error?.code === 'ERR_CANCELED' ||
    error?.name === 'CanceledError' ||
    error?.name === 'AbortError'
  )
}

function cloneValue(val) {
  if (val === null || val === undefined) return val
  return JSON.parse(JSON.stringify(val))
}

function createEmptyGroupMap(initialValue) {
  return {
    hotel_profile: typeof initialValue === 'function' ? initialValue() : initialValue,
    general: typeof initialValue === 'function' ? initialValue() : initialValue,
    reservation: typeof initialValue === 'function' ? initialValue() : initialValue,
    notifications: typeof initialValue === 'function' ? initialValue() : initialValue,
  }
}

function normalizeGroupMeta(incoming) {
  if (!incoming || typeof incoming !== 'object') {
    return {
      updated_at: null,
      updated_by: null,
    }
  }

  return {
    updated_at: incoming.updated_at ?? null,
    updated_by:
      incoming.updated_by && typeof incoming.updated_by === 'object'
        ? {
            id: Number(incoming.updated_by.id) || null,
            name: incoming.updated_by.name || '',
            email: incoming.updated_by.email || '',
          }
        : null,
  }
}

// Shared reactive server-backed settings state
const settings = ref(createEmptyGroupMap(null))
const groupMeta = ref(createEmptyGroupMap(() => ({ updated_at: null, updated_by: null })))
const hasLoaded = ref(false)
const isLoading = ref(false)
const loadError = ref('')
const parsedLoadError = ref(null)

const savingGroups = ref(createEmptyGroupMap(false))
const saveErrors = ref(createEmptyGroupMap(''))
const fieldErrorsByGroup = ref(createEmptyGroupMap(() => ({})))

let latestLoadRequestId = 0
let activeLoadAbortController = null

function resetSettingsSessionState() {
  latestLoadRequestId++
  if (activeLoadAbortController) {
    activeLoadAbortController.abort()
    activeLoadAbortController = null
  }
  settings.value = createEmptyGroupMap(null)
  groupMeta.value = createEmptyGroupMap(() => ({ updated_at: null, updated_by: null }))
  hasLoaded.value = false
  isLoading.value = false
  loadError.value = ''
  parsedLoadError.value = null
  savingGroups.value = createEmptyGroupMap(false)
  saveErrors.value = createEmptyGroupMap('')
  fieldErrorsByGroup.value = createEmptyGroupMap(() => ({}))
}

registerSessionCleanup('settings', resetSettingsSessionState)

export function useSettingsApi() {
  const isSaving = computed(() => Object.values(savingGroups.value).some(Boolean))

  function isGroupSaving(group) {
    const normalized = normalizeSettingsGroup(group)
    return Boolean(savingGroups.value[normalized])
  }

  function clearGroupErrors(group) {
    const normalized = assertValidSettingsGroup(group)
    saveErrors.value = {
      ...saveErrors.value,
      [normalized]: '',
    }
    fieldErrorsByGroup.value = {
      ...fieldErrorsByGroup.value,
      [normalized]: {},
    }
  }

  function getGroupSnapshot(group) {
    const normalized = assertValidSettingsGroup(group)
    const current = settings.value[normalized]
    return current ? cloneValue(current) : null
  }

  function cancelPendingLoad() {
    latestLoadRequestId++
    if (activeLoadAbortController) {
      activeLoadAbortController.abort()
      activeLoadAbortController = null
    }
    isLoading.value = false
  }

  async function fetchSettings() {
    if (activeLoadAbortController) {
      activeLoadAbortController.abort()
      activeLoadAbortController = null
    }

    const controller = typeof AbortController !== 'undefined' ? new AbortController() : null
    activeLoadAbortController = controller

    const sessionGen = getSessionGeneration()
    const requestId = ++latestLoadRequestId
    isLoading.value = true
    loadError.value = ''
    parsedLoadError.value = null

    try {
      const config = controller ? { signal: controller.signal } : {}
      const response = await apiGetSettings(config)
      if (requestId !== latestLoadRequestId || sessionGen !== getSessionGeneration()) return null

      const incomingData = response?.data && typeof response.data === 'object' ? response.data : {}
      const incomingMeta = response?.meta && typeof response.meta === 'object' ? response.meta : {}

      const nextSettings = createEmptyGroupMap(null)
      const nextMeta = createEmptyGroupMap(() => ({ updated_at: null, updated_by: null }))

      for (const group of SETTINGS_GROUPS) {
        if (incomingData[group] && typeof incomingData[group] === 'object') {
          nextSettings[group] = cloneValue(incomingData[group])
        }
        nextMeta[group] = normalizeGroupMeta(incomingMeta[group])
      }

      settings.value = nextSettings
      groupMeta.value = nextMeta
      hasLoaded.value = true
      return response
    } catch (error) {
      if (
        requestId !== latestLoadRequestId ||
        sessionGen !== getSessionGeneration() ||
        isCanceledRequest(error)
      ) {
        return null
      }

      const parsed = parseApiError(error, 'Unable to load hotel settings.')
      loadError.value = parsed.message
      parsedLoadError.value = parsed
      return null
    } finally {
      if (requestId === latestLoadRequestId && sessionGen === getSessionGeneration()) {
        isLoading.value = false
        activeLoadAbortController = null
      }
    }
  }

  async function refreshSettings() {
    return fetchSettings()
  }

  /**
   * Update a single settings group via PATCH /api/settings/{group}.
   * Prevents duplicate in-flight submissions for the same group and reconciles
   * ONLY the updated group from the authoritative backend response so unsaved
   * edits in other groups are never overwritten.
   */
  async function updateGroup(group, payload = {}) {
    const normalizedGroup = assertValidSettingsGroup(group)

    if (savingGroups.value[normalizedGroup]) {
      return null
    }

    const sessionGen = getSessionGeneration()

    savingGroups.value = {
      ...savingGroups.value,
      [normalizedGroup]: true,
    }
    clearGroupErrors(normalizedGroup)

    try {
      const response = await apiUpdateSettingsGroup(normalizedGroup, payload)
      if (sessionGen !== getSessionGeneration()) return null

      if (response?.data && typeof response.data === 'object') {
        settings.value = {
          ...settings.value,
          [normalizedGroup]: cloneValue(response.data),
        }
      }

      if (response?.meta && typeof response.meta === 'object') {
        groupMeta.value = {
          ...groupMeta.value,
          [normalizedGroup]: normalizeGroupMeta(response.meta),
        }
      }

      hasLoaded.value = true
      return response
    } catch (error) {
      if (sessionGen !== getSessionGeneration()) return null
      const parsed = parseApiError(error, 'Unable to save settings.')
      saveErrors.value = {
        ...saveErrors.value,
        [normalizedGroup]: parsed.message,
      }
      fieldErrorsByGroup.value = {
        ...fieldErrorsByGroup.value,
        [normalizedGroup]: parsed.firstFieldErrors,
      }
      throw error
    } finally {
      if (sessionGen === getSessionGeneration()) {
        savingGroups.value = {
          ...savingGroups.value,
          [normalizedGroup]: false,
        }
      }
    }
  }

  return {
    settings,
    groupMeta,
    hasLoaded,
    isLoading,
    loadError,
    parsedLoadError,
    savingGroups,
    isSaving,
    saveErrors,
    fieldErrorsByGroup,
    isGroupSaving,
    clearGroupErrors,
    getGroupSnapshot,
    fetchSettings,
    refreshSettings,
    updateGroup,
    cancelPendingLoad,
  }
}
