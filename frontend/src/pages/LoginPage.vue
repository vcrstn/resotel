<template>
  <div class="login-split-shell">
    <!-- Left Half: Hero / Brand Panel -->
    <section class="login-hero-panel" aria-label="Resotel Brand Overview">
      <img
        :src="loginBg"
        alt=""
        aria-hidden="true"
        class="login-hero-panel__bg"
      />
      <div class="login-hero-panel__scrim" aria-hidden="true" />

      <div class="login-hero-panel__content">
        <!-- Brand Header Row -->
        <div class="login-brand-row">
          <router-link to="/" class="login-brand-row__mark" aria-label="Resotel Home">
            <ResotelLogo
              :compact="true"
              :stacked="false"
              :show-tagline="false"
              :icon-size="52"
            />
            <span class="login-brand-row__wordmark">RESOTEL</span>
          </router-link>
          <span class="login-brand-row__badge">MANAGEMENT</span>
        </div>

        <!-- Editorial Serif Headline -->
        <h1 class="login-hero-panel__headline">
          Sign in to your
          <br />
          hospitality <em class="login-hero-panel__accent">workspace.</em>
        </h1>

        <!-- Supporting Subtext -->
        <p class="login-hero-panel__subtext">
          Stay. Relax. Reconnect. Manage reservations, guests, and daily operations in one cohesive system.
        </p>

        <!-- Feature Pills -->
        <div class="login-feature-pills" aria-label="Platform capabilities">
          <span
            v-for="(pill, index) in featurePills"
            :key="pill"
            class="login-feature-pill"
            :style="{ '--pill-index': index }"
          >
            {{ pill }}
          </span>
        </div>
      </div>
    </section>

    <!-- Right Half: Solid Midnight Navy Form Panel -->
    <main class="login-form-panel">
      <router-link to="/" class="login-back-link">
        <svg
          width="15"
          height="15"
          viewBox="0 0 24 24"
          fill="none"
          stroke="currentColor"
          stroke-width="1.8"
          stroke-linecap="round"
          stroke-linejoin="round"
          aria-hidden="true"
        >
          <path d="m12 19-7-7 7-7" />
          <path d="M19 12H5" />
        </svg>
        <span>Back to Home</span>
      </router-link>

      <section class="login-card" aria-labelledby="login-card-title">
        <h2 id="login-card-title" class="login-card__title">Welcome back</h2>

        <!-- Server Wake-Up Loading Panel (Cold Start) -->
        <div
          v-if="showWakeupPanel"
          class="login-wakeup-panel"
          role="status"
          aria-live="polite"
        >
          <div class="login-wakeup-panel__header">
            <v-progress-circular
              indeterminate
              size="24"
              width="2.5"
              color="#E5B45C"
              class="flex-shrink-0"
              aria-hidden="true"
            />
            <div class="login-wakeup-panel__titles">
              <div class="login-wakeup-panel__heading">Waking up Resotel...</div>
              <p class="login-wakeup-panel__desc">
                Our servers are starting up. This may take up to a minute on your first visit.
              </p>
            </div>
          </div>
          <div class="login-wakeup-panel__status">
            <span class="login-wakeup-panel__dot" aria-hidden="true" />
            <span>{{ wakeupStatusMessage }}</span>
          </div>
        </div>

        <!-- Brief Server Ready Confirmation -->
        <div
          v-else-if="showReadyNotice"
          class="login-wakeup-ready"
          role="status"
          aria-live="polite"
        >
          <v-icon icon="mdi-check-circle-outline" size="18" color="#4ADE80" aria-hidden="true" />
          <span>Resotel is ready.</span>
        </div>

        <!-- Server Connection Timeout / Failure Panel -->
        <div
          v-else-if="isWakeupFailed"
          class="login-wakeup-error"
          role="alert"
        >
          <div class="login-wakeup-error__body">
            <v-icon icon="mdi-server-network-off" size="18" color="#FCA5A5" class="flex-shrink-0" aria-hidden="true" />
            <span>We're having trouble connecting to Resotel. Please try again.</span>
          </div>
          <v-btn
            type="button"
            size="small"
            variant="outlined"
            class="login-wakeup-retry-btn"
            @click="handleRetryWakeup"
          >
            Retry
          </v-btn>
        </div>

        <v-alert
          v-if="errorMessage"
          type="error"
          variant="tonal"
          density="compact"
          class="login-card__alert mb-5 text-body-2"
          closable
          @click:close="errorMessage = ''"
        >
          {{ errorMessage }}
        </v-alert>

        <v-alert
          v-if="infoMessage"
          type="info"
          variant="tonal"
          density="compact"
          class="login-card__alert mb-5 text-body-2"
          closable
          @click:close="infoMessage = ''"
        >
          {{ infoMessage }}
        </v-alert>

        <v-form ref="loginFormRef" @submit.prevent="handleSignIn">
          <!-- Email Field -->
          <div class="login-field-group">
            <label for="login-email" class="login-field-label">EMAIL</label>
            <v-text-field
              id="login-email"
              v-model="email"
              type="email"
              placeholder="admin@resotel.hotel"
              autocomplete="username"
              variant="outlined"
              density="comfortable"
              :rules="emailRules"
              :disabled="isSubmitting"
              hide-details="auto"
              class="login-dark-input"
            >
              <template #prepend-inner>
                <v-icon icon="mdi-email-outline" size="18" class="login-input-icon" />
              </template>
            </v-text-field>
          </div>

          <!-- Password Field -->
          <div class="login-field-group">
            <label for="login-password" class="login-field-label">PASSWORD</label>
            <v-text-field
              id="login-password"
              v-model="password"
              :type="showPassword ? 'text' : 'password'"
              placeholder="••••••••••••"
              autocomplete="current-password"
              variant="outlined"
              density="comfortable"
              :rules="passwordRules"
              :disabled="isSubmitting"
              hide-details="auto"
              class="login-dark-input"
            >
              <template #prepend-inner>
                <v-icon icon="mdi-lock-outline" size="18" class="login-input-icon" />
              </template>
              <template #append-inner>
                <button
                  type="button"
                  class="login-password-toggle"
                  :aria-label="showPassword ? 'Hide password' : 'Show password'"
                  :aria-pressed="showPassword"
                  :disabled="isSubmitting"
                  @click="showPassword = !showPassword"
                >
                  <v-icon
                    :icon="showPassword ? 'mdi-eye-outline' : 'mdi-eye-off-outline'"
                    size="18"
                  />
                </button>
              </template>
            </v-text-field>
          </div>

          <!-- Options Row -->
          <div class="login-options-row">
            <label class="login-remember" :class="{ 'is-disabled': isSubmitting }">
              <input
                v-model="rememberMe"
                type="checkbox"
                class="login-remember__native"
                :disabled="isSubmitting"
              />
              <span
                class="login-remember__box"
                :class="{ 'is-checked': rememberMe }"
                aria-hidden="true"
              >
                <v-icon v-if="rememberMe" icon="mdi-check" size="13" />
              </span>
              <span class="login-remember__text">REMEMBER ME</span>
            </label>

            <button
              type="button"
              class="login-forgot-link"
              :disabled="isSubmitting"
              @click="handleForgotPassword"
            >
              FORGOT PASSWORD
            </button>
          </div>

          <!-- Primary CTA Button -->
          <v-btn
            type="submit"
            block
            height="48"
            variant="flat"
            class="login-submit-btn"
            :loading="isSubmitting"
            :disabled="isSubmitting"
          >
            SIGN IN
            <template v-if="isWaitingForServer" #loader>
              <span class="login-submit-btn__loader">
                <v-progress-circular
                  indeterminate
                  size="16"
                  width="2"
                  color="#080d1a"
                  aria-hidden="true"
                />
                <span>WAKING UP SERVER...</span>
              </span>
            </template>
          </v-btn>
        </v-form>

        <!-- Card Footer -->
        <footer class="login-card__footer">
          <span class="login-card__copyright">© 2026 RESOTEL</span>
          <span class="login-card__version">v1.0.0</span>
        </footer>
      </section>
    </main>
  </div>
