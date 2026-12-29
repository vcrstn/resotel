<template>
  <div>
    <PageHeader title="Settings" :info="MODULE_INFO.settings">
      <template #actions>
        <v-btn
          v-if="canViewSettings"
          variant="text"
          size="small"
          prepend-icon="mdi-refresh"
          color="medium-emphasis"
          class="text-none font-weight-semibold"
          :loading="isLoading"
          @click="handleRefreshSettings"
        >
          Refresh
        </v-btn>
      </template>
    </PageHeader>

    <v-alert
      v-if="!canViewSettings"
      type="warning"
      variant="tonal"
      density="compact"
      class="mb-4 text-body-2"
    >
      You do not have permission to view hotel settings.
    </v-alert>

    <v-row v-else>
      <!-- Mobile / Small Viewport Horizontal Navigation -->
      <v-col cols="12" class="d-md-none pb-0">
        <div class="d-flex flex-wrap ga-2">
          <v-btn
            v-for="section in sections"
            :key="section.key"
            size="small"
            :variant="activeSection === section.key ? 'flat' : 'tonal'"
            :class="['filter-pill', activeSection === section.key ? 'btn-gold' : '']"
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
          <!-- Loading / Load Error Banners for DB-Backed Groups -->
          <template v-if="isDatabaseGroup(activeSection)">
            <v-progress-linear
              v-if="isLoading"
              indeterminate
              color="secondary"
              height="2"
              class="mb-4 rounded"
            />

            <v-alert
              v-if="loadError"
              type="error"
              variant="tonal"
              density="compact"
              class="mb-4"
            >
              <div class="d-flex align-center justify-space-between ga-2">
                <span class="text-body-2">{{ loadError }}</span>
                <v-btn
                  size="x-small"
                  variant="text"
                  color="error"
                  class="text-none font-weight-semibold"
                  @click="handleInitialLoad"
                >
                  Retry
                </v-btn>
              </div>
            </v-alert>

            <v-alert
              v-if="!canUpdateSettings"
              type="info"
              variant="tonal"
              density="compact"
              class="mb-4 text-caption"
            >
              Read-only access — you can review hotel configuration settings, but modifying them
              requires the <strong>Update Settings</strong> permission.
            </v-alert>
          </template>

          <!-- A. HOTEL PROFILE -->
          <template v-if="activeSection === 'hotel_profile'">
            <div class="d-flex flex-wrap align-center justify-space-between ga-2 mb-4">
              <div>
                <h2 class="text-subtitle-1 font-weight-bold mb-0">Hotel Profile</h2>
                <div class="text-caption text-medium-emphasis">
                  Property identity and front-desk contact details.
                </div>
              </div>

              <div class="d-flex align-center ga-2">
                <v-chip
                  v-if="canUpdateSettings && isSectionDirty('hotel_profile')"
                  color="warning"
                  variant="tonal"
                  size="x-small"
                  class="font-weight-semibold"
                >
                  Unsaved changes
                </v-chip>
                <v-btn
                  v-if="canUpdateSettings && !isEditingProfile"
                  size="small"
                  variant="tonal"
                  color="secondary"
                  prepend-icon="mdi-pencil-outline"
                  class="text-none font-weight-semibold"
                  :disabled="!hasLoaded"
                  @click="isEditingProfile = true"
                >
                  Edit
                </v-btn>
              </div>
            </div>

            <v-divider class="mb-5" />

            <!-- Hotel Logo Preview (Default Resotel Crest or Validated HTTPS URL) -->
            <div class="logo-preview-box d-flex flex-wrap align-center justify-space-between ga-4 pa-4 rounded-lg mb-5">
              <div class="d-flex align-center ga-4">
                <div class="logo-preview-frame d-flex align-center justify-center rounded-lg pa-2">
                  <img
                    v-if="isHttpsUrl(drafts.hotel_profile.logo_url)"
                    :src="drafts.hotel_profile.logo_url"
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
                    {{
                      isHttpsUrl(drafts.hotel_profile.logo_url)
                        ? 'Custom HTTPS logo URL'
                        : 'Default Resotel crest'
                    }}
                  </div>
                </div>
              </div>

              <v-btn
                v-if="canUpdateSettings && isEditingProfile && drafts.hotel_profile.logo_url"
                size="small"
                variant="text"
                color="error"
                class="text-none"
                :disabled="isGroupSaving('hotel_profile')"
                @click="drafts.hotel_profile.logo_url = ''"
              >
                Use Default Crest
              </v-btn>
            </div>

            <v-form ref="hotelProfileFormRef" @submit.prevent="handleSaveSection('hotel_profile')">
              <v-alert
                v-if="saveErrors.hotel_profile"
                type="error"
                variant="tonal"
                density="compact"
                class="mb-4 text-body-2"
                closable
                @click:close="clearGroupErrors('hotel_profile')"
              >
                {{ saveErrors.hotel_profile }}
              </v-alert>

              <v-row dense>
                <v-col cols="12" sm="6">
                  <label class="field-label">Hotel Name</label>
                  <v-text-field
                    v-model="drafts.hotel_profile.hotel_name"
                    :readonly="!canEditProfileFields"
                    :variant="canEditProfileFields ? 'outlined' : 'solo-filled'"
                    :flat="!canEditProfileFields"
                    density="compact"
                    hide-details="auto"
                    :disabled="isGroupSaving('hotel_profile')"
                    :rules="[(v) => !!(v && String(v).trim()) || 'Hotel name is required']"
                    :error-messages="fieldErrorsByGroup.hotel_profile.hotel_name"
                  />
                </v-col>

                <v-col cols="12" sm="6">
                  <label class="field-label">Contact Number</label>
                  <v-text-field
                    v-model="drafts.hotel_profile.contact_number"
                    :readonly="!canEditProfileFields"
                    :variant="canEditProfileFields ? 'outlined' : 'solo-filled'"
                    :flat="!canEditProfileFields"
                    density="compact"
                    hide-details="auto"
                    class="tabular-nums"
                    :disabled="isGroupSaving('hotel_profile')"
                    :rules="[(v) => !!(v && String(v).trim()) || 'Contact number is required']"
                    :error-messages="fieldErrorsByGroup.hotel_profile.contact_number"
                  />
                </v-col>

                <v-col cols="12" sm="6" class="mt-2">
                  <label class="field-label">Email Address</label>
                  <v-text-field
                    v-model="drafts.hotel_profile.email"
                    type="email"
                    :readonly="!canEditProfileFields"
                    :variant="canEditProfileFields ? 'outlined' : 'solo-filled'"
                    :flat="!canEditProfileFields"
                    density="compact"
                    hide-details="auto"
                    :disabled="isGroupSaving('hotel_profile')"
                    :rules="emailRules"
                    :error-messages="fieldErrorsByGroup.hotel_profile.email"
                  />
                </v-col>

                <v-col cols="12" sm="6" class="mt-2">
                  <label class="field-label">Website (Optional)</label>
                  <v-text-field
                    v-model="drafts.hotel_profile.website"
                    placeholder="https://..."
                    :readonly="!canEditProfileFields"
                    :variant="canEditProfileFields ? 'outlined' : 'solo-filled'"
                    :flat="!canEditProfileFields"
                    density="compact"
                    hide-details="auto"
                    :disabled="isGroupSaving('hotel_profile')"
                    :error-messages="fieldErrorsByGroup.hotel_profile.website"
                  />
                </v-col>

                <v-col cols="12" class="mt-2">
                  <label class="field-label">Logo URL (Optional HTTPS)</label>
                  <v-text-field
                    v-model="drafts.hotel_profile.logo_url"
                    placeholder="https://example.com/logo.png (leave blank for default Resotel crest)"
                    :readonly="!canEditProfileFields"
                    :variant="canEditProfileFields ? 'outlined' : 'solo-filled'"
                    :flat="!canEditProfileFields"
                    density="compact"
                    hide-details="auto"
                    :disabled="isGroupSaving('hotel_profile')"
                    :rules="httpsLogoRules"
                    :error-messages="fieldErrorsByGroup.hotel_profile.logo_url"
                  />
                </v-col>

                <v-col cols="12" class="mt-2">
                  <label class="field-label">Address</label>
                  <v-text-field
                    v-model="drafts.hotel_profile.address"
                    :readonly="!canEditProfileFields"
                    :variant="canEditProfileFields ? 'outlined' : 'solo-filled'"
                    :flat="!canEditProfileFields"
                    density="compact"
                    hide-details="auto"
                    :disabled="isGroupSaving('hotel_profile')"
                    :rules="[(v) => !!(v && String(v).trim()) || 'Address is required']"
                    :error-messages="fieldErrorsByGroup.hotel_profile.address"
                  />
                </v-col>
              </v-row>

              <div
                v-if="formatGroupMetaText('hotel_profile')"
                class="text-caption text-medium-emphasis tabular-nums mt-4"
              >
                {{ formatGroupMetaText('hotel_profile') }}
              </div>

              <template v-if="canEditProfileFields">
                <v-divider class="my-5" />
                <div class="d-flex align-center justify-end ga-2">
                  <v-btn
                    variant="text"
                    class="text-none font-weight-semibold px-4"
                    :disabled="isGroupSaving('hotel_profile')"
                    @click="handleCancelSection('hotel_profile')"
                  >
                    Cancel
                  </v-btn>
                  <v-btn
                    type="submit"
                    class="btn-gold px-5"
                    height="38"
                    :loading="isGroupSaving('hotel_profile')"
                    :disabled="isGroupSaving('hotel_profile')"
                  >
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
                  Regional display formats and hotel configuration defaults.
                </div>
              </div>
              <v-chip
                v-if="canUpdateSettings && isSectionDirty('general')"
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
              <v-alert
                v-if="saveErrors.general"
                type="error"
                variant="tonal"
                density="compact"
                class="mb-4 text-body-2"
                closable
                @click:close="clearGroupErrors('general')"
              >
                {{ saveErrors.general }}
              </v-alert>

              <v-row dense>
                <v-col cols="12" sm="6">
                  <label class="field-label">Currency</label>
                  <v-select
                    v-model="drafts.general.currency"
                    :items="CURRENCY_OPTIONS"
                    item-title="title"
                    item-value="value"
                    density="compact"
                    :variant="canUpdateSettings ? 'outlined' : 'solo-filled'"
                    :flat="!canUpdateSettings"
                    :readonly="!canUpdateSettings"
                    :disabled="isGroupSaving('general')"
                    hide-details="auto"
                    :error-messages="fieldErrorsByGroup.general.currency"
                  />
                </v-col>

                <v-col cols="12" sm="6">
                  <label class="field-label">Date Format</label>
                  <v-select
                    v-model="drafts.general.date_format"
                    :items="DATE_FORMAT_OPTIONS"
                    item-title="title"
                    item-value="value"
                    density="compact"
                    :variant="canUpdateSettings ? 'outlined' : 'solo-filled'"
                    :flat="!canUpdateSettings"
                    :readonly="!canUpdateSettings"
                    :disabled="isGroupSaving('general')"
                    hide-details="auto"
                    :error-messages="fieldErrorsByGroup.general.date_format"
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
                    :variant="canUpdateSettings ? 'outlined' : 'solo-filled'"
                    :flat="!canUpdateSettings"
                    :readonly="!canUpdateSettings"
                    :disabled="isGroupSaving('general')"
                    hide-details="auto"
                    :error-messages="fieldErrorsByGroup.general.timezone"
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
                    :variant="canUpdateSettings ? 'outlined' : 'solo-filled'"
                    :flat="!canUpdateSettings"
                    :readonly="!canUpdateSettings"
                    :disabled="isGroupSaving('general')"
                    hide-details="auto"
                    :error-messages="fieldErrorsByGroup.general.language"
                  />
                </v-col>
              </v-row>

              <div
                v-if="formatGroupMetaText('general')"
                class="text-caption text-medium-emphasis tabular-nums mt-4"
              >
                {{ formatGroupMetaText('general') }}
              </div>

              <template v-if="canUpdateSettings">
                <v-divider class="my-5" />
                <div class="d-flex align-center justify-end ga-2">
                  <v-btn
                    variant="text"
                    class="text-none font-weight-semibold px-4"
                    :disabled="!isSectionDirty('general') || isGroupSaving('general')"
                    @click="handleCancelSection('general')"
                  >
                    Cancel
                  </v-btn>
                  <v-btn
                    type="submit"
                    class="btn-gold px-5"
                    height="38"
                    :loading="isGroupSaving('general')"
                    :disabled="!isSectionDirty('general') || isGroupSaving('general')"
                  >
                    Save Changes
                  </v-btn>
                </div>
              </template>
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
                v-if="canUpdateSettings && isSectionDirty('reservation')"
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
                v-if="saveErrors.reservation"
                type="error"
                variant="tonal"
                density="compact"
                class="mb-4 text-body-2"
                closable
                @click:close="clearGroupErrors('reservation')"
              >
                {{ saveErrors.reservation }}
              </v-alert>

              <v-row dense>
                <v-col cols="12" sm="6">
                  <label class="field-label">Default Check-In Time</label>
                  <v-text-field
                    v-model="drafts.reservation.default_check_in_time"
                    type="time"
                    density="compact"
                    :variant="canUpdateSettings ? 'outlined' : 'solo-filled'"
                    :flat="!canUpdateSettings"
                    :readonly="!canUpdateSettings"
                    :disabled="isGroupSaving('reservation')"
                    hide-details="auto"
                    class="tabular-nums"
                    :rules="[(v) => !!v || 'Default check-in time is required']"
                    :error-messages="fieldErrorsByGroup.reservation.default_check_in_time"
                  />
                </v-col>

                <v-col cols="12" sm="6">
                  <label class="field-label">Default Check-Out Time</label>
                  <v-text-field
                    v-model="drafts.reservation.default_check_out_time"
                    type="time"
                    density="compact"
                    :variant="canUpdateSettings ? 'outlined' : 'solo-filled'"
                    :flat="!canUpdateSettings"
                    :readonly="!canUpdateSettings"
                    :disabled="isGroupSaving('reservation')"
                    hide-details="auto"
                    class="tabular-nums"
                    :rules="[(v) => !!v || 'Default check-out time is required']"
                    :error-messages="fieldErrorsByGroup.reservation.default_check_out_time"
                  />
                </v-col>

                <v-col cols="12" sm="6" class="mt-2">
                  <label class="field-label">Default Reservation Status</label>
                  <v-select
                    v-model="drafts.reservation.default_status"
                    :items="RESERVATION_DEFAULT_STATUS_OPTIONS"
                    item-title="title"
                    item-value="value"
                    density="compact"
                    :variant="canUpdateSettings ? 'outlined' : 'solo-filled'"
                    :flat="!canUpdateSettings"
                    :readonly="!canUpdateSettings"
                    :disabled="isGroupSaving('reservation')"
                    hide-details="auto"
                    :error-messages="fieldErrorsByGroup.reservation.default_status"
                  />
                </v-col>

                <v-col cols="12" sm="6" class="mt-2">
                  <label class="field-label">Default Payment Method</label>
                  <v-select
                    v-model="drafts.reservation.default_payment_method"
                    :items="RESERVATION_DEFAULT_PAYMENT_METHOD_OPTIONS"
                    item-title="title"
                    item-value="value"
                    density="compact"
                    :variant="canUpdateSettings ? 'outlined' : 'solo-filled'"
                    :flat="!canUpdateSettings"
                    :readonly="!canUpdateSettings"
                    :disabled="isGroupSaving('reservation')"
                    hide-details="auto"
                    :error-messages="fieldErrorsByGroup.reservation.default_payment_method"
                  />
                </v-col>
              </v-row>

              <div
                v-if="formatGroupMetaText('reservation')"
                class="text-caption text-medium-emphasis tabular-nums mt-4"
              >
                {{ formatGroupMetaText('reservation') }}
              </div>

              <template v-if="canUpdateSettings">
                <v-divider class="my-5" />
                <div class="d-flex align-center justify-end ga-2">
                  <v-btn
                    variant="text"
                    class="text-none font-weight-semibold px-4"
                    :disabled="!isSectionDirty('reservation') || isGroupSaving('reservation')"
                    @click="handleCancelSection('reservation')"
                  >
                    Cancel
                  </v-btn>
                  <v-btn
                    type="submit"
                    class="btn-gold px-5"
                    height="38"
                    :loading="isGroupSaving('reservation')"
                    :disabled="!isSectionDirty('reservation') || isGroupSaving('reservation')"
                  >
                    Save Changes
                  </v-btn>
                </div>
              </template>
            </v-form>
          </template>

          <!-- D. NOTIFICATIONS -->
          <template v-else-if="activeSection === 'notifications'">
            <div class="d-flex align-center justify-space-between mb-4">
              <div>
                <h2 class="text-subtitle-1 font-weight-bold mb-0">Notifications</h2>
                <div class="text-caption text-medium-emphasis">
                  Configure operational alert preferences saved for your hotel workspace.
                </div>
              </div>
              <v-chip
                v-if="canUpdateSettings && isSectionDirty('notifications')"
                color="warning"
                variant="tonal"
                size="x-small"
                class="font-weight-semibold"
              >
                Unsaved changes
              </v-chip>
            </div>

            <v-divider class="mb-4" />

            <v-alert
              v-if="saveErrors.notifications"
              type="error"
              variant="tonal"
              density="compact"
              class="mb-4 text-body-2"
              closable
              @click:close="clearGroupErrors('notifications')"
            >
              {{ saveErrors.notifications }}
            </v-alert>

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
                  :disabled="!canUpdateSettings || isGroupSaving('notifications')"
                />
              </div>
            </div>

            <div
              v-if="formatGroupMetaText('notifications')"
              class="text-caption text-medium-emphasis tabular-nums mt-4"
            >
              {{ formatGroupMetaText('notifications') }}
            </div>

            <template v-if="canUpdateSettings">
              <v-divider class="my-5" />
              <div class="d-flex align-center justify-end ga-2">
                <v-btn
                  variant="text"
                  class="text-none font-weight-semibold px-4"
                  :disabled="!isSectionDirty('notifications') || isGroupSaving('notifications')"
                  @click="handleCancelSection('notifications')"
                >
                  Cancel
                </v-btn>
                <v-btn
                  class="btn-gold px-5"
                  height="38"
                  :loading="isGroupSaving('notifications')"
                  :disabled="!isSectionDirty('notifications') || isGroupSaving('notifications')"
                  @click="handleSaveSection('notifications')"
                >
                  Save Changes
                </v-btn>
              </div>
            </template>
          </template>

          <!-- E. APPEARANCE (Client-Local Theme Preference via useAppTheme / resotel_theme) -->
          <template v-else-if="activeSection === 'appearance'">
            <div class="mb-4">
              <h2 class="text-subtitle-1 font-weight-bold mb-0">Appearance</h2>
              <div class="text-caption text-medium-emphasis">
                Switch between Light Mode and Dark Mode on this browser. Saved locally per device.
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

          <!-- F. MY ACCOUNT (Read-Only from useAuth().user) -->
          <template v-else-if="activeSection === 'account'">
            <div class="d-flex align-center justify-space-between mb-4">
              <div>
                <h2 class="text-subtitle-1 font-weight-bold mb-0">My Account</h2>
                <div class="text-caption text-medium-emphasis">
                  Authenticated user profile for this session.
                </div>
              </div>
              <v-chip
                :color="authUser?.is_active !== false ? 'success' : 'error'"
                variant="tonal"
                size="x-small"
                class="font-weight-semibold"
              >
                {{ authUser?.is_active !== false ? 'Active Account' : 'Inactive' }}
              </v-chip>
            </div>

            <v-divider class="mb-5" />

            <v-row dense>
              <v-col cols="12" sm="6">
                <label class="field-label">Full Name</label>
                <v-text-field
                  :model-value="authUser?.name || '—'"
                  readonly
                  variant="solo-filled"
                  flat
                  density="compact"
                  hide-details
                />
              </v-col>

              <v-col cols="12" sm="6">
                <label class="field-label">Email Address</label>
                <v-text-field
                  :model-value="authUser?.email || '—'"
                  readonly
                  variant="solo-filled"
                  flat
                  density="compact"
                  hide-details
                />
              </v-col>

              <v-col cols="12" sm="6" class="mt-2">
                <label class="field-label">Role</label>
                <v-text-field
                  :model-value="authUser?.role_label || authUser?.role || '—'"
                  readonly
                  variant="solo-filled"
                  flat
                  density="compact"
                  hide-details
                />
              </v-col>
            </v-row>

            <v-divider class="my-5" />

            <div class="text-caption text-medium-emphasis">
              Account details are synced from your authenticated Resotel session. Profile and
              password updates are not enabled in this release.
            </div>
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
import { ref, reactive, computed, onMounted, onBeforeUnmount } from 'vue'
import PageHeader from '@/components/common/PageHeader.vue'
import { MODULE_INFO } from '@/constants/moduleInfo'
import ResotelLogo from '@/components/common/ResotelLogo.vue'
import { useAppTheme } from '@/composables/useAppTheme'
import { useAuth } from '@/composables/useAuth'
import {
  useSettingsApi,
  SETTINGS_GROUPS,
  CURRENCY_OPTIONS,
  DATE_FORMAT_OPTIONS,
  TIMEZONE_OPTIONS,
  LANGUAGE_OPTIONS,
  RESERVATION_DEFAULT_STATUS_OPTIONS,
  RESERVATION_DEFAULT_PAYMENT_METHOD_OPTIONS,
} from '@/composables/useSettingsApi'
import { formatPaymentDateTime } from '@/composables/usePaymentsApi'

