<template>
  <v-dialog
    :model-value="modelValue"
    max-width="920"
    persistent
    @update:model-value="handleDialogModelUpdate"
  >
    <v-card class="resotel-card payment-modal-card">
      <!-- Compact Header -->
      <div class="d-flex align-center justify-space-between px-5 py-3 flex-shrink-0">
        <h3 class="text-subtitle-1 font-weight-bold mb-0">
          Record Payment
        </h3>

        <v-btn
          icon="mdi-close"
          variant="text"
          size="small"
          density="comfortable"
          aria-label="Close"
          :disabled="isSubmitting"
          @click="closeDialog"
        />
      </div>

      <v-divider class="flex-shrink-0" />

      <!-- Modal Body -->
      <div class="payment-modal-body px-5 py-4">
        <v-form
          id="record-payment-api-form"
          ref="formRef"
          @submit.prevent="handleSubmit"
        >
          <v-alert
            v-if="submitError"
            type="error"
            variant="tonal"
            density="compact"
            class="mb-3 text-body-2"
            closable
            @click:close="submitError = ''"
          >
            {{ submitError }}
          </v-alert>

          <v-alert
            v-if="reservationLoadError"
            type="warning"
            variant="tonal"
            density="compact"
            class="mb-3 text-caption"
          >
            <div class="d-flex align-center justify-space-between ga-2">
              <span>{{ reservationLoadError }}</span>
              <v-btn
                size="x-small"
                variant="text"
                color="warning"
                class="text-none"
                @click="loadReservationOptions(reservationSearch)"
              >
                Retry
              </v-btn>
            </div>
          </v-alert>

          <!-- SECTION 1: Reservation Information (6-3-3 Desktop Row) -->
          <div class="mb-2">
            <span class="section-heading">Reservation Information</span>
          </div>

          <v-row dense class="mb-1">
            <v-col cols="12" md="6">
              <label class="field-label">Reservation</label>
              <v-autocomplete
                v-model="form.reservationId"
                v-model:search="reservationSearch"
                :items="reservationItems"
                :loading="isLoadingReservations"
                item-title="searchLabel"
                item-value="id"
                no-filter
                placeholder="Search by reservation code, guest name, or phone..."
                no-data-text="No matching unpaid or partially paid reservations"
                density="compact"
                variant="outlined"
                hide-details="auto"
                clearable
                :disabled="isSubmitting"
                :rules="rules.reservationId"
                :error-messages="fieldErrors.reservation_id"
              >
                <template #selection="{ item }">
                  <span class="text-body-2 font-weight-semibold tabular-nums text-truncate">
                    {{ item.raw.searchLabel }}
                  </span>
                </template>

                <template #item="{ props: itemProps, item }">
                  <v-list-item
                    v-bind="itemProps"
                    :title="item.raw.searchLabel"
                    :subtitle="item.raw.staySubtitle"
                  >
                    <template #append>
                      <StatusChip
                        :status="item.raw.payment_status || 'unpaid'"
                        :label="item.raw.payment_status_label"
                      />
                    </template>
                  </v-list-item>
                </template>
              </v-autocomplete>
            </v-col>

            <v-col cols="12" sm="6" md="3">
              <label class="field-label">Guest</label>
              <div
                class="readonly-value-box px-3 rounded d-flex align-center"
                :title="selectedGuestName"
              >
                <span class="text-body-2 font-weight-semibold text-truncate">
                  {{ selectedGuestName || '—' }}
                </span>
              </div>
            </v-col>

            <v-col cols="12" sm="6" md="3">
              <label class="field-label">Outstanding Balance</label>
              <div class="readonly-value-box px-3 rounded d-flex align-center justify-space-between">
                <template v-if="isLoadingBalance">
                  <span class="text-caption text-medium-emphasis">Checking balance...</span>
                  <v-progress-circular
                    indeterminate
                    size="14"
                    width="2"
                    color="secondary"
                  />
                </template>
                <template v-else-if="hasAuthoritativeBalance">
                  <span class="text-body-2 font-weight-bold tabular-nums">
                    {{ formatPaymentCurrency(authoritativeOutstandingBalance) }}
                  </span>
                </template>
                <template v-else>
                  <span class="text-body-2 text-medium-emphasis">—</span>
                </template>
              </div>
            </v-col>
          </v-row>

          <v-alert
            v-if="balanceError"
            type="error"
            variant="tonal"
            density="compact"
            class="mt-2 mb-1 text-caption"
          >
            <div class="d-flex align-center justify-space-between ga-2">
              <span>{{ balanceError }}</span>
              <v-btn
                size="x-small"
                variant="text"
                color="error"
                class="text-none"
                @click="loadSelectedReservationBalance(form.reservationId)"
              >
                Retry
              </v-btn>
            </div>
          </v-alert>

          <v-alert
            v-else-if="isSelectedReservationCancelled"
            type="warning"
            variant="tonal"
            density="compact"
            class="mt-2 mb-1 text-caption"
          >
            Payments cannot be recorded for a cancelled reservation.
          </v-alert>

          <v-alert
            v-else-if="hasAuthoritativeBalance && authoritativeOutstandingBalance <= 0"
            type="info"
            variant="tonal"
            density="compact"
            class="mt-2 mb-1 text-caption"
          >
            This reservation is already settled with zero remaining balance.
          </v-alert>

          <v-divider class="my-3" />

          <!-- SECTION 2: Two-Column Body (7/12 Payment Details | 5/12 Summary & Actions) -->
          <v-row dense>
            <!-- LEFT COLUMN: Payment Details -->
            <v-col cols="12" md="7" class="pr-md-4">
              <div class="mb-2">
                <span class="section-heading">Payment Details</span>
              </div>

              <v-row dense>
                <!-- Row 1: Payment Amount & Payment Method -->
                <v-col cols="12" sm="6">
                  <div class="d-flex align-center justify-space-between field-label-row">
                    <label class="field-label mb-0">Payment Amount</label>
                    <div class="d-flex align-center ga-1">
                      <v-btn
                        size="x-small"
                        variant="tonal"
                        :color="isFullBalanceActive ? 'secondary' : undefined"
                        class="quick-fill-pill text-none font-weight-semibold"
                        :disabled="!canEnterPaymentAmount"
                        @click="applyQuickFill('full')"
                      >
                        Full
                      </v-btn>
                      <v-btn
                        size="x-small"
                        variant="tonal"
                        :color="isHalfDepositActive ? 'secondary' : undefined"
                        class="quick-fill-pill text-none font-weight-semibold"
                        :disabled="!canEnterPaymentAmount"
                        @click="applyQuickFill('half')"
                      >
                        50%
                      </v-btn>
                    </div>
                  </div>

                  <v-text-field
                    v-model="form.amount"
                    type="number"
                    step="0.01"
                    min="0.01"
                    prefix="₱"
                    placeholder="0.00"
                    density="compact"
                    variant="outlined"
                    hide-details="auto"
                    validate-on="input"
                    class="tabular-nums"
                    :disabled="!canEnterPaymentAmount || isSubmitting"
                    :rules="rules.amount"
                    :error-messages="fieldErrors.amount"
                    @update:model-value="clearFieldError('amount')"
                    @blur="formatAmountOnBlur"
                  />
                </v-col>

                <v-col cols="12" sm="6">
                  <div class="d-flex align-center field-label-row">
                    <label class="field-label mb-0">Payment Method</label>
                  </div>
                  <v-select
                    v-model="form.method"
                    :items="PAYMENT_METHOD_OPTIONS"
                    item-title="title"
                    item-value="value"
                    placeholder="Select method"
                    density="compact"
                    variant="outlined"
                    hide-details="auto"
                    :disabled="isSubmitting"
                    :rules="rules.method"
                    :error-messages="fieldErrors.method"
                    @update:model-value="clearFieldError('method')"
                  />
                </v-col>

                <!-- Row 2: Payment Date & Reference Number -->
                <v-col cols="12" sm="6" class="mt-2">
                  <label class="field-label">Payment Date</label>
                  <v-text-field
                    ref="dateFieldRef"
                    v-model="form.paymentDate"
                    type="date"
                    density="compact"
                    variant="outlined"
                    hide-details="auto"
                    append-inner-icon="mdi-calendar-blank-outline"
                    class="tabular-nums date-field-clean"
                    :disabled="isSubmitting"
                    :rules="rules.paymentDate"
                    :error-messages="fieldErrors.paid_at"
                    @update:model-value="clearFieldError('paid_at')"
                    @click:append-inner="openDatePicker"
                  />
                  <div class="text-caption text-medium-emphasis mt-1">
                    {{
                      isUsingDefaultTodayDate
                        ? 'Uses authoritative server timestamp when left on today.'
                        : 'Custom date will be submitted to the server.'
                    }}
                  </div>
                </v-col>

                <v-col cols="12" sm="6" class="mt-2">
                  <label class="field-label">
                    {{ referenceFieldLabel }}
                    <span v-if="isReferenceRequired" class="text-error">*</span>
                  </label>
                  <v-text-field
                    ref="referenceFieldRef"
                    v-model="form.referenceNumber"
                    :placeholder="referenceFieldPlaceholder"
                    density="compact"
                    variant="outlined"
                    hide-details="auto"
                    validate-on="input"
                    :disabled="isSubmitting"
                    :rules="rules.referenceNumber"
                    :error-messages="fieldErrors.reference_number"
                    @update:model-value="clearFieldError('reference_number')"
                  />
                </v-col>

                <!-- Row 3: Notes / Remarks -->
                <v-col cols="12" class="mt-2">
                  <label class="field-label">Notes / Remarks (Optional)</label>
                  <v-text-field
                    v-model="form.notes"
                    placeholder="Optional notes for this payment"
                    density="compact"
                    variant="outlined"
                    hide-details="auto"
                    :disabled="isSubmitting"
                    :error-messages="fieldErrors.notes"
                    @update:model-value="clearFieldError('notes')"
                  />
                </v-col>
              </v-row>
            </v-col>

            <!-- RIGHT COLUMN: Authoritative Reservation Balance & Preview + Actions -->
            <v-col
              cols="12"
              md="5"
              class="pl-md-4 right-column-divider mt-4 mt-md-0 d-flex"
            >
              <div class="payment-summary-card pa-4 rounded-lg tabular-nums w-100 d-flex flex-column justify-space-between">
                <div>
                  <div class="text-caption font-weight-semibold text-uppercase text-medium-emphasis mb-3">
                    Payment Summary
                  </div>

                  <v-progress-linear
                    v-if="isLoadingBalance"
                    indeterminate
                    color="secondary"
                    height="2"
                    class="mb-3 rounded"
                  />

                  <div class="d-flex align-center justify-space-between text-body-2 mb-2">
                    <span class="text-medium-emphasis">Reservation Total</span>
                    <span class="font-weight-semibold ml-2 text-no-wrap">
                      {{ hasAuthoritativeBalance ? formatPaymentCurrency(reservationSummary.total_amount) : '—' }}
                    </span>
                  </div>

                  <div class="d-flex align-center justify-space-between text-body-2 mb-2">
                    <span class="text-medium-emphasis">Net Paid to Date</span>
                    <span class="font-weight-semibold ml-2 text-no-wrap">
                      {{ hasAuthoritativeBalance ? formatPaymentCurrency(reservationSummary.net_paid) : '—' }}
                    </span>
                  </div>

                  <div class="d-flex align-center justify-space-between text-body-2 mb-2">
                    <span class="text-medium-emphasis">Current Balance</span>
                    <span class="font-weight-semibold ml-2 text-no-wrap">
                      {{ hasAuthoritativeBalance ? formatPaymentCurrency(authoritativeOutstandingBalance) : '—' }}
                    </span>
                  </div>

                  <div class="d-flex align-center justify-space-between text-body-2 mb-3">
                    <span class="text-medium-emphasis">Payment Entered</span>
                    <span class="font-weight-semibold ml-2 text-no-wrap">
                      {{ hasAuthoritativeBalance ? formatPaymentCurrency(previewAmountPaid) : '—' }}
                    </span>
                  </div>

                  <div class="d-flex align-center justify-space-between pt-3 summary-total-row">
                    <span class="text-body-2 font-weight-semibold">
                      Est. Balance After
                    </span>
                    <span class="text-subtitle-1 font-weight-bold px-3 py-1 rounded summary-balance-pill ml-2 text-no-wrap">
                      {{ hasAuthoritativeBalance ? formatPaymentCurrency(estimatedBalanceAfter) : '—' }}
                    </span>
                  </div>
                </div>

                <!-- Card Footer Actions -->
                <div class="d-flex align-center justify-end ga-2 mt-5 pt-3 summary-actions-row">
                  <v-btn
                    variant="text"
                    height="38"
                    class="text-none font-weight-semibold px-4"
                    :disabled="isSubmitting"
                    @click="closeDialog"
                  >
                    Cancel
                  </v-btn>

                  <v-btn
                    type="submit"
                    form="record-payment-api-form"
                    class="btn-gold px-5"
                    height="38"
                    prepend-icon="mdi-check"
                    :loading="isSubmitting"
                    :disabled="isSubmitDisabled"
                  >
                    Record Payment
                  </v-btn>
                </div>
              </div>
            </v-col>
          </v-row>
        </v-form>
      </div>
    </v-card>
  </v-dialog>