</template>

<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import loginBg from '@/assets/login-bg.jpg'
import ResotelLogo from '@/components/common/ResotelLogo.vue'
import { extractAuthErrorMessage, useAuth } from '@/composables/useAuth'
import { useServerWakeup } from '@/composables/useServerWakeup'
import { parseApiError } from '@/services/errorUtils'

const featurePills = ['RESERVATIONS', 'GUEST OPS', 'PAYMENTS', 'REAL-TIME']

const route = useRoute()
const router = useRouter()
const { login } = useAuth()
const {
  statusMessage: wakeupStatusMessage,
  showWakeupPanel,
  showReadyNotice,
  isReady: isServerReady,
  isFailed: isWakeupFailed,
  start: startWakeup,
  retry: retryWakeup,
  stop: stopWakeup,
  waitUntilReady,
} = useServerWakeup()

const loginFormRef = ref(null)
const email = ref('')
const password = ref('')
const showPassword = ref(false)
const rememberMe = ref(false)
const isSubmitting = ref(false)
const isWaitingForServer = ref(false)
const errorMessage = ref('')
const infoMessage = ref('')
let isUnmounted = false

const emailRules = [
  (value) => Boolean(value && value.trim()) || 'Email address is required.',
  (value) => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(String(value).trim()) || 'Enter a valid email address.',
]

