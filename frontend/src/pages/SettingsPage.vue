<template>
  <div>
    <PageHeader
      title="Settings"
      subtitle="Manage your hotel preferences and system configuration."
    />

    <v-row>
      <!-- Mobile / Small Viewport Horizontal Navigation -->
      <v-col cols="12" class="d-md-none pb-0">
        <div class="d-flex flex-wrap ga-2">
          <v-btn
            v-for="section in sections"
            :key="section.key"
            size="small"
            :variant="activeSection === section.key ? 'flat' : 'tonal'"
            :class="activeSection === section.key ? 'btn-gold' : ''"
            :prepend-icon="section.icon"
            class="text-none font-weight-semibold px-3"
            @click="activeSection = section.key"
          >
            {{ section.label }}
            <span
              v-if="isSectionDirty(section.key)"
              class="dirty-dot ml-2"
              aria-label="Unsaved changes"
            />
          </v-btn>
        </div>
      </v-col>

      <!-- Desktop Vertical Settings Navigation -->
      <v-col cols="12" md="3" class="d-none d-md-block">
        <v-card class="resotel-card pa-2">
          <v-list nav density="compact" class="pa-1">
            <v-list-item
              v-for="section in sections"
              :key="section.key"
              :prepend-icon="section.icon"
              :title="section.label"
              rounded="lg"
              class="mb-1 settings-nav-item"
              :class="{ 'settings-nav-item--active': activeSection === section.key }"
              @click="activeSection = section.key"
            >
              <template v-if="isSectionDirty(section.key)" #append>
                <span class="dirty-dot" title="Unsaved changes" />
              </template>
            </v-list-item>
          </v-list>
        </v-card>
      </v-col>

      <!-- Active Settings Content Area -->
      <v-col cols="12" md="9">
        <v-card class="resotel-card pa-5 pa-sm-6">
          <!-- A. HOTEL PROFILE -->
          <template v-if="activeSection === 'hotelProfile'">
            <div class="d-flex flex-wrap align-center justify-space-between ga-2 mb-4">
              <div>
                <h2 class="text-subtitle-1 font-weight-bold mb-0">Hotel Profile</h2>
                <div class="text-caption text-medium-emphasis">
                  Property identity and front-desk contact details.
                </div>
              </div>

              <div class="d-flex align-center ga-2">
                <v-chip
                  v-if="isSectionDirty('hotelProfile')"
                  color="warning"
                  variant="tonal"
                  size="x-small"
                  class="font-weight-semibold"
                >
                  Unsaved changes
                </v-chip>
                <v-btn
                  v-if="!isEditingProfile"
                  size="small"
                  variant="tonal"
                  color="secondary"
                  prepend-icon="mdi-pencil-outline"
                  class="text-none font-weight-semibold"
                  @click="isEditingProfile = true"
                >
                  Edit
                </v-btn>
              </div>
            </div>

            <v-divider class="mb-5" />

            <!-- Hotel Logo Row -->
            <div class="logo-preview-box d-flex flex-wrap align-center justify-space-between ga-4 pa-4 rounded-lg mb-5">
              <div class="d-flex align-center ga-4">
                <div class="logo-preview-frame d-flex align-center justify-center rounded-lg pa-2">
                  <img
                    v-if="drafts.hotelProfile.logoDataUrl"
                    :src="drafts.hotelProfile.logoDataUrl"
                    alt="Hotel Logo"
                    class="uploaded-logo-img"
                  />
                  <ResotelLogo
                    v-else
                    :compact="true"
                    :stacked="false"
                    :icon-size="40"
                    :light-text="false"
                  />
                </div>
                <div>
                  <div class="text-body-2 font-weight-semibold">Hotel Logo</div>
                  <div class="text-caption text-medium-emphasis">
                    {{ drafts.hotelProfile.logoDataUrl ? 'Custom logo selected' : 'Default Resotel crest' }}
                  </div>
                </div>
              </div>

              <div v-if="isEditingProfile" class="d-flex align-center ga-2">
                <input
                  ref="logoInputRef"
                  type="file"
                  accept="image/*"
                  class="d-none"
                  @change="handleLogoSelected"
                />
                <v-btn
                  size="small"
                  variant="outlined"
                  prepend-icon="mdi-upload-outline"
                  class="text-none font-weight-semibold"
                  @click="logoInputRef?.click()"
                >
                  Upload Logo
                </v-btn>
                <v-btn
                  v-if="drafts.hotelProfile.logoDataUrl"
                  size="small"
                  variant="text"
                  color="error"
                  class="text-none"
                  @click="drafts.hotelProfile.logoDataUrl = ''"
                >
                  Reset
                </v-btn>
              </div>
            </div>

            <v-form ref="hotelProfileFormRef" @submit.prevent="handleSaveSection('hotelProfile')">
              <v-alert
                v-if="sectionError"
                type="error"
                variant="tonal"
                density="compact"
                class="mb-4 text-body-2"
                closable
                @click:close="sectionError = ''"
              >
                {{ sectionError }}
              </v-alert>

              <v-row dense>
                <v-col cols="12" sm="6">
                  <label class="field-label">Hotel Name</label>
                  <v-text-field
                    v-model="drafts.hotelProfile.hotelName"
                    :readonly="!isEditingProfile"
                    :variant="isEditingProfile ? 'outlined' : 'solo-filled'"
                    :flat="!isEditingProfile"
                    density="compact"
                    hide-details="auto"
                    :rules="[(v) => !!(v && v.trim()) || 'Hotel name is required']"
                  />
                </v-col>

                <v-col cols="12" sm="6">
                  <label class="field-label">Contact Number</label>
                  <v-text-field
                    v-model="drafts.hotelProfile.contactNumber"
                    :readonly="!isEditingProfile"
                    :variant="isEditingProfile ? 'outlined' : 'solo-filled'"
                    :flat="!isEditingProfile"
                    density="compact"
                    hide-details="auto"
                    class="tabular-nums"
                    :rules="[(v) => !!(v && v.trim()) || 'Contact number is required']"
                  />
                </v-col>

                <v-col cols="12" sm="6" class="mt-2">
                  <label class="field-label">Email Address</label>
                  <v-text-field
                    v-model="drafts.hotelProfile.email"
                    type="email"
                    :readonly="!isEditingProfile"
                    :variant="isEditingProfile ? 'outlined' : 'solo-filled'"
                    :flat="!isEditingProfile"
                    density="compact"
                    hide-details="auto"
                    :rules="emailRules"
                  />
                </v-col>

                <v-col cols="12" sm="6" class="mt-2">
                  <label class="field-label">Website (Optional)</label>
                  <v-text-field
                    v-model="drafts.hotelProfile.website"
                    placeholder="https://..."
                    :readonly="!isEditingProfile"
                    :variant="isEditingProfile ? 'outlined' : 'solo-filled'"
                    :flat="!isEditingProfile"
                    density="compact"
                    hide-details="auto"
                  />
                </v-col>

                <v-col cols="12" class="mt-2">
                  <label class="field-label">Address</label>
                  <v-text-field
                    v-model="drafts.hotelProfile.address"
                    :readonly="!isEditingProfile"
                    :variant="isEditingProfile ? 'outlined' : 'solo-filled'"
                    :flat="!isEditingProfile"
                    density="compact"
                    hide-details="auto"
                    :rules="[(v) => !!(v && v.trim()) || 'Address is required']"
                  />
                </v-col>
              </v-row>

              <template v-if="isEditingProfile">
                <v-divider class="my-5" />
                <div class="d-flex align-center justify-end ga-2">
                  <v-btn
                    variant="text"
                    class="text-none font-weight-semibold px-4"
                    @click="handleCancelSection('hotelProfile')"
                  >
                    Cancel
                  </v-btn>
                  <v-btn type="submit" class="btn-gold px-5" height="38">
                    Save Changes
                  </v-btn>
                </div>
              </template>
            </v-form>
          </template>

          <!-- B. GENERAL PREFERENCES -->
          <template v-else-if="activeSection === 'general'">
            <div class="d-flex align-center justify-space-between mb-4">
              <div>
                <h2 class="text-subtitle-1 font-weight-bold mb-0">General Preferences</h2>
                <div class="text-caption text-medium-emphasis">
                  Regional display formats and default locale options.
                </div>
              </div>
              <v-chip
                v-if="isSectionDirty('general')"
                color="warning"
                variant="tonal"
                size="x-small"
                class="font-weight-semibold"
              >
                Unsaved changes
              </v-chip>
            </div>

            <v-divider class="mb-5" />

            <v-form ref="generalFormRef" @submit.prevent="handleSaveSection('general')">
              <v-row dense>
                <v-col cols="12" sm="6">
                  <label class="field-label">Currency</label>
                  <v-select
                    v-model="drafts.general.currency"
                    :items="CURRENCY_OPTIONS"
                    item-title="title"
                    item-value="value"
                    density="compact"
                    variant="outlined"
                    hide-details="auto"
                  />
                </v-col>

                <v-col cols="12" sm="6">
                  <label class="field-label">Date Format</label>
                  <v-select
                    v-model="drafts.general.dateFormat"
                    :items="DATE_FORMAT_OPTIONS"
                    item-title="title"
                    item-value="value"
                    density="compact"
                    variant="outlined"
                    hide-details="auto"
                  />
                </v-col>

                <v-col cols="12" sm="6" class="mt-2">
                  <label class="field-label">Timezone</label>
                  <v-select
                    v-model="drafts.general.timezone"
                    :items="TIMEZONE_OPTIONS"
                    item-title="title"
                    item-value="value"
                    density="compact"
                    variant="outlined"
                    hide-details="auto"
                  />
                </v-col>

                <v-col cols="12" sm="6" class="mt-2">
                  <label class="field-label">Language</label>
                  <v-select
                    v-model="drafts.general.language"
                    :items="LANGUAGE_OPTIONS"
                    item-title="title"
                    item-value="value"
                    density="compact"
                    variant="outlined"
                    hide-details="auto"
                  />
                </v-col>
              </v-row>

              <v-divider class="my-5" />

              <div class="d-flex align-center justify-end ga-2">
                <v-btn
                  variant="text"
                  class="text-none font-weight-semibold px-4"
                  :disabled="!isSectionDirty('general')"
                  @click="handleCancelSection('general')"
                >
                  Cancel
                </v-btn>
                <v-btn
                  type="submit"
                  class="btn-gold px-5"
                  height="38"
                  :disabled="!isSectionDirty('general')"
                >
                  Save Changes
                </v-btn>
              </div>
            </v-form>
          </template>

          <!-- C. RESERVATION SETTINGS -->
          <template v-else-if="activeSection === 'reservation'">
            <div class="d-flex align-center justify-space-between mb-4">
              <div>
                <h2 class="text-subtitle-1 font-weight-bold mb-0">Reservation Settings</h2>
                <div class="text-caption text-medium-emphasis">
                  Standard stay timing and booking form defaults.
                </div>
              </div>
              <v-chip
                v-if="isSectionDirty('reservation')"
                color="warning"
                variant="tonal"
                size="x-small"
                class="font-weight-semibold"
              >
                Unsaved changes
              </v-chip>
            </div>

            <v-divider class="mb-5" />

            <v-form ref="reservationFormRef" @submit.prevent="handleSaveSection('reservation')">
              <v-alert
                v-if="sectionError"
                type="error"
                variant="tonal"
                density="compact"
                class="mb-4 text-body-2"
                closable
                @click:close="sectionError = ''"
              >
                {{ sectionError }}
              </v-alert>

              <v-row dense>
                <v-col cols="12" sm="6">
                  <label class="field-label">Default Check-In Time</label>
                  <v-text-field
                    v-model="drafts.reservation.defaultCheckInTime"
                    type="time"
                    density="compact"
                    variant="outlined"
                    hide-details="auto"
                    class="tabular-nums"
                    :rules="[(v) => !!v || 'Default check-in time is required']"
                  />
                </v-col>

                <v-col cols="12" sm="6">
                  <label class="field-label">Default Check-Out Time</label>
                  <v-text-field
                    v-model="drafts.reservation.defaultCheckOutTime"
                    type="time"
                    density="compact"
                    variant="outlined"
                    hide-details="auto"
                    class="tabular-nums"
                    :rules="[(v) => !!v || 'Default check-out time is required']"
                  />
                </v-col>

                <v-col cols="12" sm="6" class="mt-2">
                  <label class="field-label">Default Reservation Status</label>
                  <v-select
                    v-model="drafts.reservation.defaultStatus"
                    :items="RESERVATION_STATUSES"
                    density="compact"
                    variant="outlined"
                    hide-details="auto"
                  />
                </v-col>

                <v-col cols="12" sm="6" class="mt-2">
                  <label class="field-label">Default Payment Method</label>
                  <v-select
                    v-model="drafts.reservation.defaultPaymentMethod"
                    :items="PAYMENT_METHODS"
                    density="compact"
                    variant="outlined"
                    hide-details="auto"
                  />
                </v-col>
              </v-row>

              <v-divider class="my-5" />

              <div class="d-flex align-center justify-end ga-2">
                <v-btn
                  variant="text"
                  class="text-none font-weight-semibold px-4"
                  :disabled="!isSectionDirty('reservation')"
                  @click="handleCancelSection('reservation')"
                >
                  Cancel
                </v-btn>
                <v-btn
                  type="submit"
                  class="btn-gold px-5"
                  height="38"
                  :disabled="!isSectionDirty('reservation')"
                >
                  Save Changes
                </v-btn>
              </div>
            </v-form>
          </template>

          <!-- D. NOTIFICATIONS -->
          <template v-else-if="activeSection === 'notifications'">
            <div class="d-flex align-center justify-space-between mb-4">
              <div>
                <h2 class="text-subtitle-1 font-weight-bold mb-0">Notifications</h2>
                <div class="text-caption text-medium-emphasis">
                  Choose which operational alerts appear in your workspace.
                </div>
              </div>
              <v-chip
                v-if="isSectionDirty('notifications')"
                color="warning"
                variant="tonal"
                size="x-small"
                class="font-weight-semibold"
              >
                Unsaved changes
              </v-chip>
            </div>

            <v-divider class="mb-4" />

            <div class="notification-list rounded-lg overflow-hidden">
              <div
                v-for="(item, idx) in notificationItems"
                :key="item.key"
                class="d-flex align-center justify-space-between ga-4 px-4 py-3"
                :class="{ 'notification-row-border': idx < notificationItems.length - 1 }"
              >
                <div>
                  <div class="text-body-2 font-weight-semibold">{{ item.label }}</div>
                  <div class="text-caption text-medium-emphasis">{{ item.description }}</div>
                </div>

                <v-switch
                  v-model="drafts.notifications[item.key]"
                  color="secondary"
                  density="compact"
                  hide-details
                  inset
                />
              </div>
            </div>

            <v-divider class="my-5" />

            <div class="d-flex align-center justify-end ga-2">
              <v-btn
                variant="text"
                class="text-none font-weight-semibold px-4"
                :disabled="!isSectionDirty('notifications')"
                @click="handleCancelSection('notifications')"
              >
                Cancel
              </v-btn>
              <v-btn
                class="btn-gold px-5"
                height="38"
                :disabled="!isSectionDirty('notifications')"
                @click="handleSaveSection('notifications')"
              >
                Save Changes
              </v-btn>
            </div>
          </template>

          <!-- E. APPEARANCE -->
          <template v-else-if="activeSection === 'appearance'">
            <div class="mb-4">
              <h2 class="text-subtitle-1 font-weight-bold mb-0">Appearance</h2>
              <div class="text-caption text-medium-emphasis">
                Switch between Light Mode and Dark Mode across the Resotel portal.
              </div>
            </div>

            <v-divider class="mb-5" />

            <v-row>
              <v-col cols="12" sm="6">
                <button
                  type="button"
                  class="theme-choice-card w-100 text-left pa-4 rounded-lg"
                  :class="{ 'theme-choice-card--active': !isDark }"
                  @click="applyThemeMode('light')"
                >
                  <div class="theme-preview theme-preview--light rounded mb-3 pa-3">
                    <div class="d-flex align-center justify-space-between mb-2">
                      <span class="preview-dot" style="background: #142247" />
                      <span class="preview-pill" style="background: #EFBF04" />
                    </div>
                    <div class="preview-bar mb-1" style="background: #CBD5E1; width: 70%" />
                    <div class="preview-bar" style="background: #E2E8F0; width: 45%" />
                  </div>

                  <div class="d-flex align-center justify-space-between">
                    <div>
                      <div class="text-body-2 font-weight-bold">Light Mode</div>
                      <div class="text-caption text-medium-emphasis">Bright daytime workspace</div>
                    </div>
                    <v-icon
                      :icon="!isDark ? 'mdi-check-circle' : 'mdi-circle-outline'"
                      :color="!isDark ? 'secondary' : 'medium-emphasis'"
                    />
                  </div>
                </button>
              </v-col>

              <v-col cols="12" sm="6">
                <button
                  type="button"
                  class="theme-choice-card w-100 text-left pa-4 rounded-lg"
                  :class="{ 'theme-choice-card--active': isDark }"
                  @click="applyThemeMode('dark')"
                >
                  <div class="theme-preview theme-preview--dark rounded mb-3 pa-3">
                    <div class="d-flex align-center justify-space-between mb-2">
                      <span class="preview-dot" style="background: #EFBF04" />
                      <span class="preview-pill" style="background: #EFBF04" />
                    </div>
                    <div class="preview-bar mb-1" style="background: rgba(255,255,255,0.28); width: 70%" />
                    <div class="preview-bar" style="background: rgba(255,255,255,0.14); width: 45%" />
                  </div>

                  <div class="d-flex align-center justify-space-between">
                    <div>
                      <div class="text-body-2 font-weight-bold">Dark Mode</div>
                      <div class="text-caption text-medium-emphasis">Low-glare navy workspace</div>
                    </div>
                    <v-icon
                      :icon="isDark ? 'mdi-check-circle' : 'mdi-circle-outline'"
                      :color="isDark ? 'secondary' : 'medium-emphasis'"
                    />
                  </div>
                </button>
              </v-col>
            </v-row>
          </template>

          <!-- F. MY ACCOUNT -->
          <template v-else-if="activeSection === 'account'">
            <div class="d-flex align-center justify-space-between mb-4">
              <div>
                <h2 class="text-subtitle-1 font-weight-bold mb-0">My Account</h2>
                <div class="text-caption text-medium-emphasis">
                  Administrator display profile for this session.
                </div>
              </div>
              <v-chip
                v-if="isSectionDirty('account')"
                color="warning"
                variant="tonal"
                size="x-small"
                class="font-weight-semibold"
              >
                Unsaved changes
              </v-chip>
            </div>

            <v-divider class="mb-5" />

            <v-form ref="accountFormRef" @submit.prevent="handleSaveSection('account')">
              <v-alert
                v-if="sectionError"
                type="error"
                variant="tonal"
                density="compact"
                class="mb-4 text-body-2"
                closable
                @click:close="sectionError = ''"
              >
                {{ sectionError }}
              </v-alert>

              <v-row dense>
                <v-col cols="12" sm="6">
                  <label class="field-label">Full Name</label>
                  <v-text-field
                    v-model="drafts.account.name"
                    density="compact"
                    variant="outlined"
                    hide-details="auto"
                    :rules="[(v) => !!(v && v.trim()) || 'Name is required']"
                  />
                </v-col>

                <v-col cols="12" sm="6">
                  <label class="field-label">Email Address</label>
                  <v-text-field
                    v-model="drafts.account.email"
                    type="email"
                    density="compact"
                    variant="outlined"
                    hide-details="auto"
                    :rules="emailRules"
                  />
                </v-col>

                <v-col cols="12" sm="6" class="mt-2">
                  <label class="field-label">Role</label>
                  <v-text-field
                    :model-value="drafts.account.role"
                    readonly
                    variant="solo-filled"
                    flat
                    density="compact"
                    hide-details
                  />
                </v-col>
              </v-row>

              <v-divider class="my-5" />

              <div class="d-flex flex-wrap align-center justify-space-between ga-3">
                <div class="text-caption text-medium-emphasis">
                  Password updates require backend authentication integration (frontend preview mode active).
                </div>

                <div class="d-flex align-center ga-2 ml-auto">
                  <v-btn
                    variant="text"
                    class="text-none font-weight-semibold px-4"
                    :disabled="!isSectionDirty('account')"
                    @click="handleCancelSection('account')"
                  >
                    Cancel
                  </v-btn>
                  <v-btn
                    type="submit"
                    class="btn-gold px-5"
                    height="38"
                    :disabled="!isSectionDirty('account')"
                  >
                    Save Changes
                  </v-btn>
                </div>
              </div>
            </v-form>
          </template>
        </v-card>
      </v-col>
    </v-row>

    <v-snackbar
      v-model="snackbar.visible"
      :timeout="3200"
      color="primary"
      location="bottom right"
    >
      <div class="d-flex align-center ga-2 text-body-2">
        <v-icon icon="mdi-check-circle-outline" color="secondary" size="18" />
        <span>{{ snackbar.text }}</span>
      </div>
    </v-snackbar>
  </div>
