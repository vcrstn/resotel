<template>
  <v-dialog
    :model-value="modelValue"
    max-width="580"
    persistent
    @update:model-value="handleDialogModelUpdate"
  >
    <v-card v-if="reservation" class="resotel-card checkout-modal-card">
      <!-- Compact Header -->
      <div class="d-flex align-center justify-space-between px-5 py-2 flex-shrink-0">
        <div class="d-flex align-center flex-wrap ga-2">
          <h3 class="text-subtitle-1 font-weight-bold mb-0">
            Confirm Check-Out
          </h3>
          <span class="text-caption text-medium-emphasis tabular-nums">
            {{ reservation.reservation_code }}
          </span>
          <v-chip
            v-if="isOverdue"
            size="x-small"
            color="error"
            variant="tonal"
            class="font-weight-semibold"
          >
            Overdue
          </v-chip>
          <v-chip
            v-else-if="isDueOutToday"
            size="x-small"
            color="warning"
            variant="tonal"
            class="font-weight-semibold"
          >
            Due Today
          </v-chip>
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

      <div class="px-5 py-3 checkout-modal-body">
        <v-progress-linear
          v-if="isLoadingFolio"
          indeterminate
          color="secondary"
          height="2"
          class="mb-2 rounded"
        />

        <v-alert
          v-if="folioError"
          type="warning"
          variant="tonal"
          density="compact"
          class="mb-2 text-caption"
        >
          <div class="d-flex align-center justify-space-between ga-2">
            <span>{{ folioError }}</span>
            <v-btn
              size="x-small"
              variant="text"
              color="warning"
              class="text-none"
              @click="loadAuthoritativeFolio"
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
          class="mb-2 text-body-2"
          closable
          @click:close="submitError = ''"
        >
          {{ submitError }}
        </v-alert>

        <v-alert
          v-if="!isCheckedInReservation"
          type="error"
          variant="tonal"
          density="compact"
          class="mb-2 text-body-2"
        >
          Only currently checked-in reservations can be checked out.
        </v-alert>

        <!-- Compact Guest, Room & Stay Summary -->
        <div class="detail-box px-4 py-3 rounded-lg mb-3 tabular-nums">
          <div class="d-flex align-center justify-space-between flex-wrap ga-2 mb-2">
            <div>
              <div class="text-caption text-medium-emphasis">Guest</div>
              <div class="text-body-1 font-weight-bold">{{ primaryGuestName }}</div>
            </div>
            <div class="d-flex flex-wrap justify-end ga-1">
              <v-chip
                v-for="line in checkedInLines"
                :key="line.id"
                size="x-small"
                color="info"
                variant="tonal"
                class="font-weight-semibold tabular-nums"
              >
                {{ line.room ? `Room ${line.room.room_number}` : `Line #${line.id}` }}
              </v-chip>
            </div>
          </div>

          <v-divider class="my-2" />

          <v-row dense class="text-body-2">
            <v-col cols="12" sm="5">
              <span class="text-caption text-medium-emphasis d-block">Room Type</span>
              <span class="font-weight-medium">{{ roomTypesLabel }}</span>
            </v-col>
            <v-col cols="6" sm="4">
              <span class="text-caption text-medium-emphasis d-block">Stay</span>
              <span class="font-weight-medium">
                {{ stayNights }} {{ stayNights === 1 ? 'night' : 'nights' }} · {{ reservation.guests_count || 1 }}
                {{ Number(reservation.guests_count || 1) === 1 ? 'guest' : 'guests' }}
              </span>
            </v-col>
            <v-col cols="6" sm="3">
              <span class="text-caption text-medium-emphasis d-block">Check-Out</span>
              <span class="font-weight-medium">{{ formatStayDate(reservation.check_out_date) }}</span>
            </v-col>
          </v-row>
        </div>

        <!-- Compact Authoritative Payment Summary -->
        <div class="detail-box px-4 py-3 rounded-lg tabular-nums">
          <div class="d-flex align-center justify-space-between mb-2">
            <span class="text-caption font-weight-semibold text-uppercase text-medium-emphasis">
              Payment Summary
            </span>
            <StatusChip
              :status="effectivePaymentStatus"
              :label="effectivePaymentStatusLabel"
            />
          </div>

          <div class="d-flex justify-space-between text-body-2 mb-1">
            <span class="text-medium-emphasis">Total</span>
            <span class="font-weight-semibold">
              {{ hasFinancialNumbers ? formatPaymentCurrency(effectiveTotalAmount) : '—' }}
            </span>
          </div>

          <div class="d-flex justify-space-between text-body-2 mb-2">
            <span class="text-medium-emphasis">Paid</span>
            <span class="font-weight-semibold">
              {{ hasFinancialNumbers ? formatPaymentCurrency(effectiveNetPaid) : '—' }}
            </span>
          </div>

          <div class="d-flex align-center justify-space-between flex-wrap ga-2 pt-2 balance-row">
            <span class="text-body-2 font-weight-semibold">Outstanding Balance</span>
            <div class="d-flex align-center ga-2">
              <span
                class="text-subtitle-2 font-weight-bold px-2.5 py-0.5 rounded"
                :class="hasOutstandingBalance ? 'balance-pill--warn' : 'balance-pill--settled'"
              >
                {{ hasFinancialNumbers ? formatPaymentCurrency(effectiveOutstandingBalance) : '—' }}
              </span>
              <v-btn
                v-if="hasOutstandingBalance && canRecordPayment"
                size="x-small"
                variant="tonal"
                color="secondary"
                class="text-none font-weight-semibold px-2.5"
                prepend-icon="mdi-cash-plus"
                :disabled="isSubmitting"
                @click="openInlinePaymentDialog"
              >
                Record Payment
              </v-btn>
            </div>
          </div>

          <!-- Secondary Unpaid Checkout Override (ONLY when balance remains & user has payments.void) -->
          <div
            v-if="hasOutstandingBalance && canAuthorizeUnpaidOverride"
            class="override-row mt-2 pt-2"
          >
            <v-checkbox
              v-model="allowUnpaidOverride"
              label="Authorize unpaid checkout"
              color="error"
              density="compact"
              hide-details
              class="override-checkbox"
              :disabled="isSubmitting || !isCheckedInReservation"
            />

            <v-form
              v-if="allowUnpaidOverride"
              ref="overrideFormRef"
              class="mt-2"
              @submit.prevent="handleConfirm"
            >
              <label class="field-label">
                Override Reason <span class="text-error">*</span>
              </label>
              <v-textarea
                v-model="overrideReason"
                rows="2"
                auto-grow
                placeholder="Reason for unpaid checkout authorization..."
                density="compact"
                variant="outlined"
                hide-details="auto"
                counter="500"
                :disabled="isSubmitting"
                :rules="overrideReasonRules"
                :error-messages="fieldErrors.override_reason"
                @update:model-value="clearFieldError('override_reason')"
              />
            </v-form>
          </div>
        </div>
      </div>

      <v-divider class="flex-shrink-0" />

      <!-- Compact Footer Actions -->
      <div class="d-flex align-center justify-end ga-2 px-5 py-2 flex-shrink-0">
        <v-btn
          variant="text"
          height="36"
          class="text-none font-weight-semibold px-4"
          :disabled="isSubmitting"
          @click="closeDialog"
        >
          Cancel
        </v-btn>

        <v-btn
          :class="confirmButtonClass"
          :color="confirmButtonColor"
          variant="flat"
          height="36"
          class="text-none font-weight-semibold px-5"
          :prepend-icon="isUsingUnpaidOverride ? 'mdi-shield-alert-outline' : 'mdi-exit-run'"
          :loading="isSubmitting"
          :disabled="isSubmitDisabled"
          @click="handleConfirm"
        >
          {{ isUsingUnpaidOverride ? 'Authorize & Check Out' : 'Confirm Check-Out' }}
        </v-btn>
      </div>
    </v-card>

    <!-- Reusable Inline Record Payment Dialog for Settling Balance Before Check-Out -->
    <RecordPaymentApiDialog
      v-if="canRecordPayment"
      v-model="paymentDialogOpen"
      :preselected-reservation-id="reservation?.id || null"
      @recorded="handleInlinePaymentRecorded"
    />
  </v-dialog>