</template>

<script setup>
import { ref, computed, watch, nextTick, onBeforeUnmount } from 'vue'
import StatusChip from '@/components/common/StatusChip.vue'
import {
  usePaymentsApi,
  PAYMENT_METHOD_OPTIONS,
  formatPaymentCurrency,
  isReferenceRequiredForMethod,
} from '@/composables/usePaymentsApi'
import { getTodayManilaIsoDate } from '@/composables/useFrontDeskApi'
import { listReservations, getReservation } from '@/services/reservationsService'
import { parseApiError } from '@/services/errorUtils'

const props = defineProps({
  modelValue: {
    type: Boolean,
    default: false,
  },
  preselectedReservationId: {
    type: [Number, String],
    default: null,
  },
})

const emit = defineEmits(['update:modelValue', 'recorded'])

const { fetchReservationPayments, recordPayment } = usePaymentsApi()

const formRef = ref(null)
const dateFieldRef = ref(null)
const referenceFieldRef = ref(null)

const isSubmitting = ref(false)
const submitError = ref('')
const fieldErrors = ref({})

const reservationOptions = ref([])
const reservationSearch = ref('')
const isLoadingReservations = ref(false)
const reservationLoadError = ref('')

const reservationSummary = ref(null)
const isLoadingBalance = ref(false)
const balanceError = ref('')