const { isDark, setTheme } = useAppTheme()
const { user: authUser, can } = useAuth()

const {
  settings,
  groupMeta,
  hasLoaded,
  isLoading,
  loadError,
  saveErrors,
  fieldErrorsByGroup,
  isGroupSaving,
  clearGroupErrors,
  getGroupSnapshot,
  fetchSettings,
  updateGroup,
  cancelPendingLoad,
} = useSettingsApi()

// Database-driven RBAC permissions
const canViewSettings = computed(() => can('settings.view'))
const canUpdateSettings = computed(() => can('settings.update'))

const sections = [
  { key: 'hotel_profile', label: 'Hotel Profile', icon: 'mdi-office-building-outline' },
  { key: 'general', label: 'General Preferences', icon: 'mdi-tune-variant' },
  { key: 'reservation', label: 'Reservation Settings', icon: 'mdi-calendar-clock-outline' },
  { key: 'notifications', label: 'Notifications', icon: 'mdi-bell-outline' },
  { key: 'appearance', label: 'Appearance', icon: 'mdi-palette-outline' },
  { key: 'account', label: 'My Account', icon: 'mdi-account-circle-outline' },
]

const notificationItems = [
  {
    key: 'new_reservations',
    label: 'New reservations',
    description: 'Alert when a guest booking is created',
  },
  {
    key: 'reservation_updates',
    label: 'Reservation updates',
    description: 'Alert when booking dates or statuses change',
  },
  {
    key: 'payment_notifications',
    label: 'Payment notifications',
    description: 'Alert when payments or balances are recorded',
  },
  {
    key: 'check_in_notifications',
    label: 'Check-in notifications',
    description: 'Alert when arriving guests are checked in',
  },
  {
    key: 'check_out_notifications',
    label: 'Check-out notifications',
    description: 'Alert when departing guests complete check-out',
  },
  {
    key: 'housekeeping_updates',
    label: 'Housekeeping updates',
    description: 'Alert when room cleaning tasks change status',
  },
  {
    key: 'maintenance_requests',
    label: 'Maintenance requests',
    description: 'Alert when facility or room repairs are logged',
  },
]

