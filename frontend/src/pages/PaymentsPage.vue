<template>
  <div>
    <PageHeader
      title="Payments"
      subtitle="Manage transactions and payments."
      action-text="Record Payment"
      @action="openRecordDialog"
    />

    <div class="d-flex flex-wrap align-center justify-space-between ga-3 mb-5">
      <div class="d-flex flex-wrap ga-2">
        <v-btn
          v-for="tab in filterTabs"
          :key="tab"
          :class="activeTab === tab ? 'btn-gold' : ''"
          :variant="activeTab === tab ? 'flat' : 'tonal'"
          size="small"
          class="text-none font-weight-semibold px-4"
          @click="activeTab = tab"
        >
          {{ tab }}
        </v-btn>
      </div>

      <div class="d-flex align-center ga-4 text-caption text-medium-emphasis tabular-nums">
        <span>
          Collected:
          <strong class="text-body-2 font-weight-bold text-high-emphasis">
            {{ formatPesoCompact(totalCollected) }}
          </strong>
        </span>
        <span>
          Outstanding:
          <strong class="text-body-2 font-weight-bold text-high-emphasis">
            {{ formatPesoCompact(totalOutstandingBalance) }}
          </strong>
        </span>
      </div>
    </div>

    <v-card class="resotel-card pa-4">
      <v-table class="resotel-table">
        <thead>
          <tr>
            <th>#</th>
            <th>Reservation</th>
            <th>Amount</th>
            <th>Method</th>
            <th>Status</th>
            <th>Date</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="pay in filteredPayments" :key="pay.id">
            <td class="font-weight-semibold tabular-nums text-no-wrap">{{ pay.id }}</td>
            <td>
              <div class="font-weight-medium tabular-nums">{{ pay.reservationId }}</div>
              <div v-if="pay.guestName" class="text-caption text-medium-emphasis">
                {{ pay.guestName }}
              </div>
              <div v-if="pay.notes" class="text-caption text-medium-emphasis">
                {{ pay.notes }}
              </div>
            </td>
            <td class="font-weight-semibold tabular-nums text-no-wrap">{{ pay.amount }}</td>
            <td>
              <div>{{ pay.method }}</div>
              <div v-if="pay.referenceNumber" class="text-caption text-medium-emphasis tabular-nums">
                {{ pay.referenceNumber }}
              </div>
            </td>
            <td>
              <StatusChip :status="pay.status" />
            </td>
            <td class="text-medium-emphasis tabular-nums text-no-wrap">{{ pay.date }}</td>
          </tr>
        </tbody>
      </v-table>
    </v-card>

    <RecordPaymentDialog
      v-model="recordDialogOpen"
      @recorded="handlePaymentRecorded"
    />

    <v-snackbar
      v-model="snackbar.visible"
      :timeout="3500"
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
import { ref, computed } from 'vue'
import PageHeader from '@/components/common/PageHeader.vue'
import StatusChip from '@/components/common/StatusChip.vue'
import RecordPaymentDialog from '@/components/payments/RecordPaymentDialog.vue'
import {
  usePaymentsManagement,
  formatPesoCompact,
} from '@/composables/usePaymentsManagement'

const { payments, totalCollected, totalOutstandingBalance } = usePaymentsManagement()

const filterTabs = ['All', 'Online', 'Cash', 'Card']
const activeTab = ref('All')
const recordDialogOpen = ref(false)
const snackbar = ref({
  visible: false,
  text: '',
})

const filteredPayments = computed(() => {
  if (activeTab.value === 'All') return payments.value
  return payments.value.filter((p) => p.method === activeTab.value)
})

function openRecordDialog() {
  recordDialogOpen.value = true
}

function handlePaymentRecorded({ payment, nextPaymentStatus }) {
  snackbar.value = {
    visible: true,
    text: `Payment ${payment.id} (${payment.amount}) recorded for ${payment.reservationId} — Status: ${nextPaymentStatus}.`,
  }
}
</script>
