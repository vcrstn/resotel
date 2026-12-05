<template>
  <v-dialog
    :model-value="modelValue"
    max-width="920"
    persistent
    @update:model-value="$emit('update:modelValue', $event)"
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
          @click="closeDialog"
        />
      </div>

      <v-divider class="flex-shrink-0" />

      <!-- Modal Body -->
      <div class="payment-modal-body px-5 py-4">
        <v-form
          id="record-payment-form"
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

          <!-- SECTION 1: Reservation Information (6-3-3 Desktop Row) -->
          <div class="mb-2">
            <span class="section-heading">Reservation Information</span>
          </div>

          <v-row dense class="mb-1">
            <v-col cols="12" md="6">
              <label class="field-label">Reservation</label>
              <v-autocomplete
                v-model="form.reservationId"
                :items="eligibleReservations"
                item-title="searchLabel"
                item-value="id"
                placeholder="Select reservation"
                no-data-text="No reservations with outstanding balance"
                density="compact"
                variant="outlined"
                hide-details="auto"
                clearable
                :rules="rules.reservationId"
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
                  >
                    <template #append>
                      <span class="text-caption font-weight-semibold text-medium-emphasis tabular-nums ml-3">
                        {{ formatPesoCompact(item.raw.outstandingBalance) }}
                      </span>
                    </template>
                  </v-list-item>
                </template>
              </v-autocomplete>
            </v-col>

            <v-col cols="12" sm="6" md="3">
              <label class="field-label">Guest</label>
              <div
                class="readonly-value-box px-3 rounded d-flex align-center"
                :title="selectedReservation ? selectedReservation.primaryGuestName : ''"
              >
                <span class="text-body-2 font-weight-semibold text-truncate">
                  {{ selectedReservation ? selectedReservation.primaryGuestName : '—' }}
                </span>
              </div>
            </v-col>

            <v-col cols="12" sm="6" md="3">
              <label class="field-label">Outstanding Balance</label>
              <div class="readonly-value-box px-3 rounded d-flex align-center">
                <span class="text-body-2 font-weight-bold tabular-nums">
                  {{ selectedReservation ? formatPesoExact(outstandingBalanceBefore) : '—' }}
                </span>
              </div>
            </v-col>
          </v-row>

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
                        :disabled="!selectedReservation"
                        @click="applyQuickFill('full')"
                      >
                        Full
                      </v-btn>
                      <v-btn
                        size="x-small"
                        variant="tonal"
                        :color="isHalfDepositActive ? 'secondary' : undefined"
                        class="quick-fill-pill text-none font-weight-semibold"
                        :disabled="!selectedReservation"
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
                    :disabled="!selectedReservation"
                    :rules="rules.amount"
                    @blur="formatAmountOnBlur"
                  />
                </v-col>

                <v-col cols="12" sm="6">
                  <div class="d-flex align-center field-label-row">
                    <label class="field-label mb-0">Payment Method</label>
                  </div>
                  <v-select
                    v-model="form.method"
                    :items="PAYMENT_METHODS"
                    placeholder="Select method"
                    density="compact"
                    variant="outlined"
                    hide-details="auto"
                    :rules="rules.method"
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
                    :rules="rules.paymentDate"
                    @click:append-inner="openDatePicker"
                  />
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
                    :rules="rules.referenceNumber"
                  />
                </v-col>

                <!-- Row 3: Notes / Remarks -->
                <v-col cols="12" class="mt-2">
                  <label class="field-label">Notes / Remarks (Optional)</label>
                  <v-text-field
                    v-model="form.notes"
                    placeholder="Optional"
                    density="compact"
                    variant="outlined"
                    hide-details="auto"
                  />
                </v-col>
              </v-row>
            </v-col>

            <!-- RIGHT COLUMN: Payment Summary + Card Actions -->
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

                  <div class="d-flex align-center justify-space-between text-body-2 mb-2">
                    <span class="text-medium-emphasis">Previous Balance</span>
                    <span class="font-weight-semibold ml-2 text-no-wrap">
                      {{ formatPesoExact(outstandingBalanceBefore) }}
                    </span>
                  </div>

                  <div class="d-flex align-center justify-space-between text-body-2 mb-3">
                    <span class="text-medium-emphasis">Amount Paid</span>
                    <span class="font-weight-semibold ml-2 text-no-wrap">
                      {{ formatPesoExact(previewAmountPaid) }}
                    </span>
                  </div>

                  <div class="d-flex align-center justify-space-between pt-3 summary-total-row">
                    <span class="text-body-2 font-weight-semibold">
                      Remaining Balance
                    </span>
                    <span class="text-subtitle-1 font-weight-bold px-3 py-1 rounded summary-balance-pill ml-2 text-no-wrap">
                      {{ formatPesoExact(remainingBalanceAfter) }}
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
                    form="record-payment-form"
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
import { ref, computed, watch, nextTick } from 'vue'
import {
  usePaymentsManagement,
  PAYMENT_METHODS,
  REFERENCE_REQUIRED_METHODS,
  roundCurrency,
  formatPesoExact,
  formatPesoCompact,
  getTodayIsoDate,
} from '@/composables/usePaymentsManagement'