const activeSection = ref('hotel_profile')
const isEditingProfile = ref(false)

const hotelProfileFormRef = ref(null)
const generalFormRef = ref(null)
const reservationFormRef = ref(null)

// Per-group local drafts (isolated so saving one group never overwrites unsaved edits in other groups)
const drafts = reactive({
  hotel_profile: {
    hotel_name: '',
    logo_url: '',
    address: '',
    contact_number: '',
    email: '',
    website: '',
  },
  general: {
    currency: 'PHP',
    date_format: 'MMM D, YYYY',
    timezone: 'Asia/Manila',
    language: 'English',
  },
  reservation: {
    default_check_in_time: '14:00',
    default_check_out_time: '12:00',
    default_status: 'confirmed',
    default_payment_method: 'card',
  },
  notifications: {
    new_reservations: true,
    reservation_updates: true,
    payment_notifications: true,
    check_in_notifications: true,
    check_out_notifications: true,
    housekeeping_updates: true,
    maintenance_requests: true,
  },
})

const snackbar = ref({
  visible: false,
  text: '',
})

const canEditProfileFields = computed(() => canUpdateSettings.value && isEditingProfile.value)

const emailRules = [
  (v) => !!(v && String(v).trim()) || 'Email address is required',
  (v) => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(String(v).trim()) || 'Enter a valid email address',
]

