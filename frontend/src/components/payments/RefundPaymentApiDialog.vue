<template>
  <v-dialog
    :model-value="modelValue"
    max-width="580"
    persistent
    @update:model-value="handleDialogModelUpdate"
  >
    <v-card v-if="activePayment" class="resotel-card refund-modal-card">
      <!-- Header -->
      <div class="d-flex align-center justify-space-between px-5 py-3 flex-shrink-0">
        <div>
          <h3 class="text-subtitle-1 font-weight-bold mb-0">
            Issue Refund
          </h3>
          <div class="text-caption text-medium-emphasis tabular-nums">
            {{ activePayment.payment_code }} · {{ activePayment.reservation?.reservation_code || `#${activePayment.reservation_id}` }}
          </div>
        </div>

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

      <div class="px-5 py-4 refund-modal-body">
        <v-progress-linear
          v-if="isLoadingDetails"
          indeterminate
          color="secondary"
          height="2"
          class="mb-3 rounded"
        />

        <v-alert
          v-if="loadError"
          type="error"
          variant="tonal"
          density="compact"
          class="mb-3 text-caption"
        >
          <div class="d-flex align-center justify-space-between ga-2">
            <span>{{ loadError }}</span>
            <v-btn
              size="x-small"
              variant="text"
              color="error"
              class="text-none"
              @click="loadFreshPayment"
            >
              Retry
            </v-btn>
          </div>
        </v-alert>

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

        <!-- Authoritative Payment Context -->
        <div class="context-box pa-3 rounded-lg mb-4 tabular-nums text-body-2">
          <div class="d-flex justify-space-between py-1 ga-2">
            <span class="text-medium-emphasis">Original Payment</span>
            <span class="font-weight-semibold">
              {{ formatPaymentCurrency(activePayment.amount) }}
              ({{ activePayment.method_label || activePayment.method }})
            </span>
          </div>
          <div class="d-flex justify-space-between py-1 ga-2">
            <span class="text-medium-emphasis">Guest</span>
            <span class="font-weight-medium">
              {{ activePayment.guest?.full_name || '—' }}
            </span>
          </div>
          <div class="d-flex justify-space-between pt-2 mt-1 context-subdivider ga-2">
            <span class="font-weight-semibold">Remaining Refundable Balance</span>
            <span class="font-weight-bold text-subtitle-2">
              <template v-if="isLoadingDetails">Checking...</template>
              <template v-else-if="hasRefundableAmount">
                {{ formatPaymentCurrency(remainingRefundableAmount) }}
              </template>
              <template v-else>—</template>
            </span>
          </div>
        </div>

        <v-alert
          v-if="hasRefundableAmount && remainingRefundableAmount <= 0"
          type="info"
          variant="tonal"
          density="compact"
          class="mb-3 text-caption"
        >
          This payment has no remaining refundable balance.
        </v-alert>

        <v-form
          id="refund-payment-api-form"
          ref="formRef"
          @submit.prevent="handleSubmit"
        >
          <v-row dense>
            <v-col cols="12" sm="6">
              <div class="d-flex align-center justify-space-between mb-1">
                <label class="field-label mb-0">
                  Refund Amount <span class="text-error">*</span>
                </label>
                <v-btn
                  size="x-small"
                  variant="tonal"
                  color="secondary"
                  class="quick-fill-pill text-none font-weight-semibold"
                  :disabled="!canSubmitRefund || isSubmitting"
                  @click="fillMaxRefundable"
                >
                  Max
                </v-btn>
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
                :disabled="!canSubmitRefund || isSubmitting"
                :rules="rules.amount"
                :error-messages="fieldErrors.amount"
                @update:model-value="clearFieldError('amount')"
                @blur="formatAmountOnBlur"
              />
            </v-col>

            <v-col cols="12" sm="6">
              <label class="field-label">Refund Method (Optional)</label>
              <v-select
                v-model="form.method"
                :items="refundMethodOptions"
                item-title="title"
                item-value="value"
                density="compact"
                variant="outlined"
                hide-details="auto"
                :disabled="!canSubmitRefund || isSubmitting"
                :error-messages="fieldErrors.method"
                @update:model-value="clearFieldError('method')"
              />
            </v-col>

            <v-col cols="12" class="mt-2">
              <label class="field-label">
                {{ referenceFieldLabel }}
                <span v-if="isReferenceRequired" class="text-error">*</span>
              </label>
              <v-text-field
                ref="referenceFieldRef"
                v-model="form.referenceNumber"
                :placeholder="isReferenceRequired ? 'Enter refund reference number' : 'Optional'"
                density="compact"
                variant="outlined"
                hide-details="auto"
                validate-on="input"
                :disabled="!canSubmitRefund || isSubmitting"
                :rules="rules.referenceNumber"
                :error-messages="fieldErrors.reference_number"
                @update:model-value="clearFieldError('reference_number')"
              />
              <div class="text-caption text-medium-emphasis mt-1">
                Effective method: <strong class="text-capitalize">{{ effectiveMethod || '—' }}</strong>
                <span v-if="isReferenceRequired"> — reference number is required.</span>
              </div>
            </v-col>

            <v-col cols="12" class="mt-2">
              <label class="field-label">
                Refund Reason <span class="text-error">*</span>
              </label>
              <v-textarea
                v-model="form.reason"
                rows="2"
                auto-grow
                placeholder="Explain why this refund is being issued..."
                density="compact"
                variant="outlined"
                hide-details="auto"
                counter="255"
                :disabled="!canSubmitRefund || isSubmitting"
                :rules="rules.reason"
                :error-messages="fieldErrors.reason"
                @update:model-value="clearFieldError('reason')"
              />
            </v-col>
          </v-row>
        </v-form>
      </div>

      <v-divider class="flex-shrink-0" />

      <div class="d-flex align-center justify-end ga-2 px-5 py-3 flex-shrink-0">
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
          form="refund-payment-api-form"
          class="btn-gold px-5"
          height="38"
          prepend-icon="mdi-cash-refund"
          :loading="isSubmitting"
          :disabled="isSubmitDisabled"
        >
          Issue Refund
        </v-btn>
      </div>
    </v-card>
  </v-dialog>
