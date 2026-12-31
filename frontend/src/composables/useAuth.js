import { computed, ref } from 'vue'
import api, { configureApiAuth } from '@/services/api'
import {
  updateAccountProfile as apiUpdateAccountProfile,
  uploadAccountAvatar as apiUploadAccountAvatar,
  removeAccountAvatar as apiRemoveAccountAvatar,
  changeAccountPassword as apiChangeAccountPassword,
} from '@/services/accountService'
import { extractApiErrorMessage } from '@/services/errorUtils'
import { getSessionGeneration, resetSessionState } from '@/services/sessionState'

const AUTH_STORAGE_KEY = 'resotel_auth_session_v1'

const token = ref(null)
const expiresAt = ref(null)
const rememberMe = ref(false)
const user = ref(null)
const isInitialized = ref(false)
const isLoading = ref(false)

let initPromise = null
let unauthorizedCallback = null

function getStorage(persistent) {
  if (typeof window === 'undefined') return null
  return persistent ? window.localStorage : window.sessionStorage
}

function clearStorage() {
  if (typeof window === 'undefined') return
  try {
    window.localStorage?.removeItem(AUTH_STORAGE_KEY)
  } catch {
    // Ignore storage access errors
  }
  try {
    window.sessionStorage?.removeItem(AUTH_STORAGE_KEY)
  } catch {
    // Ignore storage access errors
  }
}

function isTokenExpired(isoTimestamp) {
  if (!isoTimestamp) return false
  const parsed = Date.parse(isoTimestamp)
  if (Number.isNaN(parsed)) return true
  return Date.now() >= parsed
}

function persistSession(session) {
  clearStorage()
  const storage = getStorage(Boolean(session.rememberMe))
  if (!storage) return
  try {
    storage.setItem(
      AUTH_STORAGE_KEY,
      JSON.stringify({
        token: session.token,
        expiresAt: session.expiresAt,
        rememberMe: Boolean(session.rememberMe),
        user: session.user,
      })
    )
  } catch {
    // Ignore storage quota / restricted storage errors
  }
}

function readStoredSession() {
  if (typeof window === 'undefined') return null

  const candidates = [
    { storage: window.localStorage, persistent: true },
    { storage: window.sessionStorage, persistent: false },
  ]

  for (const { storage, persistent } of candidates) {
    if (!storage) continue
    try {
      const raw = storage.getItem(AUTH_STORAGE_KEY)
      if (!raw) continue
      const parsed = JSON.parse(raw)
      if (!parsed || typeof parsed !== 'object' || !parsed.token) {
        clearStorage()
        return null
      }
      if (isTokenExpired(parsed.expiresAt)) {
        clearStorage()
        return null
      }
      return {
        token: String(parsed.token),
        expiresAt: parsed.expiresAt ? String(parsed.expiresAt) : null,
        rememberMe: typeof parsed.rememberMe === 'boolean' ? parsed.rememberMe : persistent,
        user: parsed.user && typeof parsed.user === 'object' ? parsed.user : null,
      }
    } catch {
      clearStorage()
    }
  }

  return null
}

function hydrateFromStorage() {
  const stored = readStoredSession()
  if (!stored) return

  token.value = stored.token
  expiresAt.value = stored.expiresAt
  rememberMe.value = stored.rememberMe
  user.value = stored.user
}

export function clearAuth() {
  token.value = null
  expiresAt.value = null
  rememberMe.value = false
  user.value = null
  isInitialized.value = true
  initPromise = null
  clearStorage()
  resetSessionState()
}

export function setOnUnauthorizedHandler(handler) {
  unauthorizedCallback = typeof handler === 'function' ? handler : null
}

export function extractAuthErrorMessage(error, fallback = 'Authentication failed. Please try again.') {
  return extractApiErrorMessage(error, fallback)
}

hydrateFromStorage()

configureApiAuth({
  getToken: () => {
    if (!token.value) return null
    if (isTokenExpired(expiresAt.value)) {
      clearAuth()
      return null
    }
    return token.value
  },
  onUnauthorized: (error) => {
    clearAuth()
    if (unauthorizedCallback) {
      unauthorizedCallback(error)
    }
  },
})