const props = defineProps({
  modelValue: {
    type: Boolean,
    default: false,
  },
  preselectedReservationId: {
    type: String,
    default: '',
  },
})

const emit = defineEmits(['update:modelValue', 'recorded'])

const { eligibleReservations, recordPayment } = usePaymentsManagement()

const formRef = ref(null)
const dateFieldRef = ref(null)
const referenceFieldRef = ref(null)
const isSubmitting = ref(false)
const submitError = ref('')

const form = ref({
  reservationId: null,
  amount: '',
  method: 'Card',
  paymentDate: getTodayIsoDate(),
  referenceNumber: '',
  notes: '',
})

function parseStrictAmount(value) {
  if (value === null || value === undefined || value === '') return NaN
  const normalized = String(value).trim()
  if (!/^-?\d+(\.\d+)?$/.test(normalized)) return NaN
  return roundCurrency(Number(normalized))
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

const selectedReservation = computed(() =>
  eligibleReservations.value.find((r) => r.id === form.value.reservationId) || null
)

const outstandingBalanceBefore = computed(() =>
  selectedReservation.value ? roundCurrency(selectedReservation.value.outstandingBalance) : 0
)

const parsedEnteredAmount = computed(() => parseStrictAmount(form.value.amount))

const isAmountValid = computed(() => {
  if (!selectedReservation.value) return false
  const val = parsedEnteredAmount.value
  return Number.isFinite(val) && val > 0 && val <= outstandingBalanceBefore.value
})

const previewAmountPaid = computed(() => {
  if (!selectedReservation.value) return 0
  const val = parsedEnteredAmount.value
  return Number.isFinite(val) && val > 0 ? val : 0
})

const remainingBalanceAfter = computed(() =>
  roundCurrency(Math.max(0, outstandingBalanceBefore.value - previewAmountPaid.value))
)

const isFullBalanceActive = computed(
  () =>
    !!selectedReservation.value &&
    Number.isFinite(parsedEnteredAmount.value) &&
    Math.abs(parsedEnteredAmount.value - outstandingBalanceBefore.value) < 0.005
)

const isHalfDepositActive = computed(
  () =>
    !!selectedReservation.value &&
    Number.isFinite(parsedEnteredAmount.value) &&
    Math.abs(parsedEnteredAmount.value - roundCurrency(outstandingBalanceBefore.value / 2)) < 0.005
)

const isReferenceRequired = computed(() =>
  REFERENCE_REQUIRED_METHODS.includes(form.value.method)
)

const referenceFieldLabel = computed(() =>
  isReferenceRequired.value ? 'Reference Number' : 'Receipt / OR Number (Optional)'
)

const referenceFieldPlaceholder = computed(() =>
  isReferenceRequired.value ? 'Enter reference number' : 'Optional'
)

const isSubmitDisabled = computed(() => {
  if (isSubmitting.value || eligibleReservations.value.length === 0) return true
  if (!selectedReservation.value) return true
  if (!isAmountValid.value) return true
  if (!form.value.method || !form.value.paymentDate) return true
  if (isReferenceRequired.value && !(form.value.referenceNumber || '').trim()) return true
  return false
})

const rules = {
  reservationId: [(v) => !!v || 'Please select a reservation'],
  amount: [
    (v) => (v !== '' && v !== null && v !== undefined) || 'Payment amount is required',
    (v) => {
      const parsed = parseStrictAmount(v)
      return (Number.isFinite(parsed) && parsed > 0) || 'Amount must be greater than zero'
    },
    (v) => {
      if (!selectedReservation.value) return true
      const parsed = parseStrictAmount(v)
      return (
        !Number.isFinite(parsed) ||
        parsed <= outstandingBalanceBefore.value ||
        `Amount exceeds the outstanding balance of ${formatPesoExact(outstandingBalanceBefore.value)}`
      )
    },
  ],
  method: [(v) => !!v || 'Payment method is required'],
  paymentDate: [(v) => !!v || 'Payment date is required'],
  referenceNumber: [
    (v) =>
      !isReferenceRequired.value ||
      !!(v && String(v).trim()) ||
      `Reference number is required for ${form.value.method} payments`,
  ],
}

function applyQuickFill(type) {
  if (!selectedReservation.value) return
  const targetAmount =
    type === 'half'
      ? roundCurrency(outstandingBalanceBefore.value / 2)
      : outstandingBalanceBefore.value
  form.value.amount = targetAmount.toFixed(2)
}

function formatAmountOnBlur() {
  if (!isAmountValid.value) return
  form.value.amount = parsedEnteredAmount.value.toFixed(2)
}

watch(
  () => props.modelValue,
  async (isOpen) => {
    if (!isOpen) return

    submitError.value = ''
    isSubmitting.value = false

    const initialRes = props.preselectedReservationId
      ? eligibleReservations.value.find((r) => r.id === props.preselectedReservationId)
      : null

    form.value = {
      reservationId: initialRes ? initialRes.id : null,
      amount: initialRes ? roundCurrency(initialRes.outstandingBalance).toFixed(2) : '',
      method:
        initialRes?.paymentMethod && PAYMENT_METHODS.includes(initialRes.paymentMethod)
          ? initialRes.paymentMethod
          : 'Card',
      paymentDate: getTodayIsoDate(),
      referenceNumber: '',
      notes: '',
    }

    await nextTick()
    formRef.value?.resetValidation()
  }
)

watch(
  () => form.value.reservationId,
  async (newId, oldId) => {
    if (newId === oldId) return
    submitError.value = ''

    const found = eligibleReservations.value.find((r) => r.id === newId)
    if (found) {
      form.value.amount = roundCurrency(found.outstandingBalance).toFixed(2)
      if (found.paymentMethod && PAYMENT_METHODS.includes(found.paymentMethod)) {
        form.value.method = found.paymentMethod
      }
    } else {
      form.value.amount = ''
    }

    await nextTick()
    formRef.value?.resetValidation()
  }
)

watch(
  () => form.value.method,
  async () => {
    await nextTick()
    if (!isReferenceRequired.value) {
      referenceFieldRef.value?.resetValidation()
    }
  }
)

function closeDialog() {
  if (isSubmitting.value) return
  emit('update:modelValue', false)
}

async function handleSubmit() {
  if (isSubmitting.value || isSubmitDisabled.value || !formRef.value) return
  submitError.value = ''

  const { valid } = await formRef.value.validate()
  if (!valid) return

  isSubmitting.value = true
  try {
    const result = recordPayment({
      reservationId: form.value.reservationId,
      amount: form.value.amount,
      method: form.value.method,
      paymentDate: form.value.paymentDate,
      referenceNumber: form.value.referenceNumber,
      notes: form.value.notes,
    })
    emit('recorded', result)
    emit('update:modelValue', false)
  } catch (err) {
    submitError.value = err?.message || 'Unable to record payment. Please check your entries.'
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
