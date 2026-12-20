<template>
  <v-dialog
    :model-value="modelValue"
    max-width="660"
    persistent
    @update:model-value="handleDialogModelUpdate"
  >
    <v-card v-if="reservation" class="resotel-card checkout-modal-card">
      <!-- Header -->
      <div class="d-flex align-center justify-space-between px-5 py-3 flex-shrink-0">
        <div>
          <h3 class="text-subtitle-1 font-weight-bold mb-0">
            Confirm Check-Out
          </h3>
          <div class="d-flex align-center flex-wrap ga-2 mt-1">
            <span class="text-caption text-medium-emphasis tabular-nums">
              {{ reservation.reservation_code }}
            </span>
            <StatusChip
              :status="reservation.status || 'checked_in'"
              :label="reservation.status_label"
            />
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

      <div class="px-5 py-4 checkout-modal-body">
        <v-progress-linear
          v-if="isLoadingFolio"
          indeterminate
          color="secondary"
          height="2"
          class="mb-3 rounded"
        />

        <v-alert
          v-if="folioError"
          type="warning"
          variant="tonal"
          density="compact"
          class="mb-3 text-caption"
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
          class="mb-3 text-body-2"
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
          class="mb-3 text-body-2"
        >
          Only currently checked-in reservations can be checked out.
        </v-alert>

        <!-- Guest, Stay & Assigned Room(s) Summary -->
        <div class="detail-box px-4 py-3 rounded-lg mb-3 tabular-nums">
          <div class="d-flex align-center justify-space-between flex-wrap ga-2 mb-2">
            <div>
              <div class="text-caption text-medium-emphasis">Primary Guest</div>
              <div class="text-body-1 font-weight-bold">{{ primaryGuestName }}</div>
            </div>
            <div class="text-right">
              <div class="text-caption text-medium-emphasis">Assigned Room(s)</div>
              <div class="d-flex flex-wrap justify-end ga-1 mt-0.5">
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
                <span v-if="checkedInLines.length === 0" class="text-body-2 text-medium-emphasis">
                  —
                </span>
              </div>
            </div>
          </div>

          <v-divider class="my-2" />

          <v-row dense class="text-body-2">
            <v-col cols="6">
              <span class="text-caption text-medium-emphasis d-block">Room Type(s)</span>
              <span class="font-weight-semibold">{{ roomTypesLabel }}</span>
            </v-col>
            <v-col cols="6">
              <span class="text-caption text-medium-emphasis d-block">Stay &amp; Guests</span>
              <span class="font-weight-medium">
                {{ stayNights }} {{ stayNights === 1 ? 'night' : 'nights' }} · {{ reservation.guests_count || 1 }}
                {{ Number(reservation.guests_count || 1) === 1 ? 'guest' : 'guests' }}
              </span>
            </v-col>
            <v-col cols="6" class="mt-2">
              <span class="text-caption text-medium-emphasis d-block">Actual Check-In</span>
              <span>{{ actualCheckInLabel }}</span>
            </v-col>
            <v-col cols="6" class="mt-2">
              <span class="text-caption text-medium-emphasis d-block">Expected Check-Out</span>
              <span>{{ formatStayDate(reservation.check_out_date) }}</span>
            </v-col>
          </v-row>
        </div>

        <!-- Authoritative Payment Summary -->
        <div class="detail-box px-4 py-3 rounded-lg mb-3 tabular-nums">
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
            <span class="text-medium-emphasis">Total Reservation Amount</span>
            <span class="font-weight-semibold">
              {{ hasFinancialNumbers ? formatPaymentCurrency(effectiveTotalAmount) : '—' }}
            </span>
          </div>

          <div class="d-flex justify-space-between text-body-2 mb-2">
            <span class="text-medium-emphasis">Net Paid</span>
            <span class="font-weight-semibold">
              {{ hasFinancialNumbers ? formatPaymentCurrency(effectiveNetPaid) : '—' }}
            </span>
          </div>

          <div class="d-flex align-center justify-space-between pt-2 balance-row">
            <span class="text-body-2 font-weight-semibold">Outstanding Balance</span>
            <span
              class="text-subtitle-2 font-weight-bold px-2.5 py-0.5 rounded"
              :class="hasOutstandingBalance ? 'balance-pill--warn' : 'balance-pill--settled'"
            >
              {{ hasFinancialNumbers ? formatPaymentCurrency(effectiveOutstandingBalance) : '—' }}
            </span>
          </div>

          <div
            v-if="completedFolioPayments.length > 0"
            class="mt-2 pt-2 payments-list-divider"
          >
            <div class="text-caption text-medium-emphasis mb-1">
              Completed Ledger Entries ({{ completedFolioPayments.length }})
            </div>
            <div
              v-for="pay in completedFolioPayments"
              :key="pay.id"
              class="d-flex align-center justify-space-between text-caption py-0.5 ga-2"
            >
              <span class="text-truncate">
                {{ pay.payment_code }} · {{ pay.method_label || pay.method }} · {{ formatPaymentDate(pay.paid_at) }}
              </span>
              <span
                class="font-weight-semibold text-no-wrap"
                :class="pay.transaction_type === 'refund' ? 'text-warning' : ''"
              >
                {{ pay.transaction_type === 'refund' ? '-' : '' }}{{ formatPaymentCurrency(pay.amount) }}
              </span>
            </div>
          </div>
        </div>

        <!-- Unpaid Balance Gate + Inline Payment + Permission-Gated Override -->
        <template v-if="hasOutstandingBalance">
          <v-alert
            type="warning"
            variant="tonal"
            density="compact"
            class="mb-3 text-body-2"
          >
            <div class="d-flex flex-column flex-sm-row align-start align-sm-center justify-space-between ga-2">
              <div>
                Outstanding balance of
                <strong class="tabular-nums">{{ formatPaymentCurrency(effectiveOutstandingBalance) }}</strong>
                must be settled before standard check-out.
              </div>
              <v-btn
                v-if="canRecordPayment"
                size="small"
                variant="flat"
                class="btn-gold text-none font-weight-semibold px-3 flex-shrink-0"
                prepend-icon="mdi-cash-plus"
                :disabled="isSubmitting"
                @click="openInlinePaymentDialog"
              >
                Record Payment
              </v-btn>
            </div>
          </v-alert>

          <!-- Exceptional Unpaid Checkout Override (ONLY when user has payments.void permission) -->
          <div
            v-if="canAuthorizeUnpaidOverride"
            class="override-box pa-3 rounded-lg mb-3"
          >
            <div class="text-caption font-weight-bold text-uppercase text-error mb-1">
              Exceptional Unpaid Checkout Override
            </div>
            <div class="text-caption text-medium-emphasis mb-2">
              Authorizing check-out with an unpaid balance is an exceptional operation and will be
              permanently recorded in the audit log under your account.
            </div>

            <v-checkbox
              v-model="allowUnpaidOverride"
              label="I authorize check-out with the remaining unpaid balance"
              color="error"
              density="compact"
              hide-details
              :disabled="isSubmitting || !isCheckedInReservation"
            />

            <v-form
              v-if="allowUnpaidOverride"
              ref="overrideFormRef"
              class="mt-3"
              @submit.prevent="handleConfirm"
            >
              <label class="field-label">
                Override Reason <span class="text-error">*</span>
              </label>
              <v-textarea
                v-model="overrideReason"
                rows="2"
                auto-grow
                placeholder="Explain the authorization for checking out with an unpaid balance (e.g., corporate billing approval)..."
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

          <v-alert
            v-else
            type="info"
            variant="tonal"
            density="compact"
            class="mb-3 text-caption"
          >
            Settle the remaining balance first, or ask an authorized Manager or Administrator to
            approve an unpaid balance check-out override.
          </v-alert>
        </template>

        <!-- Room Transition & Housekeeping Handoff Notice -->
        <div class="handoff-note pa-3 rounded-lg text-caption text-medium-emphasis">
          <v-icon icon="mdi-broom" size="15" class="mr-1" color="secondary" />
          Confirming check-out will mark this reservation <strong>Checked Out</strong>, transition
          <strong>{{ assignedRoomsText }}</strong> to <strong>Cleaning</strong>, and automatically
          create post-checkout housekeeping task(s).
        </div>
      </div>

      <v-divider class="flex-shrink-0" />

      <!-- Footer Actions -->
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
          :class="isUsingUnpaidOverride ? '' : 'btn-gold'"
          :color="isUsingUnpaidOverride ? 'error' : undefined"
          variant="flat"
          height="38"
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
  formatPaymentDate,
  formatPaymentDateTime,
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
const folioPayments = ref([])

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