const passwordRules = [
  (value) => Boolean(value && value.length > 0) || 'Password is required.',
]

function resolveRedirectTarget() {
  const redirect = route.query?.redirect
  if (typeof redirect === 'string' && redirect.startsWith('/') && !redirect.startsWith('//')) {
    return redirect
  }
  return '/dashboard'
}

function handleForgotPassword() {
  errorMessage.value = ''
  infoMessage.value = 'Please contact your Resotel system administrator to reset your account password.'
}

function handleRetryWakeup() {
  errorMessage.value = ''
  retryWakeup()
}

async function handleSignIn() {
  if (isSubmitting.value) {
    return
  }

  errorMessage.value = ''
  infoMessage.value = ''

  const validation = await loginFormRef.value?.validate()
  if (validation && !validation.valid) {
    return
  }

  isSubmitting.value = true
  try {
    if (!isServerReady.value) {
      isWaitingForServer.value = true
      const ready = await waitUntilReady()
      isWaitingForServer.value = false

      if (isUnmounted) {
        return
      }

      if (!ready) {
        return
      }
    }

    await login({
      email: email.value,
      password: password.value,
      rememberMe: rememberMe.value,
    })
    await router.replace(resolveRedirectTarget())
    password.value = ''
  } catch (error) {
    if (isUnmounted) {
      return
    }

    const parsed = parseApiError(error)
    if (parsed.isNetworkError || parsed.isTimeout) {
      errorMessage.value = "We're having trouble connecting to Resotel. Please try again."
    } else {
      errorMessage.value = extractAuthErrorMessage(error)
    }
  } finally {
    isWaitingForServer.value = false
    isSubmitting.value = false
  }
}

onMounted(() => {
  startWakeup()
})

onBeforeUnmount(() => {
  isUnmounted = true
  password.value = ''
  stopWakeup()
})
</script>

<style scoped>
.login-split-shell {
  min-height: 100vh;
  width: 100%;
  box-sizing: border-box;
  display: flex;
  flex-direction: column;
  background-color: #080d1a;
  color: #f8fafc;
  overflow-x: hidden;
}

/* Left Hero / Brand Panel */
.login-hero-panel {
  position: relative;
  width: 100%;
  display: flex;
  align-items: center;
  overflow: hidden;
  background-color: #080d1a;
}

.login-hero-panel__bg {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  object-fit: cover;
  object-position: center;
  display: block;
}

.login-hero-panel__scrim {
  position: absolute;
  inset: 0;
  background:
    linear-gradient(
      to top,
      rgba(8, 13, 26, 0.35) 0%,
      transparent 40%
    ),
    linear-gradient(
      to right,
      rgba(8, 13, 26, 0.85) 0%,
      rgba(8, 13, 26, 0.65) 45%,
      rgba(8, 13, 26, 0.25) 100%
    );
}

.login-hero-panel__content {
  position: relative;
  z-index: 2;
  width: 100%;
  padding: 40px 24px 36px;
}

.login-brand-row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 14px;
  margin-bottom: 28px;
}

