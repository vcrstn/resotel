import axios from 'axios'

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
  if (token) {
    config.headers = config.headers || {}
    config.headers.Authorization = `Bearer ${token}`
  }
  return config
})

api.interceptors.response.use(
  (response) => response,
  (error) => {
    const status = error?.response?.status
    const requestUrl = String(error?.config?.url || '')
    const isAuthLoginRequest = requestUrl.includes('/auth/login')

    if (status === 401 && !isAuthLoginRequest && typeof handleUnauthorized === 'function') {
      handleUnauthorized(error)
    }

    return Promise.reject(error)
  }
)

export default api
