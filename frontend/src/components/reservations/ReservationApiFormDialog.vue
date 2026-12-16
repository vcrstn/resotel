<template>
  <v-dialog
    :model-value="modelValue"
    max-width="960"
    persistent
    @update:model-value="handleDialogToggle"
  >
    <v-card class="resotel-card reservation-modal-card">
      <!-- Header -->
      <div class="d-flex align-center justify-space-between px-5 py-3">
        <div>
          <h3 class="text-subtitle-1 font-weight-bold mb-0">
            {{ isEditMode ? `Edit Reservation` : 'Add Reservation' }}
          </h3>
          <div
            v-if="isEditMode && editingReservation?.reservation_code"
            class="text-caption text-medium-emphasis tabular-nums"
          >
            {{ editingReservation.reservation_code }}
          </div>
        </div>
        <v-btn
          icon="mdi-close"
          variant="text"
          size="small"
          density="comfortable"
          aria-label="Close"
          :disabled="isBusy"
          @click="closeDialog"
        />
      </div>

      <v-divider />

      <!-- Scrollable Form Body -->
      <v-form ref="formRef" class="px-5 py-4 reservation-modal-body" @submit.prevent="handleSubmit">
        <v-alert
          v-if="formError"
          type="error"
          variant="tonal"
          density="compact"
          class="mb-4 text-body-2"
          closable
          @click:close="formError = ''"
        >
          {{ formError }}
        </v-alert>

        <v-alert
          v-if="inlineGuestSuccessNote"
          type="info"
          variant="tonal"
          density="compact"
          class="mb-4 text-body-2"
          closable
          @click:close="inlineGuestSuccessNote = ''"
        >
          {{ inlineGuestSuccessNote }}
        </v-alert>

        <v-row dense class="reservation-grid">
          <!-- LEFT COLUMN: Guest, Stay Dates & Room Lines -->
          <v-col cols="12" md="7" class="pr-md-4">
            <!-- 1. GUEST SECTION -->
            <div class="d-flex align-center justify-space-between mb-2">
              <span class="section-heading">Guest</span>
              <button
                v-if="!isEditMode && canCreateGuest"
                type="button"
                class="new-guest-link text-caption font-weight-semibold"
                :disabled="isBusy"
                @click="toggleNewGuestMode"
              >
                {{ form.isNewGuest ? 'Select Registered Guest' : '+ New Guest' }}
              </button>
            </div>

            <div class="mb-3">
              <template v-if="!form.isNewGuest">
                <label class="field-label">Primary Guest *</label>
                <v-autocomplete
                  v-model="form.primary_guest_id"
                  v-model:search="guestSearchInput"
                  :items="guestAutocompleteItems"
                  :loading="isLoadingGuestOptions"
                  item-title="displayLabel"
                  item-value="id"
                  placeholder="Search registered guest by name, email, or phone..."
                  density="compact"
                  variant="outlined"
                  hide-details="auto"
                  no-filter
                  clearable
                  :rules="rules.primary_guest_id"
                  :error-messages="fieldErrors.primary_guest_id"
                  :disabled="isBusy"
                  @update:model-value="handlePrimaryGuestChange"
                >
                  <template #selection="{ item }">
                    <div class="py-0 leading-tight text-truncate">
                      <span class="text-body-2 font-weight-semibold">
                        {{ item.raw.full_name }}
                      </span>
                      <span class="text-caption text-medium-emphasis ml-1 tabular-nums">
                        (#{{ item.raw.id }})
                      </span>
                    </div>
                  </template>
                  <template #item="{ props: itemProps, item }">
                    <v-list-item
                      v-bind="itemProps"
                      :title="`${item.raw.full_name} (#${item.raw.id})`"
                      :subtitle="formatGuestSubtitle(item.raw)"
                    />
                  </template>
                  <template #no-data>
                    <div class="px-3 py-2 text-caption text-medium-emphasis">
                      {{
                        canViewGuests
                          ? isLoadingGuestOptions
                            ? 'Searching guests...'
                            : 'No matching guests found.'
                          : 'Guest directory search requires guests.view permission.'
                      }}
                    </div>
                  </template>
                </v-autocomplete>

                <!-- Optional Additional Guests (Companions) -->
                <div class="mt-2">
                  <label class="field-label">Additional Guests (Optional)</label>
                  <v-autocomplete
                    v-model="form.additional_guest_ids"
                    v-model:search="companionSearchInput"
                    :items="companionAutocompleteItems"
                    :loading="isLoadingGuestOptions"
                    item-title="displayLabel"
                    item-value="id"
                    placeholder="Add companion guests if any..."
                    density="compact"
                    variant="outlined"
                    hide-details="auto"
                    multiple
                    chips
                    closable-chips
                    no-filter
                    :error-messages="fieldErrors.guest_ids"
                    :disabled="isBusy"
                    @update:model-value="handleAdditionalGuestsChange"
                  >
                    <template #chip="{ props: chipProps, item }">
                      <v-chip v-bind="chipProps" size="x-small" variant="tonal">
                        {{ item.raw.full_name }} (#{{ item.raw.id }})
                      </v-chip>
                    </template>
                    <template #item="{ props: itemProps, item }">
                      <v-list-item
                        v-bind="itemProps"
                        :title="`${item.raw.full_name} (#${item.raw.id})`"
                        :subtitle="formatGuestSubtitle(item.raw)"
                      />
                    </template>
                  </v-autocomplete>
                </div>
              </template>

              <!-- Inline New Guest Creation -->
              <template v-else>
                <div class="inline-guest-box pa-3 rounded-lg">
                  <div class="text-caption text-medium-emphasis mb-2">
                    A new guest profile will be registered first and linked to this reservation.
                  </div>
                  <v-row dense>
                    <v-col cols="12" sm="6">
                      <label class="field-label">First Name *</label>
                      <v-text-field
                        v-model="form.newGuestFirstName"
                        placeholder="Maria"
                        maxlength="100"
                        density="compact"
                        variant="outlined"
                        hide-details="auto"
                        :rules="rules.newGuestFirstName"
                        :error-messages="fieldErrors.first_name"
                        :disabled="isBusy"
                        @update:model-value="clearFieldError('first_name')"
                      />
                    </v-col>
                    <v-col cols="12" sm="6">
                      <label class="field-label">Last Name *</label>
                      <v-text-field
                        v-model="form.newGuestLastName"
                        placeholder="Santos"
                        maxlength="100"
                        density="compact"
                        variant="outlined"
                        hide-details="auto"
                        :rules="rules.newGuestLastName"
                        :error-messages="fieldErrors.last_name"
                        :disabled="isBusy"
                        @update:model-value="clearFieldError('last_name')"
                      />
                    </v-col>
                    <v-col cols="12" sm="6" class="mt-1">
                      <label class="field-label">Contact Number *</label>
                      <v-text-field
                        v-model="form.newGuestPhone"
                        placeholder="+63 917 000 0000"
                        maxlength="30"
                        density="compact"
                        variant="outlined"
                        hide-details="auto"
                        class="tabular-nums"
                        :rules="rules.newGuestPhone"
                        :error-messages="fieldErrors.phone"
                        :disabled="isBusy"
                        @update:model-value="clearFieldError('phone')"
                      />
                    </v-col>
                    <v-col cols="12" sm="6" class="mt-1">
                      <label class="field-label">Email (Optional)</label>
                      <v-text-field
                        v-model="form.newGuestEmail"
                        type="email"
                        placeholder="Leave blank for walk-in"
                        maxlength="255"
                        density="compact"
                        variant="outlined"
                        hide-details="auto"
                        :rules="rules.newGuestEmail"
                        :error-messages="fieldErrors.email"
                        :disabled="isBusy"
                        @update:model-value="clearFieldError('email')"
                      />
                    </v-col>
                  </v-row>
                </div>
              </template>
            </div>

            <v-divider class="mb-3" />

            <!-- 2. STAY DATES & GUESTS COUNT -->
            <div class="d-flex align-center justify-space-between mb-2">
              <span class="section-heading">Stay Dates &amp; Guests</span>
              <span
                v-if="computedNights > 0"
                class="text-caption text-medium-emphasis tabular-nums font-weight-medium"
              >
                {{ computedNights }} {{ computedNights === 1 ? 'night' : 'nights' }}
              </span>
            </div>

            <v-row dense class="mb-3">
              <v-col cols="12" sm="4">
                <label class="field-label">Check-in *</label>
                <v-text-field
                  v-model="form.check_in_date"
                  type="date"
                  density="compact"
                  variant="outlined"
                  hide-details="auto"
                  class="tabular-nums"
                  :rules="rules.check_in_date"
                  :error-messages="fieldErrors.check_in_date"
                  :disabled="isBusy || isCheckedInEdit"
                  @update:model-value="clearFieldError('check_in_date')"
                />
              </v-col>

              <v-col cols="12" sm="4">
                <label class="field-label">Check-out *</label>
                <v-text-field
                  v-model="form.check_out_date"
                  type="date"
                  :min="minCheckOutDate"
                  density="compact"
                  variant="outlined"
                  hide-details="auto"
                  class="tabular-nums"
                  :rules="rules.check_out_date"
                  :error-messages="fieldErrors.check_out_date"
                  :disabled="isBusy"
                  @update:model-value="clearFieldError('check_out_date')"
                />
              </v-col>

              <v-col cols="12" sm="4">
                <div class="d-flex align-center justify-space-between">
                  <label class="field-label">Guests *</label>
                  <span
                    v-if="totalMaxOccupancy > 0"
                    class="text-caption text-medium-emphasis tabular-nums"
                    style="font-size: 0.7rem"
                  >
                    Max {{ totalMaxOccupancy }}
                  </span>
                </div>
                <v-text-field
                  v-model.number="form.guests_count"
                  type="number"
                  min="1"
                  :max="totalMaxOccupancy > 0 ? totalMaxOccupancy : 255"
                  density="compact"
                  variant="outlined"
                  hide-details="auto"
                  class="tabular-nums"
                  :rules="rules.guests_count"
                  :error-messages="fieldErrors.guests_count"
                  :disabled="isBusy"
                  @update:model-value="clearFieldError('guests_count')"
                />
              </v-col>
            </v-row>

            <v-divider class="mb-3" />

            <!-- 3. ROOM TYPES & LIVE AVAILABILITY -->
            <div class="d-flex align-center justify-space-between flex-wrap ga-2 mb-2">
              <div class="d-flex align-center ga-2">
                <span class="section-heading">Rooms</span>
                <span
                  v-if="isLoadingAvailability"
                  class="text-caption text-medium-emphasis d-inline-flex align-center ga-1"
                >
                  <v-progress-circular indeterminate size="12" width="2" color="secondary" />
                  Checking availability...
                </span>
                <span
                  v-else-if="hasValidDateRange && availability"
                  class="availability-pill tabular-nums"
                  :class="totalAvailableAcrossAllTypes > 0 ? 'availability-pill--ok' : 'availability-pill--none'"
                >
                  <span class="availability-dot" />
                  {{
                    totalAvailableAcrossAllTypes > 0
                      ? `${totalAvailableAcrossAllTypes} total available`
                      : 'No rooms available for dates'
                  }}
                </span>
              </div>

              <v-btn
                v-if="!roomsLocked"
                size="x-small"
                variant="tonal"
                color="secondary"
                prepend-icon="mdi-plus"
                class="text-none font-weight-semibold"
                :disabled="isBusy || !canAddAnotherRoomLine"
                @click="addRoomLine"
              >
                Add Room Type
              </v-btn>
            </div>

            <!-- Checked-In Room Lock Notice -->
            <v-alert
              v-if="roomsLocked"
              type="info"
              variant="tonal"
              density="compact"
              class="mb-3 text-caption"
            >
              Room lines and check-in date are locked because check-in has already been processed. You can still update check-out date, guest count, guests, or notes.
            </v-alert>

            <!-- Availability Error Alert -->
            <v-alert
              v-if="availabilityError && !roomsLocked"
              type="warning"
              variant="tonal"
              density="compact"
              class="mb-3 text-caption"
            >
              <div class="d-flex align-center justify-space-between ga-2">
                <span>{{ availabilityError }}</span>
                <v-btn
                  size="x-small"
                  variant="text"
                  color="warning"
                  class="text-none"
                  @click="refreshAvailabilityNow"
                >
                  Retry
                </v-btn>
              </div>
            </v-alert>

            <!-- Empty Availability Warning -->
            <v-alert
              v-else-if="
                !roomsLocked &&
                !isLoadingAvailability &&
                hasValidDateRange &&
                availability &&
                totalAvailableAcrossAllTypes === 0
              "
              type="warning"
              variant="tonal"
              density="compact"
              class="mb-3 text-caption"
            >
              No rooms are currently available for {{ formatStayDate(form.check_in_date) }} –
              {{ formatStayDate(form.check_out_date) }}. Choose different dates to check availability.
            </v-alert>

            <!-- Room Lines Validation Error -->
            <v-alert
              v-if="roomSectionErrors.length > 0"
              type="error"
              variant="tonal"
              density="compact"
              class="mb-2 text-caption"
            >
              <div v-for="(msg, msgIdx) in roomSectionErrors" :key="msgIdx">
                {{ msg }}
              </div>
            </v-alert>

            <!-- Room-Type Lines List -->
            <div class="d-flex flex-column ga-2">
              <div
                v-for="(line, index) in form.room_lines"
                :key="line.key"
                class="room-line-card pa-3 rounded-lg"
              >
                <v-row dense align="start">
                  <v-col cols="12" sm="8">
                    <label class="field-label">Room Type {{ form.room_lines.length > 1 ? `#${index + 1}` : '' }} *</label>
                    <v-select
                      v-model="line.room_type_id"
                      :items="getRoomTypeOptionsForLine(line)"
                      item-title="displayLabel"
                      item-value="id"
                      placeholder="Select room type"
                      density="compact"
                      variant="outlined"
                      hide-details="auto"
                      :rules="getRoomTypeRules(line)"
                      :error-messages="getLineFieldError(line.key, 'room_type_id')"
                      :disabled="isBusy || roomsLocked"
                      @update:model-value="handleRoomTypeLineChange(line)"
                    />
                  </v-col>

                  <v-col cols="9" sm="3">
                    <label class="field-label">Qty *</label>
                    <v-text-field
                      v-model.number="line.quantity"
                      type="number"
                      min="1"
                      :max="getLineMaxSelectableQuantity(line)"
                      density="compact"
                      variant="outlined"
                      hide-details="auto"
                      class="tabular-nums"
                      :rules="getQuantityRules(line)"
                      :error-messages="getLineFieldError(line.key, 'quantity')"
                      :disabled="isBusy || roomsLocked"
                      @update:model-value="clearLineError(line.key, 'quantity')"
                    />
                  </v-col>

                  <v-col cols="3" sm="1" class="d-flex justify-end align-center pt-5">
                    <v-btn
                      v-if="!roomsLocked && form.room_lines.length > 1"
                      icon="mdi-trash-can-outline"
                      size="x-small"
                      variant="text"
                      color="error"
                      aria-label="Remove room line"
                      :disabled="isBusy"
                      @click="removeRoomLine(index)"
                    />
                  </v-col>
                </v-row>

                <!-- Contextual Availability & Rate Line Summary -->
                <div
                  v-if="line.room_type_id"
                  class="d-flex flex-wrap align-center justify-space-between ga-2 mt-2 pt-2 room-line-meta text-caption tabular-nums"
                >
                  <div>
                    <template v-if="roomsLocked">
                      <span class="text-medium-emphasis">Locked on checked-in reservation</span>
                    </template>
                    <template v-else-if="!hasValidDateRange">
                      <span class="text-medium-emphasis">Select valid stay dates to check availability</span>
                    </template>
                    <template v-else-if="isLoadingAvailability">
                      <span class="text-medium-emphasis">Checking availability...</span>
                    </template>
                    <template v-else-if="getLineAvailability(line) !== null">
                      <span
                        class="font-weight-semibold"
                        :class="
                          getLineAvailability(line).available_rooms_count > 0
                            ? 'text-success'
                            : 'text-error'
                        "
                      >
                        {{ getLineAvailability(line).available_rooms_count }}
                        {{
                          getLineAvailability(line).available_rooms_count === 1 ? 'room' : 'rooms'
                        }}
                        available
                      </span>
                      <span class="text-medium-emphasis ml-1">
                        (of {{ getLineAvailability(line).total_reservable_rooms }})
                      </span>
                    </template>
                    <template v-else>
                      <span class="text-medium-emphasis">
                        {{ isLineInactiveRoomType(line) ? 'Inactive room type (existing booking)' : 'Availability unavailable' }}
                      </span>
                    </template>
                  </div>

                  <div class="text-right text-medium-emphasis">
                    <template v-if="getLineEstimate(line).hasSavedSnapshot">
                      <span class="font-weight-medium text-high-emphasis">
                        {{ formatReservationCurrency(getLineEstimate(line).subtotal) }}
                      </span>
                      <span class="ml-1">(saved rate snapshot)</span>
                    </template>
                    <template v-else-if="getLineEstimate(line).subtotal !== null">
                      <span class="font-weight-medium text-high-emphasis">
                        {{ formatReservationCurrency(getLineEstimate(line).subtotal) }}
                      </span>
                      <span class="ml-1">est.</span>
                    </template>
                  </div>
                </div>
              </div>
            </div>
          </v-col>

          <!-- RIGHT COLUMN: Booking Status, Payment Preference, Notes & Pricing Summary -->
          <v-col
            cols="12"
            md="5"
            class="pl-md-4 right-column-divider d-flex flex-column justify-space-between"
          >
            <div>
              <div class="mb-2">
                <span class="section-heading">Reservation Details</span>
              </div>

              <v-row dense class="mb-2">
                <v-col cols="12" sm="6">
                  <label class="field-label">Reservation Status</label>
                  <template v-if="isCheckedInEdit">
                    <div class="py-1">
                      <StatusChip
                        :status="editingReservation.status"
                        :label="editingReservation.status_label"
                      />
                    </div>
                  </template>
                  <v-select
                    v-else
                    v-model="form.status"
                    :items="EDITABLE_RESERVATION_STATUS_OPTIONS"
                    item-title="title"
                    item-value="value"
                    density="compact"
                    variant="outlined"
                    hide-details="auto"
                    :error-messages="fieldErrors.status"
                    :disabled="isBusy"
                    @update:model-value="clearFieldError('status')"
                  />
                </v-col>

                <v-col cols="12" sm="6">
                  <label class="field-label">Preferred Payment</label>
                  <v-select
                    v-model="form.preferred_payment_method"
                    :items="PAYMENT_METHOD_OPTIONS"
                    item-title="title"
                    item-value="value"
                    placeholder="Optional"
                    density="compact"
                    variant="outlined"
                    hide-details="auto"
                    clearable
                    :error-messages="fieldErrors.preferred_payment_method"
                    :disabled="isBusy"
                    @update:model-value="clearFieldError('preferred_payment_method')"
                  />
                </v-col>

                <!-- Read-Only Payment Status Indicator (Edit Mode) -->
                <v-col v-if="isEditMode && editingReservation" cols="12" class="mt-1">
                  <div class="d-flex align-center justify-space-between readonly-payment-box px-3 py-2 rounded-lg">
                    <div>
                      <div class="text-caption font-weight-semibold">Payment Status</div>
                      <div class="text-caption text-medium-emphasis" style="font-size: 0.7rem">
                        Managed via Payments module
                      </div>
                    </div>
                    <StatusChip
                      :status="editingReservation.payment_status || 'unpaid'"
                      :label="editingReservation.payment_status_label"
                    />
                  </div>
                </v-col>

                <v-col cols="12" class="mt-1">
                  <label class="field-label">Special Requests (Optional)</label>
                  <v-textarea
                    v-model="form.special_requests"
                    placeholder="Late arrival, high floor preference, extra pillows..."
                    rows="2"
                    maxlength="2000"
                    density="compact"
                    variant="outlined"
                    hide-details="auto"
                    :rules="rules.special_requests"
                    :error-messages="fieldErrors.special_requests"
                    :disabled="isBusy"
                    @update:model-value="clearFieldError('special_requests')"
                  />
                </v-col>
              </v-row>
            </div>

            <!-- Estimated Pricing Summary Card -->
            <div class="pricing-summary-card pa-4 rounded-lg tabular-nums mt-3">
              <div class="text-caption font-weight-semibold text-uppercase text-medium-emphasis mb-2">
                Booking Summary
              </div>

              <div class="d-flex justify-space-between text-caption mb-1">
                <span class="text-medium-emphasis">Length of Stay</span>
                <span class="font-weight-medium">
                  {{ computedNights }} {{ computedNights === 1 ? 'night' : 'nights' }}
                </span>
              </div>

              <div class="d-flex justify-space-between text-caption mb-1">
                <span class="text-medium-emphasis">Total Rooms</span>
                <span class="font-weight-medium">{{ totalRequestedRooms }}</span>
              </div>

              <div class="d-flex justify-space-between text-caption mb-2">
                <span class="text-medium-emphasis">Total Guests</span>
                <span class="font-weight-medium">
                  {{ Number(form.guests_count) || 1 }}
                  <span v-if="totalMaxOccupancy > 0" class="text-medium-emphasis">
                    / {{ totalMaxOccupancy }} max
                  </span>
                </span>
              </div>

              <div v-if="summaryLineItems.length > 0" class="pt-2 formula-row">
                <div
                  v-for="item in summaryLineItems"
                  :key="item.key"
                  class="d-flex justify-space-between text-caption py-1 ga-2"
                >
                  <span class="text-medium-emphasis text-truncate">
                    {{ item.name }} × {{ item.quantity }}
                  </span>
                  <span class="font-weight-semibold text-no-wrap">
                    {{
                      item.subtotal !== null
                        ? formatReservationCurrency(item.subtotal)
                        : '—'
                    }}
                  </span>
                </div>
              </div>

              <v-divider class="my-2" />

              <div class="d-flex align-baseline justify-space-between pt-1">
                <span class="text-body-2 font-weight-bold">Estimated Total</span>
                <span class="text-h5 font-weight-bold total-gold">
                  {{
                    estimatedGrandTotal !== null
                      ? formatReservationCurrency(estimatedGrandTotal)
                      : '—'
                  }}
                </span>
              </div>

              <div class="text-caption text-medium-emphasis mt-1" style="font-size: 0.7rem">
                Final rate snapshots and total amount are calculated and verified by the server.
              </div>
            </div>
          </v-col>
        </v-row>

        <v-divider class="mt-4 mb-3" />

        <!-- Footer -->
        <div class="d-flex align-center justify-end ga-2">
          <v-btn
            variant="text"
            size="small"
            class="text-none font-weight-semibold px-3"
            :disabled="isBusy"
            @click="closeDialog"
          >
            Cancel
          </v-btn>
          <v-btn
            type="submit"
            class="btn-gold px-5"
            height="38"
            :loading="isBusy"
            :disabled="isBusy || isAvailabilityBusy"
          >
            {{ isEditMode ? 'Save Changes' : 'Create Reservation' }}
          </v-btn>
        </div>
      </v-form>
    </v-card>
  </v-dialog>
</template>

<script setup>
import { ref, computed, watch, nextTick, onBeforeUnmount } from 'vue'
import StatusChip from '@/components/common/StatusChip.vue'
import { useAuth } from '@/composables/useAuth'
import { useGuestsApi } from '@/composables/useGuestsApi'
import { useRoomTypesApi } from '@/composables/useRoomTypesApi'
import {
  useReservationsApi,
  EDITABLE_RESERVATION_STATUS_OPTIONS,
  PAYMENT_METHOD_OPTIONS,
  getTodayIsoDate,
  addDaysToIsoDate,
  calculateStayNights,
  formatStayDate,
  formatReservationCurrency,
} from '@/composables/useReservationsApi'
import { parseApiError } from '@/services/errorUtils'

const props = defineProps({
  modelValue: {
    type: Boolean,
    default: false,
  },
  editingReservation: {
    type: Object,
    default: null,
  },
  preselectedGuest: {
    type: Object,
    default: null,
  },
})

const emit = defineEmits(['update:modelValue', 'saved'])

const { can } = useAuth()
const canViewGuests = computed(() => can('guests.view'))
const canCreateGuest = computed(() => can('guests.create'))

const {
  guestOptions,
  isLoadingOptions: isLoadingGuestOptions,
  isSubmitting: isSubmittingGuest,
  fetchGuestOptions,
  createGuest,
} = useGuestsApi()

const {
  roomTypeOptions,
  activeRoomTypeOptions,
  fetchRoomTypeOptions,
} = useRoomTypesApi()

const {
  availability,
  isLoadingAvailability,
  availabilityError,
  isSubmitting: isSubmittingReservation,
  fetchAvailability,
  resetAvailability,
  createReservation,
  updateReservation,
} = useReservationsApi()

const formRef = ref(null)
const formError = ref('')
const fieldErrors = ref({})
const lineFieldErrors = ref({})
const roomSectionErrors = ref([])
const inlineGuestSuccessNote = ref('')
const guestSearchInput = ref('')
const companionSearchInput = ref('')
const knownGuestsById = ref({})

let lineKeySeq = 0
let guestSearchTimer = null
let availabilityTimer = null
let dialogHydrationSeq = 0
let lastPayloadIndexToLineKey = new Map()

const isEditMode = computed(() => Boolean(props.editingReservation?.id))
const isCheckedInEdit = computed(
  () => isEditMode.value && props.editingReservation?.status === 'checked_in'
)
const roomsLocked = computed(() => {
  if (!isEditMode.value) return false
  if (isCheckedInEdit.value) return true
  const existing = Array.isArray(props.editingReservation?.reservation_rooms)
    ? props.editingReservation.reservation_rooms
    : []
  return existing.some((rr) => rr?.status && rr.status !== 'reserved')
})
const isBusy = computed(() => isSubmittingReservation.value || isSubmittingGuest.value)
const isAvailabilityBusy = computed(() => !roomsLocked.value && isLoadingAvailability.value)

// Immutable source of truth for preserved reservation_room metadata keyed by room_type_id
const existingUnitsByRoomTypeId = computed(() => {
  const map = new Map()
  if (!isEditMode.value || !Array.isArray(props.editingReservation?.reservation_rooms)) {
    return map
  }
  for (const rr of props.editingReservation.reservation_rooms) {
    if (!rr || rr.status === 'cancelled') continue
    const rtId = Number(rr.room_type_id)
    if (!Number.isInteger(rtId) || rtId <= 0) continue
    if (!map.has(rtId)) {
      map.set(rtId, [])
    }
    map.get(rtId).push({
      id: Number(rr.id),
      room_type_id: rtId,
      room_id: rr.room_id !== null && rr.room_id !== undefined ? Number(rr.room_id) : null,
      rate_per_night: Number(rr.rate_per_night),
    })
  }
  return map
})

function createRoomLine(roomTypeId = null, quantity = 1) {
  return {
    key: `rline-${++lineKeySeq}`,
    room_type_id: roomTypeId !== null && roomTypeId !== '' ? Number(roomTypeId) : null,
    quantity: Number(quantity) || 1,
  }
}

function createInitialForm() {
  const today = getTodayIsoDate()
  return {
    isNewGuest: false,
    primary_guest_id: null,
    additional_guest_ids: [],
    newGuestFirstName: '',
    newGuestLastName: '',
    newGuestPhone: '',
    newGuestEmail: '',
    check_in_date: today,
    check_out_date: addDaysToIsoDate(today, 2),
    guests_count: 1,
    status: 'confirmed',
    preferred_payment_method: null,
    special_requests: '',
    room_lines: [createRoomLine(null, 1)],
  }
}

const form = ref(createInitialForm())

function rememberGuest(guest) {
  if (!guest || !guest.id) return
  const id = Number(guest.id)
  if (!Number.isInteger(id) || id <= 0) return
  knownGuestsById.value = {
    ...knownGuestsById.value,
    [id]: guest,
  }
}

function formatGuestSubtitle(guest) {
  const parts = []
  if (guest?.email) parts.push(guest.email)
  if (guest?.phone) parts.push(guest.phone)
  return parts.length > 0 ? parts.join(' • ') : 'No contact details'
}

function formatGuestDisplayLabel(guest) {
  return `${guest.full_name} (#${guest.id})${guest.email ? ` — ${guest.email}` : ''}`
}

function guestMatchesTerm(guest, term) {
  const q = String(term ?? '').trim().toLowerCase()
  if (!q) return true
  const haystack = [
    guest?.full_name,
    guest?.email,
    guest?.phone,
    guest?.id != null ? `#${guest.id}` : '',
    guest?.id != null ? String(guest.id) : '',
  ]
    .filter(Boolean)
    .join(' ')
    .toLowerCase()
  return haystack.includes(q)
}

function buildGuestItems(activeSearchTerm, selectedIdsSet) {
  const map = new Map()
  const rawSearch = String(activeSearchTerm ?? '').trim()
  // Treat Vuetify's echoed displayLabel of a selected guest as no active filter
  const isEchoedSelectedLabel =
    rawSearch !== '' &&
    Array.from(selectedIdsSet).some((id) => {
      const g = knownGuestsById.value[id]
      return g && formatGuestDisplayLabel(g) === rawSearch
    })
  const effectiveSearch = isEchoedSelectedLabel ? '' : rawSearch

  for (const guest of guestOptions.value) {
    if (guest?.id) map.set(Number(guest.id), guest)
  }

  for (const guest of Object.values(knownGuestsById.value)) {
    const id = Number(guest?.id)
    if (!Number.isInteger(id) || id <= 0 || map.has(id)) continue
    if (selectedIdsSet.has(id) || guestMatchesTerm(guest, effectiveSearch)) {
      map.set(id, guest)
    }
  }

  return Array.from(map.values()).map((g) => ({
    ...g,
    id: Number(g.id),
    displayLabel: formatGuestDisplayLabel(g),
  }))
}

const guestAutocompleteItems = computed(() => {
  const selectedIds = new Set()
  const primaryId = Number(form.value.primary_guest_id)
  if (Number.isInteger(primaryId) && primaryId > 0) {
    selectedIds.add(primaryId)
  }
  return buildGuestItems(guestSearchInput.value, selectedIds)
})

const companionAutocompleteItems = computed(() => {
  const primaryId = Number(form.value.primary_guest_id) || null
  const selectedIds = new Set(
    (form.value.additional_guest_ids || [])
      .map((id) => Number(id))
      .filter((id) => Number.isInteger(id) && id > 0)
  )
  return buildGuestItems(companionSearchInput.value, selectedIds).filter(
    (g) => g.id !== primaryId
  )
})

const computedNights = computed(() =>
  calculateStayNights(form.value.check_in_date, form.value.check_out_date)
)

const hasValidDateRange = computed(
  () =>
    Boolean(form.value.check_in_date) &&
    Boolean(form.value.check_out_date) &&
    computedNights.value >= 1
)

const minCheckOutDate = computed(() =>
  form.value.check_in_date ? addDaysToIsoDate(form.value.check_in_date, 1) : undefined
)

// Map availability entries returned by GET /api/reservations/availability keyed by room_type.id
const availabilityByRoomTypeId = computed(() => {
  const map = new Map()
  const list = Array.isArray(availability.value?.room_types) ? availability.value.room_types : []
  for (const entry of list) {
    const rtId = Number(entry?.room_type?.id)
    if (Number.isInteger(rtId) && rtId > 0) {
      map.set(rtId, entry)
    }
  }
  return map
})

const totalAvailableAcrossAllTypes = computed(() => {
  const list = Array.isArray(availability.value?.room_types) ? availability.value.room_types : []
  return list.reduce((sum, entry) => sum + (Number(entry?.available_rooms_count) || 0), 0)
})

// Catalog of room types: active room types + any room types already referenced by the edited reservation
const allKnownRoomTypesMap = computed(() => {
  const map = new Map()
  for (const rt of roomTypeOptions.value) {
    if (rt?.id) map.set(Number(rt.id), rt)
  }
  for (const entry of availabilityByRoomTypeId.value.values()) {
    if (entry?.room_type?.id && !map.has(Number(entry.room_type.id))) {
      map.set(Number(entry.room_type.id), entry.room_type)
    }
  }
  if (isEditMode.value && Array.isArray(props.editingReservation?.reservation_rooms)) {
    for (const rr of props.editingReservation.reservation_rooms) {
      const rt = rr?.room_type
      if (rt?.id && !map.has(Number(rt.id))) {
        map.set(Number(rt.id), { ...rt, status: rt.status || 'inactive' })
      }
    }
  }
  return map
})

const selectableRoomTypes = computed(() => {
  const result = []
  const seen = new Set()

  for (const rt of activeRoomTypeOptions.value) {
    const id = Number(rt.id)
    seen.add(id)
    result.push({ ...rt, id })
  }

  // Fallback to availability room types if roomTypeOptions hasn't loaded yet
  for (const entry of availabilityByRoomTypeId.value.values()) {
    const rt = entry?.room_type
    if (rt?.id && !seen.has(Number(rt.id))) {
      seen.add(Number(rt.id))
      result.push({ ...rt, id: Number(rt.id) })
    }
  }

  // Include inactive room types already on the reservation being edited
  if (isEditMode.value && Array.isArray(props.editingReservation?.reservation_rooms)) {
    for (const rr of props.editingReservation.reservation_rooms) {
      const id = Number(rr?.room_type_id)
      if (id && !seen.has(id)) {
        const known = allKnownRoomTypesMap.value.get(id)
        if (known) {
          seen.add(id)
          result.push({ ...known, id })
        }
      }
    }
  }

  return result
})

const canAddAnotherRoomLine = computed(() => {
  if (roomsLocked.value) return false
  const selectedIds = new Set(
    form.value.room_lines.map((l) => Number(l.room_type_id)).filter((id) => id > 0)
  )
  return selectableRoomTypes.value.some((rt) => !selectedIds.has(rt.id))
})

function getRoomTypeOptionsForLine(currentLine) {
  const takenByOtherLines = new Set(
    form.value.room_lines
      .filter((l) => l.key !== currentLine.key && l.room_type_id)
      .map((l) => Number(l.room_type_id))
  )

  return selectableRoomTypes.value
    .filter((rt) => !takenByOtherLines.has(rt.id) || rt.id === Number(currentLine.room_type_id))
    .map((rt) => {
      const avail = availabilityByRoomTypeId.value.get(rt.id)
      const inactiveTag = rt.status && rt.status !== 'active' ? ' (Inactive)' : ''
      const priceText =
        rt.base_price !== undefined && rt.base_price !== null
          ? ` — ${formatReservationCurrency(rt.base_price)}/night`
          : ''
      const availText =
        avail && hasValidDateRange.value && !isLoadingAvailability.value
          ? ` (${avail.available_rooms_count} avail.)`
          : ''
      return {
        ...rt,
        displayLabel: `${rt.name}${inactiveTag}${priceText}${availText}`,
      }
    })
}

function getLineAvailability(line) {
  const rtId = Number(line?.room_type_id)
  if (!rtId || !availabilityByRoomTypeId.value.has(rtId)) return null
  return availabilityByRoomTypeId.value.get(rtId)
}

function isLineInactiveRoomType(line) {
  const rt = allKnownRoomTypesMap.value.get(Number(line?.room_type_id))
  return Boolean(rt && rt.status && rt.status !== 'active')
}

function getLineMaxSelectableQuantity(line) {
  const avail = getLineAvailability(line)
  if (avail && hasValidDateRange.value && !isLoadingAvailability.value) {
    return Math.max(1, Math.min(20, Number(avail.available_rooms_count) || 0))
  }
  return 20
}

function getLineEstimate(line) {
  const rtId = Number(line?.room_type_id)
  const qty = Math.max(0, Number(line?.quantity) || 0)
  const nights = computedNights.value
  if (!rtId || qty < 1 || nights < 1) {
    return { subtotal: null, hasSavedSnapshot: false }
  }

  const matchingExisting = existingUnitsByRoomTypeId.value.get(rtId) || []
  const preservedCount = Math.min(qty, matchingExisting.length)
  const addedCount = Math.max(0, qty - preservedCount)

  let subtotal = 0
  let hasAnyValue = false

  for (let i = 0; i < preservedCount; i++) {
    subtotal += Number(matchingExisting[i].rate_per_night) * nights
    hasAnyValue = true
  }

  if (addedCount > 0) {
    const avail = getLineAvailability(line)
    if (avail && typeof avail.estimated_room_total === 'number') {
      subtotal += Number(avail.estimated_room_total) * addedCount
      hasAnyValue = true
    } else {
      const rt = allKnownRoomTypesMap.value.get(rtId)
      if (rt && rt.base_price !== undefined && rt.base_price !== null) {
        subtotal += Number(rt.base_price) * nights * addedCount
        hasAnyValue = true
      } else {
        return { subtotal: null, hasSavedSnapshot: preservedCount > 0 }
      }
    }
  }

  return {
    subtotal: hasAnyValue ? Math.round(subtotal * 100) / 100 : null,
    hasSavedSnapshot: preservedCount > 0 && addedCount === 0,
  }
}

const totalRequestedRooms = computed(() =>
  form.value.room_lines.reduce((sum, l) => sum + Math.max(0, Number(l.quantity) || 0), 0)
)

const totalMaxOccupancy = computed(() =>
  form.value.room_lines.reduce((sum, l) => {
    const rt = allKnownRoomTypesMap.value.get(Number(l.room_type_id))
    const perRoom = Number(rt?.max_occupancy) || 0
    const qty = Math.max(0, Number(l.quantity) || 0)
    return sum + perRoom * qty
  }, 0)
)

const summaryLineItems = computed(() =>
  form.value.room_lines
    .filter((l) => Number(l.room_type_id) > 0)
    .map((l) => {
      const rt = allKnownRoomTypesMap.value.get(Number(l.room_type_id))
      const estimate = getLineEstimate(l)
      return {
        key: l.key,
        name: rt?.name || `Room Type #${l.room_type_id}`,
        quantity: Math.max(1, Number(l.quantity) || 1),
        subtotal: estimate.subtotal,
      }
    })
)

const estimatedGrandTotal = computed(() => {
  if (summaryLineItems.value.length === 0 || !hasValidDateRange.value) return null
  if (summaryLineItems.value.some((item) => item.subtotal === null)) return null
  const total = summaryLineItems.value.reduce((sum, item) => sum + item.subtotal, 0)
  return Math.round(total * 100) / 100
})

function clearFieldError(field) {
  if (fieldErrors.value[field]) {
    const next = { ...fieldErrors.value }
    delete next[field]
    fieldErrors.value = next
  }
}

function getLineFieldError(lineKey, field) {
  return lineFieldErrors.value[lineKey]?.[field] || ''
}

function clearLineError(lineKey, field) {
  if (lineFieldErrors.value[lineKey]?.[field]) {
    const nextLine = { ...lineFieldErrors.value[lineKey] }
    delete nextLine[field]
    lineFieldErrors.value = {
      ...lineFieldErrors.value,
      [lineKey]: nextLine,
    }
  }
  if (roomSectionErrors.value.length > 0) {
    roomSectionErrors.value = []
  }
  clearFieldError('rooms')
}

function clearGuestSearchTimer() {
  if (guestSearchTimer) {
    clearTimeout(guestSearchTimer)
    guestSearchTimer = null
  }
}

function clearAvailabilityTimer() {
  if (availabilityTimer) {
    clearTimeout(availabilityTimer)
    availabilityTimer = null
  }
}

function toggleNewGuestMode() {
  form.value.isNewGuest = !form.value.isNewGuest
  formError.value = ''
  inlineGuestSuccessNote.value = ''
  fieldErrors.value = {}
  lineFieldErrors.value = {}
  roomSectionErrors.value = []
}

function handlePrimaryGuestChange(newPrimaryId) {
  clearFieldError('primary_guest_id')
  const parsedId = Number(newPrimaryId)
  if (parsedId > 0) {
    const matched =
      guestAutocompleteItems.value.find((g) => g.id === parsedId) ||
      guestOptions.value.find((g) => Number(g.id) === parsedId)
    if (matched) rememberGuest(matched)
    form.value.additional_guest_ids = form.value.additional_guest_ids.filter(
      (id) => Number(id) !== parsedId
    )
  }
}

function handleAdditionalGuestsChange(newCompanionIds) {
  clearFieldError('guest_ids')
  if (!Array.isArray(newCompanionIds)) return
  for (const rawId of newCompanionIds) {
    const parsedId = Number(rawId)
    if (!Number.isInteger(parsedId) || parsedId <= 0) continue
    const matched =
      companionAutocompleteItems.value.find((g) => g.id === parsedId) ||
      guestOptions.value.find((g) => Number(g.id) === parsedId)
    if (matched) rememberGuest(matched)
  }
}

function addRoomLine() {
  if (!canAddAnotherRoomLine.value) return
  const takenIds = new Set(
    form.value.room_lines.map((l) => Number(l.room_type_id)).filter((id) => id > 0)
  )
  const nextType = selectableRoomTypes.value.find((rt) => !takenIds.has(rt.id))
  form.value.room_lines.push(createRoomLine(nextType ? nextType.id : null, 1))
}

function removeRoomLine(index) {
  if (form.value.room_lines.length <= 1 || roomsLocked.value) return
  const [removed] = form.value.room_lines.splice(index, 1)
  if (removed?.key && lineFieldErrors.value[removed.key]) {
    const next = { ...lineFieldErrors.value }
    delete next[removed.key]
    lineFieldErrors.value = next
  }
  roomSectionErrors.value = []
  clearFieldError('rooms')
}

function handleRoomTypeLineChange(line) {
  clearLineError(line.key, 'room_type_id')
  clearLineError(line.key, 'quantity')
}

async function refreshAvailabilityNow() {
  clearAvailabilityTimer()
  if (!props.modelValue || roomsLocked.value) return
  if (!hasValidDateRange.value) {
    resetAvailability()
    return
  }

  const params = {
    check_in_date: form.value.check_in_date,
    check_out_date: form.value.check_out_date,
  }
  if (isEditMode.value && props.editingReservation?.id) {
    params.exclude_reservation_id = Number(props.editingReservation.id)
  }

  await fetchAvailability(params)
}

function scheduleAvailabilityRefresh() {
  clearAvailabilityTimer()
  if (!props.modelValue || roomsLocked.value) return
  if (!hasValidDateRange.value) {
    resetAvailability()
    return
  }
  availabilityTimer = setTimeout(() => {
    availabilityTimer = null
    refreshAvailabilityNow()
  }, 180)
}

function hydrateRoomLinesFromReservation(reservation) {
  const rawRooms = Array.isArray(reservation?.reservation_rooms)
    ? reservation.reservation_rooms.filter((rr) => rr?.status !== 'cancelled')
    : []

  if (rawRooms.length === 0) {
    return [createRoomLine(activeRoomTypeOptions.value[0]?.id ?? null, 1)]
  }

  const countsByType = new Map()
  for (const rr of rawRooms) {
    const rtId = Number(rr.room_type_id)
    if (!Number.isInteger(rtId) || rtId <= 0) continue
    countsByType.set(rtId, (countsByType.get(rtId) || 0) + 1)
  }

  return Array.from(countsByType.entries()).map(([rtId, qty]) => createRoomLine(rtId, qty))
}

// Re-hydrate form whenever dialog opens or target reservation / preselected guest changes
watch(
  [() => props.modelValue, () => props.editingReservation, () => props.preselectedGuest],
  async ([open, editingRes, preselected], prev) => {
    const [wasOpen, prevEditing, prevPreselected] = prev || [false, null, null]

    if (!open) {
      dialogHydrationSeq++
      clearGuestSearchTimer()
      clearAvailabilityTimer()
      guestSearchInput.value = ''
      companionSearchInput.value = ''
      knownGuestsById.value = {}
      lineFieldErrors.value = {}
      roomSectionErrors.value = []
      lastPayloadIndexToLineKey = new Map()
      resetAvailability()
      return
    }

    if (wasOpen && editingRes === prevEditing && preselected === prevPreselected) {
      return
    }

    const hydrationSeq = ++dialogHydrationSeq

    formError.value = ''
    fieldErrors.value = {}
    lineFieldErrors.value = {}
    roomSectionErrors.value = []
    inlineGuestSuccessNote.value = ''
    guestSearchInput.value = ''
    companionSearchInput.value = ''
    knownGuestsById.value = {}
    lastPayloadIndexToLineKey = new Map()

    // Hydrate form state immediately on open so previous dialog input never flashes
    if (editingRes) {
      if (editingRes.primary_guest) rememberGuest(editingRes.primary_guest)
      if (Array.isArray(editingRes.guests)) {
        editingRes.guests.forEach(rememberGuest)
      }

      const primaryId = Number(editingRes.primary_guest_id) || null
      const companionIds = Array.isArray(editingRes.guests)
        ? editingRes.guests
            .map((g) => Number(g.id))
            .filter((id) => Number.isInteger(id) && id > 0 && id !== primaryId)
        : []

      form.value = {
        isNewGuest: false,
        primary_guest_id: primaryId,
        additional_guest_ids: companionIds,
        newGuestFirstName: '',
        newGuestLastName: '',
        newGuestPhone: '',
        newGuestEmail: '',
        check_in_date: editingRes.check_in_date || getTodayIsoDate(),
        check_out_date: editingRes.check_out_date || addDaysToIsoDate(getTodayIsoDate(), 2),
        guests_count: Number(editingRes.guests_count) || 1,
        status:
          editingRes.status === 'pending' || editingRes.status === 'confirmed'
            ? editingRes.status
            : 'confirmed',
        preferred_payment_method: editingRes.preferred_payment_method || null,
        special_requests: editingRes.special_requests || '',
        room_lines: hydrateRoomLinesFromReservation(editingRes),
      }
    } else {
      const today = getTodayIsoDate()
      if (preselected?.id) rememberGuest(preselected)
      const defaultRoomTypeId = activeRoomTypeOptions.value[0]?.id ?? null

      form.value = {
        isNewGuest: false,
        primary_guest_id: preselected?.id ? Number(preselected.id) : null,
        additional_guest_ids: [],
        newGuestFirstName: '',
        newGuestLastName: '',
        newGuestPhone: '',
        newGuestEmail: '',
        check_in_date: today,
        check_out_date: addDaysToIsoDate(today, 2),
        guests_count: 1,
        status: 'confirmed',
        preferred_payment_method: null,
        special_requests: '',
        room_lines: [createRoomLine(defaultRoomTypeId, 1)],
      }
    }

    await nextTick()
    if (!props.modelValue || hydrationSeq !== dialogHydrationSeq) return
    formRef.value?.resetValidation()

    // Load room types, guest options, and live availability in parallel
    const loaders = [fetchRoomTypeOptions(), refreshAvailabilityNow()]
    if (canViewGuests.value) {
      loaders.push(fetchGuestOptions(''))
    }
    await Promise.all(loaders)

    if (!props.modelValue || hydrationSeq !== dialogHydrationSeq) return

    // Populate default room type on create mode once room type catalog finishes loading
    if (
      !editingRes &&
      form.value.room_lines.length === 1 &&
      !form.value.room_lines[0].room_type_id &&
      activeRoomTypeOptions.value[0]?.id
    ) {
      form.value.room_lines[0].room_type_id = Number(activeRoomTypeOptions.value[0].id)
    }
  },
  { immediate: true }
)

// Watch stay dates for live availability updates
watch(
  [() => form.value.check_in_date, () => form.value.check_out_date],
  ([checkIn, checkOut]) => {
    if (!props.modelValue) return
    if (checkIn && checkOut && calculateStayNights(checkIn, checkOut) < 1) {
      resetAvailability()
      return
    }
    scheduleAvailabilityRefresh()
  }
)

// Debounced server-side guest search for primary & companion autocompletes
function triggerGuestSearch(term) {
  if (!props.modelValue || !canViewGuests.value) return
  const normalized = String(term ?? '').trim()
  // Ignore Vuetify autocomplete echoing the selected item's displayLabel back into v-model:search
  if (
    normalized &&
    guestAutocompleteItems.value.some((item) => item.displayLabel === normalized)
  ) {
    return
  }
  clearGuestSearchTimer()
  guestSearchTimer = setTimeout(() => {
    guestSearchTimer = null
    fetchGuestOptions(normalized)
  }, 300)
}

watch(guestSearchInput, (val) => {
  triggerGuestSearch(val)
})

watch(companionSearchInput, (val) => {
  triggerGuestSearch(val)
})

onBeforeUnmount(() => {
  dialogHydrationSeq++
  clearGuestSearchTimer()
  clearAvailabilityTimer()
})

// Validation Rules
const rules = {
  primary_guest_id: [
    (v) => (form.value.isNewGuest ? true : Boolean(v) || 'Select a primary guest.'),
  ],
  newGuestFirstName: [
    (v) => (!form.value.isNewGuest ? true : Boolean(v && String(v).trim()) || 'First name is required.'),
    (v) => (!form.value.isNewGuest ? true : String(v || '').trim().length <= 100 || 'Max 100 characters.'),
  ],
  newGuestLastName: [
    (v) => (!form.value.isNewGuest ? true : Boolean(v && String(v).trim()) || 'Last name is required.'),
    (v) => (!form.value.isNewGuest ? true : String(v || '').trim().length <= 100 || 'Max 100 characters.'),
  ],
  newGuestPhone: [
    (v) => (!form.value.isNewGuest ? true : Boolean(v && String(v).trim()) || 'Contact number is required.'),
    (v) => (!form.value.isNewGuest ? true : String(v || '').trim().length <= 30 || 'Max 30 characters.'),
  ],
  newGuestEmail: [
    (v) => {
      if (!form.value.isNewGuest) return true
      const trimmed = String(v || '').trim()
      if (!trimmed) return true
      return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(trimmed) || 'Enter a valid email address.'
    },
    (v) => (!form.value.isNewGuest ? true : !v || String(v).trim().length <= 255 || 'Max 255 characters.'),
  ],
  check_in_date: [(v) => Boolean(v) || 'Check-in date is required.'],
  check_out_date: [
    (v) => Boolean(v) || 'Check-out date is required.',
    () => computedNights.value >= 1 || 'Check-out must be after check-in.',
  ],
  guests_count: [
    (v) =>
      (v !== null && v !== '' && Number.isInteger(Number(v)) && Number(v) >= 1) ||
      'Min 1 guest.',
    (v) => Number(v) <= 255 || 'Max 255 guests.',
    (v) =>
      totalMaxOccupancy.value === 0 ||
      Number(v) <= totalMaxOccupancy.value ||
      `Max ${totalMaxOccupancy.value} guests for selected rooms.`,
  ],
  special_requests: [
    (v) => !v || String(v).trim().length <= 2000 || 'Max 2,000 characters.',
  ],
}

function getRoomTypeRules(line) {
  return [
    (v) => Boolean(v) || 'Select a room type.',
    (v) => {
      if (roomsLocked.value || !v || isLoadingAvailability.value || !hasValidDateRange.value) {
        return true
      }
      const avail = getLineAvailability(line)
      if (avail && Number(avail.available_rooms_count) <= 0) {
        return 'No rooms available for these dates.'
      }
      return true
    },
  ]
}

function getQuantityRules(line) {
  return [
    (v) =>
      (v !== null && v !== '' && Number.isInteger(Number(v)) && Number(v) >= 1) ||
      'Min 1.',
    (v) => Number(v) <= 20 || 'Max 20 per line.',
    (v) => {
      if (roomsLocked.value || isLoadingAvailability.value || !hasValidDateRange.value) return true
      const avail = getLineAvailability(line)
      if (!avail) return true
      const maxAvail = Number(avail.available_rooms_count) || 0
      return Number(v) <= maxAvail || `Only ${maxAvail} available.`
    },
  ]
}

function haveRoomsChanged() {
  if (!isEditMode.value) return true

  const originalCounts = new Map()
  for (const [rtId, units] of existingUnitsByRoomTypeId.value.entries()) {
    originalCounts.set(rtId, units.length)
  }

  const currentCounts = new Map()
  for (const line of form.value.room_lines) {
    const rtId = Number(line.room_type_id)
    const qty = Number(line.quantity)
    if (!Number.isInteger(rtId) || rtId <= 0 || !Number.isInteger(qty) || qty < 1) {
      return true
    }
    currentCounts.set(rtId, (currentCounts.get(rtId) || 0) + qty)
  }

  if (originalCounts.size !== currentCounts.size) return true
  for (const [rtId, origQty] of originalCounts.entries()) {
    if (currentCounts.get(rtId) !== origQty) return true
  }
  return false
}

function buildRoomsPayload() {
  const serialized = []
  const indexToLineKey = new Map()

  if (!isEditMode.value) {
    for (const line of form.value.room_lines) {
      indexToLineKey.set(serialized.length, line.key)
      serialized.push({
        room_type_id: Number(line.room_type_id),
        quantity: Number(line.quantity),
      })
    }
    return { rooms: serialized, indexToLineKey }
  }

  for (const line of form.value.room_lines) {
    const rtId = Number(line.room_type_id)
    const qty = Number(line.quantity)
    const matchingExisting = existingUnitsByRoomTypeId.value.get(rtId) || []
    const preservedCount = Math.min(qty, matchingExisting.length)

    // Emit preserved reservation_room rows individually with their IDs (and assigned room_id) so backend retains rate snapshots
    for (let i = 0; i < preservedCount; i++) {
      const unit = matchingExisting[i]
      const entry = {
        id: unit.id,
        room_type_id: rtId,
        quantity: 1,
      }
      if (unit.room_id !== null && unit.room_id !== undefined) {
        entry.room_id = unit.room_id
      }
      indexToLineKey.set(serialized.length, line.key)
      serialized.push(entry)
    }

    const extraQty = qty - preservedCount
    if (extraQty > 0) {
      indexToLineKey.set(serialized.length, line.key)
      serialized.push({
        room_type_id: rtId,
        quantity: extraQty,
      })
    }
  }

  return { rooms: serialized, indexToLineKey }
}

function applyRoomFieldErrors(firstFieldErrors = {}) {
  const mappedLines = {}
  const sectionErrors = []

  if (firstFieldErrors.rooms) {
    sectionErrors.push(firstFieldErrors.rooms)
  }

  for (const [key, message] of Object.entries(firstFieldErrors)) {
    const match = key.match(/^rooms\.(\d+)\.(.+)$/)
    if (!match) continue

    const payloadIndex = Number(match[1])
    const subField = match[2]
    const lineKey = lastPayloadIndexToLineKey.get(payloadIndex)

    if (lineKey && (subField === 'room_type_id' || subField === 'quantity')) {
      if (!mappedLines[lineKey]) mappedLines[lineKey] = {}
      if (!mappedLines[lineKey][subField]) {
        mappedLines[lineKey][subField] = message
      }
    } else if (!sectionErrors.includes(message)) {
      sectionErrors.push(message)
    }
  }

  lineFieldErrors.value = mappedLines
  roomSectionErrors.value = sectionErrors
}

function handleDialogToggle(value) {
  if (!value && isBusy.value) return
  emit('update:modelValue', value)
}

function closeDialog() {
  if (isBusy.value) return
  emit('update:modelValue', false)
}

async function handleSubmit() {
  if (!formRef.value || isBusy.value || isAvailabilityBusy.value) return
  formError.value = ''
  fieldErrors.value = {}
  lineFieldErrors.value = {}
  roomSectionErrors.value = []

  // Flush any pending date-change availability debounce before validating
  if (!roomsLocked.value && availabilityTimer) {
    await refreshAvailabilityNow()
    if (!props.modelValue) return
  }

  const { valid } = await formRef.value.validate()
  if (!valid) return

  let createdInlineGuest = null

  // Step 1 (Optional): Register inline new guest first
  if (!isEditMode.value && form.value.isNewGuest) {
    if (!canCreateGuest.value) {
      formError.value = 'You do not have permission to register new guests.'
      return
    }

    try {
      const guestRes = await createGuest({
        first_name: form.value.newGuestFirstName,
        last_name: form.value.newGuestLastName,
        phone: form.value.newGuestPhone,
        email: form.value.newGuestEmail,
      })
      const created = guestRes?.data
      if (!created?.id) {
        formError.value = 'Guest registration succeeded without returning a guest ID.'
        return
      }

      createdInlineGuest = created
      rememberGuest(created)
      form.value.primary_guest_id = Number(created.id)
      form.value.isNewGuest = false
      form.value.newGuestFirstName = ''
      form.value.newGuestLastName = ''
      form.value.newGuestPhone = ''
      form.value.newGuestEmail = ''
    } catch (error) {
      const parsed = parseApiError(error, 'Unable to register new guest.')
      fieldErrors.value = parsed.firstFieldErrors
      formError.value = parsed.message
      return
    }
  }

  // Step 2: Create or Update Reservation (never sending payment_status or rate_per_night)
  const primaryGuestId = Number(form.value.primary_guest_id)
  const companionIds = form.value.additional_guest_ids
    .map((id) => Number(id))
    .filter((id) => Number.isInteger(id) && id > 0 && id !== primaryGuestId)
  const guestIds = Array.from(new Set([primaryGuestId, ...companionIds]))

  try {
    if (isEditMode.value && props.editingReservation) {
      const payload = {
        primary_guest_id: primaryGuestId,
        guest_ids: guestIds,
        check_out_date: form.value.check_out_date,
        guests_count: Number(form.value.guests_count),
        preferred_payment_method: form.value.preferred_payment_method || null,
        special_requests: form.value.special_requests,
      }

      if (!isCheckedInEdit.value) {
        payload.check_in_date = form.value.check_in_date
        payload.status = form.value.status
      }

      if (!roomsLocked.value && haveRoomsChanged()) {
        const built = buildRoomsPayload()
        payload.rooms = built.rooms
        lastPayloadIndexToLineKey = built.indexToLineKey
      } else {
        lastPayloadIndexToLineKey = new Map()
      }

      const response = await updateReservation(props.editingReservation.id, payload)
      emit('saved', {
        mode: 'edit',
        reservation: response?.data,
        message: response?.message,
      })
    } else {
      const built = buildRoomsPayload()
      lastPayloadIndexToLineKey = built.indexToLineKey

      const payload = {
        primary_guest_id: primaryGuestId,
        guest_ids: guestIds,
        check_in_date: form.value.check_in_date,
        check_out_date: form.value.check_out_date,
        guests_count: Number(form.value.guests_count),
        status: form.value.status,
        preferred_payment_method: form.value.preferred_payment_method || null,
        special_requests: form.value.special_requests,
        rooms: built.rooms,
      }

      const response = await createReservation(payload)
      emit('saved', {
        mode: 'create',
        reservation: response?.data,
        message: response?.message,
      })
    }

    emit('update:modelValue', false)
  } catch (error) {
    const parsed = parseApiError(error, 'Unable to save reservation.')
    fieldErrors.value = parsed.firstFieldErrors
    applyRoomFieldErrors(parsed.firstFieldErrors)
    formError.value = parsed.message

    if (createdInlineGuest) {
      inlineGuestSuccessNote.value = `Guest profile for ${createdInlineGuest.full_name} (#${createdInlineGuest.id}) was created and preselected below. Adjust the reservation details and submit again.`
    }
  }
}
</script>

<style scoped>
.reservation-modal-card {
  max-height: 92vh;
  display: flex;
  flex-direction: column;
}

.reservation-modal-body {
  overflow-y: auto;
}

.section-heading {
  font-size: 0.875rem;
  font-weight: 600;
  letter-spacing: -0.005em;
}

.field-label {
  display: block;
  font-size: 0.76rem;
  font-weight: 500;
  opacity: 0.78;
  margin-bottom: 4px;
}

.new-guest-link {
  border: none;
  background: transparent;
  color: #efbf04;
  cursor: pointer;
  padding: 2px 4px;
  transition: opacity 0.15s ease;
}

.new-guest-link:hover {
  opacity: 0.85;
  text-decoration: underline;
}

.inline-guest-box,
.room-line-card,
.readonly-payment-box {
  background-color: rgba(20, 34, 71, 0.03);
  border: 1px solid rgba(148, 163, 184, 0.16);
}

.v-theme--resotelDark .inline-guest-box,
.v-theme--resotelDark .room-line-card,
.v-theme--resotelDark .readonly-payment-box {
  background-color: rgba(255, 255, 255, 0.03);
  border-color: rgba(255, 255, 255, 0.08);
}

.room-line-meta {
  border-top: 1px dashed rgba(148, 163, 184, 0.2);
}

.availability-pill {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  font-size: 0.72rem;
  font-weight: 600;
  padding: 2px 9px;
  border-radius: 999px;
}

.availability-pill--ok {
  color: #2e7d32;
  background: rgba(46, 125, 50, 0.12);
}

.v-theme--resotelDark .availability-pill--ok {
  color: #48bb78;
  background: rgba(72, 187, 120, 0.14);
}

.availability-pill--none {
  color: #c53030;
  background: rgba(197, 48, 48, 0.12);
}

.v-theme--resotelDark .availability-pill--none {
  color: #fc8181;
  background: rgba(252, 129, 129, 0.14);
}

.availability-dot {
  width: 6px;
  height: 6px;
  border-radius: 50%;
  background-color: currentColor;
}

@media (min-width: 960px) {
  .right-column-divider {
    border-left: 1px solid rgba(148, 163, 184, 0.16);
  }

  .v-theme--resotelDark .right-column-divider {
    border-left: 1px solid rgba(255, 255, 255, 0.08);
  }
}

.pricing-summary-card {
  background-color: rgba(20, 34, 71, 0.035);
  border: 1px solid rgba(148, 163, 184, 0.18);
}

.v-theme--resotelDark .pricing-summary-card {
  background-color: rgba(255, 255, 255, 0.035);
  border-color: rgba(255, 255, 255, 0.08);
}

.formula-row {
  border-top: 1px dashed rgba(148, 163, 184, 0.2);
}

.total-gold {
  color: #efbf04;
  letter-spacing: -0.01em;
}
</style>
