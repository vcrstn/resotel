<template>
  <div>
    <PageHeader title="Settings" :info="MODULE_INFO.settings">
      <template #actions>
        <v-btn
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

    <!-- Horizontal Pill Navigation Strip -->
    <nav class="settings-pill-nav mb-4" aria-label="Settings sections">
      <button
        v-for="section in visibleSections"
        :key="section.key"
        type="button"
        class="settings-pill-tab"
        :class="{ 'settings-pill-tab--active': activeSection === section.key }"
        :aria-current="activeSection === section.key ? 'page' : undefined"
        @click="selectSection(section.key, $event)"
      >
        <v-icon :icon="section.icon" size="17" class="flex-shrink-0" />
        <span>{{ section.label }}</span>
        <span
          v-if="isSectionDirty(section.key)"
          class="dirty-dot"
          title="Unsaved changes"
          aria-label="Unsaved changes"
        />
      </button>
    </nav>

    <!-- Full-Width Active Settings Content Area -->
    <v-card class="resotel-card pa-5 pa-sm-6 w-100">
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
              v-if="activeSection === 'hotel_profile' && !isAdminHotelEditor"
              type="info"
              variant="tonal"
              density="compact"
              class="mb-4 text-caption"
            >
              Read-only view — hotel profile details and branding can only be modified by a
              <strong>System Admin</strong>.
            </v-alert>

            <v-alert
              v-else-if="activeSection !== 'hotel_profile' && !canUpdateSettings"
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
                  Property identity, branding logo, and front-desk contact details.
                </div>
              </div>

              <div class="d-flex align-center ga-2">
                <v-chip
                  v-if="!isAdminHotelEditor"
                  color="secondary"
                  variant="tonal"
                  size="x-small"
                  class="font-weight-semibold"
                >
                  View Only
                </v-chip>
                <v-chip
                  v-if="isAdminHotelEditor && isSectionDirty('hotel_profile')"
                  color="warning"
                  variant="tonal"
                  size="x-small"
                  class="font-weight-semibold"
                >
                  Unsaved changes
                </v-chip>
                <v-btn
                  v-if="isAdminHotelEditor && !isEditingProfile"
                  size="small"
                  variant="tonal"
                  color="secondary"
                  prepend-icon="mdi-pencil-outline"
                  class="text-none font-weight-semibold"
                  :disabled="!hasLoaded"
                  @click="isEditingProfile = true"
                >
                  Edit Details
                </v-btn>
              </div>
            </div>

            <v-divider class="mb-5" />

            <!-- Hotel Logo Upload & Preview Box -->
            <div class="logo-preview-box pa-4 rounded-lg mb-5">
              <div class="d-flex flex-wrap align-center justify-space-between ga-4">
                <div class="d-flex align-center ga-4 min-w-0">
                  <div class="logo-preview-frame d-flex align-center justify-center rounded-lg pa-2 flex-shrink-0">
                    <img
                      v-if="displayedHotelLogoUrl && !hotelLogoImgFailed"
                      :src="displayedHotelLogoUrl"
                      :alt="`${drafts.hotel_profile.hotel_name || 'Resotel'} Logo`"
                      class="uploaded-logo-img"
                      @error="hotelLogoImgFailed = true"
                    />
                    <ResotelLogo
                      v-else
                      :compact="true"
                      :stacked="false"
                      :icon-size="44"
                      :light-text="false"
                    />
                  </div>

                  <div class="min-w-0">
                    <div class="d-flex align-center ga-2 flex-wrap">
                      <span class="text-body-2 font-weight-semibold">Hotel Logo</span>
                      <v-chip
                        v-if="pendingLogoFile"
                        color="warning"
                        variant="tonal"
                        size="x-small"
                        class="font-weight-semibold"
                      >
                        Preview — not saved yet
                      </v-chip>
                    </div>
                    <div class="text-caption text-medium-emphasis mt-1">
                      <template v-if="pendingLogoFile">
                        Selected: {{ pendingLogoFile.name }} ({{ formatFileSize(pendingLogoFile.size) }})
                      </template>
                      <template v-else-if="hasActiveCustomHotelLogo">
                        Custom hotel logo active across sidebar, login, and reports.
                      </template>
                      <template v-else>
                        Default Resotel crest active. PNG, JPG, or WebP up to 2 MB.
                      </template>
                    </div>
                  </div>
                </div>

                <!-- Admin-Only Logo Actions -->
                <div v-if="isAdminHotelEditor" class="d-flex flex-wrap align-center ga-2">
                  <input
                    ref="hotelLogoInputRef"
                    type="file"
                    accept="image/png,image/jpeg,image/webp"
                    class="d-none"
                    aria-label="Choose hotel logo image"
                    @change="handleHotelLogoSelected"
                  />

                  <template v-if="pendingLogoFile">
                    <v-btn
                      size="small"
                      variant="text"
                      class="text-none font-weight-semibold"
                      :disabled="isUploadingLogo"
                      @click="clearPendingHotelLogo"
                    >
                      Cancel
                    </v-btn>
                    <v-btn
                      size="small"
                      class="btn-gold px-4"
                      prepend-icon="mdi-cloud-upload-outline"
                      :loading="isUploadingLogo"
                      :disabled="isUploadingLogo"
                      @click="handleConfirmUploadHotelLogo"
                    >
                      Save Logo
                    </v-btn>
                  </template>

                  <template v-else>
                    <v-btn
                      size="small"
                      variant="outlined"
                      color="secondary"
                      prepend-icon="mdi-upload-outline"
                      class="text-none font-weight-semibold"
                      :disabled="isUploadingLogo || isRemovingLogo"
                      @click="triggerHotelLogoPicker"
                    >
                      {{ hasActiveCustomHotelLogo ? 'Change Logo' : 'Upload Logo' }}
                    </v-btn>
                    <v-btn
                      v-if="hasActiveCustomHotelLogo"
                      size="small"
                      variant="text"
                      color="error"
                      prepend-icon="mdi-trash-can-outline"
                      class="text-none font-weight-semibold"
                      :loading="isRemovingLogo"
                      :disabled="isUploadingLogo || isRemovingLogo"
                      @click="handleRemoveHotelLogo"
                    >
                      Remove Logo
                    </v-btn>
                  </template>
                </div>
              </div>

              <v-alert
                v-if="localLogoError || logoError"
                type="error"
                variant="tonal"
                density="compact"
                class="mt-3 text-body-2"
                closable
                @click:close="clearHotelLogoErrors"
              >
                {{ localLogoError || logoError }}
              </v-alert>
            </div>

            <v-form ref="hotelProfileFormRef" @submit.prevent="handleSaveHotelProfile">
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
                    :rules="[(v) => !!(v && String(v).trim().length >= 2) || 'Hotel name must be at least 2 characters']"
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
                    :rules="requiredPhoneRules"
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
                    placeholder="https://resotel.hotel"
                    :readonly="!canEditProfileFields"
                    :variant="canEditProfileFields ? 'outlined' : 'solo-filled'"
                    :flat="!canEditProfileFields"
                    density="compact"
                    hide-details="auto"
                    :disabled="isGroupSaving('hotel_profile')"
                    :rules="optionalWebsiteRules"
                    :error-messages="fieldErrorsByGroup.hotel_profile.website"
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
                    :rules="[(v) => !!(v && String(v).trim().length >= 3) || 'Address is required']"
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
          <template v-else-if="activeSection === 'general' && canViewSettings">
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
          <template v-else-if="activeSection === 'reservation' && canViewSettings">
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
          <template v-else-if="activeSection === 'notifications' && canViewSettings">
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

          <!-- E. APPEARANCE -->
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

          <!-- F. MY ACCOUNT (Full Self-Service Profile, Read-Only Account Info, Change Password) -->
          <template v-else-if="activeSection === 'account'">
            <div class="d-flex flex-wrap align-center justify-space-between ga-2 mb-4">
              <div>
                <h2 class="text-subtitle-1 font-weight-bold mb-0">My Account</h2>
                <div class="text-caption text-medium-emphasis">
                  Manage your personal profile details, profile photo, and account password.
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

            <!-- 1. Profile Photo & Profile Information -->
            <div class="account-section-block mb-6">
              <div class="d-flex flex-wrap align-center justify-space-between ga-2 mb-3">
                <div>
                  <h3 class="text-body-1 font-weight-bold mb-0">Profile Information</h3>
                  <div class="text-caption text-medium-emphasis">
                    Updates your display name, email, contact number, and avatar across Resotel.
                  </div>
                </div>
                <v-chip
                  v-if="isAccountProfileDirty"
                  color="warning"
                  variant="tonal"
                  size="x-small"
                  class="font-weight-semibold"
                >
                  Unsaved changes
                </v-chip>
              </div>

              <!-- Profile Photo Strip -->
              <div class="logo-preview-box pa-4 rounded-lg mb-5">
                <div class="d-flex flex-wrap align-center justify-space-between ga-4">
                  <div class="d-flex align-center ga-4 min-w-0">
                    <v-avatar size="64" class="resotel-user-avatar account-avatar-preview flex-shrink-0">
                      <img
                        v-if="displayedAccountAvatarUrl && !accountAvatarImgFailed"
                        :src="displayedAccountAvatarUrl"
                        :alt="authUser?.name || 'Profile Photo'"
                        class="account-avatar-img"
                        @error="accountAvatarImgFailed = true"
                      />
                      <span v-else class="text-subtitle-1 font-weight-bold">{{ userInitials }}</span>
                    </v-avatar>

                    <div class="min-w-0">
                      <div class="d-flex align-center ga-2 flex-wrap">
                        <span class="text-body-2 font-weight-semibold">Profile Photo</span>
                        <v-chip
                          v-if="pendingAvatarFile"
                          color="warning"
                          variant="tonal"
                          size="x-small"
                          class="font-weight-semibold"
                        >
                          Preview — not saved yet
                        </v-chip>
                      </div>
                      <div class="text-caption text-medium-emphasis mt-1">
                        <template v-if="pendingAvatarFile">
                          Selected: {{ pendingAvatarFile.name }} ({{ formatFileSize(pendingAvatarFile.size) }})
                        </template>
                        <template v-else-if="userAvatarUrl">
                          Shown in the navigation bar and sidebar menu.
                        </template>
                        <template v-else>
                          Optional. PNG, JPG, or WebP up to 2 MB.
                        </template>
                      </div>
                    </div>
                  </div>

                  <div class="d-flex flex-wrap align-center ga-2">
                    <input
                      ref="accountAvatarInputRef"
                      type="file"
                      accept="image/png,image/jpeg,image/webp"
                      class="d-none"
                      aria-label="Choose profile photo image"
                      @change="handleAccountAvatarSelected"
                    />

                    <template v-if="pendingAvatarFile">
                      <v-btn
                        size="small"
                        variant="text"
                        class="text-none font-weight-semibold"
                        :disabled="isUploadingAvatar"
                        @click="clearPendingAccountAvatar"
                      >
                        Cancel
                      </v-btn>
                      <v-btn
                        size="small"
                        class="btn-gold px-4"
                        prepend-icon="mdi-cloud-upload-outline"
                        :loading="isUploadingAvatar"
                        :disabled="isUploadingAvatar"
                        @click="handleConfirmUploadAvatar"
                      >
                        Save Photo
                      </v-btn>
                    </template>

                    <template v-else>
                      <v-btn
                        size="small"
                        variant="outlined"
                        color="secondary"
                        prepend-icon="mdi-camera-outline"
                        class="text-none font-weight-semibold"
                        :disabled="isUploadingAvatar || isRemovingAvatar"
                        @click="triggerAccountAvatarPicker"
                      >
                        {{ userAvatarUrl ? 'Change Photo' : 'Upload Photo' }}
                      </v-btn>
                      <v-btn
                        v-if="userAvatarUrl"
                        size="small"
                        variant="text"
                        color="error"
                        prepend-icon="mdi-trash-can-outline"
                        class="text-none font-weight-semibold"
                        :loading="isRemovingAvatar"
                        :disabled="isUploadingAvatar || isRemovingAvatar"
                        @click="handleRemoveAvatar"
                      >
                        Remove
                      </v-btn>
                    </template>
                  </div>
                </div>

                <v-alert
                  v-if="accountAvatarError"
                  type="error"
                  variant="tonal"
                  density="compact"
                  class="mt-3 text-body-2"
                  closable
                  @click:close="accountAvatarError = ''"
                >
                  {{ accountAvatarError }}
                </v-alert>
              </div>

              <!-- Profile Details Form -->
              <v-form ref="accountProfileFormRef" @submit.prevent="handleSaveAccountProfile">
                <v-alert
                  v-if="accountProfileError"
                  type="error"
                  variant="tonal"
                  density="compact"
                  class="mb-4 text-body-2"
                  closable
                  @click:close="accountProfileError = ''"
                >
                  {{ accountProfileError }}
                </v-alert>

                <v-row dense>
                  <v-col cols="12" sm="6">
                    <label class="field-label">Full Name</label>
                    <v-text-field
                      v-model="accountDraft.name"
                      variant="outlined"
                      density="compact"
                      hide-details="auto"
                      :disabled="isSavingAccountProfile"
                      :rules="[(v) => !!(v && String(v).trim().length >= 2) || 'Full name must be at least 2 characters']"
                      :error-messages="accountFieldErrors.name"
                    />
                  </v-col>

                  <v-col cols="12" sm="6">
                    <label class="field-label">Email Address</label>
                    <v-text-field
                      v-model="accountDraft.email"
                      type="email"
                      variant="outlined"
                      density="compact"
                      hide-details="auto"
                      :disabled="isSavingAccountProfile"
                      :rules="emailRules"
                      :error-messages="accountFieldErrors.email"
                    />
                  </v-col>

                  <v-col cols="12" sm="6" class="mt-2">
                    <label class="field-label">Contact Number (Optional)</label>
                    <v-text-field
                      v-model="accountDraft.contact_number"
                      placeholder="+63 917 123 4567"
                      variant="outlined"
                      density="compact"
                      hide-details="auto"
                      class="tabular-nums"
                      :disabled="isSavingAccountProfile"
                      :rules="optionalPhoneRules"
                      :error-messages="accountFieldErrors.contact_number"
                    />
                  </v-col>
                </v-row>

                <div class="d-flex align-center justify-end ga-2 mt-4">
                  <v-btn
                    variant="text"
                    class="text-none font-weight-semibold px-4"
                    :disabled="!isAccountProfileDirty || isSavingAccountProfile"
                    @click="resetAccountProfileDraft"
                  >
                    Cancel
                  </v-btn>
                  <v-btn
                    type="submit"
                    class="btn-gold px-5"
                    height="38"
                    :loading="isSavingAccountProfile"
                    :disabled="!isAccountProfileDirty || isSavingAccountProfile"
                  >
                    Save Profile
                  </v-btn>
                </div>
              </v-form>
            </div>

            <v-divider class="my-6" />

            <!-- 2. Read-Only Account Information -->
            <div class="account-readonly-panel pa-4 rounded-lg mb-6">
              <div class="d-flex align-center justify-space-between mb-3">
                <div>
                  <h3 class="text-body-2 font-weight-bold mb-0">Account Information</h3>
                  <div class="text-caption text-medium-emphasis">
                    Assigned role and status are managed by a System Admin.
                  </div>
                </div>
                <v-icon icon="mdi-shield-account-outline" size="20" color="secondary" />
              </div>

              <v-row dense>
                <v-col cols="12" sm="4">
                  <div class="readonly-meta-label">Role</div>
                  <div class="text-body-2 font-weight-semibold mt-1">
                    {{ authUser?.role_label || authUser?.role || '—' }}
                  </div>
                </v-col>

                <v-col cols="12" sm="4">
                  <div class="readonly-meta-label">Account Status</div>
                  <div class="mt-1">
                    <v-chip
                      :color="authUser?.is_active !== false ? 'success' : 'error'"
                      variant="tonal"
                      size="x-small"
                      class="font-weight-semibold"
                    >
                      {{ authUser?.is_active !== false ? 'Active' : 'Inactive' }}
                    </v-chip>
                  </div>
                </v-col>

                <v-col cols="12" sm="4">
                  <div class="readonly-meta-label">Last Sign-In</div>
                  <div class="text-body-2 tabular-nums mt-1">
                    {{ authUser?.last_login_at ? formatPaymentDateTime(authUser.last_login_at) : 'Current session' }}
                  </div>
                </v-col>
              </v-row>
            </div>

            <v-divider class="my-6" />

            <!-- 3. Change Password -->
            <div class="account-section-block">
              <div class="mb-4">
                <h3 class="text-body-1 font-weight-bold mb-0">Change Password</h3>
                <div class="text-caption text-medium-emphasis">
                  Use at least 12 characters and avoid common passwords. Other active sessions will
                  be signed out after updating.
                </div>
              </div>

              <v-form ref="passwordFormRef" @submit.prevent="handleChangePassword">
                <v-alert
                  v-if="passwordError"
                  type="error"
                  variant="tonal"
                  density="compact"
                  class="mb-4 text-body-2"
                  closable
                  @click:close="passwordError = ''"
                >
                  {{ passwordError }}
                </v-alert>

                <v-alert
                  v-if="passwordSuccessMessage"
                  type="success"
                  variant="tonal"
                  density="compact"
                  class="mb-4 text-body-2"
                  closable
                  @click:close="passwordSuccessMessage = ''"
                >
                  {{ passwordSuccessMessage }}
                </v-alert>

                <v-row dense>
                  <v-col cols="12">
                    <label class="field-label" for="account-current-password">Current Password</label>
                    <v-text-field
                      id="account-current-password"
                      v-model="passwordForm.currentPassword"
                      :type="showPasswords.current ? 'text' : 'password'"
                      autocomplete="current-password"
                      variant="outlined"
                      density="compact"
                      hide-details="auto"
                      :disabled="isChangingPassword"
                      :rules="[(v) => Boolean(v && v.length > 0) || 'Current password is required']"
                      :error-messages="passwordFieldErrors.current_password"
                    >
                      <template #append-inner>
                        <v-btn
                          icon
                          size="x-small"
                          variant="text"
                          :aria-label="showPasswords.current ? 'Hide current password' : 'Show current password'"
                          @click="showPasswords.current = !showPasswords.current"
                        >
                          <v-icon :icon="showPasswords.current ? 'mdi-eye-outline' : 'mdi-eye-off-outline'" size="18" />
                        </v-btn>
                      </template>
                    </v-text-field>
                  </v-col>

                  <v-col cols="12" sm="6" class="mt-2">
                    <label class="field-label" for="account-new-password">New Password</label>
                    <v-text-field
                      id="account-new-password"
                      v-model="passwordForm.newPassword"
                      :type="showPasswords.next ? 'text' : 'password'"
                      autocomplete="new-password"
                      placeholder="At least 12 characters"
                      variant="outlined"
                      density="compact"
                      hide-details="auto"
                      :disabled="isChangingPassword"
                      :rules="newPasswordRules"
                      :error-messages="passwordFieldErrors.password"
                    >
                      <template #append-inner>
                        <v-btn
                          icon
                          size="x-small"
                          variant="text"
                          :aria-label="showPasswords.next ? 'Hide new password' : 'Show new password'"
                          @click="showPasswords.next = !showPasswords.next"
                        >
                          <v-icon :icon="showPasswords.next ? 'mdi-eye-outline' : 'mdi-eye-off-outline'" size="18" />
                        </v-btn>
                      </template>
                    </v-text-field>
                  </v-col>

                  <v-col cols="12" sm="6" class="mt-2">
                    <label class="field-label" for="account-confirm-password">Confirm New Password</label>
                    <v-text-field
                      id="account-confirm-password"
                      v-model="passwordForm.confirmPassword"
                      :type="showPasswords.confirm ? 'text' : 'password'"
                      autocomplete="new-password"
                      placeholder="Re-enter new password"
                      variant="outlined"
                      density="compact"
                      hide-details="auto"
                      :disabled="isChangingPassword"
                      :rules="confirmPasswordRules"
                      :error-messages="passwordFieldErrors.password_confirmation"
                    >
                      <template #append-inner>
                        <v-btn
                          icon
                          size="x-small"
                          variant="text"
                          :aria-label="showPasswords.confirm ? 'Hide confirm password' : 'Show confirm password'"
                          @click="showPasswords.confirm = !showPasswords.confirm"
                        >
                          <v-icon :icon="showPasswords.confirm ? 'mdi-eye-outline' : 'mdi-eye-off-outline'" size="18" />
                        </v-btn>
                      </template>
                    </v-text-field>
                  </v-col>
                </v-row>

                <div class="d-flex align-center justify-end ga-2 mt-4">
                  <v-btn
                    variant="text"
                    class="text-none font-weight-semibold px-4"
                    :disabled="isChangingPassword || !hasPasswordInput"
                    @click="resetPasswordForm"
                  >
                    Clear
                  </v-btn>
                  <v-btn
                    type="submit"
                    class="btn-gold px-5"
                    height="38"
                    :loading="isChangingPassword"
                    :disabled="isChangingPassword"
                  >
                    Update Password
                  </v-btn>
                </div>
              </v-form>
            </div>
          </template>

          <!-- G. AUDIT LOGS (System Admin Only) -->
          <template v-else-if="activeSection === 'audit_logs' && canViewGlobalAuditLogs">
            <AuditLogsPanel ref="auditLogsPanelRef" />
          </template>
    </v-card>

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
import { ref, reactive, computed, watch, nextTick, onMounted, onBeforeUnmount } from 'vue'
import { useRoute } from 'vue-router'
import PageHeader from '@/components/common/PageHeader.vue'
import { MODULE_INFO } from '@/constants/moduleInfo'
import ResotelLogo from '@/components/common/ResotelLogo.vue'
import AuditLogsPanel from '@/components/settings/AuditLogsPanel.vue'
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
import { parseApiError } from '@/services/errorUtils'