export function useAuth() {
  const isAuthenticated = computed(() => Boolean(token.value) && !isTokenExpired(expiresAt.value))

  const permissions = computed(() =>
    Array.isArray(user.value?.permissions) ? user.value.permissions : []
  )

  function can(permission) {
    if (!isAuthenticated.value || !user.value) return false
    if (!permission || typeof permission !== 'string') return false
    return permissions.value.includes(permission)
  }

  function canAny(requiredPermissions) {
    if (!Array.isArray(requiredPermissions) || requiredPermissions.length === 0) return false
    return requiredPermissions.some((permission) => can(permission))
  }

  function canAll(requiredPermissions) {
    if (!Array.isArray(requiredPermissions) || requiredPermissions.length === 0) return false
    return requiredPermissions.every((permission) => can(permission))
  }

  const userInitials = computed(() => {
    const name = String(user.value?.name || '').trim()
    if (!name) return 'RS'
    const parts = name.split(/\s+/).filter(Boolean)
    if (parts.length === 1) {
      return parts[0].slice(0, 2).toUpperCase()
    }
    return `${parts[0][0]}${parts[parts.length - 1][0]}`.toUpperCase()
  })

  const userAvatarUrl = computed(() => {
    const url = user.value?.avatar_url
    return typeof url === 'string' && url.trim() !== '' ? url.trim() : null
  })

  function syncUser(nextUser) {
    if (!nextUser || typeof nextUser !== 'object') return null
    user.value = nextUser
    if (token.value) {
      persistSession({
        token: token.value,
        expiresAt: expiresAt.value,
        rememberMe: rememberMe.value,
        user: user.value,
      })
    }
    return user.value
  }

  async function login({ email, password, rememberMe: shouldRemember = false }) {
    if (!api.defaults.baseURL) {
      const configError = new Error(
        'Backend API URL is not configured. Set VITE_API_BASE_URL to connect to the Resotel API.'
      )
      configError.isResotelConfigError = true
      throw configError
    }

    isLoading.value = true
    try {
      const response = await api.post(
        '/auth/login',
        {
          email: String(email || '').trim(),
          password: String(password || ''),
          remember_me: Boolean(shouldRemember),
          device_name: 'Resotel Web',
        },
        {
          timeout: 90000,
        }
      )

      const payload = response?.data
      if (!payload?.token || !payload?.user) {
        throw new Error('Unexpected authentication response from the server.')
      }

      resetSessionState()
      initPromise = null

      token.value = payload.token
      expiresAt.value = payload.expires_at || null
      rememberMe.value = Boolean(shouldRemember)
      user.value = payload.user
      isInitialized.value = true

      persistSession({
        token: token.value,
        expiresAt: expiresAt.value,
        rememberMe: rememberMe.value,
        user: user.value,
      })

      return user.value
    } finally {
      isLoading.value = false
    }
  }

  async function fetchCurrentUser() {
    if (!token.value || isTokenExpired(expiresAt.value)) {
      clearAuth()
      return null
    }

    const requestSessionGen = getSessionGeneration()
    const response = await api.get('/auth/me')
    if (requestSessionGen !== getSessionGeneration() || !token.value) {
      return null
    }

    const fetchedUser = response?.data?.user
    if (!fetchedUser) {
      clearAuth()
      return null
    }

    user.value = fetchedUser
    isInitialized.value = true

    persistSession({
      token: token.value,
      expiresAt: expiresAt.value,
      rememberMe: rememberMe.value,
      user: user.value,
    })

    return fetchedUser
  }

  async function ensureAuth() {
    if (!token.value || isTokenExpired(expiresAt.value)) {
      clearAuth()
      return false
    }

    if (isInitialized.value && user.value && Array.isArray(user.value.permissions)) {
      return true
    }

    if (!initPromise) {
      const initSessionGen = getSessionGeneration()
      initPromise = (async () => {
        try {
          const fetched = await fetchCurrentUser()
          if (initSessionGen !== getSessionGeneration()) {
            return Boolean(token.value) && !isTokenExpired(expiresAt.value)
          }
          return Boolean(fetched)
        } catch (error) {
          if (initSessionGen !== getSessionGeneration()) {
            return Boolean(token.value) && !isTokenExpired(expiresAt.value)
          }
          const status = error?.response?.status
          if (status === 401 || status === 403 || !user.value) {
            clearAuth()
            return false
          }
          isInitialized.value = true
          return Boolean(token.value)
        } finally {
          if (initSessionGen === getSessionGeneration()) {
            initPromise = null
          }
        }
      })()
    }

    return initPromise
  }

  async function logout() {
    isLoading.value = true
    try {
      if (token.value) {
        await api.post('/auth/logout')
      }
    } catch {
      // Always clear local session even if the token is already revoked or offline
    } finally {
      clearAuth()
      isLoading.value = false
    }
  }

  async function requestPasswordReset(email) {
    const response = await api.post('/auth/forgot-password', {
      email: String(email || '').trim(),
    })

    return response?.data
  }

  async function resetPassword({ token: resetToken, email, password, passwordConfirmation }) {
    const response = await api.post('/auth/reset-password', {
      token: String(resetToken || '').trim(),
      email: String(email || '').trim(),
      password: String(password || ''),
      password_confirmation: String(passwordConfirmation || ''),
    })

    return response?.data
  }

  async function updateAccountProfile(payload) {
    const response = await apiUpdateAccountProfile(payload)
    if (response?.user) {
      syncUser(response.user)
    }
    return response
  }

  async function uploadAccountAvatar(file) {
    const response = await apiUploadAccountAvatar(file)
    if (response?.user) {
      syncUser(response.user)
    }
    return response
  }

  async function removeAccountAvatar() {
    const response = await apiRemoveAccountAvatar()
    if (response?.user) {
      syncUser(response.user)
    }
    return response
  }

  async function changePassword({ currentPassword, password, passwordConfirmation }) {
    return apiChangeAccountPassword({
      currentPassword,
      password,
      passwordConfirmation,
    })
  }

  return {
    user,
    token,
    expiresAt,
    rememberMe,
    isAuthenticated,
    isInitialized,
    isLoading,
    permissions,
    userInitials,
    userAvatarUrl,
    can,
    canAny,
    canAll,
    syncUser,
    login,
    fetchCurrentUser,
    ensureAuth,
    logout,
    clearAuth,
    requestPasswordReset,
    resetPassword,
    updateAccountProfile,
    uploadAccountAvatar,
    removeAccountAvatar,
    changePassword,
  }
}
