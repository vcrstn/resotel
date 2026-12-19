<template>
  <v-dialog
    :model-value="modelValue"
    max-width="720"
    @update:model-value="$emit('update:modelValue', $event)"
  >
    <v-card v-if="activePayment" class="resotel-card payment-details-card">
      <!-- Header -->
      <div class="d-flex align-start justify-space-between px-5 pt-4 pb-3 flex-shrink-0">
        <div>
          <div class="text-caption text-medium-emphasis tabular-nums">
            Transaction #{{ activePayment.id }}
          </div>
          <div class="d-flex align-center flex-wrap ga-2 mt-1">
            <h3 class="text-h6 font-weight-bold tabular-nums mb-0">
              {{ activePayment.payment_code }}
            </h3>
            <v-chip
              :color="isRefund ? 'secondary' : 'primary'"
              variant="tonal"
              size="small"
              class="font-weight-semibold px-3"
            >
              <v-icon
                :icon="isRefund ? 'mdi-cash-refund' : 'mdi-cash-plus'"
                size="13"
                start
              />
              {{ activePayment.transaction_type_label || (isRefund ? 'Refund' : 'Payment') }}
            </v-chip>
            <StatusChip
              :status="activePayment.status || 'completed'"
              :label="activePayment.status_label"
            />
          </div>
        </div>

        <v-btn
          icon="mdi-close"
          variant="text"
          size="small"
          aria-label="Close"
          @click="$emit('update:modelValue', false)"
        />
      </div>

      <v-divider class="flex-shrink-0" />

      <div class="px-5 py-4 payment-details-body">
        <v-progress-linear
          v-if="isLoading"
          indeterminate
          color="secondary"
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
              @click="loadDetails"
            >
              Retry
            </v-btn>
          </div>
        </v-alert>

        <!-- Primary Transaction & Reservation Info Grid -->
        <v-row dense class="text-body-2 mb-3">
          <v-col cols="12" sm="6">
            <div class="detail-section pa-3 rounded-lg h-100 tabular-nums">
              <div class="text-caption font-weight-semibold text-uppercase text-medium-emphasis mb-2">
                Transaction Details
              </div>

              <div class="d-flex justify-space-between align-center py-1 ga-2">
                <span class="text-medium-emphasis">Amount</span>
                <span
                  class="text-subtitle-1 font-weight-bold text-no-wrap"
                  :class="amountDisplayClass"
                >
                  {{ isRefund ? '-' : '' }}{{ formatPaymentCurrency(activePayment.amount) }}
                </span>
              </div>

              <div class="d-flex justify-space-between py-1 ga-2">
                <span class="text-medium-emphasis">Method</span>
                <span class="font-weight-medium text-capitalize">
                  {{ activePayment.method_label || activePayment.method || '—' }}
                </span>
              </div>

              <div class="d-flex justify-space-between py-1 ga-2">
                <span class="text-medium-emphasis">Reference No.</span>
                <span class="font-weight-medium text-right">
                  {{ activePayment.reference_number || '—' }}
                </span>
              </div>

              <div class="d-flex justify-space-between py-1 ga-2">
                <span class="text-medium-emphasis">Paid At</span>
                <span class="font-weight-medium text-right">
                  {{ formatPaymentDateTime(activePayment.paid_at) }}
                </span>
              </div>

              <div class="d-flex justify-space-between py-1 ga-2">
                <span class="text-medium-emphasis">Recorded By</span>
                <span class="font-weight-medium text-right">
                  {{ activePayment.received_by_user?.name || '—' }}
                </span>
              </div>

              <div
                v-if="!isRefund"
                class="d-flex justify-space-between pt-2 mt-1 section-subdivider ga-2"
              >
                <span class="text-medium-emphasis">Remaining Refundable</span>
                <span class="font-weight-bold text-no-wrap">
                  {{
                    remainingRefundableAmount !== null
                      ? formatPaymentCurrency(remainingRefundableAmount)
                      : '—'
                  }}
                </span>
              </div>
            </div>
          </v-col>

          <v-col cols="12" sm="6">
            <div class="detail-section pa-3 rounded-lg h-100 tabular-nums">
              <div class="text-caption font-weight-semibold text-uppercase text-medium-emphasis mb-2">
                Reservation &amp; Guest
              </div>

              <div class="d-flex justify-space-between py-1 ga-2">
                <span class="text-medium-emphasis">Reservation</span>
                <span class="font-weight-semibold">
                  {{ activePayment.reservation?.reservation_code || `#${activePayment.reservation_id}` }}
                </span>
              </div>

              <div
                v-if="activePayment.reservation?.status"
                class="d-flex justify-space-between align-center py-1 ga-2"
              >
                <span class="text-medium-emphasis">Booking Status</span>
                <StatusChip :status="activePayment.reservation.status" />
              </div>

              <div
                v-if="activePayment.reservation?.payment_status"
                class="d-flex justify-space-between align-center py-1 ga-2"
              >
                <span class="text-medium-emphasis">Payment Status</span>
                <StatusChip :status="activePayment.reservation.payment_status" />
              </div>

              <div
                v-if="activePayment.reservation?.total_amount !== undefined && activePayment.reservation?.total_amount !== null"
                class="d-flex justify-space-between py-1 ga-2"
              >
                <span class="text-medium-emphasis">Reservation Total</span>
                <span class="font-weight-medium">
                  {{ formatPaymentCurrency(activePayment.reservation.total_amount) }}
                </span>
              </div>

              <div class="pt-2 mt-2 section-subdivider">
                <div class="text-caption text-medium-emphasis mb-1">Guest</div>
                <div class="font-weight-semibold">
                  {{ activePayment.guest?.full_name || '—' }}
                </div>
                <div v-if="activePayment.guest?.email" class="text-caption text-medium-emphasis">
                  {{ activePayment.guest.email }}
                </div>
                <div v-if="activePayment.guest?.phone" class="text-caption text-medium-emphasis">
                  {{ activePayment.guest.phone }}
                </div>
              </div>
            </div>
          </v-col>
        </v-row>

        <!-- Notes -->
        <div v-if="activePayment.notes" class="detail-section pa-3 rounded-lg mb-3">
          <div class="text-caption font-weight-semibold text-uppercase text-medium-emphasis mb-1">
            Notes / Remarks
          </div>
          <div class="text-body-2">{{ activePayment.notes }}</div>
        </div>

        <!-- Void Audit Information -->
        <v-alert
          v-if="isVoided"
          type="error"
          variant="tonal"
          density="compact"
          class="mb-1"
        >
          <div class="text-caption font-weight-bold text-uppercase mb-1">
            Void Audit Record
          </div>
          <div class="text-body-2">
            <strong>Reason:</strong> {{ activePayment.void_reason || 'No reason recorded' }}
          </div>
          <div class="text-caption mt-1 tabular-nums">
            Voided by <strong>{{ activePayment.voided_by_user?.name || 'System' }}</strong>
            on {{ formatPaymentDateTime(activePayment.voided_at) }}
          </div>
        </v-alert>
      </div>

      <v-divider class="flex-shrink-0" />

      <!-- Footer Actions (Permission-Gated) -->
      <div class="d-flex align-center justify-space-between flex-wrap ga-2 px-5 py-3 flex-shrink-0">
        <div class="d-flex align-center ga-2">
          <v-btn
            v-if="showRefundAction"
            variant="tonal"
            color="secondary"
            size="small"
            prepend-icon="mdi-cash-refund"
            class="text-none font-weight-semibold px-3"
            :disabled="isLoading || isRefundDisabled"
            @click="$emit('refund', activePayment)"
          >
            Issue Refund
          </v-btn>

          <v-btn
            v-if="showVoidAction"
            variant="tonal"
            color="error"
            size="small"
            prepend-icon="mdi-cancel"
            class="text-none font-weight-semibold px-3"
            :disabled="isLoading"
            @click="$emit('void', activePayment)"
          >
            Void Transaction
          </v-btn>
        </div>

        <v-btn
          variant="text"
          size="small"
          class="text-none font-weight-semibold px-4"
          @click="$emit('update:modelValue', false)"
        >
          Close
        </v-btn>
      </div>
    </v-card>
  </v-dialog>