</template>

<script setup>
import { ref, reactive } from 'vue'
import PageHeader from '@/components/common/PageHeader.vue'
import ResotelLogo from '@/components/common/ResotelLogo.vue'
import { useAppTheme } from '@/composables/useAppTheme'
import {
  RESERVATION_STATUSES,
  PAYMENT_METHODS,
} from '@/composables/useReservationsManagement'
import {
  useSettingsManagement,
  CURRENCY_OPTIONS,
  DATE_FORMAT_OPTIONS,
  TIMEZONE_OPTIONS,
  LANGUAGE_OPTIONS,
} from '@/composables/useSettingsManagement'

const { isDark, setTheme } = useAppTheme()
const { settingsState, getSectionSnapshot, saveSection } = useSettingsManagement()

const sections = [
  { key: 'hotelProfile', label: 'Hotel Profile', icon: 'mdi-office-building-outline' },
  { key: 'general', label: 'General Preferences', icon: 'mdi-tune-variant' },
  { key: 'reservation', label: 'Reservation Settings', icon: 'mdi-calendar-clock-outline' },
  { key: 'notifications', label: 'Notifications', icon: 'mdi-bell-outline' },
  { key: 'appearance', label: 'Appearance', icon: 'mdi-palette-outline' },
  { key: 'account', label: 'My Account', icon: 'mdi-account-circle-outline' },
]