</template>

<script setup>
import { ref, computed, watch, nextTick } from 'vue'
import StatusChip from '@/components/common/StatusChip.vue'
import RecordPaymentApiDialog from '@/components/payments/RecordPaymentApiDialog.vue'
import { useAuth } from '@/composables/useAuth'
import { useFrontDeskApi, getTodayManilaIsoDate } from '@/composables/useFrontDeskApi'
import {
  usePaymentsApi,
  formatPaymentCurrency,
} from '@/composables/usePaymentsApi'
import { formatStayDate, calculateStayNights } from '@/composables/useReservationsApi'
import { parseApiError } from '@/services/errorUtils'

const props = defineProps({
  modelValue: {
    type: Boolean,
    default: false,
  },
  reservation: {
    type: Object,
    default: null,
  },
})

const emit = defineEmits(['update:modelValue', 'checked-out', 'payment-recorded'])

const { can } = useAuth()
const { checkOutReservation } = useFrontDeskApi()
const { fetchReservationPayments } = usePaymentsApi()

// Database-driven RBAC checks
const canViewPayments = computed(() => can('payments.view'))
const canRecordPayment = computed(() => can('payments.record'))
const canAuthorizeUnpaidOverride = computed(() => can('payments.void'))

const overrideFormRef = ref(null)
const todayManila = ref(getTodayManilaIsoDate())