const ALLOWED_IMAGE_TYPES = ['image/png', 'image/jpeg', 'image/webp']
const MAX_IMAGE_BYTES = 2 * 1024 * 1024

const route = useRoute()
const { isDark, setTheme } = useAppTheme()
const {
  user: authUser,
  userInitials,
  userAvatarUrl,
  can,
  fetchCurrentUser,
  updateAccountProfile,
  uploadAccountAvatar,
  removeAccountAvatar,
  changePassword,
} = useAuth()

const {
  settings,
  groupMeta,
  hasLoaded,
  isLoading,
  loadError,
  saveErrors,
  fieldErrorsByGroup,
  isUploadingLogo,
  isRemovingLogo,
  logoError,
  isGroupSaving,
  clearGroupErrors,
  getGroupSnapshot,
  fetchSettings,
  fetchHotelProfile,
  updateGroup,
  updateHotelProfile,
  uploadHotelLogo,
  removeHotelLogo,
  cancelPendingLoad,
} = useSettingsApi()

// Database-driven RBAC permissions
const canViewSettings = computed(() => can('settings.view'))
const canUpdateSettings = computed(() => can('settings.update'))
const isAdminHotelEditor = computed(
  () => authUser.value?.role === 'admin' && canUpdateSettings.value
)
const canViewGlobalAuditLogs = computed(
  () => authUser.value?.role === 'admin' && can('activity_logs.view')
)
const auditLogsPanelRef = ref(null)