const httpsLogoRules = [
  (v) => {
    const trimmed = String(v ?? '').trim()
    if (!trimmed) return true
    return (
      trimmed.startsWith('https://') ||
      'Logo URL must start with https:// (base64 uploads are not supported)'
    )
  },
]

function isDatabaseGroup(key) {
  return SETTINGS_GROUPS.includes(key)
}

function isHttpsUrl(value) {
  if (typeof value !== 'string') return false
  const trimmed = value.trim()
  return trimmed.startsWith('https://') && trimmed.length > 8
}

function normalizeDraftForCompare(group, obj) {
  if (!obj || typeof obj !== 'object') return {}
  const normalized = {}
  for (const [k, v] of Object.entries(obj)) {
    if (group === 'notifications') {
      normalized[k] = Boolean(v)
    } else if (v === null || v === undefined) {
      normalized[k] = ''
    } else {
      normalized[k] = String(v).trim()
    }
  }
  return normalized
}

function hydrateGroupDraft(group) {
  const snapshot = getGroupSnapshot(group)
  if (!snapshot) return
  if (group === 'hotel_profile') {
    drafts.hotel_profile = {
      hotel_name: snapshot.hotel_name ?? '',
      logo_url: snapshot.logo_url ?? '',
      address: snapshot.address ?? '',
      contact_number: snapshot.contact_number ?? '',
      email: snapshot.email ?? '',
      website: snapshot.website ?? '',
    }
  } else {
    drafts[group] = snapshot
  }
}