const isLoadingFolio = ref(false)
const folioError = ref('')
const folioSummary = ref(null)

const allowUnpaidOverride = ref(false)
const overrideReason = ref('')
const isSubmitting = ref(false)
const submitError = ref('')
const fieldErrors = ref({})

const paymentDialogOpen = ref(false)

let latestFolioRequestId = 0

const isCheckedInReservation = computed(() => props.reservation?.status === 'checked_in')

const primaryGuestName = computed(
  () =>
    props.reservation?.primary_guest?.full_name ||
    `Guest #${props.reservation?.primary_guest_id || '—'}`
)

const checkedInLines = computed(() =>
  Array.isArray(props.reservation?.reservation_rooms)
    ? props.reservation.reservation_rooms.filter(
        (rr) => rr && (rr.status === 'checked_in' || rr.status === 'checked_out')
      )
    : []
)

const roomTypesLabel = computed(() => {
  if (checkedInLines.value.length === 0) return '—'
  const counts = new Map()
  for (const line of checkedInLines.value) {
    const name = line.room_type?.name || `Type #${line.room_type_id}`
    counts.set(name, (counts.get(name) || 0) + 1)
  }
  return Array.from(counts.entries())
    .map(([name, qty]) => (qty > 1 ? `${name} ×${qty}` : name))
    .join(', ')
})

const stayNights = computed(() => {
  if (props.reservation?.nights) return Number(props.reservation.nights)
  return calculateStayNights(props.reservation?.check_in_date, props.reservation?.check_out_date)
})

const checkOutIso = computed(() => String(props.reservation?.check_out_date || '').slice(0, 10))
const isOverdue = computed(
  () => Boolean(isCheckedInReservation.value && checkOutIso.value && checkOutIso.value < todayManila.value)
)
const isDueOutToday = computed(
  () => Boolean(isCheckedInReservation.value && checkOutIso.value && checkOutIso.value === todayManila.value)
)

// Authoritative financial numbers (prefer fresh fetchReservationPayments summary; fallback to backend queue row attributes)
const effectiveTotalAmount = computed(() => {
  if (folioSummary.value && typeof folioSummary.value.total_amount === 'number') {
    return folioSummary.value.total_amount
  }
  if (typeof props.reservation?.total_amount === 'number') {
    return props.reservation.total_amount
  }
  return null
})