const allSections = [
  { key: 'hotel_profile', label: 'Hotel Profile', icon: 'mdi-office-building-outline', requiresSettingsView: false, adminOnly: false },
  { key: 'general', label: 'General Preferences', icon: 'mdi-tune-variant', requiresSettingsView: true, adminOnly: false },
  { key: 'reservation', label: 'Reservation Settings', icon: 'mdi-calendar-clock-outline', requiresSettingsView: true, adminOnly: false },
  { key: 'notifications', label: 'Notifications', icon: 'mdi-bell-outline', requiresSettingsView: true, adminOnly: false },
  { key: 'appearance', label: 'Appearance', icon: 'mdi-palette-outline', requiresSettingsView: false, adminOnly: false },
  { key: 'account', label: 'My Account', icon: 'mdi-account-circle-outline', requiresSettingsView: false, adminOnly: false },
  { key: 'audit_logs', label: 'Audit Logs', icon: 'mdi-shield-check-outline', requiresSettingsView: false, adminOnly: true },
]

const visibleSections = computed(() =>
  allSections.filter((s) => {
    if (s.adminOnly) return canViewGlobalAuditLogs.value
    return !s.requiresSettingsView || canViewSettings.value
  })
)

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
const accountProfileFormRef = ref(null)
const passwordFormRef = ref(null)