const assignedRoomsText = computed(() => {
  const nums = checkedInLines.value.map((line) => line.room?.room_number).filter(Boolean)
  if (nums.length === 0) return 'assigned room(s)'
  return nums.length === 1 ? `Room ${nums[0]}` : `Rooms ${nums.join(', ')}`
})

const stayNights = computed(() => {
  if (props.reservation?.nights) return Number(props.reservation.nights)
  return calculateStayNights(props.reservation?.check_in_date, props.reservation?.check_out_date)
})

const actualCheckInLabel = computed(() => {
  const timestamps = checkedInLines.value
    .map((line) => line.checked_in_at)
    .filter(Boolean)
    .sort()
  if (timestamps.length > 0) {
    return formatPaymentDateTime(timestamps[0])
  }
  return formatStayDate(props.reservation?.check_in_date)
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

const completedFolioPayments = computed(() =>
  folioPayments.value.filter((pay) => pay && pay.status === 'completed')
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
    folioPayments.value = Array.isArray(result.payments) ? result.payments : []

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
    folioPayments.value = []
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
  max-height: 92vh;
  overflow: hidden !important;
}

.checkout-modal-body {
  flex: 1 1 auto;
  min-height: 0;
  overflow-y: auto;
}

.detail-box,
.handoff-note {
  background-color: rgba(20, 34, 71, 0.035);
  border: 1px solid rgba(148, 163, 184, 0.18);
}

.v-theme--resotelDark .detail-box,
.v-theme--resotelDark .handoff-note {
  background-color: rgba(255, 255, 255, 0.035);
  border-color: rgba(255, 255, 255, 0.08);
}

.override-box {
  background-color: rgba(211, 47, 47, 0.045);
  border: 1px solid rgba(211, 47, 47, 0.28);
}

.v-theme--resotelDark .override-box {
  background-color: rgba(239, 83, 80, 0.08);
  border-color: rgba(239, 83, 80, 0.32);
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

.payments-list-divider {
  border-top: 1px solid rgba(148, 163, 184, 0.14);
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