const notificationItems = [
  { key: 'newReservations', label: 'New reservations', description: 'Alert when a guest booking is created' },
  { key: 'reservationUpdates', label: 'Reservation updates', description: 'Alert when booking dates or statuses change' },
  { key: 'paymentNotifications', label: 'Payment notifications', description: 'Alert when payments or balances are recorded' },
  { key: 'checkInNotifications', label: 'Check-in notifications', description: 'Alert when arriving guests are checked in' },
  { key: 'checkOutNotifications', label: 'Check-out notifications', description: 'Alert when departing guests complete check-out' },
  { key: 'housekeepingUpdates', label: 'Housekeeping updates', description: 'Alert when room cleaning tasks change status' },
  { key: 'maintenanceRequests', label: 'Maintenance requests', description: 'Alert when facility or room repairs are logged' },
]

const activeSection = ref('hotelProfile')
const isEditingProfile = ref(false)
const sectionError = ref('')
const logoInputRef = ref(null)

const hotelProfileFormRef = ref(null)
const generalFormRef = ref(null)
const reservationFormRef = ref(null)
const accountFormRef = ref(null)

// Per-section drafts preserved while switching tabs so unsaved edits are never silently lost
const drafts = reactive({
  hotelProfile: getSectionSnapshot('hotelProfile'),
  general: getSectionSnapshot('general'),
  reservation: getSectionSnapshot('reservation'),
  notifications: getSectionSnapshot('notifications'),
  account: getSectionSnapshot('account'),
})