function isSectionDirty(key) {
  if (!isDatabaseGroup(key) || !settings.value[key]) return false
  return (
    JSON.stringify(normalizeDraftForCompare(key, drafts[key])) !==
    JSON.stringify(normalizeDraftForCompare(key, settings.value[key]))
  )
}

function formatGroupMetaText(group) {
  const meta = groupMeta.value[group]
  if (!meta?.updated_at) return ''
  const when = formatPaymentDateTime(meta.updated_at)
  const who = meta.updated_by?.name ? ` by ${meta.updated_by.name}` : ''
  return `Last updated ${when}${who}.`
}

function getFormRef(key) {
  switch (key) {
    case 'hotel_profile':
      return hotelProfileFormRef.value
    case 'general':
      return generalFormRef.value
    case 'reservation':
      return reservationFormRef.value
    default:
      return null
  }
}

async function handleInitialLoad() {
  if (!canViewSettings.value) return
  const response = await fetchSettings()
  if (response) {
    for (const group of SETTINGS_GROUPS) {
      hydrateGroupDraft(group)
    }
  }
}

async function handleRefreshSettings() {
  if (!canViewSettings.value) return
  const dirtyBeforeRefresh = Object.fromEntries(
    SETTINGS_GROUPS.map((g) => [g, isSectionDirty(g)])
  )
  const response = await fetchSettings()
  if (response) {
    for (const group of SETTINGS_GROUPS) {
      if (!dirtyBeforeRefresh[group]) {
        hydrateGroupDraft(group)
      }
    }
  }
}