const defaultTodayDate = ref(getTodayManilaIsoDate())

const form = ref({
  reservationId: null,
  amount: '',
  method: 'card',
  paymentDate: defaultTodayDate.value,
  referenceNumber: '',
  notes: '',
})

let searchDebounceTimer = null
let latestOptionsRequestId = 0
let latestBalanceRequestId = 0
let isInitializingDialog = false

function roundCurrency(value) {
  const num = Number(value)
  if (!Number.isFinite(num)) return 0
  return Math.round(num * 100) / 100
}

function parseStrictAmount(value) {
  if (value === null || value === undefined || value === '') return NaN
  const normalized = String(value).trim()
  if (!/^\d+(\.\d{1,2})?$/.test(normalized)) return NaN
  return roundCurrency(Number(normalized))
}

function formatReservationOption(reservation) {
  const guestName = reservation?.primary_guest?.full_name || 'Guest'
  const checkIn = reservation?.check_in_date ? String(reservation.check_in_date).slice(0, 10) : ''
  const checkOut = reservation?.check_out_date ? String(reservation.check_out_date).slice(0, 10) : ''
  const staySubtitle = checkIn && checkOut ? `${checkIn} → ${checkOut}` : ''

  return {
    ...reservation,
    searchLabel: `${reservation.reservation_code} — ${guestName}`,
    staySubtitle,
  }
}

