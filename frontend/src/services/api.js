import axios from 'axios'
import { getSessionGeneration } from './sessionState'

/**
 * Configured Axios instance for the Resotel Laravel API.
 * Uses VITE_API_BASE_URL when set, and falls back to the local Laravel server
 * only during local development (import.meta.env.DEV) so production builds
 * never embed a hardcoded localhost API URL.
 */
const configuredBaseUrl = import.meta.env.VITE_API_BASE_URL?.trim() || ''
const baseURL = configuredBaseUrl || (import.meta.env.DEV ? 'http://localhost:8000/api' : '')

let getAuthToken = () => null
let handleUnauthorized = null

export function configureApiAuth({ getToken, onUnauthorized }) {
  if (typeof getToken === 'function') {
    getAuthToken = getToken
  }
  if (typeof onUnauthorized === 'function') {
    handleUnauthorized = onUnauthorized
  }
}

const api = axios.create({
  baseURL,
  timeout: 15000,
  headers: {
    'Content-Type': 'application/json',
    Accept: 'application/json',
  },
})

api.interceptors.request.use((config) => {
  const token = getAuthToken()
  config._resotelSessionGeneration = getSessionGeneration()
  config.headers = config.headers || {}

  if (typeof FormData !== 'undefined' && config.data instanceof FormData) {
    if (typeof config.headers.delete === 'function') {
      config.headers.delete('Content-Type')
    } else {
      delete config.headers['Content-Type']
    }
  }

  if (token) {
    config.headers.Authorization = `Bearer ${token}`
  }
  return config
})

api.interceptors.response.use(
  (response) => response,
  (error) => {
    const status = error?.response?.status
    const errorCode = error?.response?.data?.code
    const isDeactivatedAccount = status === 403 && errorCode === 'account_inactive'
    const requestUrl = String(error?.config?.url || '')
    const isAuthLoginRequest = requestUrl.includes('/auth/login')
    const isAuthLogoutRequest = requestUrl.includes('/auth/logout')
    const isPublicRequest = requestUrl.includes('/public/')
    const requestSessionGen = error?.config?._resotelSessionGeneration
    const isFromCurrentSession =
      requestSessionGen === undefined || requestSessionGen === getSessionGeneration()

    if (
      (status === 401 || isDeactivatedAccount) &&
      !isAuthLoginRequest &&
      !isAuthLogoutRequest &&
      !isPublicRequest &&
      isFromCurrentSession &&
      typeof handleUnauthorized === 'function'
    ) {
      handleUnauthorized(error)
    }

    return Promise.reject(error)
  }
)

export default api