const effectiveNetPaid = computed(() => {
  if (folioSummary.value && typeof folioSummary.value.net_paid === 'number') {
    return folioSummary.value.net_paid
  }
  if (typeof props.reservation?.net_paid === 'number') {
    return props.reservation.net_paid
  }
  return null
})

const effectiveOutstandingBalance = computed(() => {
  if (folioSummary.value && typeof folioSummary.value.outstanding_balance === 'number') {
    return folioSummary.value.outstanding_balance
  }
  if (typeof props.reservation?.outstanding_balance === 'number') {
    return props.reservation.outstanding_balance
  }
  return null
})

const hasFinancialNumbers = computed(
  () =>
    effectiveTotalAmount.value !== null &&
    effectiveNetPaid.value !== null &&
    effectiveOutstandingBalance.value !== null
)

const hasOutstandingBalance = computed(
  () => effectiveOutstandingBalance.value !== null && effectiveOutstandingBalance.value > 0
)

const effectivePaymentStatus = computed(
  () => folioSummary.value?.payment_status || props.reservation?.payment_status || 'unpaid'
)

const effectivePaymentStatusLabel = computed(
  () => folioSummary.value?.payment_status_label || props.reservation?.payment_status_label || ''
)

const isUsingUnpaidOverride = computed(
  () =>
    hasOutstandingBalance.value &&
    canAuthorizeUnpaidOverride.value &&
    allowUnpaidOverride.value
)

const overrideReasonRules = [
  (v) => !!(v && String(v).trim()) || 'An override reason is required for unpaid check-out',
  (v) => String(v || '').trim().length <= 500 || 'Reason must be at most 500 characters',
]

const isSubmitDisabled = computed(() => {
  if (isSubmitting.value || isLoadingFolio.value) return true
  if (!isCheckedInReservation.value) return true
  if (!hasFinancialNumbers.value) return true

  if (hasOutstandingBalance.value) {
    if (!canAuthorizeUnpaidOverride.value) return true
    if (!allowUnpaidOverride.value) return true
    if (!(overrideReason.value || '').trim()) return true
  }

  return false
})

const confirmButtonClass = computed(() => {
  if (isSubmitDisabled.value) return 'btn-checkout-disabled'
  return isUsingUnpaidOverride.value ? '' : 'btn-gold'
})

const confirmButtonColor = computed(() => {
  if (isSubmitDisabled.value) return undefined
  return isUsingUnpaidOverride.value ? 'error' : undefined
})

function clearFieldError(field) {
  if (fieldErrors.value[field]) {
    const next = { ...fieldErrors.value }
    delete next[field]
    fieldErrors.value = next
  }
}

async function loadAuthoritativeFolio() {
  const reservationId = props.reservation?.id
  if (!reservationId || !canViewPayments.value) {
    isLoadingFolio.value = false
    return
  }

  const requestId = ++latestFolioRequestId
  isLoadingFolio.value = true
  folioError.value = ''

  try {
    const result = await fetchReservationPayments(reservationId)
    if (requestId !== latestFolioRequestId || result === null) return

    folioSummary.value = result.summary || null

    // If balance is now settled, clear any stale override state
    if (result.summary && Number(result.summary.outstanding_balance) <= 0) {
      allowUnpaidOverride.value = false
      overrideReason.value = ''
    }
  } catch (error) {
    if (requestId !== latestFolioRequestId) return
    const parsed = parseApiError(error, 'Unable to refresh reservation payment summary.')
    folioError.value = parsed.message
  } finally {
    if (requestId === latestFolioRequestId) {
      isLoadingFolio.value = false
    }
  }
}

watch(
  [() => props.modelValue, () => props.reservation?.id],
  async ([isOpen, reservationId]) => {
    if (!isOpen) {
      latestFolioRequestId++
      return
    }

    todayManila.value = getTodayManilaIsoDate()
    folioSummary.value = null
    folioError.value = ''
    submitError.value = ''
    fieldErrors.value = {}
    allowUnpaidOverride.value = false
    overrideReason.value = ''
    isSubmitting.value = false

    await nextTick()
    if (reservationId) {
      await loadAuthoritativeFolio()
    }
  }
)