// Hotel Logo upload preview state
const hotelLogoInputRef = ref(null)
const pendingLogoFile = ref(null)
const pendingLogoPreviewUrl = ref(null)
const localLogoError = ref('')
const hotelLogoImgFailed = ref(false)

// Account Avatar upload preview state
const accountAvatarInputRef = ref(null)
const pendingAvatarFile = ref(null)
const pendingAvatarPreviewUrl = ref(null)
const accountAvatarError = ref('')
const isUploadingAvatar = ref(false)
const isRemovingAvatar = ref(false)
const accountAvatarImgFailed = ref(false)

// Account Profile draft state
const accountDraft = reactive({
  name: '',
  email: '',
  contact_number: '',
})
const isSavingAccountProfile = ref(false)
const accountProfileError = ref('')
const accountFieldErrors = ref({})

// Change Password form state
const passwordForm = reactive({
  currentPassword: '',
  newPassword: '',
  confirmPassword: '',
})
const showPasswords = reactive({
  current: false,
  next: false,
  confirm: false,
})
const isChangingPassword = ref(false)
const passwordError = ref('')
const passwordSuccessMessage = ref('')
const passwordFieldErrors = ref({})

// Per-group local drafts
const drafts = reactive({
  hotel_profile: {
    hotel_name: '',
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

const canEditProfileFields = computed(() => isAdminHotelEditor.value && isEditingProfile.value)

const hasActiveCustomHotelLogo = computed(() => {
  const hp = settings.value.hotel_profile
  return Boolean(hp?.logo_url && hp?.has_custom_logo !== false)
})

const displayedHotelLogoUrl = computed(() => {
  if (pendingLogoPreviewUrl.value) return pendingLogoPreviewUrl.value
  return settings.value.hotel_profile?.logo_url || null
})

const displayedAccountAvatarUrl = computed(() => {
  if (pendingAvatarPreviewUrl.value) return pendingAvatarPreviewUrl.value
  return userAvatarUrl.value || null
})

const isAccountProfileDirty = computed(() => {
  const currentName = String(authUser.value?.name || '').trim()
  const currentEmail = String(authUser.value?.email || '').trim().toLowerCase()
  const currentContact = String(authUser.value?.contact_number || '').trim()

  return (
    String(accountDraft.name || '').trim() !== currentName ||
    String(accountDraft.email || '').trim().toLowerCase() !== currentEmail ||
    String(accountDraft.contact_number || '').trim() !== currentContact
  )
})

const hasPasswordInput = computed(
  () =>
    Boolean(passwordForm.currentPassword) ||
    Boolean(passwordForm.newPassword) ||
    Boolean(passwordForm.confirmPassword)
)

const emailRules = [
  (v) => !!(v && String(v).trim()) || 'Email address is required',
  (v) => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(String(v).trim()) || 'Enter a valid email address',
]

const requiredPhoneRules = [
  (v) => !!(v && String(v).trim()) || 'Contact number is required',
  (v) =>
    /^[0-9+\-\s()]{7,30}$/.test(String(v ?? '').trim()) ||
    'Enter a valid contact number (digits, +, spaces, hyphens, or parentheses)',
]

const optionalPhoneRules = [
  (v) => {
    const trimmed = String(v ?? '').trim()
    if (!trimmed) return true
    return (
      /^[0-9+\-\s()]{7,30}$/.test(trimmed) ||
      'Enter a valid contact number (digits, +, spaces, hyphens, or parentheses)'
    )
  },
]

const optionalWebsiteRules = [
  (v) => {
    const trimmed = String(v ?? '').trim()
    if (!trimmed) return true
    return (
      /^https?:\/\/\S+\.\S+/.test(trimmed) ||
      'Website must be a valid http:// or https:// URL'
    )
  },
]

const newPasswordRules = [
  (v) => Boolean(v && String(v).length > 0) || 'New password is required',
  (v) => String(v || '').length >= 12 || 'Password must be at least 12 characters',
  (v) =>
    !passwordForm.currentPassword ||
    v !== passwordForm.currentPassword ||
    'New password must be different from your current password',
]

const confirmPasswordRules = [
  (v) => Boolean(v && String(v).length > 0) || 'Please confirm your new password',
  (v) => v === passwordForm.newPassword || 'Password confirmation does not match',
]

watch(displayedHotelLogoUrl, () => {
  hotelLogoImgFailed.value = false
})

watch(displayedAccountAvatarUrl, () => {
  accountAvatarImgFailed.value = false
})

watch(
  authUser,
  () => {
    if (!isAccountProfileDirty.value) {
      hydrateAccountDraft()
    }
  },
  { immediate: true }
)

function validateSelectedImageFile(file) {
  if (!file) return 'Please select an image file.'
  if (!ALLOWED_IMAGE_TYPES.includes(file.type)) {
    return 'Only PNG, JPG, and WebP images are supported.'
  }
  if (file.size > MAX_IMAGE_BYTES) {
    return 'Image file size must not exceed 2 MB.'
  }
  return ''
}

function formatFileSize(bytes) {
  const num = Number(bytes || 0)
  if (num < 1024) return `${num} B`
  if (num < 1024 * 1024) return `${Math.round(num / 1024)} KB`
  return `${(num / (1024 * 1024)).toFixed(2)} MB`
}

function isDatabaseGroup(key) {
  return SETTINGS_GROUPS.includes(key)
}

function normalizeDraftForCompare(group, obj) {
  if (!obj || typeof obj !== 'object') return {}
  const keys =
    group === 'hotel_profile'
      ? ['hotel_name', 'address', 'contact_number', 'email', 'website']
      : Object.keys(obj)

  const normalized = {}
  for (const k of keys) {
    const v = obj[k]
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
      address: snapshot.address ?? '',
      contact_number: snapshot.contact_number ?? '',
      email: snapshot.email ?? '',
      website: snapshot.website ?? '',
    }
  } else {
    drafts[group] = snapshot
  }
}

function hydrateAccountDraft() {
  accountDraft.name = authUser.value?.name || ''
  accountDraft.email = authUser.value?.email || ''
  accountDraft.contact_number = authUser.value?.contact_number || ''
}

function isSectionDirty(key) {
  if (key === 'account') return isAccountProfileDirty.value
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

function resolveInitialSection() {
  const requested = typeof route.query?.tab === 'string' ? route.query.tab.trim().toLowerCase() : ''
  if (requested && visibleSections.value.some((s) => s.key === requested)) {
    activeSection.value = requested
    return
  }
  activeSection.value = canViewSettings.value ? 'hotel_profile' : 'account'
}

async function handleInitialLoad() {
  if (canViewSettings.value) {
    const response = await fetchSettings()
    if (response) {
      for (const group of SETTINGS_GROUPS) {
        hydrateGroupDraft(group)
      }
    }
  } else {
    const response = await fetchHotelProfile()
    if (response) {
      hydrateGroupDraft('hotel_profile')
    }
  }
}

async function handleRefreshSettings() {
  if (activeSection.value === 'audit_logs' && canViewGlobalAuditLogs.value) {
    auditLogsPanelRef.value?.refresh()
    return
  }

  if (canViewSettings.value) {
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
  } else {
    const response = await fetchHotelProfile()
    if (response) {
      hydrateGroupDraft('hotel_profile')
    }
  }

  try {
    await fetchCurrentUser()
    if (!isAccountProfileDirty.value) {
      hydrateAccountDraft()
    }
  } catch {
    // Non-fatal refresh error
  }
}

// --- Hotel Logo Handlers ---
function triggerHotelLogoPicker() {
  clearHotelLogoErrors()
  hotelLogoInputRef.value?.click()
}

function clearHotelLogoErrors() {
  localLogoError.value = ''
  logoError.value = ''
}

function clearPendingHotelLogo() {
  if (pendingLogoPreviewUrl.value) {
    URL.revokeObjectURL(pendingLogoPreviewUrl.value)
    pendingLogoPreviewUrl.value = null
  }
  pendingLogoFile.value = null
  if (hotelLogoInputRef.value) {
    hotelLogoInputRef.value.value = ''
  }
}

function handleHotelLogoSelected(event) {
  clearHotelLogoErrors()
  const file = event?.target?.files?.[0] || null
  if (!file) return

  const validationError = validateSelectedImageFile(file)
  if (validationError) {
    localLogoError.value = validationError
    if (hotelLogoInputRef.value) {
      hotelLogoInputRef.value.value = ''
    }
    return
  }

  clearPendingHotelLogo()
  pendingLogoFile.value = file
  pendingLogoPreviewUrl.value = URL.createObjectURL(file)
}

async function handleConfirmUploadHotelLogo() {
  if (!isAdminHotelEditor.value || !pendingLogoFile.value || isUploadingLogo.value) return
  clearHotelLogoErrors()
  try {
    await uploadHotelLogo(pendingLogoFile.value)
    clearPendingHotelLogo()
    hydrateGroupDraft('hotel_profile')
    snackbar.value = { visible: true, text: 'Hotel logo updated.' }
  } catch {
    // Error populated in logoError by useSettingsApi
  }
}

async function handleRemoveHotelLogo() {
  if (!isAdminHotelEditor.value || isRemovingLogo.value) return
  clearHotelLogoErrors()
  try {
    await removeHotelLogo()
    clearPendingHotelLogo()
    hydrateGroupDraft('hotel_profile')
    snackbar.value = { visible: true, text: 'Default Resotel logo restored.' }
  } catch {
    // Error populated in logoError by useSettingsApi
  }
}

// --- Hotel Profile & Settings Group Save Handlers ---
async function handleSaveHotelProfile() {
  if (!isAdminHotelEditor.value || isGroupSaving('hotel_profile')) return
  const form = hotelProfileFormRef.value
  if (form) {
    const { valid } = await form.validate()
    if (!valid) return
  }

  try {
    const response = await updateHotelProfile(drafts.hotel_profile)
    if (!response) return
    hydrateGroupDraft('hotel_profile')
    isEditingProfile.value = false
    snackbar.value = { visible: true, text: 'Hotel Profile saved.' }
  } catch {
    // Error messages & fieldErrorsByGroup populated by useSettingsApi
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

    hydrateGroupDraft(group)
    const label = allSections.find((s) => s.key === group)?.label || 'Settings'
    snackbar.value = { visible: true, text: `${label} saved.` }
  } catch {
    // Error messages & fieldErrorsByGroup populated by useSettingsApi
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

// --- My Account Avatar Handlers ---
function triggerAccountAvatarPicker() {
  accountAvatarError.value = ''
  accountAvatarInputRef.value?.click()
}

function clearPendingAccountAvatar() {
  if (pendingAvatarPreviewUrl.value) {
    URL.revokeObjectURL(pendingAvatarPreviewUrl.value)
    pendingAvatarPreviewUrl.value = null
  }
  pendingAvatarFile.value = null
  if (accountAvatarInputRef.value) {
    accountAvatarInputRef.value.value = ''
  }
}

function handleAccountAvatarSelected(event) {
  accountAvatarError.value = ''
  const file = event?.target?.files?.[0] || null
  if (!file) return

  const validationError = validateSelectedImageFile(file)
  if (validationError) {
    accountAvatarError.value = validationError
    if (accountAvatarInputRef.value) {
      accountAvatarInputRef.value.value = ''
    }
    return
  }

  clearPendingAccountAvatar()
  pendingAvatarFile.value = file
  pendingAvatarPreviewUrl.value = URL.createObjectURL(file)
}

async function handleConfirmUploadAvatar() {
  if (!pendingAvatarFile.value || isUploadingAvatar.value) return
  isUploadingAvatar.value = true
  accountAvatarError.value = ''
  try {
    await uploadAccountAvatar(pendingAvatarFile.value)
    clearPendingAccountAvatar()
    snackbar.value = { visible: true, text: 'Profile photo updated.' }
  } catch (error) {
    const parsed = parseApiError(error, 'Unable to upload profile photo.')
    accountAvatarError.value = parsed.firstFieldErrors?.avatar || parsed.message
  } finally {
    isUploadingAvatar.value = false
  }
}

async function handleRemoveAvatar() {
  if (isRemovingAvatar.value) return
  isRemovingAvatar.value = true
  accountAvatarError.value = ''
  try {
    await removeAccountAvatar()
    clearPendingAccountAvatar()
    snackbar.value = { visible: true, text: 'Profile photo removed.' }
  } catch (error) {
    const parsed = parseApiError(error, 'Unable to remove profile photo.')
    accountAvatarError.value = parsed.message
  } finally {
    isRemovingAvatar.value = false
  }
}

// --- My Account Profile Form Handlers ---
function resetAccountProfileDraft() {
  accountProfileError.value = ''
  accountFieldErrors.value = {}
  hydrateAccountDraft()
  accountProfileFormRef.value?.resetValidation()
}

async function handleSaveAccountProfile() {
  if (isSavingAccountProfile.value) return
  accountProfileError.value = ''
  accountFieldErrors.value = {}

  const form = accountProfileFormRef.value
  if (form) {
    const { valid } = await form.validate()
    if (!valid) return
  }

  isSavingAccountProfile.value = true
  try {
    await updateAccountProfile({
      name: accountDraft.name,
      email: accountDraft.email,
      contact_number: accountDraft.contact_number,
    })
    hydrateAccountDraft()
    snackbar.value = { visible: true, text: 'Your profile has been updated.' }
  } catch (error) {
    const parsed = parseApiError(error, 'Unable to update your profile.')
    accountProfileError.value = parsed.message
    accountFieldErrors.value = parsed.firstFieldErrors || {}
  } finally {
    isSavingAccountProfile.value = false
  }
}

// --- Change Password Handlers ---
async function resetPasswordForm() {
  passwordForm.currentPassword = ''
  passwordForm.newPassword = ''
  passwordForm.confirmPassword = ''
  showPasswords.current = false
  showPasswords.next = false
  showPasswords.confirm = false
  passwordError.value = ''
  passwordFieldErrors.value = {}
  passwordFormRef.value?.resetValidation()
  await nextTick()
  passwordFormRef.value?.resetValidation()
}

async function handleChangePassword() {
  if (isChangingPassword.value) return
  passwordError.value = ''
  passwordSuccessMessage.value = ''
  passwordFieldErrors.value = {}

  const form = passwordFormRef.value
  if (form) {
    const { valid } = await form.validate()
    if (!valid) return
  }

  isChangingPassword.value = true
  try {
    const response = await changePassword({
      currentPassword: passwordForm.currentPassword,
      password: passwordForm.newPassword,
      passwordConfirmation: passwordForm.confirmPassword,
    })

    await resetPasswordForm()
    passwordSuccessMessage.value =
      response?.message || 'Password updated successfully. Other active sessions were signed out.'
    snackbar.value = { visible: true, text: 'Password updated successfully.' }
  } catch (error) {
    const parsed = parseApiError(error, 'Unable to update password.')
    passwordError.value = parsed.message
    passwordFieldErrors.value = parsed.firstFieldErrors || {}
  } finally {
    isChangingPassword.value = false
  }
}

function applyThemeMode(mode) {
  setTheme(mode)
  snackbar.value = {
    visible: true,
    text: mode === 'dark' ? 'Dark Mode enabled.' : 'Light Mode enabled.',
  }
}

function selectSection(key, event) {
  activeSection.value = key
  if (event?.currentTarget?.scrollIntoView) {
    event.currentTarget.scrollIntoView({
      behavior: 'smooth',
      inline: 'nearest',
      block: 'nearest',
    })
  }
}

onMounted(async () => {
  resolveInitialSection()
  hydrateAccountDraft()
  await handleInitialLoad()
})

onBeforeUnmount(() => {
  clearPendingHotelLogo()
  clearPendingAccountAvatar()
  passwordForm.currentPassword = ''
  passwordForm.newPassword = ''
  passwordForm.confirmPassword = ''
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

.settings-pill-nav {
  display: flex;
  flex-wrap: nowrap;
  align-items: center;
  gap: 8px;
  overflow-x: auto;
  overflow-y: hidden;
  padding-bottom: 2px;
  scrollbar-width: none;
  -ms-overflow-style: none;
}

.settings-pill-nav::-webkit-scrollbar {
  display: none;
}

.settings-pill-tab {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  flex: 0 0 auto;
  height: 36px;
  padding: 0 14px;
  border-radius: 999px;
  border: 1px solid #CBD5E1;
  background-color: #FFFFFF;
  color: #475569;
  font-size: 0.84rem;
  font-weight: 500;
  line-height: 1;
  white-space: nowrap;
  cursor: pointer;
  transition: background-color 0.16s ease, color 0.16s ease, border-color 0.16s ease;
}

.settings-pill-tab:hover {
  background-color: #F8FAFC;
  border-color: #94A3B8;
  color: #142247;
}

.settings-pill-tab--active,
.settings-pill-tab--active:hover {
  background-color: #FBF4E8;
  border-color: #E8D3AD;
  color: #9A6B22;
  font-weight: 600;
}

.v-theme--resotelDark .settings-pill-tab {
  background-color: #192640;
  border-color: #2C3B56;
  color: #AAB5CC;
}

.v-theme--resotelDark .settings-pill-tab:hover {
  background-color: #202E49;
  border-color: rgba(229, 180, 92, 0.3);
  color: #F4F5F8;
}

.v-theme--resotelDark .settings-pill-tab--active,
.v-theme--resotelDark .settings-pill-tab--active:hover {
  background-color: rgba(229, 180, 92, 0.14);
  border-color: rgba(229, 180, 92, 0.4);
  color: #E5B45C;
  font-weight: 600;
}

.settings-pill-tab:focus-visible {
  outline: 2px solid #C89340;
  outline-offset: 2px;
}

.v-theme--resotelDark .settings-pill-tab:focus-visible {
  outline-color: #E5B45C;
}

.dirty-dot {
  display: inline-block;
  width: 7px;
  height: 7px;
  border-radius: 50%;
  background-color: #C89340;
}

.logo-preview-box,
.notification-list,
.account-readonly-panel {
  background-color: #F8FAFC;
  border: 1px solid #CBD5E1;
}

.v-theme--resotelDark .logo-preview-box,
.v-theme--resotelDark .notification-list,
.v-theme--resotelDark .account-readonly-panel {
  background-color: rgba(11, 19, 43, 0.4);
  border-color: #2C3B56;
}

.logo-preview-frame {
  width: 72px;
  height: 64px;
  background-color: #142247;
  border: 1px solid rgba(239, 191, 4, 0.35);
  overflow: hidden;
}

.uploaded-logo-img {
  max-width: 100%;
  max-height: 100%;
  object-fit: contain;
  display: block;
}

.account-avatar-preview {
  overflow: hidden;
  border: 1.5px solid rgba(200, 147, 64, 0.45);
}

.account-avatar-img {
  width: 100%;
  height: 100%;
  object-fit: cover;
  display: block;
}

.readonly-meta-label {
  font-size: 0.72rem;
  font-weight: 600;
  text-transform: uppercase;
  letter-spacing: 0.05em;
  opacity: 0.65;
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