const snackbar = ref({
  visible: false,
  text: '',
})

const emailRules = [
  (v) => !!(v && v.trim()) || 'Email address is required',
  (v) => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(String(v).trim()) || 'Enter a valid email address',
]

function isSectionDirty(key) {
  if (key === 'appearance') return false
  return JSON.stringify(drafts[key]) !== JSON.stringify(settingsState.value[key])
}

function getFormRef(key) {
  switch (key) {
    case 'hotelProfile':
      return hotelProfileFormRef.value
    case 'general':
      return generalFormRef.value
    case 'reservation':
      return reservationFormRef.value
    case 'account':
      return accountFormRef.value
    default:
      return null
  }
}

function handleLogoSelected(event) {
  const file = event?.target?.files?.[0]
  if (!file) return
  const reader = new FileReader()
  reader.onload = () => {
    if (typeof reader.result === 'string') {
      drafts.hotelProfile.logoDataUrl = reader.result
    }
  }
  reader.readAsDataURL(file)
}

async function handleSaveSection(key) {
  sectionError.value = ''
  const form = getFormRef(key)
  if (form) {
    const { valid } = await form.validate()
    if (!valid) return
  }

  try {
    const saved = saveSection(key, drafts[key])
    drafts[key] = JSON.parse(JSON.stringify(saved))
    if (key === 'hotelProfile') {
      isEditingProfile.value = false
    }
    const label = sections.find((s) => s.key === key)?.label || 'Settings'
    snackbar.value = { visible: true, text: `${label} saved.` }
  } catch (err) {
    sectionError.value = err?.message || 'Unable to save settings.'
  }
}

