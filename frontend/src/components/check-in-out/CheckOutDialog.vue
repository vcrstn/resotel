<template>
  <v-dialog
    :model-value="modelValue"
    max-width="580"
    persistent
    @update:model-value="$emit('update:modelValue', $event)"
  >
    <v-card v-if="reservation" class="resotel-card checkout-modal-card">
      <!-- Header -->
      <div class="d-flex align-center justify-space-between px-5 py-3">
        <h3 class="text-subtitle-1 font-weight-bold mb-0">
          Confirm Check-Out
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

      <v-divider />

      <div class="px-5 py-4">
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

        <!-- Guest, Stay & Assigned Room Summary -->
        <div class="detail-box px-4 py-3 rounded-lg mb-3 tabular-nums">
          <div class="d-flex align-center justify-space-between mb-2">
            <div>
              <div class="text-caption text-medium-emphasis">Guest</div>
              <div class="text-body-1 font-weight-bold">{{ reservation.guestName }}</div>
            </div>
            <div class="text-right">
              <div class="text-caption text-medium-emphasis">Assigned Room</div>
              <div class="text-body-2 font-weight-bold">
                {{ assignedRoomLabel }}
              </div>
            </div>
          </div>

          <v-divider class="my-2" />

          <v-row dense class="text-body-2">
            <v-col cols="6">
              <span class="text-caption text-medium-emphasis d-block">Reservation ID</span>
              <span class="font-weight-semibold">{{ reservation.id }}</span>
            </v-col>
            <v-col cols="6">
              <span class="text-caption text-medium-emphasis d-block">Room Type</span>
              <span class="font-weight-semibold">{{ reservation.roomType }}</span>
            </v-col>
            <v-col cols="6" class="mt-2">
              <span class="text-caption text-medium-emphasis d-block">Actual Check-In</span>
              <span>{{ reservation.actualCheckInLabel || reservation.checkIn }}</span>
            </v-col>
            <v-col cols="6" class="mt-2">
              <span class="text-caption text-medium-emphasis d-block">Expected Check-Out</span>
              <span>{{ reservation.checkOut }}</span>
            </v-col>
          </v-row>
        </div>

        <!-- Payment & Outstanding Balance -->
        <div class="detail-box px-4 py-3 rounded-lg mb-3 tabular-nums">
          <div class="d-flex align-center justify-space-between mb-2">
            <span class="text-caption font-weight-semibold text-uppercase text-medium-emphasis">
              Payment Summary
            </span>
            <StatusChip :status="reservation.paymentStatus || 'Pending'" />
          </div>

          <div class="d-flex justify-space-between text-body-2 mb-1">
            <span class="text-medium-emphasis">Total Reservation Amount</span>
            <span class="font-weight-semibold">
              {{ formatPesoExact(paymentSummary.totalAmount) }}
            </span>
          </div>

          <div class="d-flex justify-space-between text-body-2 mb-2">
            <span class="text-medium-emphasis">Total Paid</span>
            <span class="font-weight-semibold">
              {{ formatPesoExact(paymentSummary.totalPaid) }}
            </span>
          </div>

          <div class="d-flex align-center justify-space-between pt-2 balance-row">
            <span class="text-body-2 font-weight-semibold">Outstanding Balance</span>
            <span
              class="text-subtitle-2 font-weight-bold px-2.5 py-0.5 rounded"
              :class="paymentSummary.outstandingBalance > 0 ? 'balance-pill--warn' : 'balance-pill--settled'"
            >
              {{ formatPesoExact(paymentSummary.outstandingBalance) }}
            </span>
          </div>

          <div
            v-if="paymentSummary.recordedPayments && paymentSummary.recordedPayments.length > 0"
            class="mt-2 pt-2 payments-list-divider"
          >
            <div class="text-caption text-medium-emphasis mb-1">Recorded Payments</div>
            <div
              v-for="pay in paymentSummary.recordedPayments"
              :key="pay.id"
              class="d-flex align-center justify-space-between text-caption py-0.5"
            >
              <span>{{ pay.id }} · {{ pay.method }} · {{ pay.date }}</span>
              <span class="font-weight-semibold">{{ pay.amount }}</span>
            </div>
          </div>
        </div>

        <!-- Unpaid Balance Warning -->
        <v-alert
          v-if="paymentSummary.outstandingBalance > 0"
          type="warning"
          variant="tonal"
          density="compact"
          class="mb-3 text-body-2"
        >
          Outstanding balance of <strong>{{ formatPesoExact(paymentSummary.outstandingBalance) }}</strong> remains unpaid. Please review before confirming check-out.
        </v-alert>

        <!-- Release Summary -->
        <div class="text-caption text-medium-emphasis mb-3">
          Confirming check-out will mark this stay <strong>Checked Out</strong> and release
          <strong>{{ assignedRoomLabel }}</strong> to <strong>Available</strong>.
        </div>

        <v-divider class="mb-3" />

        <!-- Footer -->
        <div class="d-flex align-center justify-end ga-2">
          <v-btn
            variant="text"
            class="text-none font-weight-semibold px-4"
            :disabled="isSubmitting"
            @click="closeDialog"
          >
            Cancel
          </v-btn>
          <v-btn
            class="btn-gold px-5"
            height="38"
            prepend-icon="mdi-check"
            :loading="isSubmitting"
            :disabled="isSubmitting"
            @click="handleConfirm"
          >
            Confirm Check-Out
          </v-btn>
        </div>
      </div>
    </v-card>
  </v-dialog>
</template>

<script setup>
import { ref, computed, watch } from 'vue'
import StatusChip from '@/components/common/StatusChip.vue'
import { useCheckInOutManagement } from '@/composables/useCheckInOutManagement'
import { usePaymentsManagement, formatPesoExact } from '@/composables/usePaymentsManagement'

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

const emit = defineEmits(['update:modelValue', 'confirmed'])

const { confirmCheckOut } = useCheckInOutManagement()
const { getReservationPaymentSummary } = usePaymentsManagement()

const isSubmitting = ref(false)
const submitError = ref('')

const paymentSummary = computed(() =>
  props.reservation
    ? getReservationPaymentSummary(props.reservation)
    : { totalAmount: 0, totalPaid: 0, outstandingBalance: 0 }
)

const assignedRoomLabel = computed(() => {
  const num = props.reservation?.roomNumber
  if (!num || String(num).toLowerCase() === 'unassigned') return 'Unassigned'
  return `Room ${num}`
})

watch(
  () => props.modelValue,
  (isOpen) => {
    if (!isOpen) return
    submitError.value = ''
    isSubmitting.value = false
  }
)

function closeDialog() {
  if (isSubmitting.value) return
  emit('update:modelValue', false)
}

function handleConfirm() {
  if (isSubmitting.value || !props.reservation) return
  submitError.value = ''
  isSubmitting.value = true

  try {
    const result = confirmCheckOut(props.reservation.id)
    emit('confirmed', result)
    emit('update:modelValue', false)
  } catch (err) {
    submitError.value = err?.message || 'Unable to complete check-out.'
  } finally {
    isSubmitting.value = false
  }
}
</script>

<style scoped>
.checkout-modal-card {
  overflow: hidden;
}

.detail-box {
  background-color: rgba(20, 34, 71, 0.035);
  border: 1px solid rgba(148, 163, 184, 0.18);
}

.v-theme--resotelDark .detail-box {
  background-color: rgba(255, 255, 255, 0.035);
  border-color: rgba(255, 255, 255, 0.08);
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