</template>

<script setup>
import { ref, computed, watch, nextTick } from 'vue'
import {
  usePaymentsApi,
  PAYMENT_METHOD_OPTIONS,
  formatPaymentCurrency,
  isReferenceRequiredForMethod,
} from '@/composables/usePaymentsApi'
import { parseApiError } from '@/services/errorUtils'

const props = defineProps({
  modelValue: {
    type: Boolean,
    default: false,
  },
  payment: {
    type: Object,
    default: null,
  },
})

const emit = defineEmits(['update:modelValue', 'refunded'])

const { fetchPaymentDetails, refundPayment } = usePaymentsApi()

const formRef = ref(null)
const referenceFieldRef = ref(null)

const loadedPayment = ref(null)
const remainingRefundableAmount = ref(null)
const isLoadingDetails = ref(false)
const loadError = ref('')

const isSubmitting = ref(false)
const submitError = ref('')
const fieldErrors = ref({})

const form = ref({
  amount: '',
  method: '',
  referenceNumber: '',
  reason: '',
})

let latestDetailsRequestId = 0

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

const activePayment = computed(() => loadedPayment.value || props.payment)

const hasRefundableAmount = computed(
  () => !isLoadingDetails.value && remainingRefundableAmount.value !== null
)

const canSubmitRefund = computed(
  () =>
    Boolean(activePayment.value) &&
    activePayment.value.transaction_type === 'payment' &&
    activePayment.value.status === 'completed' &&
    hasRefundableAmount.value &&
    remainingRefundableAmount.value > 0
)

const refundMethodOptions = computed(() => {
  const originalLabel =
    activePayment.value?.method_label || activePayment.value?.method || 'Original'
  return [
    { title: `Same as original (${originalLabel})`, value: '' },
    ...PAYMENT_METHOD_OPTIONS,
  ]
})

const effectiveMethod = computed(
  () => form.value.method || activePayment.value?.method || ''
)

const isReferenceRequired = computed(() =>
  isReferenceRequiredForMethod(effectiveMethod.value)
)

const referenceFieldLabel = computed(() =>
  isReferenceRequired.value ? 'Reference Number' : 'Reference / Receipt Number (Optional)'
)

const parsedAmount = computed(() => parseStrictAmount(form.value.amount))

const isAmountValid = computed(() => {
  if (!canSubmitRefund.value) return false
  const val = parsedAmount.value
  return Number.isFinite(val) && val > 0 && val <= roundCurrency(remainingRefundableAmount.value)
})

const isSubmitDisabled = computed(() => {
  if (isSubmitting.value || isLoadingDetails.value || !canSubmitRefund.value) return true
  if (!isAmountValid.value) return true
  if (!(form.value.reason || '').trim()) return true
  if (isReferenceRequired.value && !(form.value.referenceNumber || '').trim()) return true
  return false
})

const rules = {
  amount: [
    (v) => (v !== '' && v !== null && v !== undefined) || 'Refund amount is required',
    (v) => {
      const normalized = String(v ?? '').trim()
      if (!/^\d+(\.\d{1,2})?$/.test(normalized)) {
        return 'Enter a valid positive amount with at most 2 decimal places'
      }
      const parsed = Number(normalized)
      return (Number.isFinite(parsed) && parsed > 0) || 'Refund amount must be greater than zero'
    },
    (v) => {
      if (!hasRefundableAmount.value) return true
      const parsed = parseStrictAmount(v)
      const max = roundCurrency(remainingRefundableAmount.value)
      return (
        !Number.isFinite(parsed) ||
        parsed <= max ||
        `Refund amount cannot exceed remaining refundable balance (${formatPaymentCurrency(max)})`
      )
    },
  ],
  referenceNumber: [
    (v) =>
      !isReferenceRequired.value ||
      !!(v && String(v).trim()) ||
      'Reference number is required for Card and Online refunds',
  ],
  reason: [
    (v) => !!(v && String(v).trim()) || 'Refund reason is required',
    (v) => String(v || '').trim().length <= 255 || 'Reason must be at most 255 characters',
  ],
}

