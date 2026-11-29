import axios from 'axios'

/**
 * Configured Axios instance ready for future backend API integration.
 * No live backend calls are executed during the frontend initialization phase.
 */
const api = axios.create({
  baseURL: import.meta.env.VITE_API_BASE_URL || 'http://localhost:8000/api',
  timeout: 15000,
  headers: {
    'Content-Type': 'application/json',
    Accept: 'application/json',
  },
})

export default api