watch(allowUnpaidOverride, async (enabled) => {
  if (!enabled) {
    overrideReason.value = ''
    clearFieldError('override_reason')
    return
  }
  await nextTick()
  overrideFormRef.value?.resetValidation()
})

function openInlinePaymentDialog() {
  if (!canRecordPayment.value || isSubmitting.value) return
  paymentDialogOpen.value = true
}

async function handleInlinePaymentRecorded(response) {
  submitError.value = ''
  fieldErrors.value = {}
  emit('payment-recorded', response)
  await loadAuthoritativeFolio()
}

function handleDialogModelUpdate(val) {
  if (!val && isSubmitting.value) return
  emit('update:modelValue', val)
}

function closeDialog() {
  if (isSubmitting.value) return
  emit('update:modelValue', false)
}

async function handleConfirm() {
  if (isSubmitting.value || isSubmitDisabled.value || !props.reservation) return
  submitError.value = ''
  fieldErrors.value = {}

  if (isUsingUnpaidOverride.value && overrideFormRef.value) {
    const { valid } = await overrideFormRef.value.validate()
    if (!valid) return
  }

  const payload = isUsingUnpaidOverride.value
    ? {
        allow_unpaid_override: true,
        override_reason: overrideReason.value,
      }
    : {}

  isSubmitting.value = true
  try {
    const response = await checkOutReservation(props.reservation.id, payload)
    emit('checked-out', response)
    emit('update:modelValue', false)
  } catch (error) {
    const parsed = parseApiError(error, 'Unable to complete check-out.')
    submitError.value = parsed.message
    fieldErrors.value = parsed.firstFieldErrors
  } finally {
    isSubmitting.value = false
  }
}
</script>

<style scoped>
.checkout-modal-card {
  display: flex;
  flex-direction: column;
  max-height: min(92vh, calc(100vh - 48px));
  overflow: hidden !important;
}

.checkout-modal-body {
  flex: 1 1 auto;
  min-height: 0;
  overflow-y: auto;
  background-color: rgb(var(--v-theme-surface));
}

.detail-box {
  background-color: rgba(20, 34, 71, 0.035);
  border: 1px solid rgba(148, 163, 184, 0.18);
}

.v-theme--resotelDark .detail-box {
  background-color: rgba(255, 255, 255, 0.035);
  border-color: rgba(255, 255, 255, 0.08);
}

.override-row {
  border-top: 1px solid rgba(148, 163, 184, 0.16);
}

.v-theme--resotelDark .override-row {
  border-top-color: rgba(255, 255, 255, 0.08);
}

.override-checkbox :deep(.v-label) {
  font-size: 0.8rem;
  opacity: 0.88;
}

.btn-checkout-disabled {
  background-color: #E2E8F0 !important;
  color: #64748B !important;
  border: 1px solid #CBD5E1 !important;
  opacity: 1 !important;
}

.btn-checkout-disabled :deep(.v-btn__overlay) {
  opacity: 0 !important;
}

.v-theme--resotelDark .btn-checkout-disabled {
  background-color: #243350 !important;
  color: #8A98B3 !important;
  border: 1px solid #2C3B56 !important;
  opacity: 1 !important;
}

.field-label {
  display: block;
  font-size: 0.78rem;
  font-weight: 500;
  opacity: 0.85;
  margin-bottom: 4px;
}

.balance-row {
  border-top: 1px dashed rgba(148, 163, 184, 0.22);
}

.balance-pill--warn {
  background-color: rgba(217, 119, 6, 0.15);
  color: #D97706;
}

.v-theme--resotelDark .balance-pill--warn {
  color: #F6AD55;
}

.balance-pill--settled {
  background-color: rgba(46, 125, 50, 0.12);
  color: #2E7D32;
}

.v-theme--resotelDark .balance-pill--settled {
  color: #48BB78;
}
</style>