function clearFieldError(field) {
  if (fieldErrors.value[field]) {
    const next = { ...fieldErrors.value }
    delete next[field]
    fieldErrors.value = next
  }
}

function fillMaxRefundable() {
  if (!canSubmitRefund.value) return
  form.value.amount = roundCurrency(remainingRefundableAmount.value).toFixed(2)
  clearFieldError('amount')
}

function formatAmountOnBlur() {
  if (!isAmountValid.value) return
  form.value.amount = parsedAmount.value.toFixed(2)
}

async function loadFreshPayment() {
  const paymentId = props.payment?.id
  if (!paymentId) return

  const requestId = ++latestDetailsRequestId
  isLoadingDetails.value = true
  loadError.value = ''

  try {
    const result = await fetchPaymentDetails(paymentId)
    if (requestId !== latestDetailsRequestId || result === null) return

    loadedPayment.value = result.payment || props.payment
    remainingRefundableAmount.value = result.remaining_refundable_amount

    if (
      result.remaining_refundable_amount !== null &&
      result.remaining_refundable_amount > 0 &&
      !form.value.amount
    ) {
      form.value.amount = roundCurrency(result.remaining_refundable_amount).toFixed(2)
    }

    await nextTick()
    formRef.value?.resetValidation()
  } catch (error) {
    if (requestId !== latestDetailsRequestId) return
    const parsed = parseApiError(error, 'Unable to verify remaining refundable balance.')
    loadError.value = parsed.message
  } finally {
    if (requestId === latestDetailsRequestId) {
      isLoadingDetails.value = false
    }
  }
}

watch(
  [() => props.modelValue, () => props.payment?.id],
  async ([isOpen, paymentId]) => {
    if (!isOpen) {
      latestDetailsRequestId++
      return
    }

    loadedPayment.value = null
    remainingRefundableAmount.value = null
    loadError.value = ''
    submitError.value = ''
    fieldErrors.value = {}
    isSubmitting.value = false

    form.value = {
      amount: '',
      method: '',
      referenceNumber: '',
      reason: '',
    }

    await nextTick()
    formRef.value?.resetValidation()

    if (paymentId) {
      await loadFreshPayment()
    }
  }
)

watch(effectiveMethod, async () => {
  clearFieldError('reference_number')
  await nextTick()
  if (!isReferenceRequired.value) {
    referenceFieldRef.value?.resetValidation()
  }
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
  if (isSubmitting.value || isSubmitDisabled.value || !formRef.value || !activePayment.value) {
    return
  }

  submitError.value = ''
  fieldErrors.value = {}

  const { valid } = await formRef.value.validate()
  if (!valid) return

  isSubmitting.value = true
  try {
    const payload = {
      amount: parsedAmount.value,
      reason: form.value.reason,
      reference_number: form.value.referenceNumber,
    }
    if (form.value.method) {
      payload.method = form.value.method
    }

    const response = await refundPayment(activePayment.value.id, payload)
    emit('refunded', response)
    emit('update:modelValue', false)
  } catch (error) {
    const parsed = parseApiError(error, 'Unable to issue refund. Please check your entries.')
    submitError.value = parsed.message
    fieldErrors.value = parsed.firstFieldErrors
  } finally {
    isSubmitting.value = false
  }
}
</script>

<style scoped>
.refund-modal-card {
  display: flex;
  flex-direction: column;
  max-height: 90vh;
  overflow: hidden !important;
}

.refund-modal-body {
  flex: 1 1 auto;
  min-height: 0;
  overflow-y: auto;
}

.context-box {
  background-color: rgba(20, 34, 71, 0.035);
  border: 1px solid rgba(148, 163, 184, 0.18);
}

.v-theme--resotelDark .context-box {
  background-color: rgba(255, 255, 255, 0.035);
  border-color: rgba(255, 255, 255, 0.08);
}

.context-subdivider {
  border-top: 1px dashed rgba(148, 163, 184, 0.24);
}

.field-label {
  display: block;
  font-size: 0.78rem;
  font-weight: 500;
  opacity: 0.8;
  margin-bottom: 4px;
}

.quick-fill-pill {
  height: 22px !important;
  padding: 0 8px !important;
  font-size: 0.7rem !important;
  border-radius: 999px !important;
}
</style>
