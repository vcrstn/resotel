import axios from 'axios'

/**
 * Configured Axios instance ready for future backend API integration.
 * Uses VITE_API_BASE_URL when set, and falls back to the local Laravel server
 * only during local development (import.meta.env.DEV) so production builds
 * never embed a hardcoded localhost API URL.
 */
const configuredBaseUrl = import.meta.env.VITE_API_BASE_URL?.trim() || ''
const baseURL = configuredBaseUrl || (import.meta.env.DEV ? 'http://localhost:8000/api' : '')

const api = axios.create({
  baseURL,
  timeout: 15000,
  headers: {
    'Content-Type': 'application/json',
    Accept: 'application/json',
  },
})

export default api
