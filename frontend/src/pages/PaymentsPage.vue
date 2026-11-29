<template>
  <div>
    <PageHeader
      title="Payments"
      subtitle="Manage transactions and payments."
      action-text="Record Payment"
    />

    <div class="d-flex flex-wrap ga-2 mb-5">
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
            <td class="font-weight-semibold">{{ pay.id }}</td>
            <td>{{ pay.reservationId }}</td>
            <td class="font-weight-semibold">{{ pay.amount }}</td>
            <td>{{ pay.method }}</td>
            <td>
              <StatusChip :status="pay.status" />
            </td>
            <td class="text-medium-emphasis">{{ pay.date }}</td>
          </tr>
        </tbody>
      </v-table>
    </v-card>
  </div>
</template>

<script setup>
import { ref, computed } from 'vue'
import PageHeader from '@/components/common/PageHeader.vue'
import StatusChip from '@/components/common/StatusChip.vue'
import { samplePayments } from '@/services/dummyData'

const filterTabs = ['All', 'Online', 'Cash', 'Card']
const activeTab = ref('All')

const filteredPayments = computed(() => {
  if (activeTab.value === 'All') return samplePayments
  return samplePayments.filter((p) => p.method === activeTab.value)
})
</script>