function handleCancelSection(key) {
  sectionError.value = ''
  drafts[key] = getSectionSnapshot(key)
  getFormRef(key)?.resetValidation()
  if (key === 'hotelProfile') {
    isEditingProfile.value = false
  }
  snackbar.value = { visible: true, text: 'Changes discarded.' }
}

function applyThemeMode(mode) {
  setTheme(mode)
  snackbar.value = {
    visible: true,
    text: mode === 'dark' ? 'Dark Mode enabled.' : 'Light Mode enabled.',
  }
}
</script>

<style scoped>
.field-label {
  display: block;
  font-size: 0.78rem;
  font-weight: 500;
  opacity: 0.8;
  margin-bottom: 4px;
}

.settings-nav-item {
  transition: background-color 0.15s ease, color 0.15s ease;
}

.settings-nav-item--active {
  background-color: rgba(239, 191, 4, 0.16) !important;
  color: #142247 !important;
  font-weight: 600 !important;
}

.v-theme--resotelDark .settings-nav-item--active {
  color: #EFBF04 !important;
}

.dirty-dot {
  display: inline-block;
  width: 7px;
  height: 7px;
  border-radius: 50%;
  background-color: #EFBF04;
}

.logo-preview-box,
.notification-list {
  background-color: rgba(20, 34, 71, 0.03);
  border: 1px solid rgba(148, 163, 184, 0.16);
}