const reservationItems = computed(() => reservationOptions.value.map(formatReservationOption))

const selectedReservation = computed(() => {
  if (!form.value.reservationId) return null
  return reservationOptions.value.find((r) => Number(r.id) === Number(form.value.reservationId)) || null
})

const selectedGuestName = computed(() => {
  if (selectedReservation.value?.primary_guest?.full_name) {
    return selectedReservation.value.primary_guest.full_name
  }
  return ''
})

const hasAuthoritativeBalance = computed(
  () =>
    Boolean(form.value.reservationId) &&
    !isLoadingBalance.value &&
    reservationSummary.value !== null &&
    typeof reservationSummary.value.outstanding_balance === 'number'
)

const authoritativeOutstandingBalance = computed(() =>
  hasAuthoritativeBalance.value ? roundCurrency(reservationSummary.value.outstanding_balance) : 0
)

const isSelectedReservationCancelled = computed(
  () => selectedReservation.value?.status === 'cancelled'
)

const canEnterPaymentAmount = computed(
  () =>
    hasAuthoritativeBalance.value &&
    !isSelectedReservationCancelled.value &&
    authoritativeOutstandingBalance.value > 0
)

const parsedEnteredAmount = computed(() => parseStrictAmount(form.value.amount))

const isAmountValid = computed(() => {
  if (!canEnterPaymentAmount.value) return false
  const val = parsedEnteredAmount.value
  return Number.isFinite(val) && val > 0 && val <= authoritativeOutstandingBalance.value
})