.login-brand-row__mark {
  display: inline-flex;
  align-items: center;
  gap: 12px;
  text-decoration: none;
  border-radius: 8px;
  transition: opacity 0.16s ease;
}

.login-brand-row__mark:hover {
  opacity: 0.9;
}

.login-brand-row__mark:focus-visible {
  outline: 2px solid #e5b45c;
  outline-offset: 4px;
}

.login-brand-row__wordmark {
  font-family: var(--font-display);
  font-size: 1.75rem;
  font-weight: 500;
  letter-spacing: 0.22em;
  line-height: 1;
  color: #f8fafc;
  text-shadow: 0 2px 12px rgba(8, 13, 26, 0.55);
}

.login-brand-row__badge {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  padding: 5px 14px;
  border-radius: 9999px;
  border: 1px solid #c8a055;
  background-color: rgba(8, 13, 26, 0.42);
  color: #e5b45c;
  font-family: var(--font-sans);
  font-size: 0.6875rem;
  font-weight: 600;
  letter-spacing: 0.16em;
  text-transform: uppercase;
  line-height: 1;
}

.login-hero-panel__headline {
  font-family: var(--font-display);
  font-size: clamp(2.15rem, 4.4vw, 3.55rem);
  font-weight: 500;
  line-height: 1.08;
  letter-spacing: -0.01em;
  color: #f8fafc;
  text-shadow: 0 2px 16px rgba(0, 0, 0, 0.85);
  margin: 0;
}

.login-hero-panel__accent {
  font-style: italic;
  font-weight: 500;
  color: #e5b45c;
  display: inline-block;
  padding-right: 0.08em;
  background-image: linear-gradient(
    105deg,
    #e5b45c 0%,
    #e5b45c 40%,
    #f9e2b3 50%,
    #e5b45c 60%,
    #e5b45c 100%
  );
  background-size: 200% 100%;
  background-position: 100% center;
  background-repeat: no-repeat;
  -webkit-background-clip: text;
  background-clip: text;
  -webkit-text-fill-color: transparent;
  text-shadow: none;
  filter: drop-shadow(0 2px 12px rgba(0, 0, 0, 0.72));
}

.login-hero-panel__subtext {
  font-family: var(--font-sans);
  font-size: 0.96rem;
  font-weight: 500;
  line-height: 1.65;
  color: #e2e8f0;
  text-shadow: 0 2px 16px rgba(0, 0, 0, 0.85);
  max-width: 460px;
  margin: 18px 0 0;
}

.login-feature-pills {
  display: flex;
  flex-wrap: wrap;
  gap: 10px;
  margin-top: 28px;
}

.login-feature-pill {
  display: inline-flex;
  align-items: center;
  padding: 7px 14px;
  border-radius: 9999px;
  background-color: rgba(11, 18, 34, 0.64);
  border: 1px solid #2a3754;
  color: #cbd5e1;
  font-family: var(--font-sans);
  font-size: 0.6875rem;
  font-weight: 500;
  letter-spacing: 0.12em;
  text-transform: uppercase;
  line-height: 1.1;
  backdrop-filter: blur(4px);
}

/* Right Solid Deep Navy Form Panel */
.login-form-panel {
  position: relative;
  width: 100%;
  flex: 1 0 auto;
  background-color: #080d1a;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  padding: 28px 20px 44px;
}

.login-back-link {
  align-self: flex-start;
  display: inline-flex;
  align-items: center;
  gap: 8px;
  margin-bottom: 20px;
  font-family: var(--font-sans);
  font-size: 0.72rem;
  font-weight: 500;
  letter-spacing: 0.08em;
  text-transform: uppercase;
  text-decoration: none;
  color: #94a3b8;
  border-radius: 4px;
  padding: 2px 4px;
  transition: color 0.16s ease;
}

.login-back-link:hover {
  color: #e5b45c;
}

.login-back-link:focus-visible {
  outline: 2px solid #e5b45c;
  outline-offset: 2px;
}

.login-card {
  width: 100%;
  max-width: 420px;
  background-color: #0b1120;
  border: 1px solid #1e2a42;
  border-radius: 16px;
  padding: 32px 24px;
  box-shadow: 0 24px 48px rgba(0, 0, 0, 0.36);
}

