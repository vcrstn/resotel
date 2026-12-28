import { computed, ref } from 'vue'
import api from '@/services/api'

const HEALTH_PROBE_TIMEOUT_MS = 10000
const POLL_INTERVAL_MS = 4000
const MAX_WAKEUP_DURATION_MS = 120000
const REVEAL_DELAY_MS = 650
const READY_NOTICE_DURATION_MS = 3500
const DB_STAGE_FALLBACK_ELAPSED_MS = 12000

function isHealthyResponse(response) {
  const data = response?.data
  return (
    response?.status === 200 &&
    data &&
    typeof data === 'object' &&
    data.status === 'ok' &&
    data.database === 'connected'
  )
}

/**
 * Manages automatic backend wake-up polling against GET /api/health
 * for cold-starting Render + TiDB Cloud deployments.
 */
export function useServerWakeup() {
  /** @type {import('vue').Ref<'idle' | 'checking' | 'waking' | 'ready' | 'failed'>} */
  const status = ref('idle')
  const statusMessage = ref('Connecting to server...')
  const showWakeupPanel = ref(false)
  const showReadyNotice = ref(false)

  let isActive = false
  let isProbeInFlight = false
  let cycleToken = 0
  let startedAt = 0
  let currentController = null
  let pollTimerId = null
  let revealTimerId = null
  let deadlineTimerId = null
  let readyNoticeTimerId = null

  /** @type {Set<(ready: boolean) => void>} */
  const readinessWaiters = new Set()

  const isReady = computed(() => status.value === 'ready')
  const isWaking = computed(() => status.value === 'waking' || status.value === 'checking')
  const isFailed = computed(() => status.value === 'failed')

  function clearTimers() {
    if (pollTimerId !== null) {
      window.clearTimeout(pollTimerId)
      pollTimerId = null
    }
    if (revealTimerId !== null) {
      window.clearTimeout(revealTimerId)
      revealTimerId = null
    }
    if (deadlineTimerId !== null) {
      window.clearTimeout(deadlineTimerId)
      deadlineTimerId = null
    }
    if (readyNoticeTimerId !== null) {
      window.clearTimeout(readyNoticeTimerId)
      readyNoticeTimerId = null
    }
  }

  function abortCurrentProbe() {
    if (currentController) {
      try {
        currentController.abort()
      } catch {
        // Ignore abort errors
      }
      currentController = null
    }
    isProbeInFlight = false
  }

  function resolveWaiters(ready) {
    for (const resolve of readinessWaiters) {
      resolve(ready)
    }
    readinessWaiters.clear()
  }

  function markReady() {
    const hadDisplayedWakeup = showWakeupPanel.value || status.value === 'waking'
    isActive = false
    clearTimers()
    abortCurrentProbe()

    status.value = 'ready'
    statusMessage.value = 'Resotel is ready.'
    showWakeupPanel.value = false

    if (hadDisplayedWakeup) {
      showReadyNotice.value = true
      readyNoticeTimerId = window.setTimeout(() => {
        showReadyNotice.value = false
        readyNoticeTimerId = null
      }, READY_NOTICE_DURATION_MS)
    }

    resolveWaiters(true)
  }

  function markFailed() {
    isActive = false
    clearTimers()
    abortCurrentProbe()

    status.value = 'failed'
    showWakeupPanel.value = false
    showReadyNotice.value = false
    resolveWaiters(false)
  }

  function scheduleNextProbe(token) {
    if (!isActive || token !== cycleToken) return
    if (Date.now() - startedAt >= MAX_WAKEUP_DURATION_MS) {
      markFailed()
      return
    }

    pollTimerId = window.setTimeout(() => {
      pollTimerId = null
      runProbe(token)
    }, POLL_INTERVAL_MS)
  }

  async function runProbe(token) {
    if (!isActive || token !== cycleToken || isProbeInFlight) return

    const remainingMs = MAX_WAKEUP_DURATION_MS - (Date.now() - startedAt)
    if (remainingMs <= 0) {
      markFailed()
      return
    }

    isProbeInFlight = true
    const controller = new AbortController()
    currentController = controller

    try {
      const response = await api.get('/health', {
        timeout: Math.min(HEALTH_PROBE_TIMEOUT_MS, remainingMs),
        signal: controller.signal,
      })

      if (!isActive || token !== cycleToken) return

      if (isHealthyResponse(response)) {
        markReady()
        return
      }

      // Server responded, but is not yet healthy
      status.value = 'waking'
      showWakeupPanel.value = true
      statusMessage.value = 'Establishing database connection...'
    } catch (error) {
      if (!isActive || token !== cycleToken) return
      if (error?.code === 'ERR_CANCELED' || controller.signal.aborted) return

      status.value = 'waking'
      showWakeupPanel.value = true

      const httpStatus = error?.response?.status
      const responseDb = error?.response?.data?.database
      const elapsedMs = Date.now() - startedAt

      if (httpStatus === 503 && responseDb === 'disconnected') {
        statusMessage.value = 'Establishing database connection...'
      } else if (httpStatus && httpStatus >= 500 && elapsedMs >= DB_STAGE_FALLBACK_ELAPSED_MS) {
        statusMessage.value = 'Establishing database connection...'
      } else if (elapsedMs >= DB_STAGE_FALLBACK_ELAPSED_MS) {
        statusMessage.value = 'Establishing database connection...'
      } else {
        statusMessage.value = 'Connecting to server...'
      }
    } finally {
      if (currentController === controller) {
        currentController = null
      }
      isProbeInFlight = false
    }

    scheduleNextProbe(token)
  }

  function start() {
    if (!api.defaults.baseURL) {
      markFailed()
      return
    }

    if (status.value === 'ready') return
    if (isActive) return

    cycleToken++
    const token = cycleToken
    isActive = true
    startedAt = Date.now()
    status.value = 'checking'
    statusMessage.value = 'Connecting to server...'
    showWakeupPanel.value = false
    showReadyNotice.value = false

    clearTimers()

    // Reveal the wake-up panel only if the initial health probe does not resolve promptly,
    // avoiding visual flicker when the backend is already awake.
    revealTimerId = window.setTimeout(() => {
      revealTimerId = null
      if (isActive && token === cycleToken && status.value === 'checking') {
        status.value = 'waking'
        showWakeupPanel.value = true
      }
    }, REVEAL_DELAY_MS)

    // Hard 120-second deadline so the UI never remains permanently loading.
    deadlineTimerId = window.setTimeout(() => {
      deadlineTimerId = null
      if (isActive && token === cycleToken && status.value !== 'ready') {
        markFailed()
      }
    }, MAX_WAKEUP_DURATION_MS)

    runProbe(token)
  }

  function retry() {
    stop(false)
    status.value = 'idle'
    start()
  }

  function stop(settleWaiters = true) {
    isActive = false
    cycleToken++
    clearTimers()
    abortCurrentProbe()
    if (settleWaiters) {
      resolveWaiters(status.value === 'ready')
    }
  }

  function waitUntilReady() {
    if (status.value === 'ready') {
      return Promise.resolve(true)
    }

    if (status.value === 'failed' || status.value === 'idle') {
      retry()
    }

    return new Promise((resolve) => {
      if (status.value === 'ready') {
        resolve(true)
        return
      }
      if (status.value === 'failed') {
        resolve(false)
        return
      }
      readinessWaiters.add(resolve)
    })
  }

  return {
    status,
    statusMessage,
    showWakeupPanel,
    showReadyNotice,
    isReady,
    isWaking,
    isFailed,
    start,
    retry,
    stop,
    waitUntilReady,
  }
}
