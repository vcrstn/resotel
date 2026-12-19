<template>
  <v-dialog
    :model-value="modelValue"
    max-width="540"
    persistent
    @update:model-value="handleDialogModelUpdate"
  >
    <v-card v-if="activePayment" class="resotel-card void-modal-card">
      <!-- Header -->
      <div class="d-flex align-center justify-space-between px-5 py-3 flex-shrink-0">
        <div>
          <h3 class="text-subtitle-1 font-weight-bold mb-0">
            Void Transaction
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

      <div class="px-5 py-4 void-modal-body">
        <v-progress-linear
          v-if="isLoadingDetails"
          indeterminate
          color="error"
          height="2"
          class="mb-3 rounded"
        />

        <v-alert
          v-if="loadError"
          type="warning"
          variant="tonal"
          density="compact"
          class="mb-3 text-caption"
        >
          <div class="d-flex align-center justify-space-between ga-2">
            <span>{{ loadError }}</span>
            <v-btn
              size="x-small"
              variant="text"
              color="warning"
              class="text-none"
              @click="loadFreshPayment"
            >
              Retry
            </v-btn>
          </div>
        </v-alert>

        <v-alert
          type="warning"
          variant="tonal"
          density="compact"
          class="mb-3 text-caption"
        >
          <strong>This action is irreversible.</strong> Voiding excludes this transaction from
          collected totals and recalculates the reservation's payment status. Payments with active
          refunds cannot be voided.
        </v-alert>

        <v-alert
          v-if="hasPriorRefundNotice"
          type="info"
          variant="tonal"
          density="compact"
          class="mb-3 text-caption"
        >
          Remaining refundable balance ({{ formatPaymentCurrency(remainingRefundableAmount) }}) is
          lower than the original payment amount, which indicates existing refunds may block voiding
          on the server.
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

        <!-- Transaction Context -->
        <div class="context-box pa-3 rounded-lg mb-4 tabular-nums text-body-2">
          <div class="d-flex justify-space-between py-1 ga-2">
            <span class="text-medium-emphasis">Type</span>
            <span class="font-weight-medium text-capitalize">
              {{ activePayment.transaction_type_label || activePayment.transaction_type }}
            </span>
          </div>
          <div class="d-flex justify-space-between py-1 ga-2">
            <span class="text-medium-emphasis">Amount</span>
            <span class="font-weight-bold">
              {{ formatPaymentCurrency(activePayment.amount) }}
            </span>
          </div>
          <div class="d-flex justify-space-between py-1 ga-2">
            <span class="text-medium-emphasis">Method</span>
            <span class="font-weight-medium text-capitalize">
              {{ activePayment.method_label || activePayment.method || '—' }}
            </span>
          </div>
          <div class="d-flex justify-space-between py-1 ga-2">
            <span class="text-medium-emphasis">Guest</span>
            <span class="font-weight-medium">
              {{ activePayment.guest?.full_name || '—' }}
            </span>
          </div>
          <div class="d-flex justify-space-between py-1 ga-2">
            <span class="text-medium-emphasis">Paid At</span>
            <span class="font-weight-medium">
              {{ formatPaymentDateTime(activePayment.paid_at) }}
            </span>
          </div>
        </div>

        <v-form
          id="void-payment-api-form"
          ref="formRef"
          @submit.prevent="handleSubmit"
        >
          <label class="field-label">
            Void Reason <span class="text-error">*</span>
          </label>
          <v-textarea
            v-model="voidReason"
            rows="3"
            auto-grow
            placeholder="Provide a clear reason for voiding this transaction..."
            density="compact"
            variant="outlined"
            hide-details="auto"
            counter="255"
            :disabled="isSubmitting || isAlreadyVoided"
            :rules="rules.voidReason"
            :error-messages="fieldErrors.void_reason"
            @update:model-value="clearFieldError('void_reason')"
          />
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
          form="void-payment-api-form"
          color="error"
          variant="flat"
          height="38"
          prepend-icon="mdi-cancel"
          class="text-none font-weight-semibold px-5"
          :loading="isSubmitting"
          :disabled="isSubmitDisabled"
        >
          Confirm Void
        </v-btn>
      </div>
    </v-card>
  </v-dialog>
</template>

<script setup>
import { ref, computed, watch, nextTick } from 'vue'
import {
  usePaymentsApi,
  formatPaymentCurrency,
  formatPaymentDateTime,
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

const emit = defineEmits(['update:modelValue', 'voided'])

const { fetchPaymentDetails, voidPayment } = usePaymentsApi()

const formRef = ref(null)

const loadedPayment = ref(null)
const remainingRefundableAmount = ref(null)
const isLoadingDetails = ref(false)
const loadError = ref('')

const voidReason = ref('')
const isSubmitting = ref(false)
const submitError = ref('')
const fieldErrors = ref({})

let latestDetailsRequestId = 0

const activePayment = computed(() => loadedPayment.value || props.payment)
const isAlreadyVoided = computed(() => activePayment.value?.status === 'voided')

const hasPriorRefundNotice = computed(
  () =>
    activePayment.value?.transaction_type === 'payment' &&
    !isAlreadyVoided.value &&
    remainingRefundableAmount.value !== null &&
    remainingRefundableAmount.value < Number(activePayment.value.amount || 0) - 0.005
)

const isSubmitDisabled = computed(
  () =>
    isSubmitting.value ||
    isLoadingDetails.value ||
    isAlreadyVoided.value ||
    !(voidReason.value || '').trim()
)

const rules = {
  voidReason: [
    (v) => !!(v && String(v).trim()) || 'A void reason is required',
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
  } catch (error) {
    if (requestId !== latestDetailsRequestId) return
    const parsed = parseApiError(error, 'Unable to refresh payment details.')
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
    voidReason.value = ''
    isSubmitting.value = false

    await nextTick()
    formRef.value?.resetValidation()

    if (paymentId) {
      await loadFreshPayment()
    }
  }
)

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
    const response = await voidPayment(activePayment.value.id, {
      void_reason: voidReason.value,
    })
    emit('voided', response)
    emit('update:modelValue', false)
  } catch (error) {
    const parsed = parseApiError(error, 'Unable to void this transaction.')
    submitError.value = parsed.message
    fieldErrors.value = parsed.firstFieldErrors
  } finally {
    isSubmitting.value = false
  }
}
</script>

<style scoped>
.void-modal-card {
  display: flex;
  flex-direction: column;
  max-height: 90vh;
  overflow: hidden !important;
}

.void-modal-body {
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

.field-label {
  display: block;
  font-size: 0.78rem;
  font-weight: 500;
  opacity: 0.8;
  margin-bottom: 4px;
}
</style>