.login-card__title {
  font-family: var(--font-display);
  font-size: 2.15rem;
  font-weight: 500;
  line-height: 1.2;
  color: #f8fafc;
  margin: 0 0 28px;
}

.login-card__alert {
  border-radius: 10px;
}

/* Server Wake-Up States */
.login-wakeup-panel {
  margin-bottom: 22px;
  padding: 16px 18px;
  border-radius: 12px;
  background: linear-gradient(135deg, rgba(20, 34, 71, 0.92) 0%, rgba(11, 17, 32, 0.96) 100%);
  border: 1px solid rgba(229, 180, 92, 0.36);
  box-shadow: 0 10px 24px rgba(0, 0, 0, 0.25);
}

.login-wakeup-panel__header {
  display: flex;
  align-items: flex-start;
  gap: 14px;
}

.login-wakeup-panel__titles {
  min-width: 0;
}

.login-wakeup-panel__heading {
  font-family: var(--font-display);
  font-size: 1.2rem;
  font-weight: 600;
  line-height: 1.25;
  color: #f8fafc;
  letter-spacing: 0.01em;
}

.login-wakeup-panel__desc {
  margin: 4px 0 0;
  font-family: var(--font-sans);
  font-size: 0.8rem;
  line-height: 1.5;
  color: #cbd5e1;
}

.login-wakeup-panel__status {
  margin-top: 12px;
  padding-top: 10px;
  border-top: 1px solid rgba(229, 180, 92, 0.18);
  display: flex;
  align-items: center;
  gap: 8px;
  font-family: var(--font-sans);
  font-size: 0.76rem;
  font-weight: 500;
  color: #e5b45c;
  letter-spacing: 0.02em;
}

.login-wakeup-panel__dot {
  width: 7px;
  height: 7px;
  border-radius: 9999px;
  background-color: #e5b45c;
  flex-shrink: 0;
  animation: wakeupPulse 1.6s ease-in-out infinite;
}

.login-wakeup-ready {
  margin-bottom: 20px;
  padding: 11px 14px;
  border-radius: 10px;
  background-color: rgba(20, 34, 71, 0.72);
  border: 1px solid rgba(74, 222, 128, 0.35);
  display: flex;
  align-items: center;
  gap: 10px;
  font-family: var(--font-sans);
  font-size: 0.82rem;
  font-weight: 500;
  color: #e2e8f0;
}

.login-wakeup-error {
  margin-bottom: 22px;
  padding: 14px 16px;
  border-radius: 12px;
  background-color: rgba(127, 29, 29, 0.24);
  border: 1px solid rgba(248, 113, 113, 0.42);
  display: flex;
  flex-direction: column;
  gap: 12px;
}

.login-wakeup-error__body {
  display: flex;
  align-items: flex-start;
  gap: 10px;
  font-family: var(--font-sans);
  font-size: 0.82rem;
  line-height: 1.45;
  color: #fecaca;
}

.login-wakeup-retry-btn {
  align-self: flex-start;
  border-color: rgba(229, 180, 92, 0.6) !important;
  color: #e5b45c !important;
  font-family: var(--font-sans) !important;
  font-size: 0.74rem !important;
  font-weight: 600 !important;
  letter-spacing: 0.08em !important;
  text-transform: uppercase !important;
}

.login-wakeup-retry-btn:hover {
  background-color: rgba(229, 180, 92, 0.12) !important;
}

@keyframes wakeupPulse {
  0%,
  100% {
    opacity: 0.4;
    transform: scale(0.9);
  }
  50% {
    opacity: 1;
    transform: scale(1.1);
  }
}

@media (prefers-reduced-motion: reduce) {
  .login-wakeup-panel__dot {
    animation: none;
    opacity: 1;
  }
}

.login-field-group {
  margin-bottom: 20px;
}

.login-field-label {
  display: block;
  font-family: var(--font-sans);
  font-size: 0.72rem;
  font-weight: 600;
  letter-spacing: 0.1em;
  text-transform: uppercase;
  color: #94a3b8;
  margin-bottom: 8px;
}