const previewAmountPaid = computed(() => {
  if (!hasAuthoritativeBalance.value) return 0
  const val = parsedEnteredAmount.value
  return Number.isFinite(val) && val > 0 ? val : 0
})

const estimatedBalanceAfter = computed(() =>
  roundCurrency(Math.max(0, authoritativeOutstandingBalance.value - previewAmountPaid.value))
)

const isFullBalanceActive = computed(
  () =>
    canEnterPaymentAmount.value &&
    Number.isFinite(parsedEnteredAmount.value) &&
    Math.abs(parsedEnteredAmount.value - authoritativeOutstandingBalance.value) < 0.005
)

const isHalfDepositActive = computed(
  () =>
    canEnterPaymentAmount.value &&
    Number.isFinite(parsedEnteredAmount.value) &&
    Math.abs(parsedEnteredAmount.value - roundCurrency(authoritativeOutstandingBalance.value / 2)) < 0.005
)

const isReferenceRequired = computed(() => isReferenceRequiredForMethod(form.value.method))

const referenceFieldLabel = computed(() =>
  isReferenceRequired.value ? 'Reference Number' : 'Receipt / OR Number (Optional)'
)

const referenceFieldPlaceholder = computed(() =>
  isReferenceRequired.value ? 'Enter reference number' : 'Optional'
)

const isUsingDefaultTodayDate = computed(
  () => !form.value.paymentDate || form.value.paymentDate === defaultTodayDate.value
)

const isSubmitDisabled = computed(() => {
  if (isSubmitting.value || isLoadingBalance.value) return true
  if (!form.value.reservationId || !canEnterPaymentAmount.value) return true
  if (!isAmountValid.value) return true
  if (!form.value.method || !form.value.paymentDate) return true
  if (isReferenceRequired.value && !(form.value.referenceNumber || '').trim()) return true
  return false
})

const validMethodValues = PAYMENT_METHOD_OPTIONS.map((opt) => opt.value)