.v-theme--resotelDark .logo-preview-box,
.v-theme--resotelDark .notification-list {
  background-color: rgba(255, 255, 255, 0.03);
  border-color: rgba(255, 255, 255, 0.08);
}

.logo-preview-frame {
  width: 64px;
  height: 54px;
  background-color: #142247;
  border: 1px solid rgba(239, 191, 4, 0.35);
}

.uploaded-logo-img {
  max-width: 100%;
  max-height: 100%;
  object-fit: contain;
}

.notification-row-border {
  border-bottom: 1px solid rgba(148, 163, 184, 0.14);
}

.v-theme--resotelDark .notification-row-border {
  border-bottom-color: rgba(255, 255, 255, 0.08);
}

.theme-choice-card {
  background: transparent;
  color: inherit;
  border: 1px solid rgba(148, 163, 184, 0.24);
  cursor: pointer;
  transition: border-color 0.16s ease, background-color 0.16s ease;
}

.theme-choice-card:hover {
  border-color: rgba(239, 191, 4, 0.65);
}

.theme-choice-card--active {
  border: 2px solid #EFBF04;
  background-color: rgba(239, 191, 4, 0.06);
}

.theme-preview {
  border: 1px solid rgba(148, 163, 184, 0.22);
}

.theme-preview--light {
  background-color: #F5F6F8;
}

.theme-preview--dark {
  background-color: #0D162E;
}

.preview-dot {
  width: 14px;
  height: 14px;
  border-radius: 50%;
}

.preview-pill {
  width: 28px;
  height: 8px;
  border-radius: 999px;
}

.preview-bar {
  height: 6px;
  border-radius: 3px;
}
</style>
