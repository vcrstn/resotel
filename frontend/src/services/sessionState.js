/**
 * Centralized session-scoped state cleanup registry and session generation guard.
 *
 * All module-level API composables register an idempotent cleanup callback once
 * at module initialization time using a unique key. When a user logs out, a 401
 * invalidates the session, or a new login/account switch occurs, `resetSessionState()`
 * advances the monotonic session generation and executes every registered cleanup
 * handler so prior-user data never leaks across sessions and in-flight requests
 * from an older session cannot repopulate cleared state.
 *
 * Intentionally excludes non-session preferences (e.g., light/dark theme).
 */

const cleanupHandlers = new Map()
let sessionGeneration = 0

/**
 * Return the current monotonic session generation token.
 * Composables and Axios interceptors capture this before an async request and
 * verify it has not changed before applying responses or triggering 401 resets.
 *
 * @returns {number}
 */
export function getSessionGeneration() {
  return sessionGeneration
}

/**
 * Register a session-scoped cleanup callback under a unique key.
 * Re-registering the same key replaces the handler in-place so HMR or repeated
 * module setup never creates duplicate listeners.
 *
 * @param {string} key
 * @param {() => void} handler
 * @returns {() => void} Unregister function
 */
export function registerSessionCleanup(key, handler) {
  if (!key || typeof key !== 'string' || typeof handler !== 'function') {
    return () => {}
  }

  cleanupHandlers.set(key, handler)

  return () => {
    if (cleanupHandlers.get(key) === handler) {
      cleanupHandlers.delete(key)
    }
  }
}

/**
 * Advance the session generation and execute all registered cleanup handlers.
 * Safe to invoke repeatedly; an error in one handler never prevents other
 * handlers from clearing their state.
 *
 * @returns {number} The new session generation
 */
export function resetSessionState() {
  sessionGeneration += 1

  for (const handler of cleanupHandlers.values()) {
    try {
      handler()
    } catch {
      // Isolate individual cleanup errors so all other session stores still clear
    }
  }

  return sessionGeneration
}

/**
 * Inspect registered cleanup handler count (for diagnostics/regression checks).
 *
 * @returns {number}
 */
export function getRegisteredSessionCleanupCount() {
  return cleanupHandlers.size
}