const rules = {
  reservationId: [(v) => !!v || 'Please select a reservation'],
  amount: [
    (v) => (v !== '' && v !== null && v !== undefined) || 'Payment amount is required',
    (v) => {
      const normalized = String(v ?? '').trim()
      if (!/^\d+(\.\d{1,2})?$/.test(normalized)) {
        return 'Enter a valid positive amount with at most 2 decimal places'
      }
      const parsed = Number(normalized)
      return (Number.isFinite(parsed) && parsed > 0) || 'Amount must be greater than zero'
    },
    (v) => {
      if (!hasAuthoritativeBalance.value) return true
      const parsed = parseStrictAmount(v)
      return (
        !Number.isFinite(parsed) ||
        parsed <= authoritativeOutstandingBalance.value ||
        `Amount exceeds the outstanding balance of ${formatPaymentCurrency(authoritativeOutstandingBalance.value)}`
      )
    },
  ],
  method: [(v) => !!v || 'Payment method is required'],
  paymentDate: [(v) => !!v || 'Payment date is required'],
  referenceNumber: [
    (v) =>
      !isReferenceRequired.value ||
      !!(v && String(v).trim()) ||
      'Reference number is required for Card and Online payments',
  ],
}

function clearFieldError(field) {
  if (fieldErrors.value[field]) {
    const next = { ...fieldErrors.value }
    delete next[field]
    fieldErrors.value = next
  }
}

function clearSearchTimer() {
  if (searchDebounceTimer !== null) {
    clearTimeout(searchDebounceTimer)
    searchDebounceTimer = null
  }
}

function openDatePicker() {
  const input = dateFieldRef.value?.$el?.querySelector('input')
  if (!input) return
  if (typeof input.showPicker === 'function') {
    input.showPicker()
  } else {
    input.focus()
    input.click()
  }
}

function applyQuickFill(type) {
  if (!canEnterPaymentAmount.value) return
  const targetAmount =
    type === 'half'
      ? roundCurrency(authoritativeOutstandingBalance.value / 2)
      : authoritativeOutstandingBalance.value
  form.value.amount = targetAmount.toFixed(2)
  clearFieldError('amount')
}

function formatAmountOnBlur() {
  if (!isAmountValid.value) return
  form.value.amount = parsedEnteredAmount.value.toFixed(2)
}

async function loadReservationOptions(searchText = '', ensureId = null) {
  const requestId = ++latestOptionsRequestId
  isLoadingReservations.value = true
  reservationLoadError.value = ''

  try {
    const trimmed = String(searchText ?? '').trim()
    const response = await listReservations({
      per_page: 50,
      page: 1,
      ...(trimmed ? { search: trimmed } : {}),
    })
    if (requestId !== latestOptionsRequestId) return

    const rows = Array.isArray(response?.data) ? response.data : []
    const candidates = rows.filter(
      (r) => r && r.status !== 'cancelled' && r.payment_status !== 'paid'
    )

    // Preserve currently selected or preselected reservation in the list even if search changes
    const preservedId = ensureId ?? form.value.reservationId
    const preserved =
      preservedId !== null && preservedId !== undefined
        ? reservationOptions.value.find((r) => Number(r.id) === Number(preservedId)) ||
          rows.find((r) => Number(r.id) === Number(preservedId))
        : null

    if (preserved && !candidates.some((r) => Number(r.id) === Number(preserved.id))) {
      candidates.unshift(preserved)
    }

    reservationOptions.value = candidates

    // If an explicit preselected ID was requested and still not present, fetch it directly
    if (
      ensureId !== null &&
      ensureId !== undefined &&
      !reservationOptions.value.some((r) => Number(r.id) === Number(ensureId))
    ) {
      try {
        const detailResp = await getReservation(ensureId)
        if (requestId !== latestOptionsRequestId) return
        if (detailResp?.data) {
          reservationOptions.value = [detailResp.data, ...reservationOptions.value]
        }
      } catch {
        // Ignore single-record lookup fallback error; user can still search manually
      }
    }
  } catch (error) {
    if (requestId !== latestOptionsRequestId) return
    const parsed = parseApiError(error, 'Unable to load reservations for payment.')
    reservationLoadError.value = parsed.message
  } finally {
    if (requestId === latestOptionsRequestId) {
      isLoadingReservations.value = false
    }
  }
}