async function handleSaveSection(group) {
  if (!canUpdateSettings.value || !isDatabaseGroup(group) || isGroupSaving(group)) return

  const form = getFormRef(group)
  if (form) {
    const { valid } = await form.validate()
    if (!valid) return
  }

  try {
    const response = await updateGroup(group, drafts[group])
    if (!response) return

    // Reconcile ONLY this group's draft; unsaved changes in other groups remain intact
    hydrateGroupDraft(group)
    if (group === 'hotel_profile') {
      isEditingProfile.value = false
    }

    const label = sections.find((s) => s.key === group)?.label || 'Settings'
    snackbar.value = { visible: true, text: `${label} saved.` }
  } catch {
    // Error messages & fieldErrorsByGroup are populated by useSettingsApi via parseApiError
  }
}

function handleCancelSection(group) {
  if (!isDatabaseGroup(group)) return
  clearGroupErrors(group)
  hydrateGroupDraft(group)
  getFormRef(group)?.resetValidation()
  if (group === 'hotel_profile') {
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

onMounted(async () => {
  if (canViewSettings.value) {
    await handleInitialLoad()
  }
})

onBeforeUnmount(() => {
  cancelPendingLoad()
})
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
  background-color: #FBF4E8 !important;
  color: #9A6B22 !important;
  border: 1px solid #E8D3AD;
  font-weight: 600 !important;
}

.v-theme--resotelDark .settings-nav-item--active {
  background-color: rgba(229, 180, 92, 0.12) !important;
  color: #E5B45C !important;
  border: 1px solid rgba(229, 180, 92, 0.32);
}

.dirty-dot {
  display: inline-block;
  width: 7px;
  height: 7px;
  border-radius: 50%;
  background-color: #C89340;
}

.logo-preview-box,
.notification-list {
  background-color: #F8FAFC;
  border: 1px solid #CBD5E1;
}

.v-theme--resotelDark .logo-preview-box,
.v-theme--resotelDark .notification-list {
  background-color: rgba(11, 19, 43, 0.4);
  border-color: #2C3B56;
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
  border-bottom: 1px solid #E2E8F0;
}

.v-theme--resotelDark .notification-row-border {
  border-bottom-color: rgba(44, 59, 86, 0.65);
}

.theme-choice-card {
  background: #FFFFFF;
  color: inherit;
  border: 1px solid #CBD5E1;
  cursor: pointer;
  transition: border-color 0.16s ease, background-color 0.16s ease;
}

.theme-choice-card:hover {
  border-color: #C89340;
}

.v-theme--resotelDark .theme-choice-card {
  background: transparent;
  border-color: #2C3B56;
}

.theme-choice-card--active {
  border: 1.5px solid #C89340;
  background-color: #FBF4E8;
}

.v-theme--resotelDark .theme-choice-card--active {
  border: 1.5px solid #E5B45C;
  background-color: rgba(229, 180, 92, 0.08);
}

.theme-preview {
  border: 1px solid #CBD5E1;
}

.theme-preview--light {
  background-color: #F1F5F9;
}

.theme-preview--dark {
  background-color: #111C35;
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