</template>

<script setup>
import { ref, computed, watch } from 'vue'
import StatusChip from '@/components/common/StatusChip.vue'
import { useAuth } from '@/composables/useAuth'
import {
  usePaymentsApi,
  formatPaymentCurrency,
  formatPaymentDateTime,
  canRefundPayment,
  canVoidPayment,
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

defineEmits(['update:modelValue', 'refund', 'void'])

const { can } = useAuth()
const { fetchPaymentDetails } = usePaymentsApi()

const loadedPayment = ref(null)
const remainingRefundableAmount = ref(null)
const isLoading = ref(false)
const loadError = ref('')
let latestRequestId = 0

const activePayment = computed(() => loadedPayment.value || props.payment)
const isRefund = computed(() => activePayment.value?.transaction_type === 'refund')
const isVoided = computed(() => activePayment.value?.status === 'voided')

const amountDisplayClass = computed(() => {
  if (isVoided.value) return 'text-medium-emphasis text-decoration-line-through'
  if (isRefund.value) return 'text-warning'
  return ''
})

const canRefundPermission = computed(() => can('payments.refund'))
const canVoidPermission = computed(() => can('payments.void'))

const showRefundAction = computed(
  () =>
    canRefundPermission.value &&
    Boolean(activePayment.value) &&
    canRefundPayment(activePayment.value)
)

const isRefundDisabled = computed(
  () => remainingRefundableAmount.value !== null && remainingRefundableAmount.value <= 0
)

const showVoidAction = computed(
  () =>
    canVoidPermission.value &&
    Boolean(activePayment.value) &&
    canVoidPayment(activePayment.value)
)

async function loadDetails() {
  const paymentId = props.payment?.id
  if (!paymentId) return

  const requestId = ++latestRequestId
  isLoading.value = true
  loadError.value = ''

  try {
    const result = await fetchPaymentDetails(paymentId)
    if (requestId !== latestRequestId || result === null) return

    loadedPayment.value = result.payment || props.payment
    remainingRefundableAmount.value = result.remaining_refundable_amount
  } catch (error) {
    if (requestId !== latestRequestId) return
    const parsed = parseApiError(error, 'Unable to load full payment details.')
    loadError.value = parsed.message
  } finally {
    if (requestId === latestRequestId) {
      isLoading.value = false
    }
  }
}

watch(
  [() => props.modelValue, () => props.payment?.id],
  ([isOpen, paymentId]) => {
    if (!isOpen) {
      latestRequestId++
      return
    }
    loadedPayment.value = null
    remainingRefundableAmount.value = null
    loadError.value = ''
    if (paymentId) {
      loadDetails()
    }
  },
  { immediate: true }
)
</script>

<style scoped>
.payment-details-card {
  display: flex;
  flex-direction: column;
  max-height: 90vh;
  overflow: hidden !important;
}

.payment-details-body {
  flex: 1 1 auto;
  min-height: 0;
  overflow-y: auto;
}

.detail-section {
  background-color: rgba(20, 34, 71, 0.03);
  border: 1px solid rgba(148, 163, 184, 0.18);
}

.v-theme--resotelDark .detail-section {
  background-color: rgba(255, 255, 255, 0.03);
  border-color: rgba(255, 255, 255, 0.08);
}

.section-subdivider {
  border-top: 1px dashed rgba(148, 163, 184, 0.24);
}
</style>