async function loadSelectedReservationBalance(reservationId) {
  const requestId = ++latestBalanceRequestId
  reservationSummary.value = null
  balanceError.value = ''

  if (!reservationId) {
    isLoadingBalance.value = false
    return
  }

  isLoadingBalance.value = true
  try {
    const result = await fetchReservationPayments(reservationId)
    if (requestId !== latestBalanceRequestId || result === null) return

    if (!result.summary || typeof result.summary.outstanding_balance !== 'number') {
      balanceError.value = 'Unable to retrieve authoritative balance from the server.'
      return
    }

    reservationSummary.value = result.summary
    const balance = roundCurrency(result.summary.outstanding_balance)
    form.value.amount = !isSelectedReservationCancelled.value && balance > 0 ? balance.toFixed(2) : ''

    const preferredMethod = selectedReservation.value?.preferred_payment_method
    if (preferredMethod && validMethodValues.includes(preferredMethod)) {
      form.value.method = preferredMethod
    }

    await nextTick()
    formRef.value?.resetValidation()
  } catch (error) {
    if (requestId !== latestBalanceRequestId) return
    const parsed = parseApiError(error, 'Unable to load reservation payment balance.')
    balanceError.value = parsed.message
  } finally {
    if (requestId === latestBalanceRequestId) {
      isLoadingBalance.value = false
    }
  }
}

watch(
  () => props.modelValue,
  async (isOpen) => {
    clearSearchTimer()
    if (!isOpen) return

    defaultTodayDate.value = getTodayManilaIsoDate()
    submitError.value = ''
    fieldErrors.value = {}
    reservationLoadError.value = ''
    balanceError.value = ''
    reservationSummary.value = null
    isSubmitting.value = false

    const preselectedId =
      props.preselectedReservationId !== null &&
      props.preselectedReservationId !== undefined &&
      props.preselectedReservationId !== ''
        ? Number(props.preselectedReservationId)
        : null

    isInitializingDialog = true
    reservationSearch.value = ''
    form.value = {
      reservationId: Number.isInteger(preselectedId) && preselectedId > 0 ? preselectedId : null,
      amount: '',
      method: 'card',
      paymentDate: defaultTodayDate.value,
      referenceNumber: '',
      notes: '',
    }
    isInitializingDialog = false

    await nextTick()
    formRef.value?.resetValidation()

    await loadReservationOptions('', form.value.reservationId)
    if (form.value.reservationId) {
      await loadSelectedReservationBalance(form.value.reservationId)
    }
  }
)

watch(
  () => form.value.reservationId,
  async (newId, oldId) => {
    if (isInitializingDialog || !props.modelValue || newId === oldId) return
    submitError.value = ''
    fieldErrors.value = {}
    form.value.amount = ''

    if (!newId) {
      latestBalanceRequestId++
      reservationSummary.value = null
      balanceError.value = ''
      isLoadingBalance.value = false
      await nextTick()
      formRef.value?.resetValidation()
      return
    }

    await loadSelectedReservationBalance(newId)
  },
  { flush: 'sync' }
)

watch(
  reservationSearch,
  (newVal) => {
    if (isInitializingDialog || !props.modelValue) return
    // Skip redundant searches when autocomplete reflects the selected item label
    if (selectedReservation.value) {
      const selectedLabel = formatReservationOption(selectedReservation.value).searchLabel
      if (newVal === selectedLabel) return
    }

    clearSearchTimer()
    searchDebounceTimer = setTimeout(() => {
      searchDebounceTimer = null
      loadReservationOptions(newVal)
    }, 300)
  },
  { flush: 'sync' }
)

watch(
  () => form.value.method,
  async () => {
    clearFieldError('reference_number')
    await nextTick()
    if (!isReferenceRequired.value) {
      referenceFieldRef.value?.resetValidation()
    }
  }
)

onBeforeUnmount(() => {
  clearSearchTimer()
})