.login-dark-input :deep(.v-field) {
  background-color: #11192c;
  border-radius: 8px;
  color: #f8fafc;
  font-size: 0.92rem;
  transition: box-shadow 0.16s ease, border-color 0.16s ease;
}

.login-dark-input :deep(.v-field__outline) {
  --v-field-border-opacity: 1;
  color: #263552;
}

.login-dark-input :deep(.v-field:hover .v-field__outline) {
  color: #364a72;
}

.login-dark-input :deep(.v-field--focused .v-field__outline) {
  color: #e5b45c;
  --v-field-border-width: 1px;
}

.login-dark-input :deep(.v-field--focused) {
  box-shadow: 0 0 0 2px rgba(229, 180, 92, 0.22);
}

.login-dark-input :deep(.v-field--error .v-field__outline) {
  color: #fc8181;
}

.login-dark-input :deep(.v-field__input) {
  color: #f8fafc;
  padding-top: 12px;
  padding-bottom: 12px;
  min-height: 46px;
}

.login-dark-input :deep(.v-field__input::placeholder) {
  color: #94a3b8;
  opacity: 0.85;
}

.login-dark-input :deep(.v-field__input:-webkit-autofill),
.login-dark-input :deep(.v-field__input:-webkit-autofill:hover),
.login-dark-input :deep(.v-field__input:-webkit-autofill:focus) {
  -webkit-box-shadow: 0 0 0 1000px #11192c inset !important;
  -webkit-text-fill-color: #f8fafc !important;
  caret-color: #f8fafc;
}

.login-dark-input :deep(.v-messages__message) {
  color: #fca5a5;
  font-size: 0.75rem;
  padding-top: 4px;
}

.login-input-icon {
  color: #94a3b8;
  margin-right: 4px;
}

.login-password-toggle {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 30px;
  height: 30px;
  border: none;
  border-radius: 6px;
  background: transparent;
  color: #94a3b8;
  cursor: pointer;
  padding: 0;
  transition: color 0.16s ease, background-color 0.16s ease;
}

.login-password-toggle:hover:not(:disabled) {
  color: #f8fafc;
  background-color: rgba(255, 255, 255, 0.06);
}

.login-password-toggle:focus-visible {
  outline: 2px solid #e5b45c;
  outline-offset: 2px;
  color: #e5b45c;
}

.login-password-toggle:disabled {
  opacity: 0.5;
  cursor: not-allowed;
}

/* Options Row */
.login-options-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  margin: 6px 0 24px;
}

.login-remember {
  position: relative;
  display: inline-flex;
  align-items: center;
  gap: 10px;
  cursor: pointer;
  user-select: none;
}

.login-remember.is-disabled {
  opacity: 0.6;
  cursor: not-allowed;
}

.login-remember__native {
  position: absolute;
  opacity: 0;
  width: 1px;
  height: 1px;
  margin: 0;
  pointer-events: none;
}

.login-remember__box {
  width: 18px;
  height: 18px;
  border-radius: 4px;
  border: 1px solid #364a72;
  background-color: #11192c;
  color: #080d1a;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
  transition: background-color 0.15s ease, border-color 0.15s ease, box-shadow 0.15s ease;
}

.login-remember__box.is-checked {
  background-color: #e5b45c;
  border-color: #e5b45c;
  color: #080d1a;
}

.login-remember__native:focus-visible + .login-remember__box {
  outline: 2px solid #e5b45c;
  outline-offset: 2px;
}

.login-remember__text {
  font-family: var(--font-sans);
  font-size: 0.72rem;
  font-weight: 600;
  letter-spacing: 0.08em;
  color: #cbd5e1;
  text-transform: uppercase;
}

.login-forgot-link {
  border: none;
  background: transparent;
  padding: 2px 4px;
  border-radius: 4px;
  font-family: var(--font-sans);
  font-size: 0.72rem;
  font-weight: 600;
  letter-spacing: 0.08em;
  text-transform: uppercase;
  color: #e5b45c;
  cursor: pointer;
  transition: color 0.15s ease;
}

.login-forgot-link:hover:not(:disabled) {
  color: #f0c678;
  text-decoration: underline;
  text-underline-offset: 4px;
}

.login-forgot-link:focus-visible {
  outline: 2px solid #e5b45c;
  outline-offset: 2px;
}

