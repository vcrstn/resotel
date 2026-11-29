<template>
  <div class="login-page fill-height d-flex align-center justify-center pa-4">
    <!-- Top-Right Theme Toggle & Quick Preview Link -->
    <div class="login-topbar d-flex align-center ga-3">
      <v-btn
        variant="tonal"
        color="secondary"
        size="small"
        prepend-icon="mdi-theme-light-dark"
        class="text-none"
        @click="toggleTheme"
      >
        {{ isDark ? 'Light Mode' : 'Dark Mode' }}
      </v-btn>
      <v-btn
        to="/"
        variant="outlined"
        color="secondary"
        size="small"
        append-icon="mdi-arrow-right"
        class="text-none"
      >
        Go to Dashboard
      </v-btn>
    </div>

    <v-container style="max-width: 1020px">
      <v-card class="login-container-card overflow-hidden rounded-xl elevation-8">
        <v-row no-gutters>
          <!-- Left Brand Showcase Column matching uploaded Login UI -->
          <v-col
            cols="12"
            md="6"
            class="login-brand-panel d-flex flex-column align-center justify-center pa-8 pa-md-12 text-center"
          >
            <div class="login-brand-panel__inner">
              <ResotelLogo
                :stacked="true"
                :icon-size="92"
                title-size="2rem"
                tagline-size="0.82rem"
              />

              <p class="text-body-2 text-grey-lighten-2 mt-6 mb-0" style="max-width: 310px">
                Modern hospitality management for reservations, guest experiences, and front-desk operations.
              </p>

              <div class="d-flex justify-center ga-4 mt-8 text-caption text-grey-lighten-1">
                <span class="d-inline-flex align-center ga-1">
                  <v-icon icon="mdi-shield-check-outline" size="16" color="#D5AD52" />
                  Front Desk Portal
                </span>
                <span class="d-inline-flex align-center ga-1">
                  <v-icon icon="mdi-star-four-points-outline" size="16" color="#D5AD52" />
                  Resotel Suite v1.0
                </span>
              </div>
            </div>
          </v-col>

          <!-- Right Sign-In Form Card matching uploaded Login UI -->
          <v-col
            cols="12"
            md="6"
            class="bg-surface d-flex flex-column justify-center pa-8 pa-md-12"
          >
            <div class="text-center mb-7">
              <span class="dummy-badge mb-3">UI Preview Only — No Auth Yet</span>
              <h1 class="text-h5 font-weight-bold mb-1">Welcome Back!</h1>
              <p class="text-body-2 text-medium-emphasis mb-0">
                Sign in to your Resotel management account
              </p>
            </div>

            <v-form @submit.prevent="handleUiSignIn">
              <div class="mb-4">
                <label class="text-caption font-weight-semibold d-block mb-1">
                  Email Address
                </label>
                <v-text-field
                  v-model="email"
                  type="email"
                  placeholder="admin@resotel.hotel"
                  prepend-inner-icon="mdi-email-outline"
                  autocomplete="username"
                />
              </div>

              <div class="mb-3">
                <label class="text-caption font-weight-semibold d-block mb-1">
                  Password
                </label>
                <v-text-field
                  v-model="password"
                  :type="showPassword ? 'text' : 'password'"
                  placeholder="Enter your password"
                  prepend-inner-icon="mdi-lock-outline"
                  :append-inner-icon="showPassword ? 'mdi-eye-off-outline' : 'mdi-eye-outline'"
                  autocomplete="current-password"
                  @click:append-inner="showPassword = !showPassword"
                />
              </div>

              <div class="d-flex align-center justify-space-between mb-6">
                <v-checkbox
                  v-model="rememberMe"
                  label="Remember me"
                  density="compact"
                  hide-details
                  color="secondary"
                />
                <a
                  href="#"
                  class="text-caption font-weight-semibold text-decoration-none"
                  style="color: #D5AD52"
                  @click.prevent
                >
                  Forgot your password?
                </a>
              </div>

              <v-btn
                type="submit"
                block
                height="46"
                class="btn-gold text-body-1"
              >
                Sign In
              </v-btn>
            </v-form>
          </v-col>
        </v-row>
      </v-card>
    </v-container>
  </div>
</template>

<script setup>
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import ResotelLogo from '@/components/common/ResotelLogo.vue'
import { useAppTheme } from '@/composables/useAppTheme'

const router = useRouter()
const { isDark, toggleTheme } = useAppTheme()

const email = ref('admin@resotel.hotel')
const password = ref('••••••••••••')
const showPassword = ref(false)
const rememberMe = ref(true)

function handleUiSignIn() {
  router.push('/')
}
</script>

<style scoped>
.login-page {
  min-height: 100vh;
  position: relative;
  background:
    radial-gradient(circle at 18% 82%, rgba(213, 173, 82, 0.18) 0%, transparent 45%),
    radial-gradient(circle at 85% 18%, rgba(213, 173, 82, 0.12) 0%, transparent 45%),
    linear-gradient(135deg, #0D1828 0%, #142B49 55%, #0F1D31 100%);
}

.login-topbar {
  position: absolute;
  top: 20px;
  right: 24px;
  z-index: 5;
}

.login-container-card {
  border: 1px solid rgba(213, 173, 82, 0.28);
}

.login-brand-panel {
  position: relative;
  background:
    radial-gradient(circle at 50% 35%, rgba(213, 173, 82, 0.22) 0%, transparent 65%),
    linear-gradient(160deg, #142B49 0%, #0E1B2E 100%);
  border-right: 1px solid rgba(213, 173, 82, 0.18);
}
</style>