function handleDialogModelUpdate(val) {
  if (!val && isSubmitting.value) return
  emit('update:modelValue', val)
}

function closeDialog() {
  if (isSubmitting.value) return
  emit('update:modelValue', false)
}

async function handleSubmit() {
  if (isSubmitting.value || isSubmitDisabled.value || !formRef.value) return
  submitError.value = ''
  fieldErrors.value = {}

  const { valid } = await formRef.value.validate()
  if (!valid) return

  isSubmitting.value = true
  try {
    const payload = {
      amount: parsedEnteredAmount.value,
      method: form.value.method,
      reference_number: form.value.referenceNumber,
      notes: form.value.notes,
    }

    // Omit paid_at when left on today's default date so backend uses its authoritative timestamp
    if (form.value.paymentDate && form.value.paymentDate !== defaultTodayDate.value) {
      payload.paid_at = form.value.paymentDate
    }

    const response = await recordPayment(form.value.reservationId, payload)
    emit('recorded', response)
    emit('update:modelValue', false)
  } catch (error) {
    const parsed = parseApiError(error, 'Unable to record payment. Please review your entries.')
    submitError.value = parsed.message
    fieldErrors.value = parsed.firstFieldErrors
  } finally {
    isSubmitting.value = false
  }
}
</script>

<style scoped>
.payment-modal-card {
  display: flex;
  flex-direction: column;
  max-height: 92vh;
  overflow: hidden !important;
}

.payment-modal-body {
  flex: 1 1 auto;
  min-height: 0;
  overflow-y: auto;
  scrollbar-width: none;
  -ms-overflow-style: none;
}

.payment-modal-body::-webkit-scrollbar {
  display: none;
  width: 0;
  height: 0;
}

.section-heading {
  font-size: 0.9rem;
  font-weight: 600;
  letter-spacing: -0.005em;
}

.field-label {
  display: block;
  font-size: 0.78rem;
  font-weight: 500;
  opacity: 0.8;
  margin-bottom: 4px;
}

.field-label-row {
  min-height: 22px;
  margin-bottom: 4px;
}

.readonly-value-box {
  min-height: 40px;
  background-color: rgba(20, 34, 71, 0.03);
  border: 1px solid rgba(148, 163, 184, 0.24);
}

.v-theme--resotelDark .readonly-value-box {
  background-color: rgba(255, 255, 255, 0.03);
  border-color: rgba(255, 255, 255, 0.14);
}

.date-field-clean :deep(input[type='date']::-webkit-calendar-picker-indicator) {
  display: none;
  -webkit-appearance: none;
}

.quick-fill-pill {
  height: 22px !important;
  padding: 0 8px !important;
  font-size: 0.7rem !important;
  border-radius: 999px !important;
}

@media (min-width: 960px) {
  .right-column-divider {
    border-left: 1px solid rgba(148, 163, 184, 0.16);
  }

  .v-theme--resotelDark .right-column-divider {
    border-left: 1px solid rgba(255, 255, 255, 0.08);
  }
}

.payment-summary-card {
  background-color: rgba(20, 34, 71, 0.035);
  border: 1px solid rgba(148, 163, 184, 0.18);
}

.v-theme--resotelDark .payment-summary-card {
  background-color: rgba(255, 255, 255, 0.035);
  border-color: rgba(255, 255, 255, 0.08);
}

.summary-total-row {
  border-top: 1px dashed rgba(148, 163, 184, 0.22);
}

.summary-balance-pill {
  background-color: rgba(239, 191, 4, 0.14);
  border: 1px solid rgba(239, 191, 4, 0.5);
  color: #142247;
}

.v-theme--resotelDark .summary-balance-pill {
  background-color: rgba(239, 191, 4, 0.16);
  border-color: rgba(239, 191, 4, 0.45);
  color: #EFBF04;
}

.summary-actions-row {
  border-top: 1px solid rgba(148, 163, 184, 0.14);
}

.v-theme--resotelDark .summary-actions-row {
  border-top-color: rgba(255, 255, 255, 0.08);
}
</style>