.login-forgot-link:disabled {
  opacity: 0.55;
  cursor: not-allowed;
}

/* Primary CTA */
.login-submit-btn {
  background-color: #e5b45c !important;
  color: #080d1a !important;
  border-radius: 8px !important;
  font-family: var(--font-sans) !important;
  font-size: 0.78rem !important;
  font-weight: 700 !important;
  letter-spacing: 0.14em !important;
  text-transform: uppercase !important;
  transition: background-color 0.16s ease, box-shadow 0.16s ease !important;
}

.login-submit-btn:hover:not(:disabled) {
  background-color: #d9a64c !important;
}

.login-submit-btn:focus-visible {
  outline: 2px solid #e5b45c !important;
  outline-offset: 3px !important;
}

.login-submit-btn :deep(.v-btn__overlay) {
  display: none;
}

.login-submit-btn__loader {
  display: inline-flex;
  align-items: center;
  gap: 8px;
}

/* Card Footer */
.login-card__footer {
  margin-top: 32px;
  padding-top: 24px;
  border-top: 1px solid #1e2a42;
  display: flex;
  align-items: center;
  justify-content: space-between;
  font-family: var(--font-sans);
  font-size: 0.75rem;
  color: #64748b;
}

.login-card__copyright {
  letter-spacing: 0.06em;
}

.login-card__version {
  border: 1px solid #1e2a42;
  background-color: #0f172a;
  color: #94a3b8;
  padding: 4px 10px;
  border-radius: 9999px;
  font-size: 11px;
  line-height: 1.2;
}

/* Desktop 60 / 40 Vertical Split */
@media (min-width: 960px) {
  .login-split-shell {
    flex-direction: row;
    height: 100vh;
    min-height: 0;
    overflow: hidden;
  }

  .login-hero-panel {
    width: 60%;
    flex: 0 0 60%;
    height: 100%;
    box-sizing: border-box;
  }

  .login-form-panel {
    width: 40%;
    flex: 0 0 40%;
    height: 100%;
    box-sizing: border-box;
    padding: 40px 28px;
    overflow-y: auto;
  }

  .login-back-link {
    position: absolute;
    top: 32px;
    left: 32px;
    margin-bottom: 0;
  }

  .login-hero-panel__content {
    padding: 48px 48px;
  }

  .login-card {
    padding: 36px 32px;
  }
}

@media (min-width: 1280px) {
  .login-hero-panel__content {
    padding: 56px 64px;
  }

  .login-card {
    padding: 40px 40px;
  }
}

/* Luxury Staggered Hero Entrance & Subtle Gold Shimmer */
@keyframes heroFadeUp {
  from {
    opacity: 0;
    transform: translateY(var(--rise-distance, 14px));
  }
  to {
    opacity: 1;
    transform: translateY(0);
  }
}

@keyframes goldTextShimmer {
  0%,
  45% {
    background-position: 100% center;
  }
  100% {
    background-position: 0% center;
  }
}

@media (prefers-reduced-motion: no-preference) {
  .login-brand-row {
    --rise-distance: 14px;
    animation: heroFadeUp 0.6s cubic-bezier(0.22, 1, 0.36, 1) 0.1s both;
  }

  .login-hero-panel__headline {
    --rise-distance: 18px;
    animation: heroFadeUp 0.7s cubic-bezier(0.22, 1, 0.36, 1) 0.25s both;
  }

  .login-hero-panel__subtext {
    --rise-distance: 14px;
    animation: heroFadeUp 0.65s cubic-bezier(0.22, 1, 0.36, 1) 0.4s both;
  }

  .login-feature-pill {
    --rise-distance: 10px;
    animation: heroFadeUp 0.5s cubic-bezier(0.22, 1, 0.36, 1)
      calc(0.55s + var(--pill-index, 0) * 0.08s) both;
  }

  .login-hero-panel__accent {
    animation: goldTextShimmer 3.6s ease-in-out 0.6s infinite;
  }
}

@media (prefers-reduced-motion: reduce) {
  .login-hero-panel__accent {
    background-image: none;
    -webkit-text-fill-color: #e5b45c;
    color: #e5b45c;
  }
}
</style>
